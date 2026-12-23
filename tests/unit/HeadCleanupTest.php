<?php
/**
 * Head Cleanup options unhook the output their labels name (#268).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $option, $value, $autoload = null ) {
		$GLOBALS['swps_test_options'][ $option ] = $value;
		return true;
	}
}
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() {
		return false;
	}
}
if ( ! function_exists( 'remove_action' ) ) {
	function remove_action( $hook, $callback, $priority = 10 ) {
		$GLOBALS['swps_test_removed'][] = $hook . ':' . $callback . '@' . $priority;
		return true;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		return true;
	}
}

require_once __DIR__ . '/../../includes/class-head-cleanup.php';

class HeadCleanupTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['swps_test_options'] = array();
		$GLOBALS['swps_test_removed'] = array();
	}

	private function removed_for( string $option ): array {
		$GLOBALS['swps_test_options'] = array( $option => 1 );
		$GLOBALS['swps_test_removed'] = array();
		new SWPS_Head_Cleanup();
		return $GLOBALS['swps_test_removed'];
	}

	public function test_oembed_option_removes_discovery_links(): void {
		$this->assertSame(
			array( 'wp_head:wp_oembed_add_discovery_links@10', 'wp_head:wp_oembed_add_host_js@10' ),
			$this->removed_for( 'swps_cleanup_oembed' )
		);
	}

	public function test_rest_api_option_keeps_oembed_and_removes_header(): void {
		$this->assertSame(
			array( 'wp_head:rest_output_link_wp_head@10', 'template_redirect:rest_output_link_header@11' ),
			$this->removed_for( 'swps_cleanup_rest_api' )
		);
	}

	public function test_shortlink_option_removes_header(): void {
		$this->assertSame(
			array( 'wp_head:wp_shortlink_wp_head@10', 'template_redirect:wp_shortlink_header@11' ),
			$this->removed_for( 'swps_cleanup_shortlink' )
		);
	}

	public function test_nothing_removed_when_options_off(): void {
		new SWPS_Head_Cleanup();
		$this->assertSame( array(), $GLOBALS['swps_test_removed'] );
	}

	public function test_migration_keeps_oembed_removed_for_rest_api_sites(): void {
		$GLOBALS['swps_test_options'] = array( 'swps_cleanup_rest_api' => 1 );
		SWPS_Head_Cleanup::maybe_migrate_oembed_option();
		$this->assertSame( 1, $GLOBALS['swps_test_options']['swps_cleanup_oembed'] );
		$this->assertSame( 1, $GLOBALS['swps_test_options']['swps_cleanup_oembed_split_migrated'] );
	}

	public function test_migration_leaves_other_sites_alone_and_runs_once(): void {
		SWPS_Head_Cleanup::maybe_migrate_oembed_option();
		$this->assertArrayNotHasKey( 'swps_cleanup_oembed', $GLOBALS['swps_test_options'] );

		// Turning the REST option on later must not turn oEmbed on again.
		$GLOBALS['swps_test_options']['swps_cleanup_rest_api'] = 1;
		SWPS_Head_Cleanup::maybe_migrate_oembed_option();
		$this->assertArrayNotHasKey( 'swps_cleanup_oembed', $GLOBALS['swps_test_options'] );
	}
}
