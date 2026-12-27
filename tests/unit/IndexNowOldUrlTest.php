<?php
/**
 * Unit tests for IndexNow submitting URLs that stop existing: a post's old
 * permalink after a slug change, and a deleted term's link.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

class IndexNowOldUrlTest extends TestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_renamed_post_queues_old_and_new_url(): void {
		self::stub_wordpress();
		$indexnow = new SWPS_IndexNow();
		$post     = self::post( 'old-slug', '2026-12-01 00:00:00' );
		$indexnow->on_transition_post_status( 'publish', 'draft', $post );
		$GLOBALS['swps_test_options'][ SWPS_IndexNow::OPT_QUEUE ] = array(); // Simulate a flush.

		$post->post_name         = 'new-slug';
		$post->post_modified_gmt = '2026-12-02 00:00:00';
		$indexnow->on_transition_post_status( 'publish', 'publish', $post );

		$this->assertSame(
			array( 'https://example.com/new-slug/', 'https://example.com/old-slug/' ),
			get_option( SWPS_IndexNow::OPT_QUEUE )
		);
		$this->assertSame( 'https://example.com/new-slug/', get_post_meta( 10, SWPS_IndexNow::META_LAST_URL, true ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_edit_without_slug_change_queues_one_url(): void {
		self::stub_wordpress();
		$indexnow = new SWPS_IndexNow();
		$post     = self::post( 'same-slug', '2026-12-01 00:00:00' );
		$indexnow->on_transition_post_status( 'publish', 'draft', $post );
		$GLOBALS['swps_test_options'][ SWPS_IndexNow::OPT_QUEUE ] = array();

		$post->post_modified_gmt = '2026-12-02 00:00:00';
		$indexnow->on_transition_post_status( 'publish', 'publish', $post );

		$this->assertSame( array( 'https://example.com/same-slug/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_deleted_term_queues_its_old_link(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/news/';
		$indexnow                           = new SWPS_IndexNow();

		$indexnow->on_pre_delete_term( 7, 'category' );
		unset( $GLOBALS['swps_test_term_links'][7] ); // The row is gone by delete_term.
		$indexnow->on_term_deleted( 7 );

		$this->assertSame( array( 'https://example.com/category/news/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_deleted_noindex_term_is_not_queued(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_term_links'][7]               = 'https://example.com/category/news/';
		$GLOBALS['swps_test_termmeta'][7]['_swps_robots'] = 'noindex,follow';
		$indexnow                                         = new SWPS_IndexNow();

		$indexnow->on_pre_delete_term( 7, 'category' );
		$indexnow->on_term_deleted( 7 );

		$this->assertSame( array(), get_option( SWPS_IndexNow::OPT_QUEUE, array() ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_renamed_term_queues_new_and_old_link(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/news/';
		$indexnow                           = new SWPS_IndexNow();

		$indexnow->on_pre_edit_term( 7, 'category' );
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/company-news/';
		$indexnow->on_term_change( 7, 70, 'category' );

		$this->assertSame(
			array( 'https://example.com/category/company-news/', 'https://example.com/category/news/' ),
			get_option( SWPS_IndexNow::OPT_QUEUE )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_term_edit_without_slug_change_queues_one_link(): void {
		self::stub_wordpress();
		$GLOBALS['swps_test_term_links'][7] = 'https://example.com/category/news/';
		$indexnow                           = new SWPS_IndexNow();

		$indexnow->on_pre_edit_term( 7, 'category' );
		$indexnow->on_term_change( 7, 70, 'category' );

		$this->assertSame( array( 'https://example.com/category/news/' ), get_option( SWPS_IndexNow::OPT_QUEUE ) );
	}

	private static function post( string $slug, string $modified ): object {
		return (object) array(
			'ID'                => 10,
			'post_status'       => 'publish',
			'post_type'         => 'post',
			'post_name'         => $slug,
			'post_modified_gmt' => $modified,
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
