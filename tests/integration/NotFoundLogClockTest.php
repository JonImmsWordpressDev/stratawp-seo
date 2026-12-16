<?php
/**
 * The 404 log keeps last_seen on one clock (UTC from PHP), whatever the
 * site's timezone and the database server's clock.
 *
 * @package StrataWP_SEO
 */

class NotFoundLogClockTest extends WP_UnitTestCase {

	private string $table;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$this->table = $wpdb->prefix . 'swps_404_log';
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'timezone_string', 'America/Chicago' );
		// A database clock that is neither UTC nor the site's timezone.
		$wpdb->query( "SET time_zone = '+05:00'" );
	}

	public function tear_down(): void {
		global $wpdb;
		$wpdb->query( "SET time_zone = '+00:00'" );
		delete_option( 'timezone_string' );
		parent::tear_down();
	}

	private function last_seen( string $url ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT last_seen FROM {$this->table} WHERE url = %s", $url ) );
	}

	private function hit( string $path ): void {
		$this->go_to( home_url( $path ) );
		$this->assertTrue( is_404() );
		$_SERVER['REQUEST_URI'] = $path;
		( new SWPS_Redirect_Manager() )->maybe_log_404();
	}

	public function test_first_and_later_hits_use_the_same_clock(): void {
		global $wpdb;
		$this->hit( '/no-such-page-xyz/' );
		$url   = (string) $wpdb->get_var( "SELECT url FROM {$this->table} ORDER BY id DESC LIMIT 1" );
		$first = strtotime( $this->last_seen( $url ) . ' UTC' );
		$this->assertLessThanOrEqual( 5, abs( time() - $first ), 'first hit is stored in UTC' );

		$this->hit( '/no-such-page-xyz/' );
		$second = strtotime( $this->last_seen( $url ) . ' UTC' );
		$this->assertSame( '2', (string) $wpdb->get_var( $wpdb->prepare( "SELECT count FROM {$this->table} WHERE url = %s", $url ) ) );
		$this->assertLessThanOrEqual( 5, abs( time() - $second ), 'later hit is stored in UTC' );
	}

	public function test_prune_uses_the_utc_cutoff(): void {
		global $wpdb;
		$wpdb->insert( $this->table, array( 'url' => '/old/', 'count' => 1, 'last_seen' => gmdate( 'Y-m-d H:i:s', time() - 91 * DAY_IN_SECONDS ) ) );
		$wpdb->insert( $this->table, array( 'url' => '/recent/', 'count' => 1, 'last_seen' => gmdate( 'Y-m-d H:i:s', time() - 89 * DAY_IN_SECONDS ) ) );
		// Just inside 90 days in UTC, but past it on a database clock 5 hours ahead.
		$wpdb->insert( $this->table, array( 'url' => '/edge/', 'count' => 1, 'last_seen' => gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS + HOUR_IN_SECONDS ) ) );

		SWPS_Redirect_Manager::prune_404_logs();

		$this->assertSame( '', $this->last_seen( '/old/' ) );
		$this->assertNotSame( '', $this->last_seen( '/recent/' ) );
		$this->assertNotSame( '', $this->last_seen( '/edge/' ) );
	}

	public function test_display_is_in_the_site_timezone(): void {
		$this->assertSame( '2026-12-16 04:02:36', SWPS_Redirect_Manager::log_time_for_display( '2026-12-16 10:02:36' ) );
		$this->assertSame( '', SWPS_Redirect_Manager::log_time_for_display( '' ) );
	}
}
