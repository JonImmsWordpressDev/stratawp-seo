<?php
/**
 * RSS before/after text: full-text feeds and excerpt feeds.
 *
 * Stubs run in a separate process so they do not collide with the suite-wide
 * get_option()/home_url() stubs defined in other test files.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['swps_test_filters'][ $hook ] = $callback;
		return true;
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink() {
		return 'https://example.com/hello/';
	}
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title() {
		return 'Hello';
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $show = '' ) {
		return 'Example Site';
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return $url;
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}

require_once __DIR__ . '/../../includes/class-rss-optimizer.php';

class RssOptimizerTest extends TestCase {

	private function optimizer( bool $use_excerpt ): SWPS_RSS_Optimizer {
		$GLOBALS['swps_test_options'] = array(
			'swps_rss_before' => '',
			'swps_rss_after'  => 'The post %%post_link%% appeared first on %%blog_link%%.',
			'rss_use_excerpt' => $use_excerpt ? '1' : '0',
		);
		$GLOBALS['swps_test_filters'] = array();

		return new SWPS_RSS_Optimizer();
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_excerpt_feeds_get_the_after_text(): void {
		$rss = $this->optimizer( true );

		$this->assertArrayHasKey( 'the_excerpt_rss', $GLOBALS['swps_test_filters'] );
		$this->assertSame(
			'Short summary<p>The post <a href="https://example.com/hello/">Hello</a> appeared first on <a href="https://example.com/">Example Site</a>.</p>',
			$rss->filter_feed_excerpt( 'Short summary' )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_full_text_feeds_leave_the_excerpt_alone(): void {
		$rss = $this->optimizer( false );

		$this->assertSame( 'Short summary', $rss->filter_feed_excerpt( 'Short summary' ), 'full-text feeds add it to content:encoded only' );
		$this->assertStringContainsString( 'appeared first on', $rss->filter_feed_content( '<p>Body</p>' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_before_text_is_prepended_to_the_excerpt(): void {
		$this->optimizer( true );
		$GLOBALS['swps_test_options']['swps_rss_before'] = 'From %%blog_name%%:';
		$rss = new SWPS_RSS_Optimizer();

		$this->assertStringStartsWith( '<p>From Example Site:</p>Short summary', $rss->filter_feed_excerpt( 'Short summary' ) );
	}
}
