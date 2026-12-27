<?php
/**
 * Unit tests for IndexNow checking a post or term again once its SEO meta is
 * saved, so removing noindex, a sitemap exclusion or a cross-URL canonical
 * submits the URL.
 *
 * WordPress fires the hooks in this order on an Update: transition_post_status,
 * then save_post and the REST meta write, then wp_after_insert_post. For terms:
 * edited_term, then edited_{$taxonomy} (Taxonomy Meta saves here), then saved_term.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

class IndexNowAfterSaveTest extends TestCase {

	/**
	 * Run one Update the way core fires it, with the meta changing between the hooks.
	 *
	 * @param array<string, string> $before Post meta stored before the save.
	 * @param array<string, string> $after  Post meta the save writes.
	 */
	private static function update_post( SWPS_IndexNow $indexnow, object $post, array $before, array $after ): void {
		$GLOBALS['swps_test_postmeta'][10] = array_merge( $GLOBALS['swps_test_postmeta'][10] ?? array(), $before );
		$indexnow->on_transition_post_status( 'publish', 'publish', $post );
		$GLOBALS['swps_test_postmeta'][10] = array_merge( $GLOBALS['swps_test_postmeta'][10], $after );
		$indexnow->on_after_insert_post( 10, $post );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_removing_noindex_queues_the_url(): void {
		self::stub_wordpress();
		self::update_post( new SWPS_IndexNow(), self::post(), array( '_swps_robots' => 'noindex,follow' ), array( '_swps_robots' => '' ) );

		$this->assertSame( array( 'https://example.com/hello/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_unticking_sitemap_exclude_queues_the_url(): void {
		self::stub_wordpress();
		self::update_post( new SWPS_IndexNow(), self::post(), array( '_swps_sitemap_exclude' => '1' ), array( '_swps_sitemap_exclude' => '' ) );

		$this->assertSame( array( 'https://example.com/hello/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_clearing_a_cross_url_canonical_queues_the_url(): void {
		self::stub_wordpress();
		self::update_post( new SWPS_IndexNow(), self::post(), array( '_swps_canonical_url' => 'https://example.com/other/' ), array( '_swps_canonical_url' => '' ) );

		$this->assertSame( array( 'https://example.com/hello/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_adding_noindex_still_queues_the_url_once(): void {
		self::stub_wordpress();
		self::update_post( new SWPS_IndexNow(), self::post(), array(), array( '_swps_robots' => 'noindex,follow' ) );

		$this->assertSame( array( 'https://example.com/hello/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_ordinary_edit_is_submitted_once(): void {
		self::stub_wordpress();
		$indexnow = new SWPS_IndexNow();
		self::update_post( $indexnow, self::post(), array(), array() );
		$GLOBALS['swps_test_options'][ SWPS_IndexNow::OPT_QUEUE ] = array(); // Simulate a flush.
		$indexnow->on_after_insert_post( 10, self::post() ); // Same save, nothing changed.

		$this->assertSame( array(), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_still_noindex_after_save_is_not_queued(): void {
		self::stub_wordpress();
		self::update_post( new SWPS_IndexNow(), self::post(), array( '_swps_robots' => 'noindex' ), array() );

		$this->assertSame( array(), get_option( SWPS_IndexNow::OPT_QUEUE, array() ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_draft_save_is_not_queued(): void {
		self::stub_wordpress();
		$post              = self::post();
		$post->post_status = 'draft';
		( new SWPS_IndexNow() )->on_after_insert_post( 10, $post );

		$this->assertSame( array(), get_option( SWPS_IndexNow::OPT_QUEUE, array() ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_removing_a_terms_noindex_queues_its_link(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_term_links'][7]               = 'https://example.com/category/news/';
		$GLOBALS['swps_test_termmeta'][7]['_swps_robots'] = 'noindex,follow';
		$indexnow                                         = new SWPS_IndexNow();

		$indexnow->on_pre_edit_term( 7, 'category' );
		$indexnow->on_term_change( 7, 70, 'category' );             // edited_term.
		$GLOBALS['swps_test_termmeta'][7]['_swps_robots'] = '';   // edited_category: Taxonomy Meta saves.
		$indexnow->on_term_saved( 7, 70, 'category' );              // saved_term.

		$this->assertSame( array( 'https://example.com/category/news/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_term_edit_queues_its_link_once(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/news/';
		$indexnow                           = new SWPS_IndexNow();

		$indexnow->on_pre_edit_term( 7, 'category' );
		$indexnow->on_term_change( 7, 70, 'category' );
		$indexnow->on_term_saved( 7, 70, 'category' );

		$this->assertSame( array( 'https://example.com/category/news/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	private static function post(): object {
		return (object) array(
			'ID'                => 10,
			'post_status'       => 'publish',
			'post_type'         => 'post',
			'post_name'         => 'hello',
			'post_modified_gmt' => '2026-12-02 00:00:00',
		);
	}

	/** Stubs for a separate process, where no other test file has defined them. */
	private static function stub_wordpress(): void {
		if ( ! function_exists( 'add_action' ) ) {
			function add_action( ...$args ) {}
		}
		if ( ! function_exists( 'get_option' ) ) {
			function get_option( $option, $default_value = false ) {
				return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
			}
		}
		if ( ! function_exists( 'update_option' ) ) {
			function update_option( $option, $value, $autoload = null ) {
				$GLOBALS['swps_test_options'][ $option ] = $value;
				return true;
			}
		}
		if ( ! function_exists( 'get_post_meta' ) ) {
			function get_post_meta( $id, $key = '', $single = false ) {
				return $GLOBALS['swps_test_postmeta'][ $id ][ $key ] ?? '';
			}
		}
		if ( ! function_exists( 'update_post_meta' ) ) {
			function update_post_meta( $id, $key, $value ) {
				$GLOBALS['swps_test_postmeta'][ $id ][ $key ] = $value;
				return true;
			}
		}
		if ( ! function_exists( 'get_term_meta' ) ) {
			function get_term_meta( $term_id, $key = '', $single = false ) {
				return $GLOBALS['swps_test_termmeta'][ $term_id ][ $key ] ?? '';
			}
		}
		if ( ! function_exists( 'get_permalink' ) ) {
			function get_permalink( $post = 0 ) {
				return 'https://example.com/' . $post->post_name . '/';
			}
		}
		if ( ! function_exists( 'get_term_link' ) ) {
			function get_term_link( $term, $taxonomy = '' ) {
				return $GLOBALS['swps_test_term_links'][ (int) $term ] ?? new WP_Error( 'invalid_term', 'Empty Term.' );
			}
		}
		if ( ! function_exists( 'get_taxonomy' ) ) {
			function get_taxonomy( $taxonomy ) {
				return (object) array( 'name' => $taxonomy, 'public' => true );
			}
		}
		if ( ! function_exists( 'is_wp_error' ) ) {
			function is_wp_error( $thing ) {
				return $thing instanceof WP_Error;
			}
		}
		if ( ! function_exists( 'wp_is_post_revision' ) ) {
			function wp_is_post_revision( $post ) {
				return false;
			}
		}
		if ( ! function_exists( 'esc_url_raw' ) ) {
			function esc_url_raw( $url ) {
				return trim( (string) $url );
			}
		}
		if ( ! function_exists( 'home_url' ) ) {
			function home_url( $path = '' ) {
				return 'https://example.com' . $path;
			}
		}
		if ( ! function_exists( 'wp_get_environment_type' ) ) {
			function wp_get_environment_type() {
				return 'production';
			}
		}
		if ( ! function_exists( 'wp_next_scheduled' ) ) {
			function wp_next_scheduled( $hook ) {
				return false;
			}
		}
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			function wp_schedule_single_event( $ts, $hook, $args = array() ) {
				return true;
			}
		}

		require_once __DIR__ . '/../../includes/class-sitemap-manager.php';
		require_once __DIR__ . '/../../includes/class-indexnow.php';

		$GLOBALS['swps_test_options']    = array(
			SWPS_IndexNow::OPT_ENABLED    => 1,
			SWPS_IndexNow::OPT_AUTO       => 1,
			SWPS_IndexNow::OPT_POST_TYPES => array( 'post' ),
		);
		$GLOBALS['swps_test_postmeta']   = array();
		$GLOBALS['swps_test_termmeta']   = array();
		$GLOBALS['swps_test_term_links'] = array();
	}
}
