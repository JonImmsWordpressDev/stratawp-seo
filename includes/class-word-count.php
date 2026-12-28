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

	/**
	 * Whether a locale's text separates words with spaces.
	 *
	 * Japanese, Chinese, Korean and Thai text has no spaces between words, so
	 * count() returns about one word per clause, and word-based checks (keyword
	 * density, sentence length, minimum word count) give wrong results there.
	 * The editor sidebar (and its JS twin in src/editor/analysis/checks.js) and
	 * the content scorer both skip those checks when this returns false.
	 *
	 * @param string $locale A WordPress locale such as en_US or ja.
	 * @return bool
	 */
	public static function is_word_based( string $locale ): bool {
		return ! preg_match( '/^(ja|zh|ko|th)/i', $locale );
	}
}
