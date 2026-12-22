<?php
/**
 * WordPress stubs for BreadcrumbsRenderTest. Loaded only inside the test's
 * separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_crumbs']: 'options' (name => value),
 * 'filters' (hook => callable), 'styles' (handle => inline CSS), 'enqueued',
 * 'is_home', 'is_front_page' (bools), 'titles' (id => title), 'meta'
 * (id => key => value), and for singular views 'post' (the queried WP_Post
 * stand-in), 'post_types' (name => object) and 'parents' (id => parent id).
 * For a term archive, 'term' is the queried term (a category archive when
 * its taxonomy is 'category', otherwise a custom taxonomy archive). Without
 * 'post' or 'term' the request is a tag archive.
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
	return isset( $GLOBALS['swps_crumbs']['post'] );
}
function get_queried_object() {
	return $GLOBALS['swps_crumbs']['post'] ?? $GLOBALS['swps_crumbs']['term'] ?? null;
}
function get_post_type_object( $post_type ) {
	return $GLOBALS['swps_crumbs']['post_types'][ $post_type ] ?? null;
}
function get_post_type_archive_link( $post_type ) {
	return 'https://example.test/' . $post_type . '/';
}
function get_post_ancestors( $post ) {
	$ancestors = array();
	$id        = $GLOBALS['swps_crumbs']['parents'][ $post->ID ] ?? 0;
	while ( $id ) {
		$ancestors[] = $id;
		$id          = $GLOBALS['swps_crumbs']['parents'][ $id ] ?? 0;
	}
	return $ancestors;
}
function get_permalink( $post = 0 ) {
	return 'https://example.test/p/' . (int) $post . '/';
}
function is_category() {
	return 'category' === ( $GLOBALS['swps_crumbs']['term']->taxonomy ?? '' );
}
function is_tag() {
	return ! isset( $GLOBALS['swps_crumbs']['post'] ) && ! isset( $GLOBALS['swps_crumbs']['term'] );
}
function is_tax() {
	return isset( $GLOBALS['swps_crumbs']['term'] ) && ! is_category();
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
