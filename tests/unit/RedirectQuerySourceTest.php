<?php
/**
 * Tests for exact redirect sources with a query string (issue #216).
 *
 * Pure-PHP, no WordPress. A source such as "/products?cat=shoes" used to be
 * saved as "/products", so it redirected the live /products page. The query
 * is now kept, sorted, and only requests carrying its parameters match.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return $default;
	}
}

require_once __DIR__ . '/../../includes/class-redirect-manager.php';

/**
 * @covers SWPS_Redirect_Manager
 */
class RedirectQuerySourceTest extends TestCase {

	private function invoke( string $method, ...$args ) {
		$ref      = new ReflectionClass( SWPS_Redirect_Manager::class );
		$instance = $ref->newInstanceWithoutConstructor();
		$m        = $ref->getMethod( $method );
		$m->setAccessible( true );
		return $m->invoke( $instance, ...$args );
	}

	private static function row( int $id, string $source, bool $is_regex = false ): object {
		return (object) array(
			'id'         => $id,
			'source_url' => $source,
			'is_regex'   => $is_regex ? '1' : '0',
		);
	}

	private static function matched_id( array $redirects, string $request_path, string $request_query ): ?int {
		$decoded = rtrim( SWPS_Redirect_Manager::clean_path( rtrim( $request_path, '/' ) ), '/' );
		$match   = SWPS_Redirect_Manager::match_exact_redirect( $redirects, $decoded, $request_query );
		return null === $match ? null : (int) $match->id;
	}

	// normalize_source_url

	/**
	 * @dataProvider normalize_cases
	 */
	public function test_normalize_keeps_a_sorted_query( string $source, string $expected ): void {
		$this->assertSame( $expected, $this->invoke( 'normalize_source_url', $source, false ) );
	}

	public static function normalize_cases(): array {
		return array(
			'path and query'          => array( '/products?cat=shoes', '/products?cat=shoes' ),
			'full url'                => array( 'https://example.com/index.php?page_id=12', '/index.php?page_id=12' ),
			'trailing slash dropped'  => array( '/products/?cat=shoes', '/products?cat=shoes' ),
			'keys sorted'             => array( '/old.php?id=5&a=1', '/old.php?a=1&id=5' ),
			'root with query'         => array( '/?p=123', '/?p=123' ),
			'bare query'              => array( '?p=123', '/?p=123' ),
			'plus and %20 agree'      => array( '/s?q=a+b', '/s?q=a%20b' ),
			'empty query dropped'     => array( '/products?', '/products' ),
			'fragment dropped'        => array( '/products?cat=shoes#top', '/products?cat=shoes' ),
			'empty key dropped'       => array( '/products?=x&cat=shoes', '/products?cat=shoes' ),
			'no query unchanged'      => array( '/tag/analytics/', '/tag/analytics' ),
		);
	}

	public function test_regex_source_with_question_mark_is_untouched(): void {
		$this->assertSame( '^/old/?$', $this->invoke( 'normalize_source_url', '^/old/?$', true ) );
	}

	// validate_redirect

	public function test_root_with_query_is_accepted(): void {
		$result = $this->invoke( 'validate_redirect', '/?p=123', '/hello-world/', 301, false, false );
		$this->assertIsArray( $result );
		$this->assertSame( '/?p=123', $result['source'] );
	}

	public function test_bare_root_is_still_refused(): void {
		$result = $this->invoke( 'validate_redirect', '/', '/hello-world/', 301, false, false );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'swps_invalid_redirect_source', $result->get_error_code() );
	}

	public function test_query_source_may_redirect_to_its_own_path(): void {
		$result = $this->invoke( 'validate_redirect', '/products?cat=shoes', '/products', 301, false, false );
		$this->assertIsArray( $result );
	}

	public function test_query_source_to_itself_is_a_loop(): void {
		$result = $this->invoke( 'validate_redirect', '/products?cat=shoes', '/products?cat=shoes&page=2', 301, false, false );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'swps_redirect_loop', $result->get_error_code() );
	}

	// match_exact_redirect

	public function test_query_source_leaves_the_bare_path_alone(): void {
		$redirects = array( self::row( 1, '/products?cat=shoes' ) );

		$this->assertNull( self::matched_id( $redirects, '/products', '' ) );
		$this->assertNull( self::matched_id( $redirects, '/products', 'cat=hats' ) );
		$this->assertSame( 1, self::matched_id( $redirects, '/products/', 'cat=shoes' ) );
	}

	public function test_extra_request_parameters_are_allowed(): void {
		$redirects = array( self::row( 1, '/products?cat=shoes' ) );

		$this->assertSame( 1, self::matched_id( $redirects, '/products', 'utm_source=x&cat=shoes' ) );
	}

	public function test_request_encoding_and_order_do_not_matter(): void {
		$redirects = array( self::row( 1, '/s?a=1&q=a%20b' ) );

		$this->assertSame( 1, self::matched_id( $redirects, '/s', 'q=a+b&a=1' ) );
	}

	public function test_query_source_wins_over_path_only_source(): void {
		$redirects = array(
			self::row( 1, '/products' ),
			self::row( 2, '/products?cat=shoes' ),
		);

		$this->assertSame( 2, self::matched_id( $redirects, '/products', 'cat=shoes' ) );
		$this->assertSame( 1, self::matched_id( $redirects, '/products', 'cat=hats' ) );
		$this->assertSame( 1, self::matched_id( $redirects, '/products', '' ) );
	}

	public function test_most_specific_query_source_wins(): void {
		$redirects = array(
			self::row( 1, '/products?cat=shoes' ),
			self::row( 2, '/products?cat=shoes&size=9' ),
		);

		$this->assertSame( 2, self::matched_id( $redirects, '/products', 'size=9&cat=shoes' ) );
		$this->assertSame( 1, self::matched_id( $redirects, '/products', 'cat=shoes' ) );
	}

	public function test_root_query_sources_match_only_their_query(): void {
		$redirects = array( self::row( 1, '/?p=123' ) );

		$this->assertSame( 1, self::matched_id( $redirects, '/', 'p=123' ) );
		$this->assertNull( self::matched_id( $redirects, '/', 'p=124' ) );
	}

	public function test_regex_rows_are_ignored(): void {
		$redirects = array( self::row( 1, '^/products?$', true ) );

		$this->assertNull( self::matched_id( $redirects, '/products', '' ) );
	}

	// target_has_source_query

	public function test_target_has_source_query(): void {
		$this->assertTrue( SWPS_Redirect_Manager::target_has_source_query( '', '/products' ) );
		$this->assertFalse( SWPS_Redirect_Manager::target_has_source_query( 'cat=shoes', '/products' ) );
		$this->assertTrue( SWPS_Redirect_Manager::target_has_source_query( 'cat=shoes', 'https://example.com/products?page=2&cat=shoes' ) );
	}
}
