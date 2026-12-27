<?php
/**
 * Tests for the term slug-change redirect: renaming a category or tag's slug
 * (or moving it under another parent) redirects its old archive URL, and the
 * old URLs of its child terms (issue #371).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

class RedirectTermSlugChangeTest extends TestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_renamed_term_gets_one_redirect(): void {
		$manager = self::manager();
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/news/';

		$manager->note_term_link( 7, 'category' );
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/company-news/';
		$manager->detect_term_slug_change( 7, 70, 'category' );

		$this->assertSame( array( array( '/category/news/', '/category/company-news/' ) ), $manager->added );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_unchanged_slug_adds_no_redirect(): void {
		$manager = self::manager();
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/news/';

		$manager->note_term_link( 7, 'category' );
		$manager->detect_term_slug_change( 7, 70, 'category' );

		$this->assertSame( array(), $manager->added );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_created_term_adds_no_redirect(): void {
		$manager = self::manager();
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/news/';

		// edited_term without a preceding edit_terms (nothing was noted).
		$manager->detect_term_slug_change( 7, 70, 'category' );

		$this->assertSame( array(), $manager->added );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_private_taxonomy_term_is_ignored(): void {
		$manager = self::manager();
		$GLOBALS['swps_test_private_taxonomies']['nav_menu'] = true;
		$GLOBALS['swps_test_term_links'][7]                  = 'https://example.com/?nav_menu=main';

		$manager->note_term_link( 7, 'nav_menu' );
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/?nav_menu=primary';
		$manager->detect_term_slug_change( 7, 70, 'nav_menu' );

		$this->assertSame( array(), $manager->added );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_renamed_parent_redirects_child_terms(): void {
		$manager = self::manager();
		$GLOBALS['swps_test_hierarchical']['category'] = true;
		$GLOBALS['swps_test_term_children'][7]         = array( 8, 9 );
		$GLOBALS['swps_test_term_links'][7]            = 'https://example.com/category/news/';

		$manager->note_term_link( 7, 'category' );
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/company-news/';
		$GLOBALS['swps_test_term_links'][8] = 'https://example.com/category/company-news/press/';
		$GLOBALS['swps_test_term_links'][9] = 'https://example.com/category/company-news/press/2026/';
		$manager->detect_term_slug_change( 7, 70, 'category' );

		$this->assertSame(
			array(
				array( '/category/news/', '/category/company-news/' ),
				array( '/category/news/press/', '/category/company-news/press/' ),
				array( '/category/news/press/2026/', '/category/company-news/press/2026/' ),
			),
			$manager->added
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flat_taxonomy_does_not_look_for_children(): void {
		$manager = self::manager();
		$GLOBALS['swps_test_term_children'][7] = array( 8 );
		$GLOBALS['swps_test_term_links'][7]    = 'https://example.com/tag/wp/';

		$manager->note_term_link( 7, 'post_tag' );
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/tag/wordpress/';
		$GLOBALS['swps_test_term_links'][8] = 'https://example.com/tag/wordpress/other/';
		$manager->detect_term_slug_change( 7, 70, 'post_tag' );

		$this->assertSame( array( array( '/tag/wp/', '/tag/wordpress/' ) ), $manager->added );
	}

	/**
	 * A redirect manager that records slug-change redirects instead of
	 * writing them to the database.
	 */
	private static function manager(): object {
		self::stub_wordpress();

		return new class() extends SWPS_Redirect_Manager {
			/** @var array<int, array{0: string, 1: string}> */
			public array $added = array();

			public function __construct() {}

			protected function add_slug_change_redirect( string $old_path, string $new_path ): void {
				$this->added[] = array( $old_path, $new_path );
			}
		};
	}

	/** Stubs for a separate process, where no other test file has defined them. */
	private static function stub_wordpress(): void {
		if ( ! function_exists( 'get_taxonomy' ) ) {
			function get_taxonomy( $taxonomy ) {
				return (object) array(
					'name'   => $taxonomy,
					'public' => empty( $GLOBALS['swps_test_private_taxonomies'][ $taxonomy ] ),
				);
			}
		}
		if ( ! function_exists( 'get_term_link' ) ) {
			function get_term_link( $term, $taxonomy = '' ) {
				return $GLOBALS['swps_test_term_links'][ (int) $term ] ?? new WP_Error( 'invalid_term', 'Empty Term.' );
			}
		}
		if ( ! function_exists( 'is_taxonomy_hierarchical' ) ) {
			function is_taxonomy_hierarchical( $taxonomy ) {
				return ! empty( $GLOBALS['swps_test_hierarchical'][ $taxonomy ] );
			}
		}
		if ( ! function_exists( 'get_term_children' ) ) {
			function get_term_children( $term_id, $taxonomy ) {
				return $GLOBALS['swps_test_term_children'][ $term_id ] ?? array();
			}
		}

		require_once __DIR__ . '/../../includes/class-redirect-manager.php';

		$GLOBALS['swps_test_term_links']          = array();
		$GLOBALS['swps_test_term_children']       = array();
		$GLOBALS['swps_test_hierarchical']        = array();
		$GLOBALS['swps_test_private_taxonomies'] = array();
	}
}
