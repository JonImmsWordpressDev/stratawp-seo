<?php
/**
 * The Posts list SEO score (SWPS_Content_Scorer::score_post) leaves out the
 * word-count checks for languages written without spaces.
 *
 * @package StrataWP_SEO
 */

class SeoScoreLanguageTest extends WP_UnitTestCase {

	private string $locale = 'en_US';

	public function set_up(): void {
		parent::set_up();
		add_filter( 'locale', array( $this, 'locale' ) );
	}

	public function tear_down(): void {
		remove_filter( 'locale', array( $this, 'locale' ) );
		parent::tear_down();
	}

	public function locale(): string {
		return $this->locale;
	}

	private function japanese_post(): int {
		$id = self::factory()->post->create(
			array(
				'post_title'   => '検索エンジン最適化の基本',
				'post_content' => '<h2>検索エンジン最適化とは</h2>' . str_repeat( '<p>このテストは日本語の長い段落です。検索エンジン最適化について詳しく説明します。読みやすい文章を書くことが大切です。</p>', 40 ),
			)
		);
		update_post_meta( $id, '_swps_focus_keyword', '検索エンジン最適化' );
		return $id;
	}

	public function test_japanese_site_skips_content_length_and_readability(): void {
		$this->locale = 'ja';

		$result = ( new SWPS_Content_Scorer() )->score_post( $this->japanese_post() );

		$this->assertArrayNotHasKey( 'content_length', $result['checks'] );
		$this->assertArrayNotHasKey( 'readability', $result['checks'] );
		$this->assertTrue( $result['checks']['keyword_first_para']['pass'] );
		$this->assertCount( 12, $result['checks'] );
	}

	public function test_english_site_keeps_every_check(): void {
		$result = ( new SWPS_Content_Scorer() )->score_post( $this->japanese_post() );

		$this->assertArrayHasKey( 'content_length', $result['checks'] );
		$this->assertArrayHasKey( 'readability', $result['checks'] );
		$this->assertCount( 14, $result['checks'] );
	}
}
