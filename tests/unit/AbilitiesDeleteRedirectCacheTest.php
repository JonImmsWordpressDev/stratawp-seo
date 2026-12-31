<?php
/**
 * Tests that the delete-redirect ability clears the cache the redirect
 * manager serves redirects from (issue #422).
 *
 * Pure-PHP, no WordPress. Runs in a separate process so its in-memory
 * transient stubs are the ones loaded.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * SWPS_Abilities::cb_delete_redirect() cache handling.
 */
class AbilitiesDeleteRedirectCacheTest extends TestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_delete_redirect_clears_the_redirects_cache(): void {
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
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}

		require_once __DIR__ . '/../../includes/class-redirect-manager.php';
		require_once __DIR__ . '/../../includes/trait-ability-defs.php';
		require_once __DIR__ . '/../../includes/class-abilities.php';

		$GLOBALS['wpdb'] = new class() {
			public string $prefix = 'wp_';
			public array $rows    = array( 7 => true );

			public function prepare( $query, ...$args ) {
				return vsprintf( $query, $args );
			}

			public function get_var( $query ) {
				return isset( $this->rows[7] ) ? '7' : null;
			}

			public function delete( $table, $where, $format = null ) {
				unset( $this->rows[ $where['id'] ] );
				return 1;
			}
		};

		$GLOBALS['swps_test_transients'] = array(
			'swps_redirects_cache' => array(
				(object) array(
					'id'         => 7,
					'source_url' => '/old',
					'target_url' => '/new',
					'type'       => 301,
					'is_regex'   => 0,
				),
			),
		);

		$result = ( new SWPS_Abilities() )->cb_delete_redirect( array( 'redirect_id' => 7 ) );

		$this->assertSame( array( 'deleted' => true ), $result );
		$this->assertArrayNotHasKey( 7, $GLOBALS['wpdb']->rows );
		$this->assertFalse( get_transient( 'swps_redirects_cache' ) );
	}
}
