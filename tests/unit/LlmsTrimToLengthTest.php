<?php
/**
 * llms.txt summaries are cut at a sentence or word break counted in
 * characters, so accented and non-Latin text is not cut mid-word (#290).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-ai-bots.php';

class LlmsTrimToLengthTest extends TestCase {

	public function test_short_text_is_unchanged(): void {
		$this->assertSame( 'Wir rösten jeden Tag.', SWPS_AI_Bots::trim_to_length( 'Wir rösten jeden Tag.', 200 ) );
	}

	public function test_german_text_ends_at_the_last_full_stop(): void {
		$text = 'Wir rösten jeden Tag in unserer kleinen Rösterei. Die Bohnen kommen von Bauern aus Äthiopien, Kolumbien und Guatemala, die wir über dem Marktpreis bezahlen. Kommen Sie samstags zur Verkostung, wir zeigen Ihnen gern die Röstmaschine und erklären jede Sorte.';

		$this->assertSame(
			'Wir rösten jeden Tag in unserer kleinen Rösterei. Die Bohnen kommen von Bauern aus Äthiopien, Kolumbien und Guatemala, die wir über dem Marktpreis bezahlen.',
			SWPS_AI_Bots::trim_to_length( $text, 200 )
		);
	}

	public function test_russian_text_ends_at_the_last_full_stop(): void {
		$text = 'Мы обжариваем кофе каждый день в нашей маленькой обжарочной в центре города. Зёрна приходят от фермеров из Эфиопии, Колумбии и Гватемалы, и мы платим им больше рыночной цены. Заходите на дегустацию по субботам, мы покажем ростер и расскажем о каждом сорте.';

		$this->assertSame(
			'Мы обжариваем кофе каждый день в нашей маленькой обжарочной в центре города. Зёрна приходят от фермеров из Эфиопии, Колумбии и Гватемалы, и мы платим им больше рыночной цены.',
			SWPS_AI_Bots::trim_to_length( $text, 200 )
		);
	}

	public function test_early_full_stop_falls_back_to_a_word_break(): void {
		$text = 'Кофе. ' . str_repeat( 'Свежая обжарка каждый день ', 10 );
		$out  = SWPS_AI_Bots::trim_to_length( $text, 200 );

		$this->assertStringEndsWith( 'день…', $out );
		$this->assertLessThanOrEqual( 201, mb_strlen( $out ) );
	}

	public function test_ascii_text_ends_at_a_word_break(): void {
		$text = str_repeat( 'Fresh roast every day ', 12 );

		$this->assertSame( rtrim( mb_substr( $text, 0, 197 ) ) . '…', SWPS_AI_Bots::trim_to_length( $text, 200 ) );
	}

	public function test_text_without_spaces_is_cut_hard(): void {
		$text = str_repeat( '咖啡', 150 );

		$this->assertSame( str_repeat( '咖啡', 100 ) . '…', SWPS_AI_Bots::trim_to_length( $text, 200 ) );
	}
}
