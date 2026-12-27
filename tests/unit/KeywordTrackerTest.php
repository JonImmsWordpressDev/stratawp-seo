<?php
/**
 * Tests for SWPS_Keyword_Tracker keyword lowercasing (issue #283):
 * keywords with capital non-ASCII letters are stored lowercase and
 * match Search Console's lowercase queries.
 *
 * Pure-PHP, no WordPress. The tracker is created with
 * newInstanceWithoutConstructor(), with a small in-memory $wpdb and a
 * Search Console stub.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( ...$args ) {}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'wp_get_scheduled_event' ) ) {
	function wp_get_scheduled_event( $hook, $args = array(), $timestamp = null ) {
		return $GLOBALS['swps_test_cron'][ $hook ] ?? false;
	}
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook, $args = array() ) {
		return isset( $GLOBALS['swps_test_cron'][ $hook ] ) ? $GLOBALS['swps_test_cron'][ $hook ]->timestamp : false;
	}
}
if ( ! function_exists( 'wp_unschedule_event' ) ) {
	function wp_unschedule_event( $timestamp, $hook, $args = array() ) {
		unset( $GLOBALS['swps_test_cron'][ $hook ] );
		return true;
	}
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( $timestamp, $recurrence, $hook, $args = array() ) {
		$GLOBALS['swps_test_scheduled'][]   = $recurrence;
		$GLOBALS['swps_test_cron'][ $hook ] = (object) array(
			'hook'      => $hook,
			'timestamp' => $timestamp,
			'schedule'  => $recurrence,
		);
		return true;
	}
}

/**
 * In-memory stand-in for the keyword tracking table.
 */
class SWPS_Test_Keyword_Tracker_WPDB {

	public $prefix = 'wp_';

	/** @var array<int,array<string,mixed>> */
	public $rows = array();

	public function prepare( $query, ...$args ) {
		return array( $query, $args );
	}

	public function get_var( $prepared ) {
		$keyword = $prepared[1][0];
		foreach ( $this->rows as $row ) {
			if ( $row['keyword'] === $keyword ) {
				return 1;
			}
		}
		return 0;
	}

	public function insert( $table, $data, $formats = null ) {
		$this->rows[] = $data;
		return 1;
	}

	public function replace( $table, $data, $formats = null ) {
		foreach ( $this->rows as $i => $row ) {
			if ( $row['keyword'] === $data['keyword'] && $row['date'] === $data['date'] ) {
				$this->rows[ $i ] = $data;
				return 1;
			}
		}
		$this->rows[] = $data;
		return 1;
	}

	public function get_results( $prepared, $output = null ) {
		return $this->rows;
	}

