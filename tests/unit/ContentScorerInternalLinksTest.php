<?php
/**
 * SWPS_Content_Scorer::analyze_internal_links() counts only real links to the
 * site: tel:, sms:, javascript: and data: links are not internal (#425).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}

require_once __DIR__ . '/../../includes/class-content-scorer.php';

final class ContentScorerInternalLinksTest extends TestCase {

	/**
	 * @return array{0:int,1:string[]} score and recommendations.
	 */
	private function analyze( string $html ): array {
		$scorer = ( new ReflectionClass( SWPS_Content_Scorer::class ) )->newInstanceWithoutConstructor();
		$method = new ReflectionMethod( SWPS_Content_Scorer::class, 'analyze_internal_links' );
		$method->setAccessible( true );
		$recs  = array();
		$score = $method->invokeArgs( $scorer, array( $html, &$recs ) );
		return array( $score, $recs );
	}

	public function test_phone_sms_and_javascript_links_are_not_internal(): void {
		$html = '<p>Call <a href="tel:+15551234567">555-123-4567</a>, text <a href="sms:+15551234567">us</a> or <a href="javascript:void(0)">open chat</a>.</p>';

		[ $score, $recs ] = $this->analyze( $html );

		$this->assertSame( 20, $score );
		$this->assertSame( array( 'No internal links found. Add links to related content on your site.' ), $recs );
	}

	public function test_data_and_mixed_case_schemes_are_not_internal(): void {
		$html = '<a href="data:text/html,hi">a</a><a href=" TEL:555 ">b</a><a href="mailto:a@example.org">c</a><a href="ftp://example.org/f">d</a>';

		[ $score ] = $this->analyze( $html );

		$this->assertSame( 20, $score );
	}

	public function test_relative_and_same_site_links_still_count(): void {
		$html = '<a href="/pricing/">Pricing</a> <a href="about-us">About us</a> <a href="https://example.com/blog/">Blog</a> <a href="tel:555">Call</a>';

		[ $score, $recs ] = $this->analyze( $html );

		$this->assertSame( 100, $score );
		$this->assertSame( array(), $recs );
	}

	public function test_phone_links_do_not_pad_the_count(): void {
		$html = '<a href="/pricing/">Pricing</a> <a href="tel:555">Call</a> <a href="sms:555">Text</a>';

		[ $score, $recs ] = $this->analyze( $html );

		$this->assertSame( 74, $score );
		$this->assertStringStartsWith( 'Only 1 internal link(s) found.', $recs[0] );
	}

	/**
	 * The "Internal link present" check in score_post() runs in its own
	 * process, because it needs post stubs other suite files define differently.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_internal_link_check_ignores_phone_and_sms_links(): void {
		require_once __DIR__ . '/../fixtures/content-scorer-post/stubs.php';

		$GLOBALS['swps_scorer_post'] = (object) array(
			'ID'           => 5,
			'post_name'    => 'pricing-guide',
			'post_content' => '<p>Call <a href="tel:+15551234567">us</a> or <a href="SMS:555">text</a>. <a href="MAILTO:a@example.org">Email</a>.</p>',
		);
		$checks = ( new SWPS_Content_Scorer() )->score_post( 5 )['checks'];
		$this->assertFalse( $checks['internal_links']['pass'] );
		$this->assertFalse( $checks['external_links']['pass'] );

		$GLOBALS['swps_scorer_post']->post_content .= '<a href="/pricing/">Pricing</a>';
		$checks = ( new SWPS_Content_Scorer() )->score_post( 5 )['checks'];
		$this->assertTrue( $checks['internal_links']['pass'] );
	}
}
