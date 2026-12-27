<?php
/**
 * Sorting the posts list by the SEO column keeps posts that have no score.
 *
 * @package StrataWP_SEO
 */

class SeoScoreSortTest extends WP_UnitTestCase {

	private int $high;
	private int $low;
	private int $unscored;

	public function set_up(): void {
		parent::set_up();
		// The plugin builds the posts-list column only when is_admin() at load time.
		if ( ! has_action( 'wp_ajax_swps_refresh_seo_score' ) ) {
			new SWPS_Post_List_SEO( new SWPS_Content_Scorer() );
		}
		set_current_screen( 'edit-post' );

		$this->high     = self::factory()->post->create( array( 'post_title' => 'High' ) );
		$this->low      = self::factory()->post->create( array( 'post_title' => 'Low' ) );
		$this->unscored = self::factory()->post->create( array( 'post_title' => 'Unscored' ) );

		update_post_meta( $this->high, '_swps_seo_score_value', 90 );
		update_post_meta( $this->low, '_swps_seo_score_value', 9 );
		// Other meta on the unscored post must not be read as its score.
		update_post_meta( $this->unscored, '_some_other_meta', 50 );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Run the posts list main query sorted by the SEO column.
	 *
	 * @return int[]
	 */
	private function sorted_ids( string $order ): array {
		$query                   = new WP_Query();
		$GLOBALS['wp_the_query'] = $query;
		$posts                   = $query->query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'orderby'        => 'swps_seo_score',
				'order'          => $order,
				'fields'         => 'ids',
				'posts_per_page' => 20,
			)
		);
		return array_map( 'intval', $posts );
	}

	public function test_descending_sort_keeps_unscored_posts_last(): void {
		$this->assertSame( array( $this->high, $this->low, $this->unscored ), $this->sorted_ids( 'DESC' ) );
	}

	public function test_ascending_sort_keeps_unscored_posts_first(): void {
		$this->assertSame( array( $this->unscored, $this->low, $this->high ), $this->sorted_ids( 'ASC' ) );
	}

	public function test_scores_sort_as_numbers(): void {
		update_post_meta( $this->low, '_swps_seo_score_value', 10 );
		$this->assertSame( array( $this->high, $this->low, $this->unscored ), $this->sorted_ids( 'DESC' ) );
	}

	public function test_edited_post_stays_in_the_sorted_list(): void {
		wp_update_post(
			array(
				'ID'           => $this->high,
				'post_content' => 'Edited since it was scored.',
			)
		);

		$this->assertSame( '', get_post_meta( $this->high, '_swps_seo_score_value', true ) );
		$this->assertContains( $this->high, $this->sorted_ids( 'DESC' ) );
	}
}
