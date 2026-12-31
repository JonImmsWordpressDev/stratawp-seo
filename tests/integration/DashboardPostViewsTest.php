<?php
/**
 * The Dashboard's "Post views (30d)" tile counts raw hits and the daily
 * rollup, so views older than the raw table's week still count, and the
 * previous 30 days give a trend.
 *
 * @package StrataWP_SEO
 */

class DashboardPostViewsTest extends WP_UnitTestCase {

	private string $raw;
	private string $daily;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$this->raw   = $wpdb->prefix . 'swps_analytics';
		$this->daily = $wpdb->prefix . 'swps_analytics_daily';
		$wpdb->query( "DELETE FROM {$this->raw}" );
		$wpdb->query( "DELETE FROM {$this->daily}" );
	}

	private function visit( string $created_at ): void {
		global $wpdb;
		$wpdb->insert(
			$this->raw,
			array(
				'post_id'    => 1,
				'created_at' => $created_at,
			)
		);
	}

	private function daily_views( int $post_id, int $days_ago, int $views ): void {
		global $wpdb;
		$wpdb->insert(
			$this->daily,
			array(
				'post_id' => $post_id,
				'date'    => gmdate( 'Y-m-d', strtotime( "-{$days_ago} days" ) ),
				'views'   => $views,
			)
		);
	}

	private function tile(): array {
		$method = new ReflectionMethod( SWPS_Dashboard::class, 'safe_get_post_views' );
		$method->setAccessible( true );
		return $method->invoke( new SWPS_Dashboard() );
	}

	public function test_counts_raw_hits_and_the_daily_rollup(): void {
		$this->visit( gmdate( 'Y-m-d H:i:s' ) );
		$this->visit( gmdate( 'Y-m-d H:i:s', strtotime( '-2 days' ) ) );
		$this->daily_views( 1, 10, 5 );
		$this->daily_views( 2, 20, 3 );
		// Previous period: days 31 to 60.
		$this->daily_views( 1, 40, 4 );
		// Older than both periods.
		$this->daily_views( 1, 70, 100 );

		$tile = $this->tile();

		$this->assertSame( 10, $tile['views'], '2 raw hits + 5 + 3 rolled up' );
		$this->assertSame( 150.0, $tile['delta_pct'], '(10 - 4) / 4' );
	}

	public function test_no_previous_views_gives_no_trend(): void {
		$this->visit( gmdate( 'Y-m-d H:i:s' ) );

		$tile = $this->tile();

		$this->assertSame( 1, $tile['views'] );
		$this->assertNull( $tile['delta_pct'] );
	}

	public function test_view_totals_split_the_two_periods(): void {
		$this->daily_views( 1, 5, 7 );
		$this->daily_views( 1, 45, 2 );

		$this->assertSame(
			array(
				'views'      => 7,
				'prev_views' => 2,
			),
			SWPS_Analytics_Tracker::view_totals( 30 )
		);
	}
}
