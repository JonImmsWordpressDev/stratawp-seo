<?php
/**
 * The Search Appearance form and the front end share one default title
 * template per context, so saving the form once leaves titles alone (#436).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';

final class SearchAppearanceTitleDefaultsTest extends TestCase {

	public function test_category_keeps_archives(): void {
		$this->assertSame( '%%title%% Archives %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( 'category' ) );
	}

	public function test_context_defaults(): void {
		$this->assertSame( '%%sitename%%', SWPS_Search_Appearance::default_title_template( 'homepage' ) );
		$this->assertSame( '%%title%% %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( 'home' ) );
		$this->assertSame( '%%author%% %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( 'author' ) );
		$this->assertSame( '%%title%% %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( 'date' ) );
		$this->assertSame( 'Search: %%searchphrase%% %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( 'search' ) );
		$this->assertSame( 'Page Not Found %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( '404' ) );
		$this->assertSame( '%%pt_plural%% %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( 'book_archive' ) );
	}

	public function test_post_types_and_other_taxonomies_use_the_generic_default(): void {
		foreach ( array( 'post', 'page', 'product', 'post_tag', 'genre' ) as $context ) {
			$this->assertSame( '%%title%% %%sep%% %%sitename%%', SWPS_Search_Appearance::default_title_template( $context ), $context );
		}
	}

	/**
	 * Every title template field on the settings page and every lookup on
	 * the front end must take its default from default_title_template(),
	 * never from a literal that can drift from the other side.
	 */
	public function test_no_literal_title_defaults_remain(): void {
		$files = array(
			__DIR__ . '/../../templates/search-appearance-page.php',
			__DIR__ . '/../../includes/class-search-appearance.php',
		);
		foreach ( $files as $file ) {
			$source = (string) file_get_contents( $file );
			preg_match_all( '/get_option\(\s*[\'"]swps_title_template_[^,]+,\s*([^)]+\))/', $source, $m );
			$this->assertNotEmpty( $m[1], basename( $file ) );
			foreach ( $m[1] as $default ) {
				$this->assertStringContainsString( 'default_title_template(', $default, basename( $file ) . ': ' . $default );
			}
		}
	}
}
