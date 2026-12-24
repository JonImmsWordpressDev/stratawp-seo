<?php
/**
 * Term edit hooks reach taxonomies registered on init (issue #273).
 *
 * Runs in separate processes: it records hooks with its own add_action stub
 * (tests/fixtures/taxonomy-meta/stubs.php), which must not clash with the
 * no-op stubs other unit tests define.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

class TaxonomyMetaHooksTest extends TestCase {

	private function load( bool $init_done ): void {
		$GLOBALS['swps_test_hooks']      = array();
		$GLOBALS['swps_test_taxonomies'] = array(
			'category'    => 'category',
			'post_tag'    => 'post_tag',
			'post_format' => 'post_format',
		);
		$GLOBALS['swps_test_init_done']  = $init_done;

		require_once __DIR__ . '/../fixtures/taxonomy-meta/stubs.php';
		require_once __DIR__ . '/../../includes/class-taxonomy-meta.php';
	}

	private function fire( string $hook ): void {
		$callbacks = $GLOBALS['swps_test_hooks'][ $hook ] ?? array();
		usort( $callbacks, fn( $a, $b ) => $a[1] <=> $b[1] );
		foreach ( $callbacks as $entry ) {
			call_user_func( $entry[0] );
		}
	}

	private function hooked( string $taxonomy ): bool {
		return isset( $GLOBALS['swps_test_hooks'][ "{$taxonomy}_edit_form_fields" ] )
			&& isset( $GLOBALS['swps_test_hooks'][ "edited_{$taxonomy}" ] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_taxonomy_registered_on_init_gets_fields(): void {
		$this->load( false );
		new SWPS_Taxonomy_Meta();

		// Themes and plugins (WooCommerce product_cat) register taxonomies on init.
		$GLOBALS['swps_test_taxonomies']['product_cat'] = 'product_cat';
		$this->fire( 'init' );

		$this->assertTrue( $this->hooked( 'category' ) );
		$this->assertTrue( $this->hooked( 'product_cat' ) );
		$this->assertFalse( $this->hooked( 'post_format' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_built_after_init_hooks_at_once(): void {
		$this->load( true );
		$GLOBALS['swps_test_taxonomies']['genre'] = 'genre';
		new SWPS_Taxonomy_Meta();

		$this->assertTrue( $this->hooked( 'genre' ) );
		$this->assertArrayNotHasKey( 'init', $GLOBALS['swps_test_hooks'] );
	}
}
