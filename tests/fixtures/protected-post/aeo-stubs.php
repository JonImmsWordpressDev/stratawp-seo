<?php
/**
 * Extra WordPress stubs for ProtectedPostAeoSchemaTest, on top of stubs.php.
 * Loaded only inside the test's separate process.
 *
 * The queried post ID lives in $GLOBALS['swps_protected']['queried'].
 *
 * @package StrataWP_SEO
 */

function is_singular() {
	return true;
}
function get_queried_object_id() {
	return $GLOBALS['swps_protected']['queried'] ?? 0;
}
function get_post_field( $field, $id ) {
	$post = get_post( $id );
	return $post ? $post->$field : '';
}
function get_option( $key, $default = false ) {
	return $default;
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}
