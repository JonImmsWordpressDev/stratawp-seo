<?php
/**
 * Tests for SWPS_Local_SEO weekly hours for a day open around the clock:
 * the "Open 24 hours" box, the 00:00 to 00:00 and 24:00 entries, and the
 * openingHoursSpecification they print (00:00 to 23:59, Google's open all day).
 *
 * No WordPress dependency: runs in the stub bootstrap environment.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-local-seo.php';

final class LocalSeoAllDayHoursTest extends TestCase {

	private const ALL_DAY = array( 'closed' => 0, 'open' => '00:00', 'close' => '23:59', 'open2' => '', 'close2' => '' );

	public function test_open_24_hours_box_stores_midnight_to_2359_and_clears_other_times(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Monday'  => array( 'all_day' => '1', 'open' => '09:00', 'close' => '17:00', 'open2' => '18:00', 'close2' => '20:00' ),
				'Tuesday' => array( 'all_day' => '1' ),
			)
		);
		$this->assertSame( self::ALL_DAY, $hours['Monday'] );
		$this->assertSame( self::ALL_DAY, $hours['Tuesday'] );
	}

	public function test_midnight_to_midnight_and_to_2400_are_read_as_all_day(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Monday'  => array( 'open' => '00:00', 'close' => '00:00' ),
				'Tuesday' => array( 'open' => '00:00', 'close' => '24:00' ),
			)
		);
		$this->assertSame( self::ALL_DAY, $hours['Monday'] );
		$this->assertSame( self::ALL_DAY, $hours['Tuesday'] );
	}

	public function test_a_close_of_2400_is_kept_as_2359(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Friday' => array( 'open' => '11:00', 'close' => '14:00', 'open2' => '18:00', 'close2' => '24:00' ),
			)
		);
		$this->assertSame(
			array( 'closed' => 0, 'open' => '11:00', 'close' => '14:00', 'open2' => '18:00', 'close2' => '23:59' ),
			$hours['Friday']
		);
	}

	public function test_closed_wins_over_open_24_hours(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Sunday' => array( 'closed' => '1', 'all_day' => '1' ),
			)
		);
		$this->assertSame( array( 'closed' => 1, 'open' => '', 'close' => '', 'open2' => '', 'close2' => '' ), $hours['Sunday'] );
		$this->assertSame( array(), SWPS_Local_SEO::opening_hours_spec( $hours ) );
	}

	public function test_all_day_prints_0000_to_2359(): void {
		$spec = SWPS_Local_SEO::opening_hours_spec(
			SWPS_Local_SEO::sanitize_hours(
				array(
					'Monday'  => array( 'open' => '00:00', 'close' => '00:00' ),
					'Tuesday' => array( 'open' => '00:00', 'close' => '24:00' ),
				)
			)
		);
		$this->assertSame(
			array(
				array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/Monday', 'opens' => '00:00', 'closes' => '23:59' ),
				array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/Tuesday', 'opens' => '00:00', 'closes' => '23:59' ),
			),
			$spec
		);
	}

	public function test_a_stored_midnight_to_midnight_day_prints_as_all_day_without_a_resave(): void {
		$spec = SWPS_Local_SEO::opening_hours_spec(
			array(
				'Wednesday' => array( 'closed' => 0, 'open' => '00:00', 'close' => '00:00', 'open2' => '', 'close2' => '' ),
			)
		);
		$this->assertSame(
			array(
				array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/Wednesday', 'opens' => '00:00', 'closes' => '23:59' ),
			),
			$spec
		);
	}

	public function test_is_all_day_ticks_the_box_only_for_a_full_open_day(): void {
		$this->assertTrue( SWPS_Local_SEO::is_all_day( self::ALL_DAY ) );
		$this->assertFalse( SWPS_Local_SEO::is_all_day( array( 'closed' => 1, 'open' => '00:00', 'close' => '23:59' ) ) );
		$this->assertFalse( SWPS_Local_SEO::is_all_day( array( 'closed' => 0, 'open' => '09:00', 'close' => '23:59' ) ) );
		$this->assertFalse( SWPS_Local_SEO::is_all_day( array() ) );
		$this->assertFalse( SWPS_Local_SEO::is_all_day( 'x' ) );
	}

	public function test_overnight_hours_are_unchanged(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Saturday' => array( 'open' => '18:00', 'close' => '02:00' ),
			)
		);
		$this->assertSame( array( 'closed' => 0, 'open' => '18:00', 'close' => '02:00', 'open2' => '', 'close2' => '' ), $hours['Saturday'] );
	}
}
