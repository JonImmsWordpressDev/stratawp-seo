<?php
/**
 * Tests for the posts-per-week figure in SWPS_Competitors::latest_diff().
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-competitors.php';

/**
 * @covers SWPS_Competitors
 */
class CompetitorsVelocityTest extends TestCase {

	private function competitors(): SWPS_Competitors {
		// The constructor only registers hooks, which the unit bootstrap does not stub.
		return ( new ReflectionClass( SWPS_Competitors::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * A snapshot shaped like scan_one()'s, holding a 10-item feed whose newest post id is $newest.
	 */
	private function feed_snapshot( string $ts, int $newest, int $items = 10 ): array {
		$posts = array();
		for ( $id = $newest; $id > $newest - $items; $id-- ) {
			$posts[] = array(
				'url'   => 'https://rival.example/?p=' . $id,
				'title' => 'Post ' . $id,
				'date'  => '',
			);
		}
		return array(
			'ts'           => $ts,
			'post_count'   => count( $posts ),
			'recent_posts' => $posts,
		);
	}

	public function test_full_feed_moving_seven_posts_a_week_gives_seven(): void {
		$diff = $this->competitors()->latest_diff(
			array(
				'snapshots' => array(
					$this->feed_snapshot( '2026-12-01 09:00:00', 100 ),
					$this->feed_snapshot( '2026-12-08 09:00:00', 107 ),
					$this->feed_snapshot( '2026-12-15 09:00:00', 114 ),
				),
			)
		);

		$this->assertSame( 10, $diff['post_count'] );
		$this->assertSame( 7, $diff['new_post_count'] );
		$this->assertSame( 7.0, $diff['velocity_per_week'] );
	}

	public function test_rival_posting_more_than_the_feed_holds_is_not_zero(): void {
		// 14 new posts in a week, but the feed only shows the newest 10.
		$diff = $this->competitors()->latest_diff(
			array(
				'snapshots' => array(
					$this->feed_snapshot( '2026-12-01 09:00:00', 100 ),
					$this->feed_snapshot( '2026-12-08 09:00:00', 114 ),
				),
			)
		);

		$this->assertSame( 10.0, $diff['velocity_per_week'] );
	}

	public function test_post_dropping_out_and_back_is_counted_once(): void {
		$first  = $this->feed_snapshot( '2026-12-01 09:00:00', 100, 2 );
		$second = $this->feed_snapshot( '2026-12-08 09:00:00', 101, 2 ); // New: 101.
		$third  = $this->feed_snapshot( '2026-12-15 09:00:00', 101, 3 ); // 99 is back, 101 again.

		$diff = $this->competitors()->latest_diff( array( 'snapshots' => array( $first, $second, $third ) ) );

		$this->assertSame( 0.5, $diff['velocity_per_week'] );
	}

	public function test_no_new_posts_gives_zero(): void {
		$diff = $this->competitors()->latest_diff(
			array(
				'snapshots' => array(
					$this->feed_snapshot( '2026-12-01 09:00:00', 100 ),
					$this->feed_snapshot( '2026-12-08 09:00:00', 100 ),
				),
			)
		);

		$this->assertSame( 0.0, $diff['velocity_per_week'] );
	}

	public function test_single_snapshot_gives_zero(): void {
		$diff = $this->competitors()->latest_diff(
			array( 'snapshots' => array( $this->feed_snapshot( '2026-12-01 09:00:00', 100 ) ) )
		);

		$this->assertSame( 0.0, $diff['velocity_per_week'] );
	}
}
