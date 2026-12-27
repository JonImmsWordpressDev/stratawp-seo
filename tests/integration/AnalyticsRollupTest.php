<?php
/**
 * The daily analytics rollup and the dashboard reads weight average time on
 * page and scroll depth by views, so a day rolled up in two runs, or a post
 * with one visit, does not skew the figures.
 *
 * @package StrataWP_SEO
 */

class AnalyticsRollupTest extends WP_UnitTestCase {

	private string $raw;
	private string $daily;
	private SWPS_Analytics_Tracker $tracker;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$this->raw   = $wpdb->prefix . 'swps_analytics';
		$this->daily = $wpdb->prefix . 'swps_analytics_daily';
		$wpdb->query( "DELETE FROM {$this->raw}" );
		$wpdb->query( "DELETE FROM {$this->daily}" );
		$this->tracker = new SWPS_Analytics_Tracker();
	}

	private function visit( int $post_id, string $created_at, int $time, int $scroll ): void {
		global $wpdb;
		$wpdb->insert(
			$this->raw,
			array(
				'post_id'      => $post_id,
				'time_on_page' => $time,
				'scroll_depth' => $scroll,
				'is_bounce'    => 0,
				'created_at'   => $created_at,
			)
		);
	}

	private function daily_row( int $post_id, string $date ): array {
		global $wpdb;
		return (array) $wpdb->get_row(
			$wpdb->prepare( "SELECT views, avg_time_on_page, avg_scroll_depth FROM {$this->daily} WHERE post_id = %d AND date = %s", $post_id, $date ),
			ARRAY_A
		);
	}

	public function test_a_day_rolled_up_in_two_runs_is_weighted_by_views(): void {
		$day = gmdate( 'Y-m-d', strtotime( '-10 days' ) );
		for ( $i = 0; $i < 9; $i++ ) {
			$this->visit( 1, "{$day} 09:00:0{$i}", 100, 80 );
		}
		$this->tracker->aggregate_and_prune();

		// A hit for the same day that reaches the rollup in a later run.
		$this->visit( 1, "{$day} 21:00:00", 10, 5 );
		$this->tracker->aggregate_and_prune();

		$row = $this->daily_row( 1, $day );
		$this->assertSame( '10', (string) $row['views'] );
		$this->assertSame( '91', (string) $row['avg_time_on_page'], '(9 x 100 + 1 x 10) / 10, not (100 + 10) / 2' );
		$this->assertSame( '73', (string) $row['avg_scroll_depth'], '(9 x 80 + 1 x 5) / 10 = 72.5, rounded' );
	}

	public function test_only_whole_days_are_rolled_up(): void {
		global $wpdb;
		$edge = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
		// Both hits are on the cutoff day: one before "now minus 7 days", one after.
		$this->visit( 2, "{$edge} 00:00:01", 60, 50 );
		$this->visit( 2, "{$edge} 23:59:59", 60, 50 );
		$this->tracker->aggregate_and_prune();

		$this->assertSame( '2', (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->raw}" ), 'the cutoff day stays raw' );
		$this->assertSame( array(), $this->daily_row( 2, $edge ) );
	}

	public function test_reads_weight_each_row_by_its_views(): void {
		global $wpdb;
		$day = gmdate( 'Y-m-d', strtotime( '-10 days' ) );
		$wpdb->insert(
			$this->daily,
			array(
				'post_id'          => 1,
				'date'             => $day,
				'views'            => 10,
				'avg_time_on_page' => 91,
				'avg_scroll_depth' => 70,
				'bounces'          => 0,
			)
		);
		$wpdb->insert(
			$this->daily,
			array(
				'post_id'          => 2,
				'date'             => $day,
				'views'            => 1,
				'avg_time_on_page' => 300,
				'avg_scroll_depth' => 100,
				'bounces'          => 0,
			)
		);

		$stats = $this->tracker->get_daily_stats( 30 );
		$this->assertCount( 1, $stats );
		$this->assertSame( 11, (int) $stats[0]['views'] );
		$this->assertEqualsWithDelta( 110.0, (float) $stats[0]['avg_time'], 0.01, '(10 x 91 + 300) / 11, not (91 + 300) / 2' );

		// Post 1 again, as raw visits today: 2 visits of 30 s against 10 rolled-up views of 91 s.
		$now = gmdate( 'Y-m-d H:i:s' );
		$this->visit( 1, $now, 30, 40 );
		$this->visit( 1, $now, 30, 40 );

		$post = $this->tracker->get_post_stats( 1, 30 );
		$this->assertSame( 12, $post['views'] );
		$this->assertSame( 81, $post['avg_time_on_page'], '(10 x 91 + 2 x 30) / 12 = 80.8' );
		$this->assertSame( 65, $post['avg_scroll_depth'], '(10 x 70 + 2 x 40) / 12 = 65' );

		$top = $this->tracker->get_top_pages( 30, 10 );
		$this->assertSame( 81, (int) round( (float) $top[0]['avg_time_on_page'] ) );
	}
}
