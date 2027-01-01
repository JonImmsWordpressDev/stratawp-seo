<?php
/**
 * A singular post prints one meta description tag between the Meta Editor
 * and Search Appearance, also when a theme filter supplies a fallback for
 * posts without their own SEO description (#239), and keeps printing a
 * stored description when the Meta Editor is turned off (#434).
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
class SingleMetaDescriptionTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/single-meta-description/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
		require_once __DIR__ . '/../../includes/class-author-profile.php';
		$GLOBALS['swps_single_meta_desc'] = array(
			'post'    => (object) array(
				'ID'            => 7,
				'post_title'    => 'Hello world',
				'post_excerpt'  => 'A short excerpt.',
				'post_content'  => '<p>Body.</p>',
				'post_author'   => 1,
				'post_password' => '',
			),
			'meta'    => array(),
			'options' => array(),
			'filters' => array(),
		);
	}

	/**
	 * Run both wp_head callbacks that print a meta description (priority 2)
	 * and return the description tags they printed.
	 *
	 * @return string[]
	 */
	private function description_tags(): array {
		$editor = ( new ReflectionClass( SWPS_Meta_Editor::class ) )->newInstanceWithoutConstructor();
		$search = ( new ReflectionClass( SWPS_Search_Appearance::class ) )->newInstanceWithoutConstructor();
		ob_start();
		$editor->output_meta_tags();
		$search->output_meta_description();
		$html = (string) ob_get_clean();
		preg_match_all( '/<meta name="description" content="[^"]*" \/>/', $html, $matches );
		return $matches[0];
	}

	private function add_fallback_filter(): void {
		$GLOBALS['swps_single_meta_desc']['filters']['swps_meta_description'][] = static function ( $desc ) {
			return '' !== $desc ? $desc : 'Theme fallback description.';
		};
	}

	public function test_no_stored_description_prints_the_template_once(): void {
		$this->assertSame(
			array( '<meta name="description" content="A short excerpt." />' ),
			$this->description_tags()
		);
	}

	public function test_fallback_filter_without_stored_description_prints_one_tag(): void {
		$this->add_fallback_filter();
		$GLOBALS['swps_single_meta_desc']['post']->post_excerpt = '';
		$GLOBALS['swps_single_meta_desc']['post']->post_content = '';

		$this->assertSame(
			array( '<meta name="description" content="Theme fallback description." />' ),
			$this->description_tags()
		);
	}

	public function test_fallback_filter_with_an_excerpt_prints_one_tag(): void {
		$this->add_fallback_filter();

		$this->assertCount( 1, $this->description_tags() );
	}

	public function test_stored_description_prints_once_from_the_meta_editor(): void {
		$this->add_fallback_filter();
		$GLOBALS['swps_single_meta_desc']['meta']['_swps_meta_description'] = 'Stored SEO description.';

		$this->assertSame(
			array( '<meta name="description" content="Stored SEO description." />' ),
			$this->description_tags()
		);
	}

	/**
	 * With the Meta Editor off its constructor returns before hooking
	 * output_meta_tags, so only Search Appearance runs on wp_head.
	 */
	private function description_tags_with_meta_editor_off(): array {
		$GLOBALS['swps_single_meta_desc']['options']['swps_meta_editor_enabled'] = 0;
		$search = ( new ReflectionClass( SWPS_Search_Appearance::class ) )->newInstanceWithoutConstructor();
		ob_start();
		$search->output_meta_description();
		$html = (string) ob_get_clean();
		preg_match_all( '/<meta name="description" content="[^"]*" \/>/', $html, $matches );
		return $matches[0];
	}

	public function test_stored_description_prints_with_the_meta_editor_off(): void {
		$GLOBALS['swps_single_meta_desc']['meta']['_swps_meta_description'] = 'Stored SEO description.';

		$this->assertSame(
			array( '<meta name="description" content="Stored SEO description." />' ),
			$this->description_tags_with_meta_editor_off()
		);
	}

	public function test_stored_description_goes_through_the_filter_with_the_meta_editor_off(): void {
		$GLOBALS['swps_single_meta_desc']['meta']['_swps_meta_description']     = 'Stored SEO description.';
		$GLOBALS['swps_single_meta_desc']['filters']['swps_meta_description'][] = static function ( $desc, $post_id ) {
			return $desc . ' (post ' . $post_id . ')';
		};

		$this->assertSame(
			array( '<meta name="description" content="Stored SEO description. (post 7)" />' ),
			$this->description_tags_with_meta_editor_off()
		);
	}

	public function test_no_stored_description_prints_the_template_with_the_meta_editor_off(): void {
		$this->assertSame(
			array( '<meta name="description" content="A short excerpt." />' ),
			$this->description_tags_with_meta_editor_off()
		);
	}
}
