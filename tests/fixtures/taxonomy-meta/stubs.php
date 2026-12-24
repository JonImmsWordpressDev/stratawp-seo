<?php
/**
 * Hook-recording stubs for TaxonomyMetaHooksTest (loaded in a separate process).
 *
 * @package StrataWP_SEO
 */

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['swps_test_hooks'][ $hook ][] = array( $callback, $priority );
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	add_action( $hook, $callback, $priority, $args );
}

function did_action( $hook ) {
	return ( 'init' === $hook && $GLOBALS['swps_test_init_done'] ) ? 1 : 0;
}

function get_taxonomies( $args = array() ) {
	return $GLOBALS['swps_test_taxonomies'];
}

function is_admin() {
	return true;
}
