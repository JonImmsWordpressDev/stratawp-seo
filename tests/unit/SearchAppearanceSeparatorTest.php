<?php
// tests/unit/SearchAppearanceSeparatorTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';

final class SearchAppearanceSeparatorTest extends TestCase {

	public function test_doubled_separator_from_empty_variable_collapses(): void {
		$this->assertSame( 'About - Example Site', SWPS_Search_Appearance::collapse_separators( 'About -  - Example Site', '-' ) );
	}

	public function test_leading_separator_from_empty_title_is_removed(): void {
		$this->assertSame( 'Example Site', SWPS_Search_Appearance::collapse_separators( ' - Example Site', '-' ) );
	}

	public function test_trailing_separator_is_removed(): void {
		$this->assertSame( 'About', SWPS_Search_Appearance::collapse_separators( 'About - ', '-' ) );
	}

	public function test_regex_metacharacter_separator(): void {
		$this->assertSame( 'About | Example Site', SWPS_Search_Appearance::collapse_separators( '| About |  |  | Example Site |', '|' ) );
	}

	public function test_entity_separator(): void {
		$this->assertSame( 'About &raquo; Site', SWPS_Search_Appearance::collapse_separators( 'About &raquo; &raquo; Site', '&raquo;' ) );
	}

	public function test_separator_characters_inside_words_are_kept(): void {
		$this->assertSame( 'C++ Tips + Site', SWPS_Search_Appearance::collapse_separators( 'C++ Tips + Site', '+' ) );
		$this->assertSame( 'Wi-Fi Setup - Site', SWPS_Search_Appearance::collapse_separators( 'Wi-Fi Setup - Site', '-' ) );
		$this->assertSame( 'Rock-', SWPS_Search_Appearance::collapse_separators( 'Rock-', '-' ) );
	}

	public function test_only_separators_gives_empty_string(): void {
		$this->assertSame( '', SWPS_Search_Appearance::collapse_separators( ' -  - ', '-' ) );
	}

	public function test_text_without_empty_variables_is_unchanged(): void {
		$this->assertSame( 'About - Example Site', SWPS_Search_Appearance::collapse_separators( 'About - Example Site', '-' ) );
	}
}
