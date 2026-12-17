<?php
/**
 * Password-protected posts must not leak their body through the Search
 * Appearance %%excerpt%% variable (#222).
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
class SearchAppearanceProtectedExcerptTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/protected-excerpt/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		$GLOBALS['swps_protected_excerpt'] = array(
			'post'    => (object) array(
				'ID'            => 7,
				'post_title'    => 'Members only',
				'post_excerpt'  => '',
				'post_content'  => '<p>The launch date is March 3.</p>',
				'post_author'   => 1,
				'post_password' => '',
			),
			'options' => array( 'swps_title_separator' => '|' ),
		);
	}

	private function protect( string $excerpt = '' ): void {
		$GLOBALS['swps_protected_excerpt']['post']->post_password = 'secret';
		$GLOBALS['swps_protected_excerpt']['post']->post_excerpt  = $excerpt;
	}

	private function meta_description(): string {
		$sa = ( new ReflectionClass( SWPS_Search_Appearance::class ) )->newInstanceWithoutConstructor();
		ob_start();
		$sa->output_meta_description();
		return (string) ob_get_clean();
	}

	public function test_public_post_description_uses_the_excerpt(): void {
		$this->assertStringContainsString( 'content="The launch date is March 3."', $this->meta_description() );
		$this->assertSame( 'The launch date is March 3.', SWPS_Search_Appearance::resolve_variables( '%%excerpt%%' ) );
	}

	public function test_protected_post_prints_no_default_description(): void {
		$this->protect();

		$this->assertSame( '', $this->meta_description() );
	}

	public function test_protected_post_hides_a_manual_excerpt_too(): void {
		$this->protect( 'Hand written teaser.' );

		$this->assertSame( '', SWPS_Search_Appearance::resolve_variables( '%%excerpt%%' ) );
		$this->assertSame( '', $this->meta_description() );
	}

	public function test_protected_post_keeps_the_other_variables(): void {
		$this->protect();
		$GLOBALS['swps_protected_excerpt']['options']['swps_desc_template_post'] = '%%title%% %%sep%% %%excerpt%%';

		$this->assertSame( 'Members only', SWPS_Search_Appearance::resolve_variables( '%%title%% %%sep%% %%excerpt%%' ) );
		$this->assertStringContainsString( 'content="Members only"', $this->meta_description() );
	}
}
