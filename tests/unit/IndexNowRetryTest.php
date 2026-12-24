<?php
/**
 * Unit tests for IndexNow flush retries: throttled or failed chunks go back on
 * the queue with a backed-off flush, permanent failures are dropped.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-indexnow.php';

class IndexNowRetryTest extends TestCase {

	public function test_retryable_results(): void {
		$this->assertTrue( SWPS_IndexNow::is_retryable_result( 'rate_limited' ) );
		$this->assertTrue( SWPS_IndexNow::is_retryable_result( 'error' ) );
		foreach ( array( 'ok', 'pending', 'invalid', 'key_not_found', 'host_mismatch' ) as $result ) {
			$this->assertFalse( SWPS_IndexNow::is_retryable_result( $result ), $result );
		}
	}

	public function test_urls_to_retry_picks_failed_chunks_only(): void {
		$urls = array();
		for ( $i = 0; $i < SWPS_IndexNow::MAX_URLS_PER_REQUEST + 2; $i++ ) {
			$urls[] = 'https://example.com/p' . $i . '/';
		}
		$results = array(
			array( 'code' => 200, 'result' => 'ok' ),
			array( 'code' => 429, 'result' => 'rate_limited' ),
		);
		$this->assertSame( array_slice( $urls, SWPS_IndexNow::MAX_URLS_PER_REQUEST ), SWPS_IndexNow::urls_to_retry( $urls, $results ) );
	}

	public function test_urls_to_retry_dedupes_like_submit_urls(): void {
		$urls    = array( 'https://example.com/a/', '', 'https://example.com/a/', 'https://example.com/b/' );
		$results = array( array( 'code' => 0, 'result' => 'error' ) );
		$this->assertSame( array( 'https://example.com/a/', 'https://example.com/b/' ), SWPS_IndexNow::urls_to_retry( $urls, $results ) );
	}

	public function test_urls_to_retry_with_no_results_keeps_nothing(): void {
		$this->assertSame( array(), SWPS_IndexNow::urls_to_retry( array( 'https://example.com/a/' ), array() ) );
	}

	public function test_retry_delay_doubles_and_caps(): void {
		$this->assertSame( 600, SWPS_IndexNow::retry_delay( 1 ) );
		$this->assertSame( 1200, SWPS_IndexNow::retry_delay( 2 ) );
		$this->assertSame( 4800, SWPS_IndexNow::retry_delay( 4 ) );
		$this->assertSame( SWPS_IndexNow::RETRY_MAX_SECONDS, SWPS_IndexNow::retry_delay( 6 ) );
		$this->assertSame( SWPS_IndexNow::RETRY_MAX_SECONDS, SWPS_IndexNow::retry_delay( 99 ) );
		$this->assertSame( 600, SWPS_IndexNow::retry_delay( 0 ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flush_keeps_url_after_429_and_schedules_backoff(): void {
		self::stub_wordpress();
		$this->run_flush( array( 'response' => array( 'code' => 429 ) ) );
		$this->assertSame( array( 'https://example.com/new-post/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
		$this->assertSame( 1, get_option( SWPS_IndexNow::OPT_RETRY ) );
		$this->assertGreaterThanOrEqual( time() + 600, wp_next_scheduled( SWPS_IndexNow::CRON_HOOK ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flush_keeps_url_after_network_error(): void {
		self::stub_wordpress();
		$this->run_flush( new WP_Error( 'http_request_failed', 'timeout' ) );
		$this->assertSame( array( 'https://example.com/new-post/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
		$this->assertNotFalse( wp_next_scheduled( SWPS_IndexNow::CRON_HOOK ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flush_success_clears_queue_and_attempts(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_options'][ SWPS_IndexNow::OPT_RETRY ] = 3;
		$this->run_flush( array( 'response' => array( 'code' => 200 ) ) );
		$this->assertSame( array(), get_option( SWPS_IndexNow::OPT_QUEUE ) );
		$this->assertSame( 0, get_option( SWPS_IndexNow::OPT_RETRY ) );
		$this->assertFalse( wp_next_scheduled( SWPS_IndexNow::CRON_HOOK ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flush_drops_url_on_permanent_failure(): void {
		self::stub_wordpress();
		$this->run_flush( array( 'response' => array( 'code' => 403 ) ) );
		$this->assertSame( array(), get_option( SWPS_IndexNow::OPT_QUEUE ) );
		$this->assertFalse( wp_next_scheduled( SWPS_IndexNow::CRON_HOOK ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flush_gives_up_after_max_attempts(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_options'][ SWPS_IndexNow::OPT_RETRY ] = SWPS_IndexNow::MAX_RETRY_ATTEMPTS;
		$this->run_flush( array( 'response' => array( 'code' => 429 ) ) );
		$this->assertSame( array(), get_option( SWPS_IndexNow::OPT_QUEUE ) );
		$this->assertSame( 0, get_option( SWPS_IndexNow::OPT_RETRY ) );
		$this->assertFalse( wp_next_scheduled( SWPS_IndexNow::CRON_HOOK ) );
		$this->assertSame( 'dropped', SWPS_IndexNow::get_log()[0]['result'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flush_merges_retry_with_urls_enqueued_meanwhile(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_enqueue_during_post'] = 'https://example.com/other/';
		$this->run_flush( array( 'response' => array( 'code' => 429 ) ) );
		$this->assertSame( array( 'https://example.com/other/', 'https://example.com/new-post/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/** Enqueue one URL, let the debounced cron event fire, and flush with $response. */
	private function run_flush( $response ): void {
		$GLOBALS['swps_test_response'] = $response;
		SWPS_IndexNow::enqueue_url( 'https://example.com/new-post/' );
		$GLOBALS['swps_test_scheduled'] = array();
		$indexnow = ( new ReflectionClass( 'SWPS_IndexNow' ) )->newInstanceWithoutConstructor();
		$indexnow->flush();
	}

	/** Stubs for a separate process, where no other test file has defined them. */
	private static function stub_wordpress(): void {
		$GLOBALS['swps_test_options']   = array(
			SWPS_IndexNow::OPT_KEY     => 'abcdef0123456789',
			SWPS_IndexNow::OPT_ENABLED => 1,
		);
		$GLOBALS['swps_test_scheduled'] = array();

		if ( ! function_exists( 'get_option' ) ) {
			function get_option( $option, $default_value = false ) {
				return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
			}
		}
		if ( ! function_exists( 'update_option' ) ) {
			function update_option( $option, $value, $autoload = null ) {
				$GLOBALS['swps_test_options'][ $option ] = $value;
				return true;
			}
		}
		if ( ! function_exists( 'esc_url_raw' ) ) {
			function esc_url_raw( $url ) {
				return trim( (string) $url );
			}
		}
		if ( ! function_exists( 'wp_next_scheduled' ) ) {
			function wp_next_scheduled( $hook ) {
				return $GLOBALS['swps_test_scheduled'][ $hook ] ?? false;
			}
		}
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			function wp_schedule_single_event( $ts, $hook, $args = array() ) {
				$GLOBALS['swps_test_scheduled'][ $hook ] = $ts;
				return true;
			}
		}
		if ( ! function_exists( 'home_url' ) ) {
			function home_url( $path = '' ) {
				return 'https://example.com' . $path;
			}
		}
		if ( ! function_exists( 'wp_json_encode' ) ) {
			function wp_json_encode( $data ) {
				return json_encode( $data );
			}
		}
		if ( ! function_exists( 'wp_get_environment_type' ) ) {
			function wp_get_environment_type() {
				return 'production';
			}
		}
		if ( ! function_exists( 'is_wp_error' ) ) {
			function is_wp_error( $thing ) {
				return $thing instanceof WP_Error;
			}
		}
		if ( ! function_exists( 'wp_remote_post' ) ) {
			function wp_remote_post( $url, $args ) {
				if ( ! empty( $GLOBALS['swps_test_enqueue_during_post'] ) ) {
					SWPS_IndexNow::enqueue_url( $GLOBALS['swps_test_enqueue_during_post'] );
				}
				return $GLOBALS['swps_test_response'];
			}
		}
		if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
			function wp_remote_retrieve_response_code( $response ) {
				return $response['response']['code'];
			}
		}
	}
}
