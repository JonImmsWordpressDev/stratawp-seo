<?php
/**
 * og:locale and article date helpers (#321).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class MetaEditorOgExtrasTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/og-url/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
	}

	public function test_locale_with_territory_is_kept(): void {
		$this->assertSame( 'en_US', SWPS_Meta_Editor::og_locale_value( 'en_US' ) );
		$this->assertSame( 'de_DE', SWPS_Meta_Editor::og_locale_value( 'de_DE' ) );
	}

	public function test_locale_variant_suffix_is_dropped(): void {
		$this->assertSame( 'de_DE', SWPS_Meta_Editor::og_locale_value( 'de_DE_formal' ) );
		$this->assertSame( 'pt_PT', SWPS_Meta_Editor::og_locale_value( 'pt_PT_ao90' ) );
		$this->assertSame( 'de_CH', SWPS_Meta_Editor::og_locale_value( 'de_CH_informal' ) );
	}

	public function test_language_only_locale_is_kept(): void {
		$this->assertSame( 'ca', SWPS_Meta_Editor::og_locale_value( 'ca' ) );
		$this->assertSame( 'fil', SWPS_Meta_Editor::og_locale_value( 'fil' ) );
	}

	public function test_unusable_locale_is_empty(): void {
		$this->assertSame( '', SWPS_Meta_Editor::og_locale_value( '' ) );
		$this->assertSame( '', SWPS_Meta_Editor::og_locale_value( 'EN' ) );
	}

	public function test_modified_is_printed_when_it_differs(): void {
		$this->assertSame(
			array(
				'article:published_time' => '2026-01-02T03:04:05+00:00',
				'article:modified_time'  => '2026-02-01T00:00:00+00:00',
			),
			SWPS_Meta_Editor::article_time_tags( '2026-01-02T03:04:05+00:00', '2026-02-01T00:00:00+00:00' )
		);
	}

	public function test_modified_is_left_out_when_it_is_the_same_moment(): void {
		$this->assertSame(
			array( 'article:published_time' => '2026-01-02T03:04:05+00:00' ),
			SWPS_Meta_Editor::article_time_tags( '2026-01-02T03:04:05+00:00', '2026-01-02T04:04:05+01:00' )
		);
	}

	public function test_no_published_date_prints_nothing(): void {
		$this->assertSame( array(), SWPS_Meta_Editor::article_time_tags( '', '2026-02-01T00:00:00+00:00' ) );
	}
}
