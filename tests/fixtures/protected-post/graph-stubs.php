<?php
/**
 * Extra WordPress stubs for ProtectedPostFaqTakeawaysTest, on top of
 * stubs.php and aeo-stubs.php. Loaded only inside the test's separate process.
 *
 * The current post ID lives in $GLOBALS['swps_protected']['queried'].
 *
 * @package StrataWP_SEO
 */

function get_the_ID() {
	return $GLOBALS['swps_protected']['queried'] ?? 0;
}
function get_the_title( $post = 0 ) {
	return 'A post';
}
function get_permalink( $post = 0 ) {
	return 'https://example.com/?p=' . (int) $post;
}
function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( (string) $str );
	}
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) {
		return trim( (string) $str );
	}
}
