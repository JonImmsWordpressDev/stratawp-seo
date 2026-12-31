<?php
/**
 * Title and description templates keep their %%variables%% when saved
 * (#414): core's text sanitizers delete anything shaped like a
 * percent-encoded octet, which turned %%category%% into %tegory%%.
 *
 * Pure-PHP, no WordPress. The stubs below copy the parts of core's
 * _sanitize_text_fields() that matter here: tags stripped and %XX octets
 * deleted. Another test file may have defined a simpler stub first, so the
 * assertions only rely on tags being stripped.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		$str = wp_strip_all_tags( (string) $str );
		$str = preg_replace( '/[\r\n\t ]+/', ' ', $str );
		while ( preg_match( '/%[a-f0-9]{2}/i', $str, $match ) ) {
			$str = str_replace( $match[0], '', $str );
		}
		return trim( $str );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) {
		$str = wp_strip_all_tags( (string) $str );
		while ( preg_match( '/%[a-f0-9]{2}/i', $str, $match ) ) {
			$str = str_replace( $match[0], '', $str );
		}
		return trim( $str );
	}
}

require_once __DIR__ . '/../../includes/class-search-appearance.php';

/**
 * @covers SWPS_Search_Appearance::sanitize_template
 * @covers SWPS_Search_Appearance::sanitize_template_textarea
 */
final class SearchAppearanceSanitizeTemplateTest extends TestCase {

	public function test_title_template_keeps_category_and_date(): void {
		$in = '%%title%% %%sep%% %%category%% %%sep%% %%date%% %%sep%% %%sitename%%';

		$this->assertSame( $in, SWPS_Search_Appearance::sanitize_template( $in ) );
	}

	public function test_description_template_keeps_variables_and_newlines(): void {
		$in = "Published %%date%%: %%excerpt%%\nIn %%category%%";

		$this->assertSame( $in, SWPS_Search_Appearance::sanitize_template_textarea( $in ) );
	}

	public function test_other_percent_text_is_kept(): void {
		$this->assertSame( '50% off %%title%%', SWPS_Search_Appearance::sanitize_template( '50% off %%title%%' ) );
	}

	public function test_tags_are_still_stripped(): void {
		$this->assertSame(
			'%%title%% %%category%%',
			SWPS_Search_Appearance::sanitize_template( '%%title%% <b>%%category%%</b>' )
		);
	}

	public function test_private_use_placeholder_in_input_does_not_become_percent(): void {
		$this->assertSame( '%%title%% x', SWPS_Search_Appearance::sanitize_template( "%%title%% \u{E000}x" ) );
	}

	public function test_non_scalar_is_empty(): void {
		$this->assertSame( '', SWPS_Search_Appearance::sanitize_template( array( '%%title%%' ) ) );
		$this->assertSame( '', SWPS_Search_Appearance::sanitize_template_textarea( null ) );
	}
}
