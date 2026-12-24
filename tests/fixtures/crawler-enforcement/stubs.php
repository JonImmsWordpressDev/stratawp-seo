<?php
/**
 * WordPress stubs for CrawlerEnforcementAllowedBotsTest. Loaded only inside
 * the test's separate process, so they never collide with other suite stubs.
 *
 * Options live in $GLOBALS['swps_crawler_enforcement_options'] (name => value).
 *
 * @package StrataWP_SEO
 */

function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['swps_crawler_enforcement_options'] )
		? $GLOBALS['swps_crawler_enforcement_options'][ $name ]
		: $default;
}
