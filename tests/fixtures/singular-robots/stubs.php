<?php
/**
 * WordPress stubs for SearchAppearanceSingularRobotsTest. Loaded only inside
 * the test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_singular_robots']: 'post_meta' (key => value)
 * and 'options' (name => value). The request is always a singular `post`.
 *
 * @package StrataWP_SEO
 */

function is_admin() {
	return false;
}
function is_singular() {
	return true;
}
function get_the_ID() {
	return 7;
}
function get_post_type( $post = null ) {
	return 'post';
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return $GLOBALS['swps_singular_robots']['post_meta'][ $key ] ?? '';
}
function get_option( $name, $default = false ) {
	return $GLOBALS['swps_singular_robots']['options'][ $name ] ?? $default;
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
