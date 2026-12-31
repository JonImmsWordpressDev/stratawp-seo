<?php
/**
 * Unit tests for the shared IndexNow/sitemap eligibility predicate.
 *
 * Tests whose expected result depends on non-default get_option()/
 * get_post_meta()/get_term_meta() (or the other WP stubs defined below)
 * stub behavior run in a separate process so they do not collide with
 * same-named stubs defined in other suite-wide test files (e.g.
 * SchemaGraphTest's get_option() and SitemapHomepageTest's get_post_meta()
 * and get_permalink(), all guarded by function_exists()).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_post_type_object' ) ) {
	function get_post_type_object( $post_type ) {
		return $GLOBALS['swps_test_post_type_objects'][ $post_type ] ?? null;
	}
}
if ( ! function_exists( 'get_post_type_archive_link' ) ) {
	function get_post_type_archive_link( $post_type ) {
		return $GLOBALS['swps_test_archive_links'][ $post_type ] ?? false;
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
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return $GLOBALS['swps_test_postmeta'][ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'get_term_meta' ) ) {
	function get_term_meta( $term_id, $key = '', $single = false ) {
		return $GLOBALS['swps_test_termmeta'][ $term_id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'get_post_types' ) ) {
	function get_post_types( $args = array() ) {
		return $GLOBALS['swps_test_post_types'] ?? array();
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		return $GLOBALS['swps_test_post_ids'] ?? array();
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		return $GLOBALS['swps_test_post_objects'][ $id ] ?? null;
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post = 0 ) {
		$id = is_object( $post ) ? $post->ID : (int) $post;
		return $GLOBALS['swps_test_permalinks'][ $id ] ?? '';
	}
}
if ( ! function_exists( 'get_taxonomies' ) ) {
	function get_taxonomies( $args = array() ) {
		return $GLOBALS['swps_test_taxonomies'] ?? array();
	}
}
if ( ! function_exists( 'get_terms' ) ) {
	function get_terms( $args = array() ) {
		return $GLOBALS['swps_test_terms'] ?? array();
	}
}
if ( ! function_exists( 'get_term_link' ) ) {
	function get_term_link( $term ) {
		$id = is_object( $term ) ? $term->term_id : (int) $term;
		return $GLOBALS['swps_test_term_links'][ $id ] ?? '';
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}
if ( ! function_exists( 'get_users' ) ) {
	function get_users( $args = array() ) {
		$GLOBALS['swps_test_users_args'][] = $args;
		return $GLOBALS['swps_test_users'] ?? array();
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		return array_key_exists( $hook, $GLOBALS['swps_test_filters'] ?? array() ) ? $GLOBALS['swps_test_filters'][ $hook ] : $value;
	}
}
if ( ! function_exists( 'get_author_posts_url' ) ) {
	function get_author_posts_url( $author_id ) {
		return 'https://example.com/author/' . $author_id . '/';
	}
}

require_once __DIR__ . '/../../includes/class-sitemap-manager.php';

class SitemapIndexableTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['swps_test_options']  = array();
		$GLOBALS['swps_test_postmeta'] = array();
		$GLOBALS['swps_test_termmeta'] = array();
	}

	private function post( int $id, string $status = 'publish', string $type = 'post' ): object {
		return (object) array( 'ID' => $id, 'post_status' => $status, 'post_type' => $type );
	}

	public function test_published_post_is_indexable(): void {
		$this->assertTrue( SWPS_Sitemap_Manager::is_post_indexable( $this->post( 1 ) ) );
	}

	public function test_draft_is_not_indexable(): void {
		$this->assertFalse( SWPS_Sitemap_Manager::is_post_indexable( $this->post( 1, 'draft' ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_excluded_post_meta_blocks_indexing(): void {
		$GLOBALS['swps_test_postmeta'][2]['_swps_sitemap_exclude'] = 1;
		$this->assertFalse( SWPS_Sitemap_Manager::is_post_indexable( $this->post( 2 ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_noindex_robots_meta_blocks_indexing(): void {
		$GLOBALS['swps_test_postmeta'][3]['_swps_robots'] = 'noindex,follow';
		$this->assertFalse( SWPS_Sitemap_Manager::is_post_indexable( $this->post( 3 ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_hidden_post_type_blocks_indexing(): void {
		$GLOBALS['swps_test_options']['swps_sitemap_exclude_product'] = 1;
		$this->assertFalse( SWPS_Sitemap_Manager::is_post_indexable( $this->post( 4, 'publish', 'product' ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_password_protected_post_is_not_indexable(): void {
		$post                = $this->post( 5 );
		$post->post_password = 'secret';
		$this->assertFalse( SWPS_Sitemap_Manager::is_post_indexable( $post ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_cross_canonical_post_is_not_indexable(): void {
		$GLOBALS['swps_test_permalinks'][6]                       = 'https://example.com/post-a/';
		$GLOBALS['swps_test_postmeta'][6]['_swps_canonical_url'] = 'https://example.com/post-b/';
		$this->assertFalse( SWPS_Sitemap_Manager::is_post_indexable( $this->post( 6 ) ) );
	}

	/**
	 * A canonical that only differs by scheme, host case or trailing slash
	 * still points at the post itself.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_self_canonical_post_is_indexable(): void {
		$GLOBALS['swps_test_permalinks'][7]                       = 'https://example.com/post-a/';
		$GLOBALS['swps_test_postmeta'][7]['_swps_canonical_url'] = 'http://Example.com/post-a';
		$this->assertTrue( SWPS_Sitemap_Manager::is_post_indexable( $this->post( 7 ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_cross_canonical_term_is_not_indexable(): void {
		$GLOBALS['swps_test_term_links'][8]                       = 'https://example.com/category/a/';
		$GLOBALS['swps_test_termmeta'][8]['_swps_canonical_url'] = 'https://example.com/category/b/';
		$this->assertFalse( SWPS_Sitemap_Manager::is_term_indexable( 8, 'category' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_self_canonical_term_is_indexable(): void {
		$GLOBALS['swps_test_term_links'][9]                       = 'https://example.com/category/a/';
		$GLOBALS['swps_test_termmeta'][9]['_swps_canonical_url'] = 'https://example.com/category/a/';
		$this->assertTrue( SWPS_Sitemap_Manager::is_term_indexable( 9, 'category' ) );
	}

	public function test_is_same_url_keeps_path_and_query_significant(): void {
		$this->assertTrue( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/a/#top', 'https://example.com/a' ) );
		$this->assertFalse( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/a/', 'https://example.com/b/' ) );
		$this->assertFalse( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/a/?p=2', 'https://example.com/a/' ) );
		$this->assertFalse( SWPS_Sitemap_Manager::is_same_url( 'https://other.com/a/', 'https://example.com/a/' ) );
	}

	/**
	 * A self-canonical copied from the address bar (uppercase escapes) or typed
	 * as readable UTF-8 must match the lowercase-encoded permalink.
	 */
	public function test_is_same_url_ignores_percent_encoding_of_the_path(): void {
		$permalink = 'https://example.com/caf%c3%a9/';
		$this->assertTrue( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/caf%C3%A9/', $permalink ) );
		$this->assertTrue( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/café/', $permalink ) );
		$this->assertTrue( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/caf%c3%a9', $permalink ) );
		$this->assertTrue( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/%D0%BF%D1%80%D0%B8%D0%B2%D0%B5%D1%82/', 'https://example.com/привет/' ) );
		$this->assertTrue( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/a/?s=caf%C3%A9', 'https://example.com/a/?s=café' ) );
		$this->assertFalse( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/cafe/', $permalink ) );
		$this->assertFalse( SWPS_Sitemap_Manager::is_same_url( 'https://example.com/caf%c3%a8/', $permalink ) );
	}

	public function test_indexable_term_is_indexable(): void {
		$this->assertTrue( SWPS_Sitemap_Manager::is_term_indexable( 1, 'category' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_excluded_term_meta_blocks_term_indexing(): void {
		$GLOBALS['swps_test_termmeta'][2]['_swps_sitemap_exclude'] = 1;
		$this->assertFalse( SWPS_Sitemap_Manager::is_term_indexable( 2, 'category' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_noindex_robots_term_meta_blocks_term_indexing(): void {
		$GLOBALS['swps_test_termmeta'][3]['_swps_robots'] = 'noindex,follow';
		$this->assertFalse( SWPS_Sitemap_Manager::is_term_indexable( 3, 'category' ) );
	}

	/**
	 * Hidden taxonomy must block term indexing even when the term itself has
	 * no exclude/noindex meta — is_term_indexable() must be self-contained
	 * (taxonomy-aware) so later IndexNow tasks can call it directly on
	 * term-change hooks without re-checking taxonomy visibility themselves.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_hidden_taxonomy_blocks_term_indexing(): void {
		$GLOBALS['swps_test_options']['swps_sitemap_exclude_product_cat'] = 1;
		$this->assertFalse( SWPS_Sitemap_Manager::is_term_indexable( 4, 'product_cat' ) );
	}

	/**
	 * Same as above but via the swps_noindex_{tax} option instead of the
	 * sitemap-exclude option, covering the other half of
	 * is_taxonomy_hidden_from_sitemap()'s OR condition.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_noindex_taxonomy_option_blocks_term_indexing(): void {
		$GLOBALS['swps_test_options']['swps_noindex_product_cat'] = 1;
		$this->assertFalse( SWPS_Sitemap_Manager::is_term_indexable( 5, 'product_cat' ) );
	}

	/**
	 * Focused integration test for get_indexable_urls(): the homepage and an
	 * eligible post permalink must be present; a post excluded via
	 * _swps_sitemap_exclude must not appear. Also exercises the taxonomy
	 * loop's updated is_term_indexable( $term_id, $taxonomy ) call site and
	 * the get_term_link() WP_Error guard — an eligible term (20) whose
	 * get_term_link() resolves normally must appear, while an eligible term
	 * (21) whose get_term_link() returns a WP_Error must be silently
	 * skipped rather than surviving into the URL list (previously this
	 * WP_Error would reach array_unique() and fatal in PHP 8).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_indexable_urls_includes_eligible_excludes_ineligible(): void {
		$GLOBALS['swps_test_postmeta'] = array(
			11 => array( '_swps_sitemap_exclude' => 1 ),
		);

		$GLOBALS['swps_test_post_types']   = array( 'post' );
		$GLOBALS['swps_test_post_ids']     = array( 10, 11 );
		$GLOBALS['swps_test_post_objects'] = array(
			10 => $this->post( 10 ),
			11 => $this->post( 11 ),
		);
		$GLOBALS['swps_test_permalinks'] = array(
			10 => 'https://example.com/eligible-post/',
			11 => 'https://example.com/excluded-post/',
		);

		$GLOBALS['swps_test_taxonomies'] = array( 'category' );
		$GLOBALS['swps_test_terms']      = array(
			(object) array( 'term_id' => 20 ),
			(object) array( 'term_id' => 21 ),
		);
		$GLOBALS['swps_test_term_links'] = array(
			20 => 'https://example.com/category/eligible-term/',
			21 => new WP_Error( 'invalid_term_link', 'no link available' ),
		);

		$GLOBALS['swps_test_users'] = array( 7 );

		$urls = SWPS_Sitemap_Manager::get_indexable_urls();

		$this->assertContains( home_url( '/' ), $urls, 'Homepage must be present.' );
		$this->assertContains( 'https://example.com/eligible-post/', $urls, 'Eligible post permalink must be present.' );
		$this->assertNotContains( 'https://example.com/excluded-post/', $urls, 'Excluded post must not be present.' );
		$this->assertContains( 'https://example.com/category/eligible-term/', $urls, 'Eligible term link must be present.' );
		$this->assertContains( 'https://example.com/author/7/', $urls, 'Author URL must be present.' );

		foreach ( $urls as $url ) {
			$this->assertNotInstanceOf( WP_Error::class, $url, 'A WP_Error must never survive into the URL list.' );
		}
	}

	/**
	 * Issue #390: "Resubmit all" lists a custom post type's archive, like
	 * the sitemap, unless the swps_sitemap_post_type_archive filter drops it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_indexable_urls_includes_post_type_archive(): void {
		$GLOBALS['swps_test_post_types']        = array( 'portfolio' );
		$GLOBALS['swps_test_post_type_objects'] = array(
			'portfolio' => (object) array( 'public' => true, 'has_archive' => true ),
		);
		$GLOBALS['swps_test_archive_links']     = array( 'portfolio' => 'https://example.com/portfolio/' );

		$this->assertContains( 'https://example.com/portfolio/', SWPS_Sitemap_Manager::get_indexable_urls() );

		$GLOBALS['swps_test_filters'] = array( 'swps_sitemap_post_type_archive' => false );
		$this->assertNotContains( 'https://example.com/portfolio/', SWPS_Sitemap_Manager::get_indexable_urls() );
	}

	/**
	 * Issue #390: a post type hidden from the sitemap keeps its archive out too.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_indexable_urls_skips_archive_of_hidden_post_type(): void {
		$GLOBALS['swps_test_options']['swps_noindex_portfolio'] = 1;
		$GLOBALS['swps_test_post_types']        = array( 'portfolio' );
		$GLOBALS['swps_test_post_type_objects'] = array(
			'portfolio' => (object) array( 'public' => true, 'has_archive' => true ),
		);
		$GLOBALS['swps_test_archive_links']     = array( 'portfolio' => 'https://example.com/portfolio/' );

		$this->assertNotContains( 'https://example.com/portfolio/', SWPS_Sitemap_Manager::get_indexable_urls() );
	}

	/**
	 * Issue #426: "Resubmit all" leaves out a static front page set to
	 * noindex, as the sitemap does.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_indexable_urls_skips_noindexed_static_front_page(): void {
		$GLOBALS['swps_test_options']      = array(
			'show_on_front' => 'page',
			'page_on_front' => 2,
		);
		$GLOBALS['swps_test_postmeta']     = array( 2 => array( '_swps_robots' => 'noindex, follow' ) );
		$GLOBALS['swps_test_post_types']   = array( 'page' );
		$GLOBALS['swps_test_post_ids']     = array( 2 );
		$GLOBALS['swps_test_post_objects'] = array( 2 => $this->post( 2, 'publish', 'page' ) );
		$GLOBALS['swps_test_permalinks']   = array( 2 => home_url( '/' ) );

		$this->assertNotContains( home_url( '/' ), SWPS_Sitemap_Manager::get_indexable_urls() );
	}

	/**
	 * Issue #426: an indexable static front page is still listed.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_indexable_urls_keeps_indexable_static_front_page(): void {
		$GLOBALS['swps_test_options']      = array(
			'show_on_front' => 'page',
			'page_on_front' => 2,
		);
		$GLOBALS['swps_test_post_types']   = array();
		$GLOBALS['swps_test_post_objects'] = array( 2 => $this->post( 2, 'publish', 'page' ) );

		$this->assertContains( home_url( '/' ), SWPS_Sitemap_Manager::get_indexable_urls() );
	}

	/**
	 * Issue #426: with both Pages and Posts hidden from the sitemap, the
	 * sitemap has no homepage, so "Resubmit all" sends none either.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_get_indexable_urls_skips_homepage_when_pages_and_posts_hidden(): void {
		$GLOBALS['swps_test_options']    = array(
			'show_on_front'             => 'posts',
			'swps_sitemap_exclude_page' => 1,
			'swps_noindex_post'         => 1,
		);
		$GLOBALS['swps_test_post_types'] = array();
		$GLOBALS['swps_test_taxonomies'] = array();

		$this->assertNotContains( home_url( '/' ), SWPS_Sitemap_Manager::get_indexable_urls() );
	}

	public function test_author_sitemap_visible_by_default(): void {
		$this->assertFalse( SWPS_Sitemap_Manager::is_author_sitemap_hidden() );
	}

	public function test_author_sitemap_hidden_when_excluded(): void {
		$GLOBALS['swps_test_options']['swps_sitemap_exclude_author'] = 1;
		$this->assertTrue( SWPS_Sitemap_Manager::is_author_sitemap_hidden() );
	}

	/**
	 * Author archives set to noindex must not be advertised in the sitemap,
	 * matching how noindexed post types and taxonomies are handled.
	 */
	public function test_author_sitemap_hidden_when_authors_noindexed(): void {
		$GLOBALS['swps_test_options']['swps_noindex_author'] = 1;
		$this->assertTrue( SWPS_Sitemap_Manager::is_author_sitemap_hidden() );
	}

	public function test_indexable_urls_omit_authors_when_noindexed(): void {
		$GLOBALS['swps_test_options']['swps_noindex_author'] = 1;
		$GLOBALS['swps_test_post_types'] = array();
		$GLOBALS['swps_test_taxonomies'] = array();
		$GLOBALS['swps_test_users']      = array( 7 );

		$urls = SWPS_Sitemap_Manager::get_indexable_urls();

		$this->assertNotContains( 'https://example.com/author/7/', $urls );
	}

	public function test_author_post_types_default_to_posts(): void {
		$this->assertSame( array( 'post' ), SWPS_Sitemap_Manager::author_post_types() );
	}

	/**
	 * has_published_posts => true counts pages and every public post type,
	 * but an author archive lists posts only (issue #208).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_indexable_urls_pick_authors_by_published_posts_only(): void {
		$GLOBALS['swps_test_post_types'] = array();
		$GLOBALS['swps_test_taxonomies'] = array();
		$GLOBALS['swps_test_users']      = array( 7 );
		$GLOBALS['swps_test_users_args'] = array();

		SWPS_Sitemap_Manager::get_indexable_urls();

		$this->assertCount( 1, $GLOBALS['swps_test_users_args'] );
		$this->assertSame( array( 'post' ), $GLOBALS['swps_test_users_args'][0]['has_published_posts'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_author_post_types_filter_widens_the_list(): void {
		$GLOBALS['swps_test_filters'] = array( 'swps_author_sitemap_post_types' => array( 'post', 'podcast', '' ) );
		$this->assertSame( array( 'post', 'podcast' ), SWPS_Sitemap_Manager::author_post_types() );
	}

	/**
	 * An empty list would make WP_User_Query match no users at all, so fall
	 * back to posts.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_author_post_types_filter_cannot_empty_the_list(): void {
		$GLOBALS['swps_test_filters'] = array( 'swps_author_sitemap_post_types' => array() );
		$this->assertSame( array( 'post' ), SWPS_Sitemap_Manager::author_post_types() );
	}
}
