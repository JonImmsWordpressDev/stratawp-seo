<?php
/**
 * WordPress stubs for SWPS_Content_Scorer::score_post() in
 * ContentScorerInternalLinksTest. Loaded only inside a separate process.
 *
 * State lives in $GLOBALS['swps_scorer_post']: the post object score_post() reads.
 *
 * @package StrataWP_SEO
 */

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post_id ) {
		return $GLOBALS['swps_scorer_post'] ?? null;
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return '_swps_focus_keyword' === $key ? 'pricing' : '';
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $key, $value ) {
		return true;
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
if ( ! function_exists( 'get_locale' ) ) {
	function get_locale() {
		return 'en_US';
	}
}
if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) {
		return strtolower( (string) preg_replace( '/[^a-z0-9]+/i', '-', (string) $title ) );
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $number, $decimals = 0 ) {
		return number_format( (float) $number, $decimals );
	}
}
