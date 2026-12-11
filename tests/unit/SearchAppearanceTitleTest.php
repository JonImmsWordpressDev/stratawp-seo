<?php
// tests/unit/SearchAppearanceTitleTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';

final class SearchAppearanceTitleTest extends TestCase {

	public function test_empty_meta_title_leaves_parts_untouched(): void {
		$parts = array( 'title' => 'Blog', 'site' => 'JonImms' );
		$this->assertSame( $parts, SWPS_Search_Appearance::apply_posts_page_title( $parts, '' ) );
	}

	public function test_whitespace_only_meta_title_leaves_parts_untouched(): void {
		$parts = array( 'title' => 'Blog', 'site' => 'JonImms' );
		$this->assertSame( $parts, SWPS_Search_Appearance::apply_posts_page_title( $parts, "  \n\t " ) );
	}

	public function test_meta_title_replaces_title_and_drops_site_suffix(): void {
		$parts  = array( 'title' => 'Blog', 'site' => 'JonImms', 'tagline' => 'Dev blog' );
		$result = SWPS_Search_Appearance::apply_posts_page_title( $parts, 'WordPress Development Blog' );

		$this->assertSame( 'WordPress Development Blog', $result['title'] );
		$this->assertArrayNotHasKey( 'site', $result, 'site suffix must be dropped: the stored title is complete' );
		$this->assertArrayNotHasKey( 'tagline', $result );
	}

	public function test_meta_title_is_trimmed(): void {
		$result = SWPS_Search_Appearance::apply_posts_page_title( array( 'title' => 'Blog' ), '  Padded Title  ' );
		$this->assertSame( 'Padded Title', $result['title'] );
	}

	public function test_unrelated_parts_are_preserved(): void {
		$parts  = array( 'title' => 'Blog', 'page' => 'Page 2', 'site' => 'JonImms' );
		$result = SWPS_Search_Appearance::apply_posts_page_title( $parts, 'Custom' );

		$this->assertSame( 'Page 2', $result['page'], 'pagination part must survive so page 2+ titles stay distinct' );
	}

	public function test_template_with_page_var_drops_core_page_part(): void {
		$parts  = array( 'title' => 'News Archives Page 2 - Example Site', 'page' => 'Page 2' );
		$result = SWPS_Search_Appearance::drop_core_page_part( $parts, '%%term_title%% Archives %%page%% %%sep%% %%sitename%%' );

		$this->assertArrayNotHasKey( 'page', $result, 'the template prints the page number, core must not add it again' );
		$this->assertSame( 1, substr_count( implode( ' - ', $result ), 'Page 2' ) );
	}

	public function test_legacy_page_vars_also_drop_core_page_part(): void {
		$parts = array( 'title' => 'News', 'page' => 'Page 2' );

		$this->assertArrayNotHasKey( 'page', SWPS_Search_Appearance::drop_core_page_part( $parts, '%%term_title%% %%pagenumber%%' ) );
	}

	public function test_template_without_page_var_keeps_core_page_part(): void {
		$parts = array( 'title' => 'News - Example Site', 'page' => 'Page 2' );

		$this->assertSame( $parts, SWPS_Search_Appearance::drop_core_page_part( $parts, '%%term_title%% %%sep%% %%sitename%%' ) );
	}
}
