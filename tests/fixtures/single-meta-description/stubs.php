<?php
/**
 * WordPress stubs for SingleMetaDescriptionTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_single_meta_desc']: 'post' (singular post 7,
 * the view being rendered), 'meta' (key => value for post 7) and 'filters'
 * (hook => list of callbacks, each called with every argument the hook
 * passes).
 *
 * @package StrataWP_SEO
 */

require_once __DIR__ . '/../content-text/stubs.php';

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
	return $GLOBALS['swps_single_meta_desc']['post'];
}
function get_post( $post = null ) {
	return $GLOBALS['swps_single_meta_desc']['post'];
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return 7 === (int) $post_id ? ( $GLOBALS['swps_single_meta_desc']['meta'][ $key ] ?? '' ) : '';
}
function get_option( $name, $default = false ) {
	return $GLOBALS['swps_single_meta_desc']['options'][ $name ] ?? $default;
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
function get_user_meta( $user_id, $key = '', $single = false ) {
	return '';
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
function get_the_title( $post = 0 ) {
	return $GLOBALS['swps_single_meta_desc']['post']->post_title;
}
function get_the_excerpt( $post = null ) {
	return $GLOBALS['swps_single_meta_desc']['post']->post_excerpt;
}
function get_permalink( $post = 0 ) {
	return 'https://example.com/hello-world/';
}
function get_post_thumbnail_id( $post = null ) {
	return 0;
}
function get_the_post_thumbnail_url( $post = null, $size = 'post-thumbnail' ) {
	return false;
}
function get_site_icon_url( $size = 512 ) {
	return '';
}
function remove_action( $hook, $callback, $priority = 10 ) {
	return true;
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['swps_single_meta_desc']['filters'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return (string) $url;
}
function get_locale() {
	return 'en_US';
}
function get_post_time( $format = 'U', $gmt = false, $post = null ) {
	return '2026-01-01T00:00:00+00:00';
}
function get_post_modified_time( $format = 'U', $gmt = false, $post = null ) {
	return '2026-01-01T00:00:00+00:00';
}
