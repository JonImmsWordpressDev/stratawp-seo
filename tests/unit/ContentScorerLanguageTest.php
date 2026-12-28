<?php
/**
 * SWPS_Content_Scorer::score() leaves the word-based checks out for languages
 * written without spaces (Japanese, Chinese, Korean, Thai), like the editor.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'get_locale' ) ) {
	function get_locale() {
		return $GLOBALS['swps_test_locale'] ?? 'en_US';
	}
}
if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $post = null ) {
		return 'post';
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		return $value;
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}

require_once __DIR__ . '/../../includes/class-content-scorer.php';

final class ContentScorerLanguageTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['swps_test_locale'] );
	}

	/**
	 * The Japanese sample from issue #387: 2,280 characters that
	 * SWPS_Word_Count::count() reads as 120 words.
	 *
	 * @return array<string,mixed>
	 */
	private function japanese(): array {
		return array(
			'content_html'     => str_repeat( '<p>このテストは日本語の長い段落です。検索エンジン最適化について詳しく説明します。読みやすい文章を書くことが大切です。</p>', 40 ),
			'focus_keyword'    => '検索エンジン最適化',
			'title'            => '検索エンジン最適化の基本',
			'meta_description' => '検索エンジン最適化の基本を説明します。',
		);
	}

	/**
	 * @param array<string,mixed> $ai_result Input for score().
	 * @return array<string,mixed>
	 */
	private function score( string $locale, array $ai_result ): array {
		$GLOBALS['swps_test_locale'] = $locale;
		return ( new SWPS_Content_Scorer() )->score( 1, $ai_result );
	}

	private function word_based_recommendations( array $recs ): array {
		return array_values(
			array_filter(
				$recs,
				static function ( string $rec ): bool {
					return (bool) preg_match( '/keyword density|reads at a grade|sentence length|Content is \d+ words|too short to assess readability/i', $rec );
				}
			)
		);
	}

	public function test_is_word_based_matches_the_editor_languages(): void {
		foreach ( array( 'ja', 'ja_JP', 'zh_CN', 'zh_TW', 'zh_HK', 'ko_KR', 'th' ) as $locale ) {
			$this->assertFalse( SWPS_Word_Count::is_word_based( $locale ), $locale );
		}
		foreach ( array( 'en_US', 'de_DE', 'fr_FR', 'ru_RU', 'vi', '' ) as $locale ) {
			$this->assertTrue( SWPS_Word_Count::is_word_based( $locale ), $locale );
		}
	}

	public function test_japanese_post_gets_no_word_based_recommendations(): void {
		foreach ( array( 'ja', 'zh_CN', 'ko_KR', 'th' ) as $locale ) {
			$result = $this->score( $locale, $this->japanese() );

			$this->assertSame( array(), $this->word_based_recommendations( $result['recommendations'] ), $locale );
			$this->assertArrayNotHasKey( 'readability', $result['details'], $locale );
			$this->assertSame( 100, $result['details']['keyword_density'], $locale );
		}
	}

	public function test_japanese_content_depth_still_checks_headings(): void {
		$result = $this->score( 'ja', $this->japanese() );

		// 40 paragraphs, no H2/H3: only the heading penalty applies.
		$this->assertSame( 80, $result['details']['content_depth'] );
	}

	public function test_same_post_is_penalised_under_an_english_locale(): void {
		$result = $this->score( 'en_US', $this->japanese() );

		$this->assertArrayHasKey( 'readability', $result['details'] );
		$this->assertNotSame( array(), $this->word_based_recommendations( $result['recommendations'] ) );
		$this->assertLessThan( 100, $result['details']['keyword_density'] );
	}

	public function test_secondary_keywords_are_still_checked_in_japanese(): void {
		$result = $this->score( 'ja', $this->japanese() + array( 'secondary_keywords' => array( '内部リンク' ) ) );

		$this->assertContains( 'Missing secondary keywords: 内部リンク.', $result['recommendations'] );
	}

	public function test_overall_score_is_weighted_over_the_remaining_dimensions(): void {
		$result  = $this->score( 'ja', $this->japanese() );
		$weights = SWPS_Content_Scorer::DEFAULT_WEIGHTS;
		unset( $weights['readability'] );

		$sum = 0;
		foreach ( $weights as $dim => $weight ) {
			$sum += $result['details'][ $dim ] * $weight;
		}

		$this->assertSame( (int) round( $sum / array_sum( $weights ) ), $result['overall_score'] );
	}
}
