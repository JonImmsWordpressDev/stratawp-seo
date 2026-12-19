<?php
/**
 * og:description and twitter:description match the meta description when no
 * social description is stored: same Search Appearance template, same
 * swps_meta_description filter, tags stripped (#236).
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
class MetaEditorSocialDescriptionTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/social-description/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
		$GLOBALS['swps_social_desc'] = array(
			'post'    => (object) array(
				'ID'            => 7,
				'post_title'    => 'Hello World',
				'post_excerpt'  => 'Manual <em>excerpt</em> text',
				'post_content'  => '<p>Body text.</p>',
				'post_author'   => 1,
				'post_password' => '',
			),
			'meta'    => array(),
			'options' => array( 'swps_title_separator' => '|' ),
			'filters' => array(),
		);
	}

	private function meta_description(): string {
		$sa = ( new ReflectionClass( SWPS_Search_Appearance::class ) )->newInstanceWithoutConstructor();
		ob_start();
		$sa->output_meta_description();
		$html = (string) ob_get_clean();
		return preg_match( '/content="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
	}

	public function test_template_and_filter_reach_social_tags(): void {
		$GLOBALS['swps_social_desc']['options']['swps_desc_template_post'] = 'Read %%title%% on %%sitename%%';
		$GLOBALS['swps_social_desc']['filters']['swps_meta_description'][] = static fn( $d ) => $d . ' (filtered)';

		$this->assertSame( 'Read Hello World on Example Site (filtered)', SWPS_Meta_Editor::social_description( 7 ) );
		$this->assertSame( $this->meta_description(), SWPS_Meta_Editor::social_description( 7 ) );
	}

	public function test_default_template_uses_the_excerpt_without_tags(): void {
		$this->assertSame( 'Manual excerpt text', SWPS_Meta_Editor::social_description( 7 ) );
		$this->assertSame( $this->meta_description(), SWPS_Meta_Editor::social_description( 7 ) );
	}

	public function test_stored_seo_description_is_filtered_like_the_meta_tag(): void {
		$GLOBALS['swps_social_desc']['meta']['_swps_meta_description']   = 'Stored SEO description.';
		$GLOBALS['swps_social_desc']['filters']['swps_meta_description'][] = static fn( $d ) => $d . ' (filtered)';

		$this->assertSame( 'Stored SEO description. (filtered)', SWPS_Meta_Editor::social_description( 7 ) );
	}

	public function test_stored_social_description_wins(): void {
		$GLOBALS['swps_social_desc']['meta']['_swps_social_description']  = 'Shared %%title%%';
		$GLOBALS['swps_social_desc']['meta']['_swps_meta_description']    = 'Stored SEO description.';
		$GLOBALS['swps_social_desc']['options']['swps_desc_template_post'] = 'Read %%title%%';
		$GLOBALS['swps_social_desc']['filters']['swps_meta_description'][] = static fn( $d ) => $d . ' (filtered)';

		$this->assertSame( 'Shared Hello World', SWPS_Meta_Editor::social_description( 7 ) );
	}

	public function test_protected_post_gets_no_excerpt(): void {
		$GLOBALS['swps_social_desc']['post']->post_password = 'secret';

		$this->assertSame( '', SWPS_Meta_Editor::social_description( 7 ) );
	}
}
