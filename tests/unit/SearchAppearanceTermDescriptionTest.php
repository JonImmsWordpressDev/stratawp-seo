<?php
// tests/unit/SearchAppearanceTermDescriptionTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';

final class SearchAppearanceTermDescriptionTest extends TestCase {

	public function test_meta_description_wins_over_term_description(): void {
		$this->assertSame(
			'Custom SEO description set on the term edit screen.',
			SWPS_Search_Appearance::term_description(
				'Custom SEO description set on the term edit screen.',
				'All the latest company news and announcements from our team.'
			),
			'the explicit per-term SEO value must not be hidden by the category description'
		);
	}

	public function test_term_description_is_the_fallback(): void {
		$this->assertSame(
			'All the latest company news and announcements from our team.',
			SWPS_Search_Appearance::term_description( '', 'All the latest company news and announcements from our team.' )
		);
	}

	public function test_whitespace_only_meta_description_falls_back(): void {
		$this->assertSame( 'Term description', SWPS_Search_Appearance::term_description( "  \n\t ", 'Term description' ) );
	}

	public function test_meta_description_is_trimmed(): void {
		$this->assertSame( 'Padded', SWPS_Search_Appearance::term_description( '  Padded  ', 'Term description' ) );
	}

	public function test_both_empty_gives_empty(): void {
		$this->assertSame( '', SWPS_Search_Appearance::term_description( '', '' ) );
	}
}
