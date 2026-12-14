<?php
/**
 * og:url follows the post's custom canonical URL (#197).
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
class MetaEditorOgUrlTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/og-url/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
		$GLOBALS['swps_og_url_meta'] = array();
	}

	public function test_permalink_without_custom_canonical(): void {
		$this->assertSame( 'https://example.com/hello-world/', SWPS_Meta_Editor::og_url( 7 ) );
	}

	public function test_custom_canonical_wins(): void {
		$GLOBALS['swps_og_url_meta'][7]['_swps_canonical_url'] = 'https://other.example/original/';

		$this->assertSame( 'https://other.example/original/', SWPS_Meta_Editor::og_url( 7 ) );
	}
}
