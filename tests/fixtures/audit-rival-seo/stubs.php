<?php
/**
 * WordPress stubs for AuditModulesRivalSeoTest. Loaded only inside the test's
 * separate process, so they never collide with other suite stubs.
 *
 * The request is always a singular post with no per-post canonical override.
 *
 * @package StrataWP_SEO
 */

class WP_Post {}

function is_singular() {
	return true;
}
function get_option( $name, $default = false ) {
	return $default;
}
function get_the_ID() {
	return 7;
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return '';
}
function get_queried_object() {
	return new WP_Post();
}
function wp_get_canonical_url() {
	return 'https://example.com/hello-world/';
}
function remove_action( ...$args ) {
	return true;
}
function esc_url( $url ) {
	return $url;
}
