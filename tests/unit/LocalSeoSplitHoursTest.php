<?php
/**
 * Tests for SWPS_Local_SEO weekly hours with an optional second range per
 * day (split hours): the sanitizer and the openingHoursSpecification list.
 *
 * No WordPress dependency: runs in the stub bootstrap environment.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-local-seo.php';

final class LocalSeoSplitHoursTest extends TestCase {

	private static function spec( string $day, string $opens, string $closes ): array {
		return array(
			'@type'     => 'OpeningHoursSpecification',
			'dayOfWeek' => 'https://schema.org/' . $day,
			'opens'     => $opens,
			'closes'    => $closes,
		);
	}

	public function test_sanitize_keeps_a_complete_second_range(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Monday' => array( 'open' => '11:30', 'close' => '14:00', 'open2' => '17:30', 'close2' => '22:00' ),
			)
		);
		$this->assertSame(
			array( 'closed' => 0, 'open' => '11:30', 'close' => '14:00', 'open2' => '17:30', 'close2' => '22:00' ),
			$hours['Monday']
		);
		$this->assertSame( array_keys( SWPS_Local_SEO::DAYS ), array_keys( $hours ) );
	}

	public function test_sanitize_drops_a_half_filled_or_invalid_second_range(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Monday'  => array( 'open' => '09:00', 'close' => '17:00', 'open2' => '18:00', 'close2' => '' ),
				'Tuesday' => array( 'open' => '09:00', 'close' => '17:00', 'open2' => '18:00', 'close2' => '24:30' ),
			)
		);
		$this->assertSame( '', $hours['Monday']['open2'] );
		$this->assertSame( '', $hours['Monday']['close2'] );
		$this->assertSame( '', $hours['Tuesday']['open2'] );
		$this->assertSame( '09:00', $hours['Tuesday']['open'] );
	}

	public function test_sanitize_closed_clears_every_time(): void {
		$hours = SWPS_Local_SEO::sanitize_hours(
			array(
				'Sunday' => array( 'closed' => '1', 'open' => '09:00', 'close' => '12:00', 'open2' => '13:00', 'close2' => '17:00' ),
			)
		);
		$this->assertSame(
			array( 'closed' => 1, 'open' => '', 'close' => '', 'open2' => '', 'close2' => '' ),
			$hours['Sunday']
		);
	}

	public function test_sanitize_non_array_input_gives_empty_days(): void {
		$hours = SWPS_Local_SEO::sanitize_hours( 'nope' );
		$this->assertCount( 7, $hours );
		$this->assertSame( '', $hours['Friday']['open'] );
	}

	public function test_spec_with_one_range_per_day_is_unchanged(): void {
		$spec = SWPS_Local_SEO::opening_hours_spec(
			array(
				'Monday'  => array( 'closed' => 0, 'open' => '09:00', 'close' => '17:00' ),
				'Tuesday' => array( 'closed' => 0, 'open' => '09:00', 'close' => '17:00', 'open2' => '', 'close2' => '' ),
			)
		);
		$this->assertSame(
			array( self::spec( 'Monday', '09:00', '17:00' ), self::spec( 'Tuesday', '09:00', '17:00' ) ),
			$spec
		);
	}

	public function test_spec_lists_a_split_day_twice_in_day_order(): void {
		$spec = SWPS_Local_SEO::opening_hours_spec(
			array(
				'Wednesday' => array( 'closed' => 0, 'open' => '10:00', 'close' => '16:00' ),
				'Monday'    => array( 'closed' => 0, 'open' => '17:30', 'close' => '22:00', 'open2' => '11:30', 'close2' => '14:00' ),
			)
		);
		$this->assertSame(
			array(
				self::spec( 'Monday', '11:30', '14:00' ),
				self::spec( 'Monday', '17:30', '22:00' ),
				self::spec( 'Wednesday', '10:00', '16:00' ),
			),
			$spec
		);
	}

	public function test_spec_skips_closed_and_incomplete_days(): void {
		$spec = SWPS_Local_SEO::opening_hours_spec(
			array(
				'Monday'   => array( 'closed' => 1, 'open' => '09:00', 'close' => '17:00' ),
				'Tuesday'  => array( 'closed' => 0, 'open' => '09:00', 'close' => '' ),
				'Thursday' => array( 'closed' => 0, 'open' => '', 'close' => '', 'open2' => '18:00', 'close2' => '23:00' ),
			)
		);
		$this->assertSame( array( self::spec( 'Thursday', '18:00', '23:00' ) ), $spec );
	}

	public function test_spec_handles_missing_or_bad_input(): void {
		$this->assertSame( array(), SWPS_Local_SEO::opening_hours_spec( array() ) );
		$this->assertSame( array(), SWPS_Local_SEO::opening_hours_spec( null ) );
		$this->assertSame( array(), SWPS_Local_SEO::opening_hours_spec( array( 'Monday' => 'x' ) ) );
	}
}
