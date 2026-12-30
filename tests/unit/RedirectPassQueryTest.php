<?php
/**
 * Tests for carrying the request's query string to a redirect target (issue #389).
 *
 * Pure-PHP, no WordPress. A redirect used to send the plain target URL, so
 * utm tags and ad click ids on the request were lost.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return $default;
	}
}

require_once __DIR__ . '/../../includes/class-redirect-manager.php';

/**
 * @covers SWPS_Redirect_Manager
 */
class RedirectPassQueryTest extends TestCase {

	private static function final_url( string $target, string $request_query, string $source_query = '' ): string {
		return SWPS_Redirect_Manager::append_query_parts(
			$target,
			SWPS_Redirect_Manager::carried_query_parts( $request_query, $source_query, $target )
		);
	}

	/**
	 * @dataProvider cases
	 */
	public function test_final_url( string $target, string $request_query, string $source_query, string $expected ): void {
		$this->assertSame( $expected, self::final_url( $target, $request_query, $source_query ) );
	}

	public static function cases(): array {
		return array(
			'utm tags carried'              => array( '/new-page', 'utm_source=newsletter&utm_campaign=jan', '', '/new-page?utm_source=newsletter&utm_campaign=jan' ),
			'click id carried'              => array( 'https://example.com/new', 'gclid=abc123', '', 'https://example.com/new?gclid=abc123' ),
			'no request query'              => array( '/new-page', '', '', '/new-page' ),
			'no stray question mark'        => array( '/new-page', 'cat=shoes', 'cat=shoes', '/new-page' ),
			'source keys dropped'           => array( '/shoes', 'cat=shoes&utm_source=ad', 'cat=shoes', '/shoes?utm_source=ad' ),
			'source keys matched decoded'   => array( '/s', 'q=a+b&fbclid=x', 'q=a%20b', '/s?fbclid=x' ),
			'target keys win'               => array( '/new?utm_source=site', 'utm_source=ad&utm_medium=cpc', '', '/new?utm_source=site&utm_medium=cpc' ),
			'appended after target query'   => array( '/new?lang=en', 'gclid=1', '', '/new?lang=en&gclid=1' ),
			'target ending in question'     => array( '/new?', 'gclid=1', '', '/new?gclid=1' ),
			'fragment kept last'            => array( '/new#pricing', 'utm_source=ad', '', '/new?utm_source=ad#pricing' ),
			'fragment after target query'   => array( '/new?a=1#top', 'b=2', '', '/new?a=1&b=2#top' ),
			'parts kept as sent'            => array( '/new', 'q=a%20b&x=y+z', '', '/new?q=a%20b&x=y+z' ),
			'empty parts and keys dropped'  => array( '/new', '&&=v&a=1&', '', '/new?a=1' ),
			'valueless key carried'         => array( '/new', 'preview', '', '/new?preview' ),
			'repeated keys carried'         => array( '/new', 'tag[]=a&tag[]=b', '', '/new?tag[]=a&tag[]=b' ),
		);
	}

	public function test_append_with_no_parts_returns_url_unchanged(): void {
		$this->assertSame( '/new?a=1#top', SWPS_Redirect_Manager::append_query_parts( '/new?a=1#top', array() ) );
	}
}
