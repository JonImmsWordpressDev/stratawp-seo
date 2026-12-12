<?php
/**
 * Per-post titles and descriptions holding template variables (#199).
 *
 * Yoast and Rank Math store per-post overrides like
 * "%%title%% %%sep%% %%sitename%%"; the migration copies them, so the Meta
 * Editor must resolve them instead of printing them literally. Each test runs
 * in a separate process because the stubs replace WordPress functions that
 * other suite files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class MetaEditorTemplateVarsTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/post-title-vars/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
		$GLOBALS['swps_post_vars'] = array( 'post_meta' => array() );
	}

	private function editor(): SWPS_Meta_Editor {
		return ( new ReflectionClass( SWPS_Meta_Editor::class ) )->newInstanceWithoutConstructor();
	}

	public function test_yoast_title_template_is_resolved(): void {
		$GLOBALS['swps_post_vars']['post_meta']['_swps_meta_title'] = '%%title%% %%sep%% %%sitename%%';

		$this->assertSame( 'Hello World | Example Site', $this->editor()->filter_document_title( 'Core Title' ) );
		$this->assertSame(
			array( 'title' => 'Hello World | Example Site' ),
			$this->editor()->filter_title_parts( array( 'title' => 'Hello World', 'site' => 'Example Site' ) )
		);
	}

	public function test_plain_title_is_untouched(): void {
		$GLOBALS['swps_post_vars']['post_meta']['_swps_meta_title'] = 'Save 20% | 100% Hand Written';

		$this->assertSame( 'Save 20% | 100% Hand Written', $this->editor()->filter_document_title( 'Core Title' ) );
	}

	public function test_description_variables_are_resolved(): void {
		$this->assertSame( 'A short excerpt.', SWPS_Meta_Editor::resolve_vars( '%%excerpt%%' ) );
		$this->assertSame( 'No variables here.', SWPS_Meta_Editor::resolve_vars( 'No variables here.' ) );
	}
}
