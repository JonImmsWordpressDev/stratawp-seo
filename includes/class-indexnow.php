<?php
/**
 * IndexNow integration — instantly notify Bing/Yandex/Seznam/Naver of URL changes.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns key management, the /{key}.txt verification file, lifecycle triggers,
 * the debounced submit queue, HTTP submission, the activity log, and AJAX.
 */
class SWPS_IndexNow {

	const CRON_HOOK           = 'swps_indexnow_flush';
	const ENDPOINT            = 'https://api.indexnow.org/indexnow';
	const MAX_LOG             = 50;
	const MAX_URLS_PER_REQUEST = 10000;
	const DEBOUNCE_SECONDS    = 60;

	const RETRY_BASE_SECONDS = 600;
	const RETRY_MAX_SECONDS  = 14400;
	const MAX_RETRY_ATTEMPTS = 6;
	const OPT_RETRY          = 'swps_indexnow_retry_attempt';

	const OPT_ENABLED     = 'swps_indexnow_enabled';
	const OPT_AUTO        = 'swps_indexnow_auto_submit';
	const OPT_KEY         = 'swps_indexnow_api_key';
	const OPT_POST_TYPES  = 'swps_indexnow_post_types';
	const OPT_QUEUE       = 'swps_indexnow_queue';
	const OPT_LOG         = 'swps_indexnow_log';

	const META_LAST_URL  = '_swps_indexnow_last_url';
	const META_SUBMITTED = '_swps_indexnow_submitted';

	const SETTINGS_GROUP = 'swps_indexnow_settings';

	/**
	 * Links of terms about to be deleted, noted on pre_delete_term (while the term
	 * still exists) and queued on delete_term.
	 *
	 * @var array<int, string>
	 */
	private array $deleted_term_urls = array();

	/**
	 * Links of terms about to be edited, noted on edit_terms (before the
	 * update), so a slug or parent change can submit the old URL too.
	 *
	 * @var array<int, string>
	 */
	private array $edited_term_urls = array();

