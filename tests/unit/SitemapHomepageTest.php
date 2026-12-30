<?php
/**
 * Regression test: the page sitemap must not list the static front page twice.
 *
 * render_post_type_sitemap() prepends the homepage (home_url('/')) to the
 * 'page' sitemap, then loops every published page. When a static front page
 * is configured (show_on_front = 'page'), that page's permalink is also
 * home_url('/'), so it was emitted a second time inside the loop — a
 * duplicate <loc> in the sitemap. The fix skips page_on_front in the loop.
 *
 * Stubs run in a separate process so they do not collide with the suite-wide
 * get_option()/home_url() stubs defined in other test files.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

// No post type has an archive in these tests (issue #390 is covered by
// SitemapPostTypeArchiveTest).
if ( ! function_exists( 'get_post_type_object' ) ) {
	function get_post_type_object( $post_type ) {
		return null;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		$posts = $GLOBALS['swps_test_posts'] ?? array();
		if ( 'ids' === ( $args['fields'] ?? '' ) ) {
			return array_map( fn( $p ) => is_object( $p ) ? $p->ID : $p, $posts );
		}
		return $posts;
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		return $GLOBALS['swps_test_post_objects'][ $id ] ?? null;
	}
}
if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	}
}
if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
	function wp_using_ext_object_cache( $using = null ) {
		return false;
	}
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) {
		return true;
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post = 0 ) {
		$id = is_object( $post ) ? $post->ID : (int) $post;
		return $GLOBALS['swps_test_permalinks'][ $id ] ?? home_url( '/?p=' . $id );
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return $GLOBALS['swps_test_meta'][ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'get_post_modified_time' ) ) {
	function get_post_modified_time( $format = 'U', $gmt = false, $post = null ) {
		return 1700000000;
	}
}
if ( ! function_exists( 'get_lastpostmodified' ) ) {
	function get_lastpostmodified( $timezone = 'server', $post_type = 'any' ) {
		return '2023-11-14 22:13:20';
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return $url;
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return $text;
	}
}
if ( ! function_exists( 'esc_xml' ) ) {
	function esc_xml( $text ) {
		return $text;
	}
}

require_once __DIR__ . '/../../includes/class-sitemap-manager.php';

class SitemapHomepageTest extends TestCase {

	/**
	 * Render the first page of the 'page' sitemap and capture its XML.
	 */
	private function render_page_sitemap(): string {
		return $this->render_sitemap( 'page' );
	}

	/**
	 * Render the first page of a post type sitemap and capture its XML.
	 *
	 * @param string $post_type Post type.
	 */
	private function render_sitemap( string $post_type ): string {
		$ref    = new ReflectionClass( SWPS_Sitemap_Manager::class );
		$obj    = $ref->newInstanceWithoutConstructor();
		$method = $ref->getMethod( 'render_post_type_sitemap' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $obj, $post_type, 1 );
		return (string) ob_get_clean();
	}

	/**
	 * Static front page (ID 2) plus a normal page (ID 5).
	 */
	private function set_static_front_page(): void {
		$GLOBALS['swps_test_options']      = array(
			'show_on_front'               => 'page',
			'page_on_front'               => 2,
			'swps_sitemap_exclude_images' => 1,
		);
		$GLOBALS['swps_test_posts']        = array(
			(object) array( 'ID' => 2, 'post_status' => 'publish', 'post_type' => 'page' ),
			(object) array( 'ID' => 5, 'post_status' => 'publish', 'post_type' => 'page' ),
		);
		$GLOBALS['swps_test_post_objects'] = array(
			2 => $GLOBALS['swps_test_posts'][0],
			5 => $GLOBALS['swps_test_posts'][1],
		);
		$GLOBALS['swps_test_permalinks']   = array(
			2 => home_url( '/' ),
			5 => home_url( '/about/' ),
		);
	}

	/**
	 * Issue #353: a noindexed static front page must not be submitted as the
	 * homepage, nor under its own permalink.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_noindexed_static_front_page_is_not_listed(): void {
		$this->set_static_front_page();
		$GLOBALS['swps_test_meta'] = array( 2 => array( '_swps_robots' => 'noindex, follow' ) );

		$xml = $this->render_page_sitemap();

		$this->assertSame( 0, substr_count( $xml, '<loc>' . home_url( '/' ) . '</loc>' ) );
		$this->assertStringContainsString( '<loc>' . home_url( '/about/' ) . '</loc>', $xml );
	}

	/**
	 * Issue #353: a static front page excluded from the sitemap is not listed.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_excluded_static_front_page_is_not_listed(): void {
		$this->set_static_front_page();
		$GLOBALS['swps_test_meta'] = array( 2 => array( '_swps_sitemap_exclude' => '1' ) );

		$xml = $this->render_page_sitemap();

		$this->assertSame( 0, substr_count( $xml, '<loc>' . home_url( '/' ) . '</loc>' ) );
	}

	/**
	 * Issue #353: with a latest-posts homepage and pages hidden from the
	 * sitemap, the homepage moves to the first post sitemap, once.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_latest_posts_homepage_moves_to_post_sitemap_when_pages_hidden(): void {
		$GLOBALS['swps_test_options']      = array(
			'show_on_front'               => 'posts',
			'swps_sitemap_exclude_page'   => 1,
			'swps_sitemap_exclude_images' => 1,
		);
		$GLOBALS['swps_test_posts']        = array( (object) array( 'ID' => 7, 'post_status' => 'publish', 'post_type' => 'post' ) );
		$GLOBALS['swps_test_post_objects'] = array( 7 => $GLOBALS['swps_test_posts'][0] );
		$GLOBALS['swps_test_permalinks']   = array( 7 => home_url( '/hello/' ) );

		$this->assertSame( '', $this->render_page_sitemap() );

		$xml = $this->render_sitemap( 'post' );
		$this->assertSame( 1, substr_count( $xml, '<loc>' . home_url( '/' ) . '</loc>' ) );
		$this->assertStringContainsString( '<loc>' . home_url( '/hello/' ) . '</loc>', $xml );
	}

	/**
	 * With pages shown, a latest-posts homepage stays in the page sitemap
	 * and is not repeated in the post sitemap.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_latest_posts_homepage_is_not_in_post_sitemap_when_pages_shown(): void {
		$GLOBALS['swps_test_options']      = array(
			'show_on_front'               => 'posts',
			'swps_sitemap_exclude_images' => 1,
		);
		$GLOBALS['swps_test_posts']        = array( (object) array( 'ID' => 7, 'post_status' => 'publish', 'post_type' => 'post' ) );
		$GLOBALS['swps_test_post_objects'] = array( 7 => $GLOBALS['swps_test_posts'][0] );
		$GLOBALS['swps_test_permalinks']   = array( 7 => home_url( '/hello/' ) );

		$this->assertSame( 0, substr_count( $this->render_sitemap( 'post' ), '<loc>' . home_url( '/' ) . '</loc>' ) );
	}

	/**
	 * The carrier type for each Reading setup, and its sitemap page count.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_homepage_sitemap_type(): void {
		$front = (object) array( 'ID' => 2, 'post_status' => 'publish', 'post_type' => 'page' );
		$GLOBALS['swps_test_permalinks'] = array( 2 => home_url( '/' ) );

		$GLOBALS['swps_test_options'] = array();
		$this->assertSame( 'page', SWPS_Sitemap_Manager::homepage_sitemap_type( 'page', $front ) );
		$this->assertSame( 'page', SWPS_Sitemap_Manager::homepage_sitemap_type( 'posts', null ) );

		$GLOBALS['swps_test_options'] = array( 'swps_noindex_page' => 1 );
		$this->assertSame( '', SWPS_Sitemap_Manager::homepage_sitemap_type( 'page', $front ) );
		$this->assertSame( 'post', SWPS_Sitemap_Manager::homepage_sitemap_type( 'posts', null ) );

		$GLOBALS['swps_test_options'] = array(
			'swps_sitemap_exclude_page' => 1,
			'swps_sitemap_exclude_post' => 1,
		);
		$this->assertSame( '', SWPS_Sitemap_Manager::homepage_sitemap_type( 'posts', null ) );

		// The carrier keeps one sitemap page with nothing published.
		$this->assertSame( 1, SWPS_Sitemap_Manager::post_type_page_count( 'post', 0, 1000, 'post' ) );
		$this->assertSame( 0, SWPS_Sitemap_Manager::post_type_page_count( 'page', 0, 1000, 'post' ) );
	}

	/**
	 * With a static front page, the homepage URL must appear exactly once.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_static_front_page_is_not_listed_twice(): void {
		$GLOBALS['swps_test_options'] = array(
			'show_on_front'               => 'page',
			'page_on_front'               => 2,
			'swps_sitemap_exclude_images' => 1,
		);
		// Front page (ID 2, permalink = home_url('/')) plus a normal page.
		$GLOBALS['swps_test_posts']      = array(
			(object) array( 'ID' => 2, 'post_status' => 'publish', 'post_type' => 'page' ),
			(object) array( 'ID' => 5, 'post_status' => 'publish', 'post_type' => 'page' ),
		);
		$GLOBALS['swps_test_post_objects'] = array(
			2 => $GLOBALS['swps_test_posts'][0],
			5 => $GLOBALS['swps_test_posts'][1],
		);
		$GLOBALS['swps_test_permalinks'] = array(
			2 => home_url( '/' ),
			5 => home_url( '/about/' ),
		);

		$xml = $this->render_page_sitemap();

		$this->assertSame(
			1,
			substr_count( $xml, '<loc>' . home_url( '/' ) . '</loc>' ),
			'Homepage URL must appear exactly once in the page sitemap.'
		);
		$this->assertStringContainsString( '<loc>' . home_url( '/about/' ) . '</loc>', $xml );
	}

	/**
	 * With a "latest posts" front page there is no static page to dedupe, so
	 * the loop must still emit every page normally (no over-skipping).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_posts_front_page_does_not_skip_pages(): void {
		$GLOBALS['swps_test_options'] = array(
			'show_on_front'               => 'posts',
			'swps_sitemap_exclude_images' => 1,
		);
		$GLOBALS['swps_test_posts']        = array( (object) array( 'ID' => 5, 'post_status' => 'publish', 'post_type' => 'page' ) );
		$GLOBALS['swps_test_post_objects'] = array( 5 => $GLOBALS['swps_test_posts'][0] );
		$GLOBALS['swps_test_permalinks'] = array( 5 => home_url( '/about/' ) );

		$xml = $this->render_page_sitemap();

		$this->assertSame(
			1,
			substr_count( $xml, '<loc>' . home_url( '/' ) . '</loc>' ),
			'Homepage is prepended once regardless of front-page type.'
		);
		$this->assertStringContainsString( '<loc>' . home_url( '/about/' ) . '</loc>', $xml );
	}
}
