<?php
/**
 * Tests for the cleanup a slug change does before adding its redirect:
 * SWPS_Redirect_Manager::slug_change_conflicts() and the rename sequences
 * from issue #219 (rename back, chained renames).
 *
 * Pure-PHP, no WordPress. Instances are created with
 * newInstanceWithoutConstructor() and a small in-memory $wpdb.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $transient ) {
		return true;
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type ) {
		return '2026-08-08 00:00:00';
	}
}

if ( ! class_exists( 'SWPS_Test_Redirect_Table_WPDB' ) ) {
	/**
	 * Keeps redirect rows in memory for insert, delete, update and the
	 * exact-redirect select the slug-change cleanup runs.
	 */
	class SWPS_Test_Redirect_Table_WPDB {
		public string $prefix = 'wp_';
		public int $insert_id = 0;
		public array $rows = array();

		public function insert( $table, $data, $format = null ) {
			$this->insert_id++;
			$this->rows[ $this->insert_id ] = (object) array_merge( array( 'id' => $this->insert_id ), $data );
			return 1;
		}

		public function get_results( $sql ) {
			return array_values(
				array_filter( $this->rows, fn( $row ) => 0 === (int) $row->is_regex )
			);
		}

		public function delete( $table, $where, $format = null ) {
			unset( $this->rows[ $where['id'] ] );
			return 1;
		}

		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			foreach ( $data as $key => $value ) {
				$this->rows[ $where['id'] ]->$key = $value;
			}
			return 1;
		}

		public function pairs(): array {
			return array_values(
				array_map( fn( $row ) => $row->source_url . ' -> ' . $row->target_url, $this->rows )
			);
		}
	}
}

require_once __DIR__ . '/../../includes/class-redirect-manager.php';

/**
 * @covers SWPS_Redirect_Manager
 */
class RedirectSlugConflictTest extends TestCase {

	private function rename( SWPS_Redirect_Manager $manager, string $old, string $new ): void {
		$ref     = new ReflectionClass( SWPS_Redirect_Manager::class );
		$cleanup = $ref->getMethod( 'clear_slug_change_conflicts' );
		$cleanup->setAccessible( true );
		$cleanup->invoke( $manager, $old, $new );
		// Same call detect_slug_change() makes after the cleanup.
		$manager->add_redirect( $old, $new, 301, false, true );
	}

	private function manager(): SWPS_Redirect_Manager {
		return ( new ReflectionClass( SWPS_Redirect_Manager::class ) )->newInstanceWithoutConstructor();
	}

	private static function row( int $id, string $source, string $target, int $type = 301 ): object {
		return (object) array(
			'id'         => $id,
			'source_url' => $source,
			'target_url' => $target,
			'type'       => $type,
		);
	}

	public function test_rename_back_leaves_only_the_reverse_redirect(): void {
		global $wpdb;
		$wpdb    = new SWPS_Test_Redirect_Table_WPDB();
		$manager = $this->manager();

		$this->rename( $manager, '/old-name/', '/new-name/' );
		$this->rename( $manager, '/new-name/', '/old-name/' );

		$this->assertSame( array( '/new-name -> /old-name/' ), $wpdb->pairs() );
	}

	public function test_chained_renames_collapse_to_one_hop(): void {
		global $wpdb;
		$wpdb    = new SWPS_Test_Redirect_Table_WPDB();
		$manager = $this->manager();

		$this->rename( $manager, '/a/', '/b/' );
		$this->rename( $manager, '/b/', '/c/' );

		$this->assertSame( array( '/a -> /c/', '/b -> /c/' ), $wpdb->pairs() );
	}

	public function test_unrelated_redirect_is_left_alone(): void {
		global $wpdb;
		$wpdb    = new SWPS_Test_Redirect_Table_WPDB();
		$manager = $this->manager();

		$manager->add_redirect( '/promo', '/services/', 302 );
		$this->rename( $manager, '/old-name/', '/new-name/' );

		$this->assertSame( array( '/promo -> /services/', '/old-name -> /new-name/' ), $wpdb->pairs() );
	}

	public function test_conflicts_by_kind(): void {
		$rows = array(
			self::row( 1, '/new-name', '/elsewhere/' ),                 // Source is the live post: delete.
			self::row( 2, '/x', '/old-name/' ),                         // Points at the old path: repoint.
			self::row( 3, '/y', 'https://Example.com/old-name' ),       // Same, full on-site URL.
			self::row( 4, '/z', 'https://other.test/old-name/' ),       // Off-site: keep.
			self::row( 5, '/q', '/old-name/?ref=nav' ),                 // Has a query to lose: keep.
			self::row( 6, '/gone', '', 410 ),                           // 410: no target.
			self::row( 7, '/new-name', '', 410 ),                       // 410 on the live path: delete.
			self::row( 8, '/w', '/old-name-2/' ),                       // Different path: keep.
		);

		$this->assertSame(
			array(
				'delete'  => array( 1, 7 ),
				'repoint' => array( 2, 3 ),
			),
			SWPS_Redirect_Manager::slug_change_conflicts( $rows, '/old-name/', '/new-name/', 'example.com' )
		);
	}

	public function test_conflicts_compare_decoded_paths(): void {
		$rows = array(
			self::row( 1, '/café-new', '/elsewhere/' ),
			self::row( 2, '/x', '/caf%C3%A9-old/' ),
		);

		$this->assertSame(
			array(
				'delete'  => array( 1 ),
				'repoint' => array( 2 ),
			),
			SWPS_Redirect_Manager::slug_change_conflicts( $rows, '/caf%C3%A9-old/', '/caf%C3%A9-new/', 'example.com' )
		);
	}

	public function test_same_paths_change_nothing(): void {
		$rows = array( self::row( 1, '/same', '/same/' ) );

		$this->assertSame(
			array(
				'delete'  => array(),
				'repoint' => array(),
			),
			SWPS_Redirect_Manager::slug_change_conflicts( $rows, '/same/', '/same/', 'example.com' )
		);
	}
}