	/**
	 * Latest row per keyword, keyed by keyword.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function by_keyword(): array {
		$out = array();
		foreach ( $this->rows as $row ) {
			$out[ $row['keyword'] ] = $row;
		}
		return $out;
	}
}

class KeywordTrackerTest extends TestCase {

	private function tracker( ?array $queries ): SWPS_Keyword_Tracker {
		$console = new class( $queries ) extends SWPS_Search_Console {
			private ?array $queries;

			public function __construct( ?array $queries ) {
				$this->queries = $queries;
			}

			public function is_connected(): bool {
				return true;
			}

			public function get_query_rows( int $days, array $wanted, int $row_limit = 25000 ): array|WP_Error {
				if ( null === $this->queries ) {
					return new WP_Error( 'gsc_api_error', 'Backend Error' );
				}
				$rows = array();
				foreach ( $this->queries as $row ) {
					$rows[ mb_strtolower( (string) $row['keys'][0], 'UTF-8' ) ] = $row;
				}
				return $rows;
			}
		};

		$ref     = new ReflectionClass( SWPS_Keyword_Tracker::class );
		$tracker = $ref->newInstanceWithoutConstructor();
		$prop    = $ref->getProperty( 'search_console' );
		$prop->setAccessible( true );
		$prop->setValue( $tracker, $console );
		return $tracker;
	}

	private function gsc_row( string $query, float $position, int $clicks, int $impressions ): array {
		return array(
			'keys'        => array( $query ),
			'position'    => $position,
			'clicks'      => $clicks,
			'impressions' => $impressions,
			'ctr'         => $impressions ? $clicks / $impressions : 0,
		);
	}

	protected function setUp(): void {
		global $wpdb;
		$wpdb = new SWPS_Test_Keyword_Tracker_WPDB();
	}

	public function test_track_keyword_lowercases_non_ascii_capitals(): void {
		global $wpdb;
		$tracker = $this->tracker( array() );

		$tracker->track_keyword( '  Москва Кофе ' );
		$tracker->track_keyword( 'Über uns' );

		$this->assertSame( array( 'москва кофе', 'über uns' ), array_keys( $wpdb->by_keyword() ) );
	}

	public function test_sync_matches_gsc_rows_for_non_ascii_keywords(): void {
		global $wpdb;
		$tracker = $this->tracker(
			array(
				$this->gsc_row( 'москва кофе', 4.0, 3, 30 ),
				$this->gsc_row( 'über uns', 9.0, 1, 10 ),
				$this->gsc_row( 'coffee shop', 7.0, 2, 20 ),
			)
		);

		$tracker->track_keyword( 'Москва кофе' );
		$tracker->track_keyword( 'Über uns' );
		$tracker->track_keyword( 'Coffee Shop' );
		$tracker->sync_from_gsc();

		$rows = $wpdb->by_keyword();
		$this->assertSame( 4.0, $rows['москва кофе']['position'] );
		$this->assertSame( 30, $rows['москва кофе']['impressions'] );
		$this->assertSame( 9.0, $rows['über uns']['position'] );
		$this->assertSame( 7.0, $rows['coffee shop']['position'] );
	}

	public function test_sync_matches_keywords_stored_with_capitals(): void {
		global $wpdb;
		$wpdb->rows[] = array(
			'keyword'     => 'Über uns',
			'post_id'     => null,
			'position'    => null,
			'clicks'      => 0,
			'impressions' => 0,
			'ctr'         => 0,
			'date'        => '2026-01-01',
		);
		$tracker      = $this->tracker( array( $this->gsc_row( 'über uns', 9.0, 1, 10 ) ) );

		$tracker->sync_from_gsc();

		$latest = end( $wpdb->rows );
		$this->assertSame( 'Über uns', $latest['keyword'] );
		$this->assertSame( 9.0, $latest['position'] );
		$this->assertSame( 10, $latest['impressions'] );
	}

	public function test_sync_keeps_earlier_rows_when_search_console_fails(): void {
		global $wpdb;
		$earlier      = array(
			'keyword'     => 'coffee shop',
			'post_id'     => null,
			'position'    => 7.0,
			'clicks'      => 2,
			'impressions' => 20,
			'ctr'         => 10.0,
			'date'        => gmdate( 'Y-m-d' ),
		);
		$wpdb->rows[] = $earlier;
		$tracker      = $this->tracker( null );

		$tracker->sync_from_gsc();

		$this->assertSame( array( $earlier ), $wpdb->rows );
	}

	public function test_recurrence_maps_monthly_to_the_plugin_schedule(): void {
		$this->assertSame( 'daily', SWPS_Keyword_Tracker::recurrence( 'daily' ) );
		$this->assertSame( 'weekly', SWPS_Keyword_Tracker::recurrence( 'weekly' ) );
		$this->assertSame( 'swps_monthly', SWPS_Keyword_Tracker::recurrence( 'monthly' ) );
		$this->assertSame( 'weekly', SWPS_Keyword_Tracker::recurrence( 'fortnightly' ) );
		$this->assertSame( 'weekly', SWPS_Keyword_Tracker::recurrence( '' ) );
	}

	public function test_maybe_schedule_cron_schedules_a_missing_sync_at_the_saved_frequency(): void {
		$this->use_cron( 'monthly', null );

		SWPS_Keyword_Tracker::maybe_schedule_cron();

		$this->assertSame( array( 'swps_monthly' ), $GLOBALS['swps_test_scheduled'] );
	}

	public function test_maybe_schedule_cron_moves_a_sync_left_on_an_older_frequency(): void {
		$this->use_cron( 'daily', 'weekly' );

		SWPS_Keyword_Tracker::maybe_schedule_cron();

		$this->assertSame( array( 'daily' ), $GLOBALS['swps_test_scheduled'] );
	}

	public function test_maybe_schedule_cron_leaves_a_matching_sync_alone(): void {
		$this->use_cron( 'monthly', 'swps_monthly' );

		SWPS_Keyword_Tracker::maybe_schedule_cron();

		$this->assertSame( array(), $GLOBALS['swps_test_scheduled'] );
	}

	/**
	 * Save a frequency and the sync event's current schedule (null: none).
	 *
	 * @param string      $frequency Keyword Sync Frequency setting.
	 * @param string|null $schedule  Recurrence of the existing event.
	 */
	private function use_cron( string $frequency, ?string $schedule ): void {
		$GLOBALS['swps_test_options'][ SWPS_Keyword_Tracker::OPTION_FREQUENCY ] = $frequency;
		$GLOBALS['swps_test_scheduled'] = array();
		$GLOBALS['swps_test_cron']      = array();
		if ( null !== $schedule ) {
			$GLOBALS['swps_test_cron']['swps_keyword_sync'] = (object) array(
				'hook'      => 'swps_keyword_sync',
				'timestamp' => time() + 3600,
				'schedule'  => $schedule,
			);
		}
	}
}
