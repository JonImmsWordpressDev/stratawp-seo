<?php
/**
 * WordPress stubs for MetaEditorTemplateVarsTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_post_vars']: 'post_meta' (key => value).
 * The request is always a singular post titled "Hello World".
 *
 * @package StrataWP_SEO
 */

function is_singular( $post_types = '' ) {
	return true;
}
function is_home() {
	return false;
}
function is_front_page() {
	return false;
}
function get_the_ID() {
	return 7;
}
function get_queried_object() {
	return (object) array(
		'ID'           => 7,
		'post_title'   => 'Hello World',
		'post_excerpt' => 'A short excerpt.',
		'post_content' => 'Body text.',
		'post_author'  => 1,
	);
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return $GLOBALS['swps_post_vars']['post_meta'][ $key ] ?? '';
}
function get_option( $name, $default = false ) {
	return 'swps_title_separator' === $name ? '|' : $default;
}
function get_bloginfo( $show = '' ) {
	return 'Example Site';
}
function get_search_query() {
	return '';
}
function get_query_var( $var, $default = '' ) {
	return $default;
}
function wp_trim_words( $text, $num_words = 55 ) {
	return $text;
}
function get_the_author_meta( $field = '', $user_id = false ) {
	return 'Jon';
}
function get_the_date( $format = '', $post = null ) {
	return 'December 12, 2026';
}
function get_the_category( $post_id = false ) {
	return array();
}
function get_the_tags( $post_id = 0 ) {
	return false;
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
