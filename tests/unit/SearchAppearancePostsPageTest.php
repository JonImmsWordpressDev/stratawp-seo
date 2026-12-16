<?php
/**
 * Posts page Robots Meta and Canonical URL on the front end (#204).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';

final class SearchAppearancePostsPageTest extends TestCase {

	public function test_own_noindex_is_applied(): void {
		$this->assertSame( array( 'noindex', 'follow' ), SWPS_Search_Appearance::posts_page_directives( 'noindex, follow', false ) );
		$this->assertSame( array( 'noindex', 'nofollow' ), SWPS_Search_Appearance::posts_page_directives( 'noindex, nofollow', true ) );
	}

	public function test_default_adds_nothing(): void {
		$this->assertSame( array(), SWPS_Search_Appearance::posts_page_directives( '', false ) );
		$this->assertSame( array(), SWPS_Search_Appearance::posts_page_directives( 'index, follow', false ) );
	}

	public function test_page_type_noindex_applies_like_singular(): void {
		$this->assertSame( array( 'noindex', 'follow' ), SWPS_Search_Appearance::posts_page_directives( '', true ) );
		$this->assertSame( array( 'noindex', 'follow' ), SWPS_Search_Appearance::posts_page_directives( 'index, follow', true ) );
		// "index, nofollow" must not switch off the page-type noindex.
		$this->assertSame( array( 'nofollow', 'noindex' ), SWPS_Search_Appearance::posts_page_directives( 'index, nofollow', true ) );
	}

	public function test_canonical_field_wins_over_permalink(): void {
		$this->assertSame( 'https://example.com/articles/', SWPS_Search_Appearance::posts_page_url( 'https://example.com/blog/', 'https://example.com/articles/' ) );
		$this->assertSame( 'https://example.com/blog/', SWPS_Search_Appearance::posts_page_url( 'https://example.com/blog/', '' ) );
		$this->assertSame( 'https://example.com/blog/', SWPS_Search_Appearance::posts_page_url( 'https://example.com/blog/', '  ' ) );
	}
}
