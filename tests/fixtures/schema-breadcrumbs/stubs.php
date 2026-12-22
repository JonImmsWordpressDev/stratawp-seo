<?php
/**
 * WordPress stubs for SchemaBreadcrumbCptTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_bc']: 'post', 'post_type', 'posts'
 * (id => WP_Post), 'meta' (id => key => value), and for term archives
 * 'archive' (the queried taxonomy) and 'queried' (the queried term).
 *
 * @package StrataWP_SEO
 */

if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public $ID          = 0;
		public $post_type   = 'post';
		public $post_title  = '';
		public $post_parent = 0;
	}
}
if ( ! class_exists( 'WP_Term' ) ) {
	class WP_Term {}
}

function swps_bc_post( int $id, string $type, string $title, int $parent = 0 ): WP_Post {
	$post              = new WP_Post();
	$post->ID          = $id;
	$post->post_type   = $type;
	$post->post_title  = $title;
	$post->post_parent = $parent;
	$GLOBALS['swps_bc']['posts'][ $id ] = $post;
	return $post;
}

function is_singular( $types = '' ) {
	$post = $GLOBALS['swps_bc']['post'] ?? null;
	if ( ! $post ) {
		return false;
	}
	return '' === $types || in_array( $post->post_type, (array) $types, true );
}
function is_page() {
	return is_singular( 'page' );
}
function is_category() {
	return 'category' === ( $GLOBALS['swps_bc']['archive'] ?? '' );
}
function is_tag() {
	return 'post_tag' === ( $GLOBALS['swps_bc']['archive'] ?? '' );
}
function is_tax() {
	$archive = $GLOBALS['swps_bc']['archive'] ?? '';
	return '' !== $archive && 'category' !== $archive && 'post_tag' !== $archive;
}
function get_queried_object() {
	return $GLOBALS['swps_bc']['queried'] ?? null;
}
function is_author() {
	return false;
}
function get_post( $post = null ) {
	if ( null === $post ) {
		return $GLOBALS['swps_bc']['post'] ?? null;
	}
	$id = is_object( $post ) ? $post->ID : (int) $post;
	return $GLOBALS['swps_bc']['posts'][ $id ] ?? null;
}
function get_permalink( $post = 0 ) {
	$post = get_post( $post ? $post : null );
	return $post ? 'https://example.com/' . $post->post_type . '/' . $post->ID . '/' : '';
}
function get_the_title( $post = 0 ) {
	$post = get_post( $post ? $post : null );
	return $post ? $post->post_title : '';
}
function get_post_ancestors( $post ) {
	$post = get_post( $post );
	$ids  = array();
	while ( $post && $post->post_parent ) {
		$ids[] = $post->post_parent;
		$post  = get_post( $post->post_parent );
	}
	return $ids;
}
function get_post_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['swps_bc']['meta'][ $id ][ $key ] ?? '';
}
function get_post_type_object( $type ) {
	return $GLOBALS['swps_bc']['post_type'][ $type ] ?? null;
}
function get_post_type_archive_link( $type ) {
	$object = get_post_type_object( $type );
	return ( $object && $object->has_archive ) ? 'https://example.com/' . $type . '/' : false;
}
function get_option( $option, $default_value = false ) {
	return 'swps_schema_name' === $option ? 'Example' : $default_value;
}
function get_bloginfo( $show = '' ) {
	return 'Example';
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
function get_the_category( $id = false ) {
	return $GLOBALS['swps_bc']['categories'][ $id ] ?? array();
}
