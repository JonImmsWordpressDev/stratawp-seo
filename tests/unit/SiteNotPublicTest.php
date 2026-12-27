<?php
/**
 * Issue #356: while Settings > Reading discourages search engines
 * (blog_public 0), sitemaps and the llms files are not served.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'get_query_var' ) ) {
	function get_query_var( $query_var, $default_value = '' ) {
		return $GLOBALS['swps_test_query_vars'][ $query_var ] ?? $default_value;
	}
}
if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location, $status = 302 ) {
		$GLOBALS['swps_test_redirects'][] = $location;
		return true;
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}

require_once __DIR__ . '/../../includes/class-sitemap-manager.php';
require_once __DIR__ . '/../../includes/class-ai-bots.php';

class SiteNotPublicTest extends TestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_is_site_public_follows_blog_public(): void {
		$GLOBALS['swps_test_options'] = array();
		$this->assertTrue( SWPS_Sitemap_Manager::is_site_public(), 'A missing option counts as public.' );

		$GLOBALS['swps_test_options'] = array( 'blog_public' => '1' );
		$this->assertTrue( SWPS_Sitemap_Manager::is_site_public() );

		$GLOBALS['swps_test_options'] = array( 'blog_public' => '0' );
		$this->assertFalse( SWPS_Sitemap_Manager::is_site_public() );
	}

	/**
	 * The llms files fall through to WordPress (a 404) instead of being served.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_llms_files_are_not_served(): void {
		$GLOBALS['swps_test_options'] = array( 'blog_public' => '0' );
		$_SERVER['REQUEST_URI']       = '/llms-full.txt';

		$ref = new ReflectionClass( SWPS_AI_Bots::class );
		$obj = $ref->newInstanceWithoutConstructor();

		ob_start();
		$obj->maybe_serve_llms_txt();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	/**
	 * /sitemap.xml is not sent on to the sitemap index; core's disabled
	 * sitemap answers it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_sitemap_xml_is_not_redirected(): void {
		$GLOBALS['swps_test_options']    = array( 'blog_public' => '0' );
		$GLOBALS['swps_test_query_vars'] = array( 'sitemap' => 'index' );
		$GLOBALS['swps_test_redirects']  = array();

		$ref = new ReflectionClass( SWPS_Sitemap_Manager::class );
		$obj = $ref->newInstanceWithoutConstructor();

		ob_start();
		$obj->serve_sitemap();
		$this->assertSame( '', (string) ob_get_clean() );
		$this->assertSame( array(), $GLOBALS['swps_test_redirects'] );
	}
}
