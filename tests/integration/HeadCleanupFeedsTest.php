<?php
/**
 * "Remove WP Generator Tag" and "Remove Emoji" also cover feeds, emails and
 * embeds, not only wp_head (#346).
 *
 * @package StrataWP_SEO
 */

class HeadCleanupFeedsTest extends WP_UnitTestCase {

	private function generator_output( string $type ): string {
		ob_start();
		the_generator( $type );
		return trim( (string) ob_get_clean() ); // the_generator() always adds a newline.
	}

	public function test_generator_option_empties_the_generator_in_every_feed_type(): void {
		$this->assertStringContainsString( 'wordpress.org', $this->generator_output( 'rss2' ), 'precondition: core prints a feed generator' );

		update_option( 'swps_cleanup_generator', 1 );
		new SWPS_Head_Cleanup();

		foreach ( array( 'rss2', 'atom', 'rdf', 'comment', 'export', 'html', 'xhtml' ) as $type ) {
			$this->assertSame( '', $this->generator_output( $type ), "generator still printed for {$type}" );
		}
		$this->assertFalse( has_action( 'wp_head', 'wp_generator' ) );
	}

	public function test_generator_left_alone_when_option_off(): void {
		new SWPS_Head_Cleanup();
		$this->assertStringContainsString( 'wordpress.org', $this->generator_output( 'rss2' ) );
	}

	public function test_emoji_option_unhooks_feeds_emails_and_embeds(): void {
		update_option( 'swps_cleanup_emoji', 1 );
		new SWPS_Head_Cleanup();

		$this->assertFalse( has_filter( 'the_content_feed', 'wp_staticize_emoji' ) );
		$this->assertFalse( has_filter( 'comment_text_rss', 'wp_staticize_emoji' ) );
		$this->assertFalse( has_filter( 'wp_mail', 'wp_staticize_emoji_for_email' ) );
		$this->assertFalse( has_action( 'embed_head', 'print_emoji_detection_script' ) );
		$this->assertFalse( has_action( 'wp_head', 'print_emoji_detection_script' ) );
	}

	public function test_emoji_hooks_kept_when_option_off(): void {
		new SWPS_Head_Cleanup();

		$this->assertNotFalse( has_filter( 'the_content_feed', 'wp_staticize_emoji' ) );
		$this->assertNotFalse( has_filter( 'wp_mail', 'wp_staticize_emoji_for_email' ) );
		$this->assertNotFalse( has_action( 'embed_head', 'print_emoji_detection_script' ) );
	}
}
