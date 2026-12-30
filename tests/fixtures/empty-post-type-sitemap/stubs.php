<?php
/**
 * WordPress stubs for SitemapEmptyPostTypeTest. Loaded only inside the
 * test's separate process, so they never collide with other suite stubs.
 *
 * Public post types are post, page, attachment and product, with no public
 * taxonomies. Published counts live in $GLOBALS['swps_empty_pt_counts'] and
 * MAX(post_modified_gmt) values in $GLOBALS['swps_empty_pt_lastmods'], both
 * keyed by post type.
 *
 * @package StrataWP_SEO
 */

// No post type has an archive in these tests (issue #390 is covered by
// SitemapPostTypeArchiveTest).
if ( ! function_exists( 'get_post_type_object' ) ) {
	function get_post_type_object( $post_type ) {
		return null;
	}
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}

class SWPS_Empty_PT_Wpdb {
	public $posts = 'wp_posts';
	private $last = '';

	public function prepare( $query, ...$args ) {
		$this->last = (string) ( $args[0] ?? '' );
		return $query;
	}

	public function get_var( $query ) {
		if ( false !== strpos( $query, 'COUNT(*)' ) ) {
			return $GLOBALS['swps_empty_pt_counts'][ $this->last ] ?? 0;
		}
		return $GLOBALS['swps_empty_pt_lastmods'][ $this->last ] ?? null;
	}
}
$GLOBALS['wpdb'] = new SWPS_Empty_PT_Wpdb();

function get_post_types( $args = array(), $output = 'names' ) {
	return array(
		'post'       => 'post',
		'page'       => 'page',
		'attachment' => 'attachment',
		'product'    => 'product',
	);
}
function get_taxonomies( $args = array(), $output = 'names' ) {
	return array();
}
function get_option( $option, $default_value = false ) {
	return $default_value;
}
function home_url( $path = '' ) {
	return 'https://example.com' . $path;
}
function esc_url( $url ) {
	return $url;
}
function esc_xml( $text ) {
	return $text;
}
function get_lastpostmodified( $timezone = 'server', $post_type = 'any' ) {
	return '2026-12-01 10:00:00';
}
function add_action( ...$args ) {
}
function add_filter( ...$args ) {
}
