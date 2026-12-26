<?php
/**
 * twitter:site / twitter:creator handle parsing (#331).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class MetaEditorXHandleTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/og-url/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
	}

	public function test_twitter_and_x_profiles_give_a_handle(): void {
		$this->assertSame( '@jonimms', SWPS_Meta_Editor::x_handle_from_urls( array( 'https://twitter.com/jonimms' ) ) );
		$this->assertSame( '@jon_imms', SWPS_Meta_Editor::x_handle_from_urls( array( 'https://x.com/jon_imms' ) ) );
		$this->assertSame( '@Acme', SWPS_Meta_Editor::x_handle_from_urls( array( 'http://www.twitter.com/Acme' ) ) );
		$this->assertSame( '@acme', SWPS_Meta_Editor::x_handle_from_urls( array( 'https://mobile.x.com/acme' ) ) );
		$this->assertSame( '@acme', SWPS_Meta_Editor::x_handle_from_urls( array( 'HTTPS://X.COM/acme' ) ) );
	}

	public function test_trailing_slash_query_and_fragment_are_ignored(): void {
		$this->assertSame( '@acme', SWPS_Meta_Editor::x_handle_from_urls( array( 'https://x.com/acme/' ) ) );
		$this->assertSame( '@acme', SWPS_Meta_Editor::x_handle_from_urls( array( 'https://twitter.com/acme?lang=en' ) ) );
		$this->assertSame( '@acme', SWPS_Meta_Editor::x_handle_from_urls( array( ' https://x.com/acme/#top ' ) ) );
	}

	public function test_non_profile_urls_are_skipped(): void {
		$this->assertSame(
			'',
			SWPS_Meta_Editor::x_handle_from_urls(
				array(
					'https://twitter.com/intent/tweet?text=hi',
					'https://x.com/share',
					'https://x.com/i/lists/123',
					'https://x.com/acme/status/1234567890',
					'https://x.com/hashtag/wordpress',
					'https://x.com/search?q=seo',
					'https://x.com/home',
					'https://x.com/',
					'https://x.com/this_handle_is_too_long',
					'https://notx.com/acme',
					'https://x.com.evil.example/acme',
					'https://www.linkedin.com/in/acme',
					'twitter.com/acme',
					'',
				)
			)
		);
	}

	public function test_first_profile_in_the_list_wins(): void {
		$this->assertSame(
			'@second',
			SWPS_Meta_Editor::x_handle_from_urls(
				array(
					'https://www.facebook.com/first',
					'https://twitter.com/intent/follow?screen_name=first',
					'https://x.com/second',
					'https://twitter.com/third',
				)
			)
		);
	}

	public function test_empty_list_gives_nothing(): void {
		$this->assertSame( '', SWPS_Meta_Editor::x_handle_from_urls( array() ) );
	}
}