	public function __construct() {
		add_action( self::CRON_HOOK, array( $this, 'flush' ) );

		// Serve the verification file as early as possible.
		add_action( 'init', array( $this, 'maybe_serve_key_file' ), 1 );

		// Settings (Task 10) + admin surface (Task 11) + AJAX (Tasks 11-12).
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_ajax_' . 'swps_indexnow_generate_key', array( $this, 'ajax_generate_key' ) );
		add_action( 'wp_ajax_' . 'swps_indexnow_resubmit_all', array( $this, 'ajax_resubmit_all' ) );
		add_action( 'wp_ajax_' . 'swps_indexnow_get_log', array( $this, 'ajax_get_log' ) );
		add_action( 'wp_ajax_' . 'swps_indexnow_submit_post', array( $this, 'ajax_submit_post' ) );

		// Lifecycle triggers.
		add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 10, 3 );
		add_action( 'wp_after_insert_post', array( $this, 'on_after_insert_post' ), 10, 2 );
		add_action( 'before_delete_post', array( $this, 'on_delete_post' ) );
		add_action( 'wp_trash_post', array( $this, 'on_delete_post' ) );
		add_action( 'created_term', array( $this, 'on_term_change' ), 10, 3 );
		add_action( 'edit_terms', array( $this, 'on_pre_edit_term' ), 10, 2 );
		add_action( 'edited_term', array( $this, 'on_term_change' ), 10, 3 );
		add_action( 'saved_term', array( $this, 'on_term_saved' ), 10, 3 );
		add_action( 'pre_delete_term', array( $this, 'on_pre_delete_term' ), 10, 2 );
		add_action( 'delete_term', array( $this, 'on_term_deleted' ) );
	}

	/**
	 * Register the three form-persisted options in a DEDICATED option group so a
	 * partial form on the Sitemaps page cannot wipe unrelated swps_* options.
	 * The API key is NOT registered here — it is managed via the generate-key AJAX
	 * action and never rendered in the form. Each option is registered exactly once.
	 */
	public function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			self::OPT_ENABLED,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ), 'default' => 0 )
		);
		register_setting(
			self::SETTINGS_GROUP,
			self::OPT_AUTO,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ), 'default' => 1 )
		);
		register_setting(
			self::SETTINGS_GROUP,
			self::OPT_POST_TYPES,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_post_types' ),
				'default'           => array( 'post', 'page' ),
			)
		);
	}

	public static function sanitize_checkbox( $value ): int {
		return $value ? 1 : 0;
	}

	public static function sanitize_post_types( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_map( 'sanitize_key', $value ) );
	}

	/** wp-cron handler — drain the debounce queue and submit as one batch. */
	public function flush(): void {
		$queue = get_option( self::OPT_QUEUE, array() );
		update_option( self::OPT_QUEUE, array(), false );
		if ( ! is_array( $queue ) || empty( $queue ) ) {
			return;
		}
		if ( self::should_skip_environment() ) {
			self::append_log( array( 'time' => time(), 'trigger' => 'auto', 'count' => count( $queue ), 'code' => 0, 'result' => 'skipped_env' ) );
			return;
		}
		$urls    = array_values( $queue );
		$results = $this->submit_urls( $urls, 'auto' );
		$this->requeue_failed( self::urls_to_retry( $urls, $results ) );
	}

	/**
	 * Put URLs from throttled or failed chunks back on the queue and schedule a
	 * backed-off flush. Gives up after MAX_RETRY_ATTEMPTS failed flushes in a row.
	 *
	 * @param string[] $retry URLs to submit again.
	 */
	private function requeue_failed( array $retry ): void {
		if ( empty( $retry ) ) {
			update_option( self::OPT_RETRY, 0, false );
			return;
		}
		$attempt = (int) get_option( self::OPT_RETRY, 0 ) + 1;
		if ( $attempt > self::MAX_RETRY_ATTEMPTS ) {
			update_option( self::OPT_RETRY, 0, false );
			self::append_log(
				array(
					'time'    => time(),
					'trigger' => 'auto',
					'count'   => count( $retry ),
					'code'    => 0,
					'result'  => 'dropped',
				)
			);
			return;
		}
		update_option( self::OPT_RETRY, $attempt, false );

		// Anything enqueued while the request ran stays, ahead of the retried URLs.
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		update_option( self::OPT_QUEUE, array_values( array_unique( array_merge( $queue, $retry ) ) ), false );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + self::retry_delay( $attempt ), self::CRON_HOOK );
		}
	}

	/**
	 * Is a chunk result worth retrying (throttled, server or network error)? Pure.
	 *
	 * @param string $result A result label from interpret_response_code(), or 'error'.
	 */
	public static function is_retryable_result( string $result ): bool {
		return in_array( $result, array( 'rate_limited', 'error' ), true );
	}

	/**
	 * URLs of the chunks whose result is retryable. Pure.
	 *
	 * @param string[] $urls    URLs as passed to submit_urls().
	 * @param array[]  $results submit_urls()'s return, one {code,result} per chunk.
	 * @return string[]
	 */
	public static function urls_to_retry( array $urls, array $results ): array {
		$urls  = array_values( array_unique( array_filter( $urls ) ) );
		$retry = array();
		foreach ( array_chunk( $urls, self::MAX_URLS_PER_REQUEST ) as $i => $chunk ) {
			if ( isset( $results[ $i ]['result'] ) && self::is_retryable_result( (string) $results[ $i ]['result'] ) ) {
				$retry = array_merge( $retry, $chunk );
			}
		}
		return $retry;
	}

	/**
	 * Seconds to wait before a retry: doubling from 10 minutes, capped at 4 hours. Pure.
	 *
	 * @param int $attempt Retry number, 1-based.
	 */
	public static function retry_delay( int $attempt ): int {
		$attempt = max( 1, $attempt );
		return (int) min( self::RETRY_MAX_SECONDS, self::RETRY_BASE_SECONDS * ( 2 ** min( $attempt - 1, 10 ) ) );
	}

	/**
	 * POST one or more chunks of URLs to IndexNow. Logs each chunk's result.
	 *
	 * @return array[] One {code,result} per chunk.
	 */
	public function submit_urls( array $urls, string $trigger = 'manual' ): array {
		$urls = array_values( array_unique( array_filter( $urls ) ) );
		if ( empty( $urls ) ) {
			return array();
		}
		$key = (string) get_option( self::OPT_KEY, '' );
		if ( ! self::is_valid_key( $key ) ) {
			self::append_log( array( 'time' => time(), 'trigger' => $trigger, 'count' => count( $urls ), 'code' => 0, 'result' => 'no_key' ) );
			return array();
		}
		$host         = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$key_location = home_url( '/' . $key . '.txt' );
		$results      = array();
		foreach ( array_chunk( $urls, self::MAX_URLS_PER_REQUEST ) as $chunk ) {
			$response = wp_remote_post(
				self::ENDPOINT,
				array(
					'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
					'body'    => wp_json_encode( self::build_payload( $host, $key, $chunk, $key_location ) ),
					'timeout' => 15,
				)
			);
			if ( is_wp_error( $response ) ) {
				$code   = 0;
				$result = 'error';
			} else {
				$code   = (int) wp_remote_retrieve_response_code( $response );
				$result = self::interpret_response_code( $code );
			}
			self::append_log( array( 'time' => time(), 'trigger' => $trigger, 'count' => count( $chunk ), 'code' => $code, 'result' => $result ) );
			$results[] = array( 'code' => $code, 'result' => $result );
		}
		return $results;
	}

	/** Generate a fresh 32-char hex IndexNow key (does not persist). */
	public static function generate_key(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/** IndexNow keys are 8–128 chars of [a-zA-Z0-9-]. */
	public static function is_valid_key( string $key ): bool {
		return (bool) preg_match( '/^[a-zA-Z0-9-]{8,128}$/D', $key );
	}

	/** Heuristic: does this host look like a local/staging environment? */
	public static function is_staging_host( string $host ): bool {
		$host = strtolower( $host );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		foreach ( array( '.local', '.test', '.localhost', '.example', '.invalid' ) as $suffix ) {
			if ( str_ends_with( $host, $suffix ) ) {
				return true;
			}
		}
		foreach ( array( 'staging.', 'stage.', 'dev.', 'test.', 'sandbox.' ) as $prefix ) {
			if ( str_starts_with( $host, $prefix ) ) {
				return true;
			}
		}
		return str_contains( $host, '.staging.' ) || str_contains( $host, '.dev.' );
	}

	/** True when submissions must be suppressed (site not public, non-production or staging host). */
	public static function should_skip_environment(): bool {
		if ( ! SWPS_Sitemap_Manager::is_site_public() ) {
			return true;
		}
		if ( function_exists( 'wp_get_environment_type' ) && 'production' !== wp_get_environment_type() ) {
			return true;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return self::is_staging_host( $host );
	}

	/** Why submissions are paused, for the manual submit actions. */
	private static function skip_message(): string {
		if ( ! SWPS_Sitemap_Manager::is_site_public() ) {
			return __( 'IndexNow is paused while Settings > Reading discourages search engines from indexing this site.', 'stratawp-seo' );
		}
		return __( 'IndexNow is paused on non-production environments.', 'stratawp-seo' );
	}

	/**
	 * Build the IndexNow POST body. Pure.
	 *
	 * @param string   $host         Site host.
	 * @param string   $key          IndexNow key.
	 * @param string[] $urls         URLs to submit.
	 * @param string   $key_location Key file's public URL (home_url( '/<key>.txt' )), so it keeps the
	 *                               site's scheme and any subdirectory. Empty falls back to https://<host>/<key>.txt.
	 */
	public static function build_payload( string $host, string $key, array $urls, string $key_location = '' ): array {
		if ( '' === $key_location ) {
			$key_location = 'https://' . $host . '/' . $key . '.txt';
		}
		return array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => $key_location,
			'urlList'     => array_values( $urls ),
		);
	}

	/** Map an HTTP status code to a log-friendly result label. Pure. */
	public static function interpret_response_code( int $code ): string {
		switch ( $code ) {
			case 200:
				return 'ok';
			case 202:
				return 'pending';
			case 400:
				return 'invalid';
			case 403:
				return 'key_not_found';
			case 422:
				return 'host_mismatch';
			case 429:
				return 'rate_limited';
			default:
				return 'error';
		}
	}

	/**
	 * Does a request path exactly match {home path}/{key}.txt? Pure.
	 *
	 * @param string $path      Request path.
	 * @param string $key       IndexNow key.
	 * @param string $home_path Path of home_url() ('' or '/' on a root install, '/blog' on a subdirectory one).
	 */
	public static function key_file_path_matches( string $path, string $key, string $home_path = '' ): bool {
		return rtrim( $home_path, '/' ) . '/' . $key . '.txt' === $path;
	}

	/** Prepend an entry to the bounded activity log (newest first, capped at MAX_LOG). */
	public static function append_log( array $entry ): void {
		$log = get_option( self::OPT_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, self::MAX_LOG );
		update_option( self::OPT_LOG, $log, false );
	}

	/** @return array[] The activity log, newest first. */
	public static function get_log(): array {
		$log = get_option( self::OPT_LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/** Add a URL to the debounce queue (deduped) and schedule a single flush. */
	public static function enqueue_url( string $url ): void {
		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return;
		}
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		if ( ! in_array( $url, $queue, true ) ) {
			$queue[] = $url;
			update_option( self::OPT_QUEUE, $queue, false );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + self::DEBOUNCE_SECONDS, self::CRON_HOOK );
		}
	}

	/**
	 * Auto path: enqueue a post's permalink if IndexNow is enabled, auto-submit is
	 * on, the post type is selected, the URL is sitemap-indexable, we're on
	 * production, and the content actually changed since the last submit.
	 *
	 * @param WP_Post|object $post
	 */
	public function maybe_enqueue_post( $post ): void {
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return;
		}
		if ( ! get_option( self::OPT_ENABLED, 0 ) || ! get_option( self::OPT_AUTO, 1 ) ) {
			return;
		}
		$selected = (array) get_option( self::OPT_POST_TYPES, array() );
		if ( ! in_array( ( $post->post_type ?? '' ), $selected, true ) ) {
			return;
		}
		if ( ! SWPS_Sitemap_Manager::is_post_indexable( $post ) ) {
			return;
		}
		if ( self::should_skip_environment() ) {
			return;
		}
		$modified = (string) ( $post->post_modified_gmt ?? '' );
		if ( '' !== $modified && (string) get_post_meta( $post->ID, self::META_SUBMITTED, true ) === $modified ) {
			return; // No-op resave — content unchanged since last push.
		}
		$url      = get_permalink( $post );
		$previous = (string) get_post_meta( $post->ID, self::META_LAST_URL, true );
		update_post_meta( $post->ID, self::META_LAST_URL, $url );
		update_post_meta( $post->ID, self::META_SUBMITTED, $modified );
		self::enqueue_url( $url );
		if ( '' !== $previous && $previous !== $url ) {
			self::enqueue_url( $previous ); // The slug changed: tell engines the old URL moved.
		}
	}

	/** Fired on every status change: enqueue on publish, submit the dead URL on unpublish. */
	public function on_transition_post_status( string $new_status, string $old_status, $post ): void {
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post->ID ) ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			$this->maybe_enqueue_post( $post );
			return;
		}
		if ( 'publish' === $old_status && 'publish' !== $new_status ) {
			$this->enqueue_removal( (int) $post->ID );
		}
	}

	/**
	 * Check a published post again once its meta is saved. transition_post_status
	 * fires before save_post and the REST meta write, so a post whose noindex,
	 * sitemap exclusion or cross-URL canonical was just removed still looked
	 * ineligible there. A post already queued in this save is skipped by the
	 * no-op resave guard in maybe_enqueue_post().
	 *
	 * @param int            $post_id Post ID.
	 * @param WP_Post|object $post    Post object.
	 */
	public function on_after_insert_post( $post_id, $post ): void {
		if ( ! is_object( $post ) || empty( $post->ID ) || 'publish' !== ( $post->post_status ?? '' ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post->ID ) ) {
			return;
		}
		$this->maybe_enqueue_post( $post );
	}

	/** Fired on trash/delete: submit the last known public URL so engines recrawl (404/410). */
	public function on_delete_post( int $post_id ): void {
		$this->enqueue_removal( $post_id );
	}

	/** Submit a taxonomy term's URL when it changes, if its taxonomy is public + eligible. */
	public function on_term_change( int $term_id, int $tt_id, string $taxonomy ): void {
		$url = $this->eligible_term_url( $term_id, $taxonomy );
		if ( '' !== $url ) {
			self::enqueue_url( $url );
		}

		// A slug or parent change leaves the old link dead: submit it too.
		if ( isset( $this->edited_term_urls[ $term_id ] ) ) {
			$old = $this->edited_term_urls[ $term_id ];
			unset( $this->edited_term_urls[ $term_id ] );
			if ( $old !== $url ) {
				self::enqueue_url( $old );
			}
		}
	}

	/**
	 * Check a term again once Taxonomy Meta has saved it (edited_{$taxonomy}
	 * runs after edited_term), so removing its noindex submits the link.
	 * enqueue_url() drops a link already queued.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy name.
	 */
	public function on_term_saved( int $term_id, int $tt_id, string $taxonomy ): void {
		$url = $this->eligible_term_url( $term_id, $taxonomy );
		if ( '' !== $url ) {
			self::enqueue_url( $url );
		}
	}

	/**
	 * Note a term's link before it is edited, while it still has its old slug.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 */
	public function on_pre_edit_term( int $term_id, string $taxonomy ): void {
		$url = $this->eligible_term_url( $term_id, $taxonomy );
		if ( '' !== $url ) {
			$this->edited_term_urls[ $term_id ] = $url;
		}
	}

	/**
	 * Note a term's link before it is deleted: on delete_term the term row is already gone.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 */
	public function on_pre_delete_term( int $term_id, string $taxonomy ): void {
		$url = $this->eligible_term_url( $term_id, $taxonomy );
		if ( '' !== $url ) {
			$this->deleted_term_urls[ $term_id ] = $url;
		}
	}

	/**
	 * Submit the link noted on pre_delete_term so engines recrawl it (404/410).
	 *
	 * @param int $term_id Term ID.
	 */
	public function on_term_deleted( int $term_id ): void {
		if ( isset( $this->deleted_term_urls[ $term_id ] ) ) {
			self::enqueue_url( $this->deleted_term_urls[ $term_id ] );
			unset( $this->deleted_term_urls[ $term_id ] );
		}
	}

	/**
	 * A term's link if auto-submit is on and the term is public and indexable, else ''.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 */
	private function eligible_term_url( int $term_id, string $taxonomy ): string {
		if ( ! get_option( self::OPT_ENABLED, 0 ) || ! get_option( self::OPT_AUTO, 1 ) ) {
			return '';
		}
		if ( self::should_skip_environment() ) {
			return '';
		}
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || empty( $tax->public ) ) {
			return '';
		}
		if ( ! SWPS_Sitemap_Manager::is_term_indexable( $term_id, $taxonomy ) ) {
			return '';
		}
		$url = get_term_link( $term_id, $taxonomy );
		return is_wp_error( $url ) ? '' : (string) $url;
	}

	/** Enqueue the stashed public URL for a removed/unpublished post. */
	private function enqueue_removal( int $post_id ): void {
		if ( ! get_option( self::OPT_ENABLED, 0 ) || ! get_option( self::OPT_AUTO, 1 ) ) {
			return;
		}
		if ( self::should_skip_environment() ) {
			return;
		}
		$url = (string) get_post_meta( $post_id, self::META_LAST_URL, true );
		if ( '' !== $url ) {
			self::enqueue_url( $url );
		}
	}

	/** AJAX: generate + persist a new IndexNow key (rotation). */
	public function ajax_generate_key(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		$key = self::generate_key();
		update_option( self::OPT_KEY, $key, false );
		wp_send_json_success(
			array(
				'key'          => $key,
				'key_file_url' => home_url( '/' . $key . '.txt' ),
			)
		);
	}

	/** AJAX: submit the full indexable URL set ("Resubmit all"). */
	public function ajax_resubmit_all(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		if ( self::should_skip_environment() ) {
			wp_send_json_error( array( 'message' => self::skip_message() ) );
		}
		$urls    = SWPS_Sitemap_Manager::get_indexable_urls();
		$results = $this->submit_urls( $urls, 'bulk' );
		wp_send_json_success(
			array(
				'submitted' => count( $urls ),
				'batches'   => $results,
			)
		);
	}

	/** AJAX: return the activity log for the admin panel. */
	public function ajax_get_log(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		wp_send_json_success( array( 'log' => self::get_log() ) );
	}

	/** AJAX: manually submit a single post's URL now (bypasses auto-submit toggle). */
	public function ajax_submit_post(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		if ( ! get_option( self::OPT_ENABLED, 0 ) ) {
			wp_send_json_error( array( 'message' => __( 'IndexNow is disabled. Enable it under Sitemaps → IndexNow.', 'stratawp-seo' ) ) );
		}
		if ( self::should_skip_environment() ) {
			wp_send_json_error( array( 'message' => self::skip_message() ) );
		}
		$post = get_post( $post_id );
		if ( ! $post || ! SWPS_Sitemap_Manager::is_post_indexable( $post ) ) {
			wp_send_json_error( array( 'message' => __( 'This URL is not eligible (unpublished, excluded, or noindex).', 'stratawp-seo' ) ) );
		}
		$url     = get_permalink( $post );
		update_post_meta( $post_id, self::META_LAST_URL, $url );
		$results = $this->submit_urls( array( $url ), 'manual' );
		$result  = $results[0]['result'] ?? 'error';
		wp_send_json_success( array( 'result' => $result, 'url' => $url ) );
	}

	/** Serve GET {home path}/{key}.txt with the raw key body (init, priority 1). */
	public function maybe_serve_key_file(): void {
		$key = (string) get_option( self::OPT_KEY, '' );
		if ( ! self::is_valid_key( $key ) ) {
			return;
		}
		$path = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH )
			: '';

		$home_path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( ! self::key_file_path_matches( $path, $key, $home_path ) ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $key );
		exit;
	}
}
