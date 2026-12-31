<?php
/**
 * WordPress stubs for SchemaSiteNameEntitiesTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_names']: 'options' (name => value).
 *
 * @package StrataWP_SEO
 */

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public $ID           = 0;
		public $display_name = '';
	}
}

function get_option( $name, $default_value = false ) {
	return $GLOBALS['swps_names']['options'][ $name ] ?? $default_value;
}
function get_bloginfo( $show = '' ) {
	return 'Tom &amp; Jerry&#039;s Garage';
}
function home_url( $path = '' ) {
	return 'https://example.com' . $path;
}
function trailingslashit( $value ) {
	return rtrim( $value, '/' ) . '/';
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function get_author_posts_url( $id ) {
	return 'https://example.com/author/' . $id . '/';
}
function get_user_meta( $id, $key = '', $single = false ) {
	return '';
}
