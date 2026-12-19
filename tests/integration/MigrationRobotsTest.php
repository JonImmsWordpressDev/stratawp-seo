<?php
/**
 * The Yoast / Rank Math migration carries per-post noindex over, so a post
 * kept out of search before the switch stays out of search and the sitemap.
 *
 * @package StrataWP_SEO
 */

class MigrationRobotsTest extends WP_UnitTestCase {

	public function test_yoast_noindex_post_stays_out_of_the_sitemap(): void {
		$noindexed = self::factory()->post->create();
		$nofollow  = self::factory()->post->create();
		$indexed   = self::factory()->post->create();
		update_post_meta( $noindexed, '_yoast_wpseo_meta-robots-noindex', '1' );
		update_post_meta( $nofollow, '_yoast_wpseo_meta-robots-nofollow', '1' );
		update_post_meta( $indexed, '_yoast_wpseo_meta-robots-noindex', '2' );

		$report = ( new SWPS_Migration() )->run( 'yoast', 'skip', array( 'post_meta' ) );

		$this->assertSame( 2, $report['fields_written'] );
		$this->assertSame( 'noindex, follow', get_post_meta( $noindexed, '_swps_robots', true ) );
		$this->assertSame( 'index, nofollow', get_post_meta( $nofollow, '_swps_robots', true ) );
		$this->assertSame( '', get_post_meta( $indexed, '_swps_robots', true ) );
		$this->assertFalse( SWPS_Sitemap_Manager::is_post_indexable( get_post( $noindexed ) ) );
		$this->assertTrue( SWPS_Sitemap_Manager::is_post_indexable( get_post( $nofollow ) ) );
	}

	public function test_rank_math_noindex_is_migrated_and_undone(): void {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'rank_math_robots', array( 'noindex', 'nofollow' ) );

		$migration = new SWPS_Migration();
		$migration->run( 'rank_math', 'skip', array( 'post_meta' ) );
		$this->assertSame( 'noindex, nofollow', get_post_meta( $post_id, '_swps_robots', true ) );

		$migration->undo();
		$this->assertSame( '', get_post_meta( $post_id, '_swps_robots', true ) );
	}

	public function test_skip_policy_keeps_an_existing_robots_setting(): void {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_swps_robots', 'index, nofollow' );
		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '1' );

		$report = ( new SWPS_Migration() )->run( 'yoast', 'skip', array( 'post_meta' ) );

		$this->assertSame( 1, $report['fields_skipped'] );
		$this->assertSame( 'index, nofollow', get_post_meta( $post_id, '_swps_robots', true ) );
	}
}
