<?php
/**
 * WordPress stubs for MetaEditorSocialDescriptionTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_social_desc']: 'post' (the singular post being
 * viewed), 'meta' (key => value), 'options' (name => value) and 'filters'
 * (hook => list of callables).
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
function get_post_type( $post = null ) {
	return 'post';
}
function get_queried_object() {
	return $GLOBALS['swps_social_desc']['post'];
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return $GLOBALS['swps_social_desc']['meta'][ $key ] ?? '';
}
function get_option( $name, $default = false ) {
	return $GLOBALS['swps_social_desc']['options'][ $name ] ?? $default;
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
	return 'December 19, 2026';
}
function get_the_category( $post_id = false ) {
	return array();
}
function get_the_tags( $post_id = 0 ) {
	return false;
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['swps_social_desc']['filters'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
