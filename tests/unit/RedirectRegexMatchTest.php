<?php
/**
 * Tests for SWPS_Redirect_Manager::regex_candidate_paths() and
 * match_regex_redirect(), which decide whether a regex redirect fires.
 *
 * Pure-PHP, no WordPress. Regex sources used to be tested only against the
 * raw request path with its trailing slash stripped, so a pattern ending in
 * "/$" or written with non-ASCII characters never matched (issue #217).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-redirect-manager.php';

class RedirectRegexMatchTest extends TestCase {

	private function resolve( string $source, string $target, string $request_path ): ?string {
		return SWPS_Redirect_Manager::match_regex_redirect(
			$source,
			$target,
			SWPS_Redirect_Manager::regex_candidate_paths( $request_path )
		);
	}

	/**
	 * @dataProvider match_cases
	 */
	public function test_regex_redirects( string $source, string $target, string $request_path, ?string $expected ): void {
		$this->assertSame( $expected, $this->resolve( $source, $target, $request_path ) );
	}

	public static function match_cases(): array {
		return array(
			'trailing slash in pattern'          => array( '^/old-page/$', '/new-page', '/old-page/', '/new-page' ),
			'optional trailing slash'            => array( '^/old-page/?$', '/new-page', '/old-page/', '/new-page' ),
			'no slash in pattern, slash request' => array( '^/old-page$', '/new-page', '/old-page/', '/new-page' ),
			'non-ascii pattern, encoded request' => array( '^/café/(.*)$', '/coffee/$1', '/caf%C3%A9/menu', '/coffee/menu' ),
			'encoded pattern still matches'      => array( '^/my%20page/(.*)$', '/page/$1', '/my%20page/one', '/page/one' ),
			'capture keeps old form'             => array( '^/blog/(.*)$', '/news/$1', '/blog/hello/', '/news/hello' ),
			'no match'                           => array( '^/shop/(.*)$', '/store/$1', '/blog/hello/', null ),
		);
	}

	public function test_candidates_try_the_stripped_raw_path_first(): void {
		$this->assertSame(
			array( '/caf%C3%A9/menu', '/caf%C3%A9/menu/', '/café/menu', '/café/menu/' ),
			SWPS_Redirect_Manager::regex_candidate_paths( '/caf%C3%A9/menu/' )
		);
	}

	public function test_candidates_drop_duplicates(): void {
		$this->assertSame(
			array( '/old-page', '/old-page/' ),
			SWPS_Redirect_Manager::regex_candidate_paths( '/old-page/' )
		);
	}

	public function test_invalid_utf8_leaves_only_raw_forms(): void {
		$this->assertSame(
			array( '/bad%FF' ),
			SWPS_Redirect_Manager::regex_candidate_paths( '/bad%FF' )
		);
	}

	public function test_capture_from_decoded_match_is_decoded(): void {
		$this->assertSame( '/coffee/crème', $this->resolve( '^/café/(.*)$', '/coffee/$1', '/caf%C3%A9/cr%C3%A8me' ) );
	}
}
