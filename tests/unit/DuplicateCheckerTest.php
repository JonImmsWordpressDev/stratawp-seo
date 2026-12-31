<?php
/**
 * Unit tests for SWPS_Duplicate_Checker's title matching.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-duplicate-checker.php';
require_once __DIR__ . '/../../includes/class-overlap-checker.php';

class DuplicateCheckerTest extends TestCase {

	/**
	 * Titles with quotes, an apostrophe, an ampersand or a dash, each as stored
	 * and as get_the_title() shows it.
	 */
	public function encoded_titles(): array {
		return array(
			'apostrophe' => array( "Don't Use jQuery in 2027", 'Don&#8217;t Use jQuery in 2027' ),
			'ampersand'  => array( 'Hooks & Filters: A Guide', 'Hooks &#038; Filters: A Guide' ),
			'dash'       => array( "WordPress 6.9 -- What's New", 'WordPress 6.9 &#8212; What&#8217;s New' ),
			'quotes'     => array( '10 "Quick" SEO Wins', '10 &#8220;Quick&#8221; SEO Wins' ),
		);
	}

	/**
	 * @dataProvider encoded_titles
	 */
	public function test_exact_duplicate_with_punctuation_is_found( string $raw ): void {
		$this->assertSame( $raw, SWPS_Duplicate_Checker::find_match( $raw, array( 'Something Else', $raw ) ) );
	}

	/**
	 * @dataProvider encoded_titles
	 */
	public function test_entity_encoded_candidate_still_matches( string $raw, string $encoded ): void {
		$this->assertSame( $encoded, SWPS_Duplicate_Checker::find_match( $raw, array( $encoded ) ) );
	}

	public function test_case_and_accents_are_compared_without_case(): void {
		$this->assertSame( 'Écrire Un Thème', SWPS_Duplicate_Checker::find_match( 'écrire un thème', array( 'Écrire Un Thème' ) ) );
	}

	public function test_unrelated_title_and_non_strings_are_not_matches(): void {
		$this->assertFalse( SWPS_Duplicate_Checker::find_match( '10 "Quick" SEO Wins', array( 'Our Favourite Coffee Shops', 42, null ) ) );
	}

	public function test_overlap_reports_local_duplicate_once_with_its_url(): void {
		$raw   = '10 "Quick" SEO Wins';
		$posts = array(
			array(
				'id'    => 7,
				'title' => $raw,
				'url'   => 'https://example.com/quick-seo-wins/',
			),
		);

		$match = SWPS_Duplicate_Checker::find_match( $raw, array( $raw ) );
		$found = SWPS_Overlap_Checker::find_overlaps( $raw, $posts, array(), array(), (string) $match );

		$this->assertCount( 1, $found );
		$this->assertSame( 'duplicate', $found[0]['type'] );
		$this->assertSame( 7, $found[0]['post_id'] );
		$this->assertSame( 'https://example.com/quick-seo-wins/', $found[0]['url'] );
	}
}
