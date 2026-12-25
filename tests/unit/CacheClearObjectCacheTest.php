<?php
/**
 * Unit tests for clearing the Search Console and analysis caches when
 * transients live in a persistent object cache (no wp_options rows).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CacheClearObjectCacheTest extends TestCase {

	public function test_cache_manager_clear_works_with_object_cache(): void {
		self::stub_wordpress( true );
		$cache = new SWPS_Cache_Manager();

		$cache->set( 'site_summary_50', 'old summary' );
		$this->assertSame( 'old summary', $cache->get( 'site_summary_50' ) );

		$cache->invalidate_all();

		$this->assertFalse( $cache->get( 'site_summary_50' ) );
		$this->assertSame( array(), $GLOBALS['swps_test_queries'], 'No wp_options DELETE with an object cache.' );

		$cache->set( 'site_summary_50', 'new summary' );
		$this->assertSame( 'new summary', $cache->get( 'site_summary_50' ) );
		$cache->delete( 'site_summary_50' );
		$this->assertFalse( $cache->get( 'site_summary_50' ) );
	}

	public function test_cache_manager_clear_still_deletes_rows_without_object_cache(): void {
		self::stub_wordpress( false );
		$cache = new SWPS_Cache_Manager();

		$cache->set( 'context_prompt_1', 'old prompt' );
		$cache->invalidate_all();

		$this->assertFalse( $cache->get( 'context_prompt_1' ) );
		$this->assertCount( 1, $GLOBALS['swps_test_queries'] );
		$this->assertStringContainsString( 'DELETE FROM wp_options', $GLOBALS['swps_test_queries'][0] );
	}

	public function test_search_console_clear_works_with_object_cache(): void {
		self::stub_wordpress( true );
		$gsc = new SWPS_Search_Console();
		$key = new ReflectionMethod( SWPS_Search_Console::class, 'cache_key' );
		$key->setAccessible( true );

		$old_name = $key->invoke( $gsc, 'search_data_90' );
		$this->assertStringStartsWith( 'swps_gsc_', $old_name );
		set_transient( $old_name, array( 'property' => 'https://old.example/' ), 43200 );

		$gsc->clear_cache();

		$new_name = $key->invoke( $gsc, 'search_data_90' );
		$this->assertNotSame( $old_name, $new_name );
		$this->assertStringStartsWith( 'swps_gsc_', $new_name );
		$this->assertFalse( get_transient( $new_name ) );
		$this->assertSame( array(), $GLOBALS['swps_test_queries'] );
	}

	public function test_search_console_clear_still_deletes_rows_without_object_cache(): void {
		self::stub_wordpress( false );
		$gsc = new SWPS_Search_Console();

		$gsc->clear_cache();

		$this->assertSame( 1, get_option( 'swps_gsc_cache_gen' ) );
		$this->assertCount( 2, $GLOBALS['swps_test_queries'] );
	}

	private static function stub_wordpress( bool $object_cache ): void {
		$GLOBALS['swps_test_options']      = array();
		$GLOBALS['swps_test_transients']   = array();
		$GLOBALS['swps_test_queries']      = array();
		$GLOBALS['swps_test_object_cache'] = $object_cache;

		if ( ! function_exists( 'add_action' ) ) {
			function add_action( ...$args ) {
				return true;
			}
		}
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
		if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
			function wp_using_ext_object_cache() {
				return $GLOBALS['swps_test_object_cache'];
			}
		}
		// Transients kept in memory, as an object cache does: the SQL DELETE never reaches them.
		if ( ! function_exists( 'get_transient' ) ) {
			function get_transient( $name ) {
				return $GLOBALS['swps_test_transients'][ $name ] ?? false;
			}
		}
		if ( ! function_exists( 'set_transient' ) ) {
			function set_transient( $name, $value, $ttl = 0 ) {
				$GLOBALS['swps_test_transients'][ $name ] = $value;
				return true;
			}
		}
		if ( ! function_exists( 'delete_transient' ) ) {
			function delete_transient( $name ) {
				unset( $GLOBALS['swps_test_transients'][ $name ] );
				return true;
			}
		}

		$GLOBALS['wpdb'] = new class() {
			public string $options = 'wp_options';

			public function esc_like( string $text ): string {
				return addcslashes( $text, '_%\\' );
			}

			public function prepare( string $query, ...$args ): string {
				return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
			}

			public function query( string $query ) {
				$GLOBALS['swps_test_queries'][] = $query;
				if ( ! $GLOBALS['swps_test_object_cache'] ) {
					// Without an object cache the rows exist and the DELETE removes them.
					$GLOBALS['swps_test_transients'] = array();
				}
				return 0;
			}
		};

		require_once __DIR__ . '/../../includes/class-cache-manager.php';
		require_once __DIR__ . '/../../includes/class-search-console.php';
	}
}
