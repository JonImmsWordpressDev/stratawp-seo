<?php
/**
 * Issue #366: weekdays with only an opening or only a closing time, which the
 * schema leaves out, are listed so the settings page can warn about them.
 *
 * No WordPress dependency: runs in the stub bootstrap environment.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-local-seo.php';

final class LocalSeoHalfFilledHoursTest extends TestCase {

	public function test_lists_days_with_one_time_in_the_first_range(): void {
		$hours_in = array(
			'Monday'    => array( 'open' => '09:00', 'close' => '' ),
			'Tuesday'   => array( 'open' => '', 'close' => '17:00' ),
			'Wednesday' => array( 'open' => '09:00', 'close' => '17:00' ),
		);

		$this->assertSame( array( 'Monday', 'Tuesday' ), SWPS_Local_SEO::half_filled_days( $hours_in ) );

		// The reproduction from the issue: those two days are missing from the schema.
		$spec = SWPS_Local_SEO::opening_hours_spec( SWPS_Local_SEO::sanitize_hours( $hours_in ) );
		$this->assertSame( array( 'https://schema.org/Wednesday' ), array_column( $spec, 'dayOfWeek' ) );
	}

	public function test_lists_a_day_with_one_time_in_the_second_range(): void {
		$hours_in = array(
			'Friday' => array( 'open' => '11:30', 'close' => '14:00', 'open2' => '17:30', 'close2' => '' ),
		);

		$this->assertSame( array( 'Friday' ), SWPS_Local_SEO::half_filled_days( $hours_in ) );
	}

	public function test_a_day_is_listed_once_when_both_ranges_are_half_filled(): void {
		$hours_in = array(
			'Saturday' => array( 'open' => '09:00', 'close' => '', 'open2' => '', 'close2' => '22:00' ),
		);

		$this->assertSame( array( 'Saturday' ), SWPS_Local_SEO::half_filled_days( $hours_in ) );
	}

	public function test_an_invalid_time_counts_as_missing(): void {
		$hours_in = array(
			'Monday'  => array( 'open' => '9am', 'close' => '17:00' ),
			'Tuesday' => array( 'open' => '9am', 'close' => '' ),
		);

		$this->assertSame( array( 'Monday' ), SWPS_Local_SEO::half_filled_days( $hours_in ) );
	}

	public function test_complete_empty_closed_and_all_day_days_are_not_listed(): void {
		$hours_in = array(
			'Monday'    => array( 'open' => '09:00', 'close' => '17:00', 'open2' => '18:00', 'close2' => '24:00' ),
			'Tuesday'   => array( 'open' => '', 'close' => '' ),
			'Wednesday' => array( 'closed' => '1', 'open' => '09:00', 'close' => '' ),
			'Thursday'  => array( 'all_day' => '1', 'open' => '', 'close' => '17:00' ),
		);

		$this->assertSame( array(), SWPS_Local_SEO::half_filled_days( $hours_in ) );
	}

	public function test_days_come_back_in_day_order(): void {
		$hours_in = array(
			'Sunday' => array( 'open' => '10:00' ),
			'Monday' => array( 'close' => '17:00' ),
		);

		$this->assertSame( array( 'Monday', 'Sunday' ), SWPS_Local_SEO::half_filled_days( $hours_in ) );
	}

	public function test_bad_input_lists_nothing(): void {
		$this->assertSame( array(), SWPS_Local_SEO::half_filled_days( null ) );
		$this->assertSame( array(), SWPS_Local_SEO::half_filled_days( array( 'Monday' => 'x' ) ) );
	}
}
