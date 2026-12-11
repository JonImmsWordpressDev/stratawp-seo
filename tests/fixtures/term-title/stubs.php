<?php
/**
 * WordPress stubs for SearchAppearanceTermTitleTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_term_title']: 'term' (queried term object),
 * 'term_meta' (key => value), 'options' (name => value).
 *
 * @package StrataWP_SEO
 */

function is_admin() {
	return false;
}
function is_front_page() {
	return false;
}
function is_home() {
	return false;
}
function is_singular() {
	return false;
}
function is_category() {
	return true;
}
function is_tag() {
	return false;
}
function is_tax() {
	return false;
}
function get_queried_object() {
	return $GLOBALS['swps_term_title']['term'];
}
function get_term_meta( $term_id, $key = '', $single = false ) {
	return $GLOBALS['swps_term_title']['term_meta'][ $key ] ?? '';
}
function get_option( $name, $default = false ) {
	return $GLOBALS['swps_term_title']['options'][ $name ] ?? $default;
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
