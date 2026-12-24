<?php
/**
 * WordPress stubs for ProtectedPostDescriptionTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_protected']: 'posts' (ID => WP_Post) and
 * 'meta' (ID => key => value).
 *
 * @package StrataWP_SEO
 */

if ( ! class_exists( 'WP_Post' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	class WP_Post {
		public $ID            = 0;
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

require_once __DIR__ . '/../content-text/stubs.php';

function get_post( $id ) {
	return $GLOBALS['swps_protected']['posts'][ $id ] ?? null;
}
function get_post_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['swps_protected']['meta'][ $id ][ $key ] ?? '';
}
function get_the_excerpt( $post = null ) {
	$p = get_post( is_object( $post ) ? $post->ID : $post );
	return '' !== $p->post_password
		? 'There is no excerpt because this is a protected post.'
		: $p->post_content;
}
function wp_trim_words( $text, $num_words = 55, $more = null ) {
	return $text;
}
