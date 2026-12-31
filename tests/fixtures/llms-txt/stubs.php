<?php
/**
 * WordPress stubs for LlmsProtectedPostsTest. Loaded only inside the test's
 * separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_llms']: 'posts' (ID => WP_Post), 'meta'
 * (ID => key => value), 'options' (name => value), and the optional
 * 'categories' (list of term objects) and 'term_meta' (ID => key => value). get_posts() returns the
 * published posts of the queried type, protected ones included, the way
 * WP_Query does when the query does not pass has_password.
 *
 * @package StrataWP_SEO
 */

if ( ! class_exists( 'WP_Post' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	class WP_Post {
		public $ID            = 0;
		public $post_title    = '';
		public $post_type     = 'post';
		public $post_status   = 'publish';
		public $post_password = '';
		public $post_excerpt  = '';
		public $post_content  = '';

		public function __construct( array $props = array() ) {
			foreach ( $props as $key => $value ) {
				$this->$key = $value;
			}
		}
	}
}

function get_posts( $args ) {
	$out = array_values(
		array_filter(
			$GLOBALS['swps_llms']['posts'],
			static fn( $p ) => $p->post_type === $args['post_type']
		)
	);
	if ( isset( $args['has_password'] ) && false === $args['has_password'] ) {
		$out = array_values( array_filter( $out, static fn( $p ) => '' === $p->post_password ) );
	}
	return 'ids' === ( $args['fields'] ?? '' ) ? array_map( static fn( $p ) => $p->ID, $out ) : $out;
}
function get_post( $id ) {
	return $GLOBALS['swps_llms']['posts'][ $id ] ?? null;
}
function get_post_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['swps_llms']['meta'][ $id ][ $key ] ?? '';
}
function get_option( $name, $default = false ) {
	return $GLOBALS['swps_llms']['options'][ $name ] ?? $default;
}
function get_bloginfo( $show = '' ) {
	return $GLOBALS['swps_llms']['bloginfo'][ $show ] ?? 'Example Site';
}
function home_url( $path = '' ) {
	return 'https://example.com' . $path;
}
function strip_shortcodes( $content ) {
	return $content;
}
function do_blocks( $content ) {
	return $content;
}
function get_the_title( $post = 0 ) {
	return $post->post_title;
}
function get_permalink( $post = 0 ) {
	return 'https://example.com/?p=' . $post->ID;
}
function get_categories( $args = array() ) {
	return $GLOBALS['swps_llms']['categories'] ?? array();
}
function get_category_link( $term_id ) {
	return 'https://example.com/?cat=' . $term_id;
}
function get_term_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['swps_llms']['term_meta'][ $id ][ $key ] ?? '';
}
function get_term_link( $term, $taxonomy = '' ) {
	return 'https://example.com/?cat=' . $term;
}
function is_wp_error( $thing ) {
	return false;
}
function apply_filters( $hook_name, $value, ...$args ) {
	return $value;
}
function add_filter( ...$args ) {
	return true;
}
function add_action( ...$args ) {
	return true;
}
