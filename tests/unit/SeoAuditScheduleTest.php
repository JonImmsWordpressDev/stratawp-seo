<?php
/**
 * Tests for the SEO Audit schedule (issue #401): changing the Audit
 * Schedule setting reschedules the audit cron, and an event left on an
 * older schedule is moved on init.
 *
 * Pure-PHP, no WordPress. Cron and option functions are small in-memory
 * stubs, so each test runs in its own process.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SeoAuditScheduleTest extends TestCase {

	public function test_recurrence_maps_the_setting_to_a_cron_schedule(): void {
		self::stub_wordpress();

		$this->assertSame( 'daily', SWPS_SEO_Audit::recurrence( 'daily' ) );
		$this->assertSame( 'weekly', SWPS_SEO_Audit::recurrence( 'weekly' ) );
		$this->assertSame( 'swps_monthly', SWPS_SEO_Audit::recurrence( 'monthly' ) );
		$this->assertSame( 'weekly', SWPS_SEO_Audit::recurrence( 'fortnightly' ) );
		$this->assertSame( 'weekly', SWPS_SEO_Audit::recurrence( '' ) );
	}

	public function test_changing_the_setting_reschedules_the_audit(): void {
		self::stub_wordpress();
		self::use_cron( 'daily', 'weekly' );

		new SWPS_SEO_Audit();
		self::fire( 'update_option_' . SWPS_SEO_Audit::OPTION_SCHEDULE );

		$this->assertSame( array( 'daily' ), $GLOBALS['swps_test_scheduled'] );
		$this->assertSame( 'daily', $GLOBALS['swps_test_cron']['swps_audit_cron']->schedule );
	}

	public function test_adding_the_setting_schedules_the_audit(): void {
		self::stub_wordpress();
		self::use_cron( 'monthly', 'weekly' );

		new SWPS_SEO_Audit();
		self::fire( 'add_option_' . SWPS_SEO_Audit::OPTION_SCHEDULE );

		$this->assertSame( array( 'swps_monthly' ), $GLOBALS['swps_test_scheduled'] );
	}

	public function test_init_schedules_a_missing_audit_at_the_saved_schedule(): void {
		self::stub_wordpress();
		self::use_cron( 'monthly', null );

		new SWPS_SEO_Audit();
		$this->assertContains( array( 'SWPS_SEO_Audit', 'maybe_schedule_cron' ), $GLOBALS['swps_test_actions']['init'] );
		SWPS_SEO_Audit::maybe_schedule_cron();

		$this->assertSame( array( 'swps_monthly' ), $GLOBALS['swps_test_scheduled'] );
	}

	public function test_init_moves_an_audit_left_on_an_older_schedule(): void {
		self::stub_wordpress();
		self::use_cron( 'daily', 'weekly' );

		SWPS_SEO_Audit::maybe_schedule_cron();

		$this->assertSame( array( 'daily' ), $GLOBALS['swps_test_scheduled'] );
		$this->assertSame( 'daily', $GLOBALS['swps_test_cron']['swps_audit_cron']->schedule );
	}

	public function test_init_leaves_a_matching_audit_alone(): void {
		self::stub_wordpress();
		self::use_cron( 'monthly', 'swps_monthly' );

		SWPS_SEO_Audit::maybe_schedule_cron();

		$this->assertSame( array(), $GLOBALS['swps_test_scheduled'] );
	}

	/**
	 * Save a schedule and the audit event's current recurrence (null: none).
	 *
	 * @param string      $schedule   Audit Schedule setting.
	 * @param string|null $recurrence Recurrence of the existing event.
	 */
	private static function use_cron( string $schedule, ?string $recurrence ): void {
		$GLOBALS['swps_test_options'][ SWPS_SEO_Audit::OPTION_SCHEDULE ] = $schedule;
		$GLOBALS['swps_test_scheduled'] = array();
		$GLOBALS['swps_test_cron']      = array();
		if ( null !== $recurrence ) {
			$GLOBALS['swps_test_cron']['swps_audit_cron'] = (object) array(
				'hook'      => 'swps_audit_cron',
				'timestamp' => time() + 3600,
				'schedule'  => $recurrence,
			);
		}
	}

	/**
	 * Run the callbacks hooked to an action, as WordPress would with no arguments.
	 *
	 * @param string $hook Action name.
	 */
	private static function fire( string $hook ): void {
		foreach ( $GLOBALS['swps_test_actions'][ $hook ] ?? array() as $callback ) {
			call_user_func( $callback );
		}
	}

	private static function stub_wordpress(): void {
		$GLOBALS['swps_test_options']   = array();
		$GLOBALS['swps_test_actions']   = array();
		$GLOBALS['swps_test_scheduled'] = array();
		$GLOBALS['swps_test_cron']      = array();

		if ( ! function_exists( 'add_action' ) ) {
			function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
				$GLOBALS['swps_test_actions'][ $hook ][] = $callback;
			}
		}
		if ( ! function_exists( 'add_filter' ) ) {
			function add_filter( ...$args ) {}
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
		if ( ! function_exists( 'wp_unschedule_hook' ) ) {
			function wp_unschedule_hook( $hook ) {
				unset( $GLOBALS['swps_test_cron'][ $hook ] );
				return 0;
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

		require_once dirname( __DIR__, 2 ) . '/includes/class-seo-audit.php';
	}
}
