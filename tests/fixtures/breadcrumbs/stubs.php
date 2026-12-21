<?php
/**
 * WordPress stubs for BreadcrumbsRenderTest. Loaded only inside the test's
 * separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_crumbs']: 'options' (name => value),
 * 'filters' (hook => callable), 'styles' (handle => inline CSS), 'enqueued',
 * 'is_home', 'is_front_page' (bools), 'titles' (id => title) and 'meta'
 * (id => key => value).
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'SWPS_VERSION' ) ) {
	define( 'SWPS_VERSION', 'test' );
}

function get_option( $name, $default = false ) {
	return $GLOBALS['swps_crumbs']['options'][ $name ] ?? $default;
}
function apply_filters( $hook, $value, ...$args ) {
	$cb = $GLOBALS['swps_crumbs']['filters'][ $hook ] ?? null;
	return $cb ? $cb( $value, ...$args ) : $value;
}
function add_shortcode( $tag, $cb ) {}
function is_front_page() {
	return ! empty( $GLOBALS['swps_crumbs']['is_front_page'] );
}
function is_home() {
	return ! empty( $GLOBALS['swps_crumbs']['is_home'] );
}
function get_the_title( $post = 0 ) {
	return $GLOBALS['swps_crumbs']['titles'][ (int) $post ] ?? '';
}
function get_post_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['swps_crumbs']['meta'][ $id ][ $key ] ?? '';
}
function is_singular() {
	return false;
}
function is_category() {
	return false;
}
function is_tag() {
	return true;
}
function single_tag_title( $prefix = '', $display = true ) {
	return 'News';
}
function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return (string) $url;
}
function sanitize_html_class( $class ) {
	return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
}
function wp_style_is( $handle, $status = 'enqueued' ) {
	return isset( $GLOBALS['swps_crumbs']['styles'][ $handle ] );
}
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) {
	$GLOBALS['swps_crumbs']['styles'][ $handle ] = '';
	return true;
}
function wp_add_inline_style( $handle, $data ) {
	$GLOBALS['swps_crumbs']['styles'][ $handle ] .= $data;
	return true;
}
function wp_enqueue_style( $handle ) {
	$GLOBALS['swps_crumbs']['enqueued'][ $handle ] = true;
}
function wp_kses_post( $data ) {
	return (string) $data;
}
