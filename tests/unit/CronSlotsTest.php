<?php
/**
 * Unit tests for SWPS_Cron::next_slot(), the twice and three times weekly slots.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-cron.php';

class CronSlotsTest extends TestCase {

	private const TZ = 'America/Chicago';

	private function local_time( string $local ): DateTimeImmutable {
		return new DateTimeImmutable( $local, new DateTimeZone( self::TZ ) );
	}

	/**
	 * Step through $count runs, as WP-Cron would: each run books the next slot.
	 *
	 * @return string[] Local 'D H:i' of each run.
	 */
	private function runs( string $frequency, string $day, string $time, string $start, int $count ): array {
		$tz   = new DateTimeZone( self::TZ );
		$now  = $this->local_time( $start );
		$runs = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$ts     = SWPS_Cron::next_slot( $frequency, $day, $time, $now );
			$now    = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
			$runs[] = $now->format( 'D H:i' );
		}
		return $runs;
	}

	public function test_twice_weekly_runs_monday_and_thursday_at_the_chosen_time(): void {
		$this->assertSame(
			array( 'Mon 09:00', 'Thu 09:00', 'Mon 09:00', 'Thu 09:00', 'Mon 09:00', 'Thu 09:00' ),
			$this->runs( 'twice_weekly', 'monday', '09:00', '2026-01-04 12:00', 6 )
		);
	}

	public function test_three_weekly_runs_monday_wednesday_friday_without_drift(): void {
		$runs = $this->runs( 'three_weekly', 'monday', '09:00', '2026-01-04 12:00', 60 );
		$this->assertSame( array( 'Mon 09:00', 'Wed 09:00', 'Fri 09:00' ), array_slice( $runs, 0, 3 ) );
		$this->assertSame( array( 'Mon 09:00', 'Wed 09:00', 'Fri 09:00' ), array_values( array_unique( $runs ) ) );
	}

	public function test_slots_are_offset_from_the_chosen_day(): void {
		$this->assertSame(
			array( 'Mon 07:30', 'Fri 07:30', 'Mon 07:30' ),
			$this->runs( 'twice_weekly', 'friday', '07:30', '2026-01-04 12:00', 3 )
		);
		$this->assertSame(
			array( 'Mon 18:00', 'Thu 18:00', 'Sat 18:00', 'Mon 18:00' ),
			$this->runs( 'three_weekly', 'thursday', '18:00', '2026-01-04 12:00', 4 )
		);
	}

	public function test_slot_later_today_is_used_when_the_time_has_not_passed(): void {
		// 2026-01-05 is a Monday.
		$ts = SWPS_Cron::next_slot( 'twice_weekly', 'monday', '09:00', $this->local_time( '2026-01-05 08:59' ) );
		$this->assertSame( $this->local_time( '2026-01-05 09:00' )->getTimestamp(), $ts );
	}

	public function test_slot_at_the_current_minute_moves_to_the_next_slot(): void {
		$ts = SWPS_Cron::next_slot( 'twice_weekly', 'monday', '09:00', $this->local_time( '2026-01-05 09:00' ) );
		$this->assertSame( $this->local_time( '2026-01-08 09:00' )->getTimestamp(), $ts );
	}

	public function test_keeps_wall_clock_time_across_dst_changes(): void {
		// US DST starts 2026-03-08 and ends 2026-11-01.
		$this->assertSame(
			array( 'Fri 09:00', 'Mon 09:00', 'Wed 09:00' ),
			$this->runs( 'three_weekly', 'monday', '09:00', '2026-03-04 10:00', 3 )
		);
		$this->assertSame(
			array( 'Thu 09:00', 'Mon 09:00', 'Thu 09:00' ),
			$this->runs( 'twice_weekly', 'monday', '09:00', '2026-10-27 10:00', 3 )
		);
	}

	public function test_unknown_day_falls_back_to_monday(): void {
		$this->assertSame(
			array( 'Mon 09:00', 'Thu 09:00' ),
			$this->runs( 'twice_weekly', 'funday', '09:00', '2026-01-04 12:00', 2 )
		);
	}

	public function test_is_slot_frequency(): void {
		$this->assertTrue( SWPS_Cron::is_slot_frequency( 'twice_weekly' ) );
		$this->assertTrue( SWPS_Cron::is_slot_frequency( 'three_weekly' ) );
		$this->assertFalse( SWPS_Cron::is_slot_frequency( 'weekly' ) );
		$this->assertFalse( SWPS_Cron::is_slot_frequency( 'daily' ) );
	}
}
