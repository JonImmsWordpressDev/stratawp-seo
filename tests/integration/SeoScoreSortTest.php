<?php
/**
 * Sorting the posts list by the SEO column keeps posts that have no score.
 * Sorting the posts list by SEO score keeps posts that have no score (#347).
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
	private SWPS_Post_List_SEO $column;

	public function set_up(): void {
		parent::set_up();
		set_current_screen( 'edit-post' );
		$this->column = new SWPS_Post_List_SEO( stratawp_seo()->content_scorer );
	}

	public function tear_down(): void {
		remove_action( 'pre_get_posts', array( $this->column, 'handle_orderby' ) );
		remove_filter( 'posts_clauses', array( $this->column, 'score_order_clauses' ) );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Run the posts list main query sorted by the SEO column.
	 *
	 * @return int[]
	 * Run the posts list main query sorted by SEO score and return the post IDs in order.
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
		$query->query(
			array(
				'post_type' => 'post',
				'orderby'   => 'swps_seo_score',
				'order'     => $order,
				'fields'    => 'ids',
			)
		);
		return array_map( 'intval', $query->posts );
	}

	public function test_unscored_posts_stay_in_the_list(): void {
		$high     = self::factory()->post->create();
		$low      = self::factory()->post->create();
		$unscored = self::factory()->post->create();
		update_post_meta( $high, '_swps_seo_score_value', 90 );
		update_post_meta( $low, '_swps_seo_score_value', 40 );
		// Unrelated numeric meta must not decide where the unscored post sorts.
		update_post_meta( $unscored, '_edit_lock', '1798340000:1' );

		$this->assertSame( array( $unscored, $low, $high ), $this->sorted_ids( 'asc' ) );
		$this->assertSame( array( $high, $low, $unscored ), $this->sorted_ids( 'desc' ) );
	}

	public function test_saving_a_post_does_not_hide_it(): void {
		$scored = self::factory()->post->create();
		$edited = self::factory()->post->create();
		update_post_meta( $scored, '_swps_seo_score_value', 70 );
		update_post_meta( $edited, '_swps_seo_score_value', 80 );

		wp_update_post( array( 'ID' => $edited, 'post_title' => 'Edited' ) );

		$this->assertSame( '', get_post_meta( $edited, '_swps_seo_score_value', true ) );
		$this->assertSame( array( $scored, $edited ), $this->sorted_ids( 'desc' ) );
	}

	public function test_other_queries_are_left_alone(): void {
		$post_id = self::factory()->post->create();

		$query = new WP_Query(
			array(
				'post_type' => 'post',
				'orderby'   => 'swps_seo_score',
				'fields'    => 'ids',
			)
		);

		$this->assertStringNotContainsString( '_swps_seo_score_value', $query->request );
		$this->assertSame( array( $post_id ), array_map( 'intval', $query->posts ) );
	}
}
