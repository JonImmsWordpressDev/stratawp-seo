<?php
/**
 * Word count shared by the scorers, the dashboard and the Article schema.
 *
 * Pure string analysis: needs only wp_strip_all_tags().
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unicode-aware word counter.
 */
class SWPS_Word_Count {

	/**
	 * Count the words in post content or plain text.
	 *
	 * PHP's str_word_count() only counts runs of ASCII letters, so non-Latin
	 * posts came out as 0 or 1, accented words were split in two and numbers
	 * were dropped. A word here is a run of letters, digits and combining marks,
	 * which apostrophes and hyphens may join.
	 *
	 * @param string $content Post content (HTML) or plain text.
	 * @return int
	 */
	public static function count( string $content ): int {
		$text  = html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$count = preg_match_all( '/[\p{L}\p{N}\p{M}]+(?:[\'\x{2019}-][\p{L}\p{N}\p{M}]+)*/u', $text );

		// Invalid UTF-8 makes the pattern fail; fall back to the old count.
		return false === $count ? str_word_count( $text ) : $count;
	}
}
