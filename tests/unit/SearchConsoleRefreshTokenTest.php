<?php
/**
 * Tests for SWPS_Search_Console::refresh_token() (issue #447): a temporary
 * Google error keeps the connection, a revoked grant still disconnects.
 *
 * Pure-PHP, no WordPress. Each test runs in a separate process so its
 * option and HTTP stubs are the ones loaded.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * SWPS_Search_Console::refresh_token() disconnect rules.
 */
class SearchConsoleRefreshTokenTest extends TestCase {

	/**
	 * Load stubs and the class, store a connected site with an expired token.
	 */
	private function boot(): void {
		if ( ! function_exists( 'add_action' ) ) {
			function add_action( ...$args ) {}
		}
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
		if ( ! function_exists( 'delete_option' ) ) {
			function delete_option( $option ) {
				unset( $GLOBALS['swps_test_options'][ $option ] );
				return true;
			}
		}
		if ( ! function_exists( 'wp_salt' ) ) {
			function wp_salt( $scheme = 'auth' ) {
				return 'test-salt';
			}
		}
		if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
			function wp_using_ext_object_cache( $using = null ) {
				return true;
			}
		}
		if ( ! function_exists( 'is_wp_error' ) ) {
			function is_wp_error( $thing ) {
				return $thing instanceof WP_Error;
			}
		}
		if ( ! function_exists( 'wp_remote_post' ) ) {
			function wp_remote_post( $url, $args = array() ) {
				return $GLOBALS['swps_test_http_response'];
			}
		}
		if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
			function wp_remote_retrieve_response_code( $r ) {
				return $r['response']['code'] ?? 0;
			}
		}
		if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
			function wp_remote_retrieve_body( $r ) {
				return $r['body'] ?? '';
			}
		}

		require_once __DIR__ . '/../../includes/class-encryption.php';
		require_once __DIR__ . '/../../includes/class-search-console.php';

		$GLOBALS['swps_test_options'] = array(
			'swps_gsc_refresh_token' => SWPS_Encryption::encrypt( 'refresh-token' ),
			'swps_gsc_access_token'  => SWPS_Encryption::encrypt( 'old-token' ),
			'swps_gsc_token_expiry'  => time() - 10,
			'swps_gsc_connected'     => 1,
			'swps_gsc_property'      => 'sc-domain:example.com',
		);
	}

	/**
	 * Call the private refresh_token() against a canned token response.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 */
	private function refresh( int $code, string $body ): bool {
		$GLOBALS['swps_test_http_response'] = array(
			'response' => array( 'code' => $code ),
			'body'     => $body,
		);

		$method = new ReflectionMethod( SWPS_Search_Console::class, 'refresh_token' );
		$method->setAccessible( true );

		return $method->invoke( new SWPS_Search_Console() );
	}

	/**
	 * Assert the site is still connected with its token and property.
	 */
	private function assert_still_connected(): void {
		$options = $GLOBALS['swps_test_options'];
		$this->assertSame( 1, $options['swps_gsc_connected'] ?? null );
		$this->assertSame( 'sc-domain:example.com', $options['swps_gsc_property'] ?? null );
		$this->assertSame( 'refresh-token', SWPS_Encryption::decrypt( $options['swps_gsc_refresh_token'] ?? '' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_503_error_page_keeps_the_connection(): void {
		$this->boot();

		$this->assertFalse( $this->refresh( 503, '<html>Service Unavailable</html>' ) );
		$this->assert_still_connected();
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_500_json_error_keeps_the_connection(): void {
		$this->boot();

		$this->assertFalse( $this->refresh( 500, '{"error":"internal_failure"}' ) );
		$this->assert_still_connected();
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_429_keeps_the_connection(): void {
		$this->boot();

		$this->assertFalse( $this->refresh( 429, '{"error":"rate_limit_exceeded"}' ) );
		$this->assert_still_connected();
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_invalid_grant_disconnects(): void {
		$this->boot();

		$this->assertFalse( $this->refresh( 400, '{"error":"invalid_grant","error_description":"Token has been expired or revoked."}' ) );

		$options = $GLOBALS['swps_test_options'];
		$this->assertArrayNotHasKey( 'swps_gsc_connected', $options );
		$this->assertArrayNotHasKey( 'swps_gsc_property', $options );
		$this->assertArrayNotHasKey( 'swps_gsc_refresh_token', $options );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_success_stores_token_and_defaults_missing_expiry(): void {
		$this->boot();

		$this->assertTrue( $this->refresh( 200, '{"access_token":"new-token"}' ) );

		$options = $GLOBALS['swps_test_options'];
		$this->assertSame( 'new-token', SWPS_Encryption::decrypt( $options['swps_gsc_access_token'] ) );
		$this->assertGreaterThan( time() + 3000, $options['swps_gsc_token_expiry'] );
		$this->assert_still_connected();
	}
}
