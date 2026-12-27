<?php
/**
 * Tests for SWPS_Local_SEO special (holiday / one-off) hours: the sanitizer
 * and the specialOpeningHoursSpecification builder.
 *
 * No WordPress dependency: runs in the stub bootstrap environment.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-local-seo.php';

final class LocalSeoSpecialHoursTest extends TestCase {

	public function test_non_array_input_is_empty(): void {
		$this->assertSame( array(), SWPS_Local_SEO::sanitize_special_hours( 'nope' ) );
		$this->assertSame( array(), SWPS_Local_SEO::sanitize_special_hours( null ) );
	}

	public function test_closed_single_day_fills_end_date_and_clears_times(): void {
		$out = SWPS_Local_SEO::sanitize_special_hours(
			array(
				array( 'from' => '2026-12-25', 'to' => '', 'closed' => '1', 'open' => '09:00', 'close' => '17:00' ),
			)
		);
		$this->assertSame(
			array(
				array( 'from' => '2026-12-25', 'to' => '2026-12-25', 'closed' => 1, 'open' => '', 'close' => '' ),
			),
			$out
		);
	}

	public function test_bad_dates_and_blank_rows_are_dropped(): void {
		$out = SWPS_Local_SEO::sanitize_special_hours(
			array(
				array(),
				array( 'from' => '', 'closed' => '1' ),
				array( 'from' => '2026-02-30', 'closed' => '1' ),
				array( 'from' => '25/12/2026', 'closed' => '1' ),
				array( 'from' => '2026-12-25x', 'closed' => '1' ),
				'not a row',
			)
		);
		$this->assertSame( array(), $out );
	}

	public function test_invalid_end_date_means_single_day(): void {
		$out = SWPS_Local_SEO::sanitize_special_hours(
			array( array( 'from' => '2026-12-24', 'to' => '2026-13-01', 'closed' => '1' ) )
		);
		$this->assertSame( '2026-12-24', $out[0]['to'] );
	}

	public function test_reversed_range_is_swapped(): void {
		$out = SWPS_Local_SEO::sanitize_special_hours(
			array( array( 'from' => '2027-01-02', 'to' => '2026-12-24', 'closed' => '1' ) )
		);
		$this->assertSame( '2026-12-24', $out[0]['from'] );
		$this->assertSame( '2027-01-02', $out[0]['to'] );
	}

	public function test_open_row_needs_both_times(): void {
		$out = SWPS_Local_SEO::sanitize_special_hours(
			array(
				array( 'from' => '2026-12-24', 'open' => '9:00', 'close' => '13:30' ),
				array( 'from' => '2026-12-31', 'open' => '10:00', 'close' => '' ),
				array( 'from' => '2027-01-01', 'open' => '25:00', 'close' => '12:00' ),
			)
		);
		$this->assertCount( 1, $out );
		$this->assertSame(
			array( 'from' => '2026-12-24', 'to' => '2026-12-24', 'closed' => 0, 'open' => '09:00', 'close' => '13:30' ),
			$out[0]
		);
	}

	public function test_rows_are_sorted_and_capped(): void {
		$rows = array();
		for ( $i = 40; $i >= 1; $i-- ) {
			$rows[] = array( 'from' => sprintf( '2027-01-%02d', min( $i, 31 ) ), 'closed' => '1' );
		}
		$out = SWPS_Local_SEO::sanitize_special_hours( $rows );
		$this->assertCount( SWPS_Local_SEO::MAX_SPECIAL_HOURS, $out );
		$this->assertSame( '2027-01-01', $out[0]['from'] );
		$this->assertSame( '2027-01-30', $out[ SWPS_Local_SEO::MAX_SPECIAL_HOURS - 1 ]['from'] );
	}

	public function test_spec_skips_entries_that_ended_before_today(): void {
		$rows = array(
			array( 'from' => '2026-11-26', 'to' => '2026-11-26', 'closed' => 1, 'open' => '', 'close' => '' ),
			array( 'from' => '2026-12-24', 'to' => '2026-12-26', 'closed' => 1, 'open' => '', 'close' => '' ),
			array( 'from' => '2026-12-31', 'to' => '2026-12-31', 'closed' => 0, 'open' => '10:00', 'close' => '15:00' ),
		);
		$spec = SWPS_Local_SEO::special_hours_spec( $rows, '2026-12-26' );

		$this->assertSame(
			array(
				array(
					'@type'        => 'OpeningHoursSpecification',
					'validFrom'    => '2026-12-24',
					'validThrough' => '2026-12-26',
					'opens'        => '00:00',
					'closes'       => '00:00',
				),
				array(
					'@type'        => 'OpeningHoursSpecification',
					'validFrom'    => '2026-12-31',
					'validThrough' => '2026-12-31',
					'opens'        => '10:00',
					'closes'       => '15:00',
				),
			),
			$spec
		);
	}

	private static function closed_row( string $from, string $to = '' ): array {
		return array( 'from' => $from, 'to' => $to, 'closed' => '1' );
	}

	public function test_an_upcoming_closure_is_kept_when_30_past_rows_exist(): void {
		$rows = array();
		for ( $i = 1; $i <= 30; $i++ ) {
			$rows[] = self::closed_row( sprintf( '2024-01-%02d', $i ) );
		}
		$rows[] = self::closed_row( '2026-12-31' );

		$out = SWPS_Local_SEO::sanitize_special_hours( $rows, '2026-12-26' );
		$this->assertSame( array( '2026-12-31' ), array_column( $out, 'from' ) );
		$this->assertCount( 1, SWPS_Local_SEO::special_hours_spec( $rows, '2026-12-26' ) );
		$this->assertSame( 0, SWPS_Local_SEO::special_hours_over_cap( $rows, '2026-12-26' ) );
	}

	public function test_rows_that_ended_within_30_days_are_kept_older_ones_pruned(): void {
		$out = SWPS_Local_SEO::sanitize_special_hours(
			array(
				self::closed_row( '2026-11-25' ),
				self::closed_row( '2026-11-26' ),
				self::closed_row( '2026-11-20', '2026-11-27' ),
				self::closed_row( '2026-12-25' ),
				self::closed_row( '2026-12-24', '2026-12-26' ),
			),
			'2026-12-26'
		);
		$this->assertSame(
			array( '2026-11-20', '2026-11-26', '2026-12-24', '2026-12-25' ),
			array_column( $out, 'from' )
		);
	}

	public function test_cap_keeps_upcoming_rows_first_then_the_most_recent_past(): void {
		$rows = array();
		for ( $i = 1; $i <= 20; $i++ ) {
			$rows[] = self::closed_row( sprintf( '2026-12-%02d', $i ) );
		}
		for ( $i = 1; $i <= 15; $i++ ) {
			$rows[] = self::closed_row( sprintf( '2027-01-%02d', $i ) );
		}

		$out = SWPS_Local_SEO::sanitize_special_hours( $rows, '2027-01-01' );
		$this->assertCount( SWPS_Local_SEO::MAX_SPECIAL_HOURS, $out );
		$this->assertSame( '2026-12-06', $out[0]['from'] );
		$this->assertSame( '2027-01-15', $out[ SWPS_Local_SEO::MAX_SPECIAL_HOURS - 1 ]['from'] );
		$this->assertSame( 0, SWPS_Local_SEO::special_hours_over_cap( $rows, '2027-01-01' ) );
	}

	public function test_more_upcoming_rows_than_the_cap_keeps_the_soonest_and_counts_the_rest(): void {
		$rows = array( self::closed_row( '2026-12-20' ) );
		for ( $i = 33; $i >= 1; $i-- ) {
			$rows[] = self::closed_row( gmdate( 'Y-m-d', (int) strtotime( '2027-01-01 +' . $i . ' days' ) ) );
		}

		$out = SWPS_Local_SEO::sanitize_special_hours( $rows, '2027-01-01' );
		$this->assertCount( SWPS_Local_SEO::MAX_SPECIAL_HOURS, $out );
		$this->assertSame( '2027-01-02', $out[0]['from'] );
		$this->assertSame( '2027-01-31', $out[ SWPS_Local_SEO::MAX_SPECIAL_HOURS - 1 ]['from'] );
		$this->assertSame( 3, SWPS_Local_SEO::special_hours_over_cap( $rows, '2027-01-01' ) );
	}

	public function test_an_invalid_today_keeps_the_old_cap(): void {
		$rows = array( self::closed_row( '2020-01-01' ), self::closed_row( '2027-01-01' ) );
		$this->assertCount( 2, SWPS_Local_SEO::sanitize_special_hours( $rows, 'soon' ) );
	}

	public function test_spec_is_empty_without_rows(): void {
		$this->assertSame( array(), SWPS_Local_SEO::special_hours_spec( array(), '2026-12-26' ) );
		$this->assertSame( array(), SWPS_Local_SEO::special_hours_spec( null, '2026-12-26' ) );
	}
}
