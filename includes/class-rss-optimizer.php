<?php
/**
 * RSS feed optimization — add content before/after feed items.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_RSS_Optimizer {

	public function __construct() {
		$before = get_option( 'swps_rss_before', '' );
		$after  = get_option( 'swps_rss_after', '' );

		if ( empty( $before ) && empty( $after ) ) {
			return;
		}

		add_filter( 'the_content_feed', array( $this, 'filter_feed_content' ) );
		add_filter( 'the_excerpt_rss', array( $this, 'filter_feed_excerpt' ) );
	}

	/**
	 * Excerpt feeds (Settings > Reading > "Excerpt") never print the full
	 * content, so the_content_feed never runs for the item body. Add the
	 * text to the excerpt instead, but only in that mode: full-text feeds
	 * also print the excerpt (RSS2 <description>) and already get it there.
	 *
	 * @param string $excerpt The feed excerpt.
	 * @return string
	 */
	public function filter_feed_excerpt( string $excerpt ): string {
		if ( ! get_option( 'rss_use_excerpt' ) ) {
			return $excerpt;
		}

		return $this->filter_feed_content( $excerpt );
	}

	public function filter_feed_content( string $content ): string {
		$before = get_option( 'swps_rss_before', '' );
		$after  = get_option( 'swps_rss_after', '' );

		if ( ! empty( $before ) ) {
			$content = '<p>' . $this->replace_variables( $before ) . '</p>' . $content;
		}

		if ( ! empty( $after ) ) {
			$content .= '<p>' . $this->replace_variables( $after ) . '</p>';
		}

		return $content;
	}

	private function replace_variables( string $text ): string {
		$post_link = '<a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a>';
		$blog_link = '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>';
		$blog_name = esc_html( get_bloginfo( 'name' ) );

		return str_replace(
			array( '%%post_link%%', '%%blog_link%%', '%%blog_name%%' ),
			array( $post_link, $blog_link, $blog_name ),
			$text
		);
	}
}
