<?php
/**
 * WordPress stubs for SearchAppearanceMetaDescriptionFilterTest. Loaded only
 * inside the test's separate process, so they never collide with other suite
 * stubs.
 *
 * State lives in $GLOBALS['swps_meta_desc_filter']: 'view' ('singular' for
 * post 7, 'category' for a category archive, 'home' for the blog index on
 * the homepage), 'post', 'term', 'options' and 'meta' (post ID => key =>
 * value, both optional), and 'calls' (each apply_filters() call as hook =>
 * list of argument lists).
 *
 * @package StrataWP_SEO
 */

function swps_meta_desc_filter_view(): string {
	return $GLOBALS['swps_meta_desc_filter']['view'];
}
function is_singular( $post_types = '' ) {
	return 'singular' === swps_meta_desc_filter_view();
}
function is_category( $category = '' ) {
	return 'category' === swps_meta_desc_filter_view();
}
function is_tag( $tag = '' ) {
	return false;
}
function is_tax( $taxonomy = '', $term = '' ) {
	return false;
}
function is_author( $author = '' ) {
	return false;
}
function is_post_type_archive( $post_types = '' ) {
	return false;
}
function is_date() {
	return false;
}
function is_home() {
	return 'home' === swps_meta_desc_filter_view();
}
function is_front_page() {
	return 'home' === swps_meta_desc_filter_view();
}
function get_the_ID() {
	return 'singular' === swps_meta_desc_filter_view() ? 7 : false;
}
function get_post_type( $post = null ) {
	return 'post';
}
function get_queried_object() {
	return 'singular' === swps_meta_desc_filter_view()
		? $GLOBALS['swps_meta_desc_filter']['post']
		: $GLOBALS['swps_meta_desc_filter']['term'];
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return $GLOBALS['swps_meta_desc_filter']['meta'][ $post_id ][ $key ] ?? '';
}
function get_term_meta( $term_id, $key = '', $single = false ) {
	return '';
}
function get_option( $name, $default = false ) {
	return $GLOBALS['swps_meta_desc_filter']['options'][ $name ] ?? $default;
}
function get_bloginfo( $show = '' ) {
	return 'description' === $show ? 'Just another site' : 'Example Site';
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
	$GLOBALS['swps_meta_desc_filter']['calls'][ $hook ][] = array_merge( array( $value ), $args );
	return $value;
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
