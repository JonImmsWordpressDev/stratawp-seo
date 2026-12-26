<?php
/**
 * Tests for SWPS_Redirect_Manager::slug_change_paths(), which turns the
 * before and after permalinks of a renamed post into a redirect pair.
 *
 * Pure-PHP, no WordPress. detect_slug_change() passes it
 * get_permalink( $post_before ), which still carries the old slug, so the
 * old path is the real old URL rather than a string replacement of the
 * new one (issue #180).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-redirect-manager.php';

class RedirectSlugChangeTest extends TestCase {

	public function test_plain_slug_change(): void {
		$this->assertSame(
			array( '/old/', '/new/' ),
			SWPS_Redirect_Manager::slug_change_paths( 'https://example.com/old/', 'https://example.com/new/' )
		);
	}

	public function test_new_slug_that_matches_the_category_keeps_the_category(): void {
		// Post in category "wordpress", slug changed from "seo" to "wordpress".
		$this->assertSame(
			array( '/wordpress/seo/', '/wordpress/wordpress/' ),
			SWPS_Redirect_Manager::slug_change_paths( 'https://example.com/wordpress/seo/', 'https://example.com/wordpress/wordpress/' )
		);
	}

	public function test_new_slug_inside_the_parent_slug_keeps_the_parent(): void {
		// Child page of "services", slug changed from "web" to "service".
		$this->assertSame(
			array( '/services/web/', '/services/service/' ),
			SWPS_Redirect_Manager::slug_change_paths( 'https://example.com/services/web/', 'https://example.com/services/service/' )
		);
	}

	public function test_subdirectory_install_keeps_the_subdirectory(): void {
		$this->assertSame(
			array( '/blog/old-post/', '/blog/new-post/' ),
			SWPS_Redirect_Manager::slug_change_paths( 'https://example.com/blog/old-post/', 'https://example.com/blog/new-post/' )
		);
	}

	public function test_same_path_needs_no_redirect(): void {
		$this->assertNull( SWPS_Redirect_Manager::slug_change_paths( 'https://example.com/same/', 'https://example.com/same/' ) );
	}

	public function test_missing_permalink_needs_no_redirect(): void {
		// get_permalink() returns false, cast to '' by the caller.
		$this->assertNull( SWPS_Redirect_Manager::slug_change_paths( '', 'https://example.com/new/' ) );
		$this->assertNull( SWPS_Redirect_Manager::slug_change_paths( 'https://example.com/old/', '' ) );
	}

	public function test_descendant_of_a_moved_page_keeps_its_own_path(): void {
		// "team" moved from /services/ to /about/: its child "jon" moved with it.
		$this->assertSame(
			'/services/team/jon/',
			SWPS_Redirect_Manager::descendant_old_path( '/services/team/', '/about/team/', '/about/team/jon/' )
		);
	}

	public function test_descendant_of_a_renamed_parent_two_levels_down(): void {
		$this->assertSame(
			'/about/team/jon/',
			SWPS_Redirect_Manager::descendant_old_path( '/about/', '/about-us/', '/about-us/team/jon/' )
		);
	}

	public function test_descendant_without_trailing_slashes(): void {
		$this->assertSame(
			'/about/team',
			SWPS_Redirect_Manager::descendant_old_path( '/about', '/about-us', '/about-us/team' )
		);
	}

	public function test_path_that_only_shares_a_prefix_is_not_a_descendant(): void {
		// /about-usual/ is not under /about-us/.
		$this->assertNull( SWPS_Redirect_Manager::descendant_old_path( '/about/', '/about-us/', '/about-usual/team/' ) );
	}

	public function test_the_parent_itself_is_not_a_descendant(): void {
		$this->assertNull( SWPS_Redirect_Manager::descendant_old_path( '/about/', '/about-us/', '/about-us/' ) );
	}

	public function test_unchanged_parent_path_needs_no_descendant_redirect(): void {
		$this->assertNull( SWPS_Redirect_Manager::descendant_old_path( '/about/', '/about/', '/about/team/' ) );
	}
}
