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
			'unmatched optional group'           => array( '^/old/(\\d+)(/page/\\d+)?$', '/new/$1$2', '/old/5', '/new/5' ),
			'matched optional group'             => array( '^/old/(\\d+)(/page/\\d+)?$', '/new/$1$2', '/old/5/page/2', '/new/5/page/2' ),
			'unmatched alternation group'        => array( '^/(?:a/(\\w+)|b/(\\w+))$', '/x/$1$2', '/a/one', '/x/one' ),
			'captured text holding $1'           => array( '^/q/([^/]+)/([^/]+)$', '/r/$2/$1', '/q/first/x$1y', '/r/x$1y/first' ),
			'$10 with fewer groups'              => array( '^/n/(\\w+)$', '/m/$10', '/n/a', '/m/a0' ),
			'reference to missing group kept'    => array( '^/n/(\\w+)$', '/m/$1/$3', '/n/a', '/m/a/$3' ),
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

	/**
	 * @dataProvider open_redirect_cases
	 */
	public function test_site_relative_target_stays_on_site( string $source, string $target, string $request_path, string $expected ): void {
		$this->assertSame( $expected, $this->resolve( $source, $target, $request_path ) );
	}

	public static function open_redirect_cases(): array {
		return array(
			'double slash capture'        => array( '^/old/(.*)$', '/$1', '/old//evil.example/landing', '/evil.example/landing' ),
			'many slashes'                => array( '^/old/(.*)$', '/$1', '/old////evil.example', '/evil.example' ),
			'encoded backslash kept'      => array( '^/old/(.*)$', '/$1', '/old/%5Cevil.example', '/%5Cevil.example' ),
			'encoded slash kept'          => array( '^/old/(.*)$', '/$1', '/old/%2Fevil.example', '/%2Fevil.example' ),
			'literal backslash capture'   => array( '^/old/(.*)$', '/$1', '/old/\\evil.example', '/evil.example' ),
			'bare capture target'         => array( '^/old(.*)$', '$1', '/old//evil.example', '/evil.example' ),
			'single slash path unchanged' => array( '^/old/(.*)$', '/$1', '/old/new-page', '/new-page' ),
		);
	}

	public function test_absolute_target_keeps_its_host(): void {
		$this->assertSame(
			'https://other.example//x',
			$this->resolve( '^/old/(.*)$', 'https://other.example/$1', '/old//x' )
		);
	}

	public function test_capture_from_decoded_match_is_decoded(): void {
		$this->assertSame( '/coffee/crème', $this->resolve( '^/café/(.*)$', '/coffee/$1', '/caf%C3%A9/cr%C3%A8me' ) );
	}
}
