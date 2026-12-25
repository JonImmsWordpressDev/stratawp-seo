<?php
/**
 * Tests for SWPS_Analytics_Tracker::fit_url(), which keeps page_url and
 * referrer inside their VARCHAR(500) columns so wpdb does not drop the hit.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-analytics-tracker.php';

/**
 * @covers SWPS_Analytics_Tracker::fit_url
 */
final class AnalyticsTrackerFitUrlTest extends TestCase {

	public function test_short_url_is_unchanged(): void {
		$url = 'https://example.com/post/?utm_source=chatgpt.com#top';
		$this->assertSame( $url, SWPS_Analytics_Tracker::fit_url( $url ) );
		$this->assertSame( '', SWPS_Analytics_Tracker::fit_url( '' ) );
	}

	public function test_url_of_exactly_max_is_unchanged(): void {
		$url = 'https://example.com/' . str_repeat( 'a', 480 );
		$this->assertSame( 500, strlen( $url ) );
		$this->assertSame( $url, SWPS_Analytics_Tracker::fit_url( $url ) );
	}

	public function test_long_fragment_is_dropped_first(): void {
		$url = 'https://example.com/post/?p=1#' . str_repeat( 'f', 600 );
		$this->assertSame( 'https://example.com/post/?p=1', SWPS_Analytics_Tracker::fit_url( $url ) );
	}

	public function test_long_query_is_dropped_keeping_the_path(): void {
		$url = 'https://example.com/post/?gclid=' . str_repeat( 'x', 300 ) . '&utm_source=' . str_repeat( 'y', 300 );
		$this->assertSame( 'https://example.com/post/', SWPS_Analytics_Tracker::fit_url( $url ) );
	}

	public function test_long_path_is_cut_to_max(): void {
		$url = 'https://example.com/' . str_repeat( 'a', 700 ) . '?q=1';
		$fit = SWPS_Analytics_Tracker::fit_url( $url );
		$this->assertSame( 500, strlen( $fit ) );
		$this->assertStringStartsWith( 'https://example.com/aaa', $fit );
	}

	public function test_cut_never_leaves_half_a_percent_escape(): void {
		// Percent-encoded Cyrillic: 6 bytes per letter, so cuts land mid-escape.
		$prefix = 'https://example.com/';
		foreach ( array( 0, 1, 2, 3, 4, 5 ) as $shift ) {
			$url = $prefix . str_repeat( 'a', $shift ) . str_repeat( '%D0%BF', 120 );
			$fit = SWPS_Analytics_Tracker::fit_url( $url );
			$this->assertLessThanOrEqual( 500, strlen( $fit ) );
			$this->assertGreaterThanOrEqual( 498, strlen( $fit ) );
			$this->assertDoesNotMatchRegularExpression( '/%[0-9A-Fa-f]?$/', $fit, "shift {$shift}" );
		}
	}

	public function test_raw_multibyte_is_cut_at_a_character_boundary(): void {
		$url = 'https://example.com/' . str_repeat( 'п', 400 );
		$fit = SWPS_Analytics_Tracker::fit_url( $url );
		$this->assertLessThanOrEqual( 500, strlen( $fit ) );
		$this->assertTrue( mb_check_encoding( $fit, 'UTF-8' ) );
	}

	public function test_custom_max(): void {
		$this->assertSame( 'https://example.com/ab', SWPS_Analytics_Tracker::fit_url( 'https://example.com/abcdef?x=1', 22 ) );
	}
}
