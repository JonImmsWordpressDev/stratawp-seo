<?php
/**
 * Tests for SWPS_Word_Count and the scorers that use it (issue #280).
 *
 * Pure PHP; no WordPress loaded.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-schema.php';
require_once __DIR__ . '/../../includes/class-content-scorer.php';
require_once __DIR__ . '/../../includes/aeo/class-extractability-scorer.php';

final class WordCountTest extends TestCase {

	private const RU = 'Хлеб на закваске это хлеб, который поднимается на естественной закваске из муки и воды. '
		. 'В закваске живут дикие дрожжи и молочнокислые бактерии, которые поднимают тесто и дают хлебу кислый вкус. '
		. 'Пекари каждый день подкармливают закваску свежей мукой и водой, чтобы она оставалась активной.';

	public function test_counts_cyrillic_words(): void {
		$this->assertSame( 8, SWPS_Word_Count::count( 'Это пример текста для проверки подсчёта слов здесь' ) );
		$this->assertSame( 0, str_word_count( 'Это пример текста для проверки подсчёта слов здесь' ) );
	}

	public function test_strips_tags_and_decodes_entities(): void {
		$this->assertSame( 3, SWPS_Word_Count::count( '<p>Salt &amp; pepper, <strong>please</strong></p>' ) );
	}

	public function test_schema_word_count_uses_the_shared_counter(): void {
		$this->assertSame( SWPS_Word_Count::count( self::RU ), SWPS_Schema::word_count( self::RU ) );
	}

	public function test_extractability_scores_a_russian_post(): void {
		$scorer = new SWPS_AEO_Extractability_Scorer();
		$html   = '<p>' . self::RU . '</p><p>' . self::RU . '</p>';

		$this->assertGreaterThan( 0, $scorer->score( $html ) );
	}

	public function test_keyword_density_does_not_call_a_russian_post_empty(): void {
		$recs   = array();
		$method = new ReflectionMethod( SWPS_Content_Scorer::class, 'analyze_keyword_density' );
		$method->setAccessible( true );
		$args  = array( self::RU, 'закваске', array(), &$recs );
		$score = $method->invokeArgs( ( new ReflectionClass( SWPS_Content_Scorer::class ) )->newInstanceWithoutConstructor(), $args );

		$this->assertGreaterThan( 0, $score );
		$this->assertNotContains( 'Content is empty. Add content to evaluate keyword density.', $recs );
	}

	public function test_readability_does_not_call_a_russian_post_too_short(): void {
		$recs   = array();
		$method = new ReflectionMethod( SWPS_Content_Scorer::class, 'analyze_readability' );
		$method->setAccessible( true );
		$args = array( self::RU, &$recs );
		$method->invokeArgs( ( new ReflectionClass( SWPS_Content_Scorer::class ) )->newInstanceWithoutConstructor(), $args );

		$this->assertNotContains( 'Content is too short to assess readability.', $recs );
	}
}
