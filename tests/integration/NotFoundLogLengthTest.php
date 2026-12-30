<?php
/**
 * The 404 log keeps every hit, whatever the length of its URL or referrer,
 * and gives URLs that share their first 191 characters a row each.
 *
 * @package StrataWP_SEO
 */

class NotFoundLogLengthTest extends WP_UnitTestCase {

	private string $table;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$this->table = $wpdb->prefix . 'swps_404_log';
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down(): void {
		unset( $_SERVER['HTTP_REFERER'] );
		parent::tear_down();
	}

	private function hit( string $path ): void {
		$this->go_to( home_url( $path ) );
		$this->assertTrue( is_404() );
		$_SERVER['REQUEST_URI'] = $path;
		( new SWPS_Redirect_Manager() )->maybe_log_404();
	}

	/**
	 * @return array<int, object>
	 */
	private function rows_like( string $prefix ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT url, referrer, count FROM {$this->table} WHERE url LIKE %s ORDER BY id", $wpdb->esc_like( $prefix ) . '%' ) );
	}

	public function test_a_long_referrer_is_trimmed_not_dropped(): void {
		$_SERVER['HTTP_REFERER'] = 'https://l.facebook.com/l.php?u=' . str_repeat( 'x', 600 );
		$this->hit( '/long-referrer-page/' );

		$rows = $this->rows_like( '/long-referrer-page' );
		$this->assertCount( 1, $rows );
		$this->assertLessThanOrEqual( 500, strlen( $rows[0]->referrer ) );
		$this->assertStringStartsWith( 'https://l.facebook.com/l.php', $rows[0]->referrer );
	}

	public function test_a_long_url_is_logged_and_counted_on_one_row(): void {
		$path = '/long-' . str_repeat( 'a', 600 ) . '/';
		$this->hit( $path );
		$this->hit( $path );

		$rows = $this->rows_like( '/long-aaaa' );
		$this->assertCount( 1, $rows );
		$this->assertSame( '2', (string) $rows[0]->count );
		$this->assertLessThanOrEqual( 500, strlen( $rows[0]->url ) );
	}

	public function test_urls_sharing_their_first_191_characters_get_a_row_each(): void {
		$stem = '/shared-' . str_repeat( 'b', 200 );
		$this->hit( $stem . '-one/' );
		$this->hit( $stem . '-two/' );
		$this->hit( $stem . '-two/' );

		$rows = $this->rows_like( '/shared-bbbb' );
		$this->assertCount( 2, $rows );
		$this->assertSame( array( '1', '2' ), array_map( static fn( $row ) => (string) $row->count, $rows ) );
	}

	public function test_an_old_unique_index_becomes_a_plain_one(): void {
		global $wpdb;
		// ALTER TABLE commits the test transaction, so this test leaves the
		// table empty and with the index create_tables() makes anyway.
		$wpdb->query( "DELETE FROM {$this->table}" );
		$wpdb->query( "ALTER TABLE {$this->table} DROP INDEX idx_url, ADD UNIQUE KEY idx_url (url(191))" );
		$this->assertSame( '0', (string) $wpdb->get_row( "SHOW INDEX FROM {$this->table} WHERE Key_name = 'idx_url'" )->Non_unique );

		delete_option( SWPS_Redirect_Manager::OPT_DB_VER );
		new SWPS_Redirect_Manager();

		$this->assertSame( '1', (string) $wpdb->get_row( "SHOW INDEX FROM {$this->table} WHERE Key_name = 'idx_url'" )->Non_unique );
		$this->assertSame( SWPS_Redirect_Manager::DB_VERSION, get_option( SWPS_Redirect_Manager::OPT_DB_VER ) );

		// A second run leaves the plain index alone.
		SWPS_Redirect_Manager::create_tables();
		$this->assertCount( 1, $wpdb->get_results( "SHOW INDEX FROM {$this->table} WHERE Key_name = 'idx_url'" ) );
	}
}
