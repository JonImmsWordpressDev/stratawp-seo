<?php
/**
 * Tests for SWPS_Search_Console::get_query_rows() (issue #375): keyword
 * tracking reads queries past the site's top 100, pages only as far as
 * it needs, and reports API errors instead of returning no rows.
 *
 * Pure-PHP, no WordPress. wp_remote_request() is a fake Search Console
 * API that honours rowLimit and startRow.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'add_action' ) ) {
	function add_action( ...$args ) {}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}
if ( ! function_exists( 'wp_remote_request' ) ) {
	function wp_remote_request( $url, $args = array() ) {
		$handler = $GLOBALS['swps_test_remote_request'] ?? null;
		return $handler ? $handler( $url, $args ) : new WP_Error( 'http_request_failed', 'No handler' );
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

class SearchConsoleQueryRowsTest extends TestCase {

	/** @var array<int,array<string,mixed>> Request bodies the fake API received. */
	private array $requests = array();

	protected function setUp(): void {
		$GLOBALS['swps_test_options'] = array_merge(
			$GLOBALS['swps_test_options'] ?? array(),
			array(
				'swps_gsc_connected'    => true,
				'swps_gsc_property'     => 'sc-domain:example.com',
				'swps_gsc_access_token' => 'test-token',
				'swps_gsc_token_expiry' => time() + 3600,
			)
		);
		$this->requests = array();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['swps_test_remote_request'] );
	}

	/**
	 * A fake API holding $total queries, "query number 1" (most clicks) first.
	 *
	 * @param int      $total     Rows the property has.
	 * @param int|null $fail_from startRow at and after which the API answers 500.
	 */
	private function fake_api( int $total, ?int $fail_from = null ): void {
		$GLOBALS['swps_test_remote_request'] = function ( $url, $args ) use ( $total, $fail_from ) {
			$body             = json_decode( $args['body'], true );
			$this->requests[] = $body;
			$start            = (int) ( $body['startRow'] ?? 0 );

			if ( null !== $fail_from && $start >= $fail_from ) {
				return array(
					'response' => array( 'code' => 500 ),
					'body'     => json_encode( array( 'error' => array( 'message' => 'Backend Error' ) ) ),
				);
			}

			$rows = array();
			for ( $i = $start; $i < min( $total, $start + (int) $body['rowLimit'] ); $i++ ) {
				$rows[] = array(
					'keys'        => array( 'query number ' . ( $i + 1 ) ),
					'clicks'      => $total - $i,
					'impressions' => 10 * ( $total - $i ),
					'ctr'         => 0.1,
					'position'    => 9.4,
				);
			}

			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode( $rows ? array( 'rows' => $rows ) : array() ),
			);
		};
	}

	public function test_finds_a_query_ranked_past_the_top_100(): void {
		$this->fake_api( 300 );

		$rows = ( new SWPS_Search_Console() )->get_query_rows( 7, array( 'query number 5', 'query number 150' ) );

		$this->assertIsArray( $rows );
		$this->assertSame( 9.4, $rows['query number 150']['position'] );
		$this->assertSame( 151, $rows['query number 150']['clicks'] );
		$this->assertSame( array( 'query' ), $this->requests[0]['dimensions'] );
	}

	public function test_stops_paging_once_every_wanted_query_is_found(): void {
		$this->fake_api( 20000 );

		$rows = ( new SWPS_Search_Console() )->get_query_rows( 7, array( 'query number 2', 'query number 6000' ) );

		$this->assertArrayHasKey( 'query number 6000', $rows );
		$this->assertCount( 2, $this->requests );
		$this->assertSame( 5000, $this->requests[1]['startRow'] );
	}

	public function test_stops_at_the_end_of_the_data_and_at_the_row_limit(): void {
		$this->fake_api( 120 );
		$rows = ( new SWPS_Search_Console() )->get_query_rows( 7, array( 'not a query anyone searched' ) );
		$this->assertCount( 120, $rows );
		$this->assertCount( 1, $this->requests );

		$this->requests = array();
		$this->fake_api( 100000 );
		$rows = ( new SWPS_Search_Console() )->get_query_rows( 7, array( 'not a query anyone searched' ), 12000 );
		$this->assertCount( 12000, $rows );
		$this->assertSame( array( 5000, 5000, 2000 ), array_column( $this->requests, 'rowLimit' ) );
	}

	public function test_returns_the_error_when_any_page_fails(): void {
		$this->fake_api( 20000, 5000 );

		$rows = ( new SWPS_Search_Console() )->get_query_rows( 7, array( 'query number 9000' ) );

		$this->assertInstanceOf( WP_Error::class, $rows );
		$this->assertSame( 'Backend Error', $rows->get_error_message() );
	}

	public function test_returns_an_error_when_not_connected(): void {
		$GLOBALS['swps_test_options']['swps_gsc_connected'] = false;
		$this->fake_api( 10 );

		$rows = ( new SWPS_Search_Console() )->get_query_rows( 7, array( 'query number 1' ) );

		$this->assertInstanceOf( WP_Error::class, $rows );
		$this->assertSame( array(), $this->requests );
	}
}
