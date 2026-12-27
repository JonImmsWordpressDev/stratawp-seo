<?php
/**
 * wp_head cleanup — toggle-based removal of default WordPress output.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Head_Cleanup {

	/**
	 * Option => list of array( hook, callback, priority ) to unhook.
	 *
	 * The shortlink and REST API discovery URLs are sent twice by core: as a
	 * <link> in wp_head and as an HTTP Link header on template_redirect (11).
	 * oEmbed discovery is wp_oembed_add_discovery_links; wp_oembed_add_host_js
	 * has been an empty stub since WordPress 5.9 and stays only for older sites.
	 */
	private const CLEANUP_MAP = array(
		'swps_cleanup_generator' => array(
			array( 'wp_head', 'wp_generator', 10 ),
		),
		'swps_cleanup_rsd'       => array(
			array( 'wp_head', 'rsd_link', 10 ),
		),
		'swps_cleanup_wlw'       => array(
			array( 'wp_head', 'wlwmanifest_link', 10 ),
		),
		'swps_cleanup_shortlink' => array(
			array( 'wp_head', 'wp_shortlink_wp_head', 10 ),
			array( 'template_redirect', 'wp_shortlink_header', 11 ),
		),
		'swps_cleanup_rest_api'  => array(
			array( 'wp_head', 'rest_output_link_wp_head', 10 ),
			array( 'template_redirect', 'rest_output_link_header', 11 ),
		),
		'swps_cleanup_oembed'    => array(
			array( 'wp_head', 'wp_oembed_add_discovery_links', 10 ),
			array( 'wp_head', 'wp_oembed_add_host_js', 10 ),
		),
	);

	/**
	 * Hooks unhooked by one cleanup option.
	 *
	 * @param string $option Cleanup option name.
	 * @return array<int, array{0: string, 1: string, 2: int}>
	 */
	public static function hooks_for( string $option ): array {
		return self::CLEANUP_MAP[ $option ] ?? array();
	}

	/**
	 * One-time migration (#268): "Remove REST API Link" used to remove the oEmbed
	 * discovery links too, and "Remove oEmbed Discovery" removed nothing. Turn
	 * the oEmbed option on where the REST option is on, so those sites keep the
	 * output they had.
	 */
	public static function maybe_migrate_oembed_option(): void {
		if ( get_option( 'swps_cleanup_oembed_split_migrated' ) ) {
			return;
		}
		if ( get_option( 'swps_cleanup_rest_api', 0 ) && ! get_option( 'swps_cleanup_oembed', 0 ) ) {
			update_option( 'swps_cleanup_oembed', 1 );
		}
		update_option( 'swps_cleanup_oembed_split_migrated', 1 );
	}

	public function __construct() {
		if ( is_admin() ) {
			return;
		}

		foreach ( array_keys( self::CLEANUP_MAP ) as $option ) {
			if ( get_option( $option, 0 ) ) {
				foreach ( self::hooks_for( $option ) as $hook ) {
					remove_action( $hook[0], $hook[1], $hook[2] );
				}
			}
		}

		// Core also prints the generator tag in every feed type (rss2_head,
		// atom_head and the rest), all through the_generator().
		if ( get_option( 'swps_cleanup_generator', 0 ) ) {
			add_filter( 'the_generator', '__return_empty_string' );
		}

		if ( get_option( 'swps_cleanup_emoji', 0 ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'embed_head', 'print_emoji_detection_script' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}
	}
}
