<?php
/**
 * Stubs for SWPS_Hooks::content_as_text(), shared by the unit tests whose
 * code builds a description from the post body. Core removes only
 * registered shortcodes ($GLOBALS['shortcode_tags']), enclosed content
 * included.
 *
 * @package StrataWP_SEO
 */

if ( ! function_exists( 'strip_shortcodes' ) ) {
	function strip_shortcodes( $content ) {
		$tags = array_keys( $GLOBALS['shortcode_tags'] ?? array() );
		if ( false === strpos( (string) $content, '[' ) || ! $tags ) {
			return $content;
		}
		$names = implode( '|', array_map( 'preg_quote', $tags ) );
		$regex = '/\[(' . $names . ')(?![\w-])[^\]]*\](?:(.*?)\[\/\1\])?/s';
		return preg_replace( $regex, '', (string) $content );
	}
}

if ( ! function_exists( 'excerpt_remove_blocks' ) ) {
	function excerpt_remove_blocks( $content ) {
		return $content;
	}
}
