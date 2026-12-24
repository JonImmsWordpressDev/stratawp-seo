<?php
/**
 * Tests for SWPS_Schema::word_count(), the Article wordCount (issue #274).
 *
 * Pure PHP; no WordPress loaded.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-schema.php';

final class SchemaWordCountTest extends TestCase {

	public function test_english_counts_numbers(): void {
		$this->assertSame( 7, SWPS_Schema::word_count( '<p>WordPress SEO tips for 2026, part 3.</p>' ) );
	}

	public function test_cyrillic(): void {
		$this->assertSame( 8, SWPS_Schema::word_count( 'Это пример текста для проверки подсчёта слов здесь' ) );
	}

	public function test_accented_latin_words_are_not_split(): void {
		$this->assertSame( 10, SWPS_Schema::word_count( 'Le développement économique dépend de l’éducation et de la santé.' ) );
	}

	public function test_apostrophes_and_hyphens_join_a_word(): void {
		$this->assertSame( 4, SWPS_Schema::word_count( "Don't skip well-known steps" ) );
	}

	public function test_entities_and_tags_are_not_words(): void {
		$this->assertSame( 3, SWPS_Schema::word_count( '<!-- wp:paragraph --><p>Tom&nbsp;&amp;&nbsp;Jerry <strong>forever</strong></p><!-- /wp:paragraph -->' ) );
	}

	public function test_empty_and_punctuation_only(): void {
		$this->assertSame( 0, SWPS_Schema::word_count( '' ) );
		$this->assertSame( 0, SWPS_Schema::word_count( '<p> -- ... !</p>' ) );
	}

	public function test_invalid_utf8_falls_back(): void {
		$this->assertSame( 2, SWPS_Schema::word_count( "hello \xC3 world" ) );
	}
}
