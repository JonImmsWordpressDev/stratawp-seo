<?php
/**
 * Term "Meta Title" on category, tag and taxonomy archives (#189).
 *
 * Each test runs in a separate process because the stubs replace WordPress
 * functions that other suite files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SearchAppearanceTermTitleTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/term-title/stubs.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		$GLOBALS['swps_term_title'] = array(
			'term'      => (object) array(
				'term_id'  => 3,
				'name'     => 'News',
				'taxonomy' => 'category',
			),
			'term_meta' => array(),
			'options'   => array(),
		);
	}

	private function title( array $parts ): string {
		$sa = ( new ReflectionClass( SWPS_Search_Appearance::class ) )->newInstanceWithoutConstructor();
		return implode( ' - ', $sa->filter_title_parts( $parts ) );
	}

	public function test_term_meta_title_replaces_the_template(): void {
		$GLOBALS['swps_term_title']['term_meta']['_swps_meta_title'] = 'Company News and Press Releases';

		$this->assertSame(
			'Company News and Press Releases',
			$this->title( array( 'title' => 'News', 'site' => 'Example Site' ) )
		);
	}

	public function test_empty_term_meta_title_keeps_the_template(): void {
		$GLOBALS['swps_term_title']['term_meta']['_swps_meta_title'] = '  ';

		$this->assertSame(
			'News Archives - Example Site',
			$this->title( array( 'title' => 'News', 'site' => 'Example Site' ) )
		);
	}

	public function test_term_meta_title_keeps_the_page_part(): void {
		$GLOBALS['swps_term_title']['term_meta']['_swps_meta_title'] = 'Company News';

		$this->assertSame(
			'Company News - Page 2',
			$this->title( array( 'title' => 'News', 'page' => 'Page 2', 'site' => 'Example Site' ) )
		);
	}
}
