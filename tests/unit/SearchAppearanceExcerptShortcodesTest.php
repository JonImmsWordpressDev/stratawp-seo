<?php
/**
 * The %%excerpt%% fallback built from the post body leaves out shortcodes,
 * as core's excerpt does, so descriptions never print [caption] or form
 * shortcodes as text (#289).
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
class SearchAppearanceExcerptShortcodesTest extends TestCase {

	private const CONTENT = "[caption id=\"attachment_42\" align=\"alignnone\" width=\"800\"]<img src=\"https://example.com/latte.jpg\" alt=\"\" /> Our flat white[/caption]\n\n"
		. "We roast every bean in house, six days a week.\n\n"
		. '[contact-form-7 id="12" title="Contact form 1"]';

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/protected-excerpt/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		$GLOBALS['shortcode_tags']         = array(
			'caption'        => '__return_empty_string',
			'gallery'        => '__return_empty_string',
			'contact-form-7' => '__return_empty_string',
		);
		$GLOBALS['swps_protected_excerpt'] = array(
			'post'    => (object) array(
				'ID'            => 7,
				'post_title'    => 'Our coffee',
				'post_excerpt'  => '',
				'post_content'  => self::CONTENT,
				'post_author'   => 1,
				'post_password' => '',
			),
			'options' => array( 'swps_title_separator' => '|' ),
		);
	}

	public function test_content_as_text_drops_registered_shortcodes(): void {
		$this->assertSame(
			'We roast every bean in house, six days a week.',
			SWPS_Hooks::content_as_text( self::CONTENT )
		);
	}

	public function test_content_as_text_keeps_unregistered_brackets(): void {
		$this->assertSame( 'Prices [from $4] today.', SWPS_Hooks::content_as_text( '<p>Prices [from $4] today.</p>' ) );
	}

	public function test_excerpt_variable_has_no_shortcodes(): void {
		$this->assertSame(
			'We roast every bean in house, six days a week.',
			SWPS_Search_Appearance::resolve_variables( '%%excerpt%%' )
		);
	}

	public function test_manual_excerpt_is_used_as_written(): void {
		$GLOBALS['swps_protected_excerpt']['post']->post_excerpt = 'Hand written teaser.';

		$this->assertSame( 'Hand written teaser.', SWPS_Search_Appearance::resolve_variables( '%%excerpt%%' ) );
	}
}
