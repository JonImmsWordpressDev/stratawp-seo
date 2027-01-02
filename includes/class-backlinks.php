<?php
/**
 * Backlinks tracker — manual + CSV-import backlink monitoring.
 *
 * Stores user-supplied backlinks in {$wpdb->prefix}swps_backlinks. A daily
 * cron job re-fetches each source page, looks for any link whose href contains
 * the site's host, captures anchor text, and updates a status of:
 *
 *   live    — found at least one link to this domain on the source page
 *   lost    — page loaded fine but no link to this domain anywhere on it
 *   broken  — source page returned an HTTP error (4xx / 5xx) or timed out
 *
 * No external paid index — this tracks a list you give it and tells you what
 * happens to those links over time. Pair with a GSC "Top linking sites" CSV
 * export to get a real-world starting set.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Backlinks {

	public const TABLE        = 'swps_backlinks';
	public const CRON_HOOK    = 'swps_backlinks_daily_verify';
	public const HTTP_TIMEOUT = 12;
	public const VERIFY_BATCH = 25;
	public const DB_VERSION   = '2';
	public const OPT_DB_VER   = 'swps_backlinks_db_version';

	/**
	 * HTTP codes that mean "the site refused the automated request" (bot
	 * protection, auth, rate limiting), not "the page is gone". 999 is
	 * LinkedIn's non-standard bot-rejection code.
	 */
	private const BLOCKED_HTTP_CODES = array( 401, 403, 429, 999 );

	/**
	 * Hosts that serve a login wall to anonymous requests: the page returns
	 * 200 but post content (and any link in it) is never in the HTML, so a
	 * missing link proves nothing.
	 */
	private const AUTHWALLED_HOSTS = array(
		'linkedin.com',
		'facebook.com',
		'instagram.com',
		'x.com',
		'twitter.com',
		'threads.net',
	);

	public function __construct() {
		// Runtime upgrade: ensure the table exists on existing installs that
		// didn't run the activation hook (i.e. plugin updated, not reactivated).
		if ( self::DB_VERSION !== get_option( self::OPT_DB_VER ) ) {
			// v2 adds a unique index on source_url; exact duplicates must go
			// first or the ALTER fails and leaves the table unprotected.
			self::dedupe_existing();
			self::create_tables();
			self::ensure_unique_index();
			update_option( self::OPT_DB_VER, self::DB_VERSION );
		}

		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'init', array( $this, 'maybe_schedule_cron' ) );

		add_action( 'wp_ajax_swps_backlink_save', array( $this, 'ajax_save' ) );
		add_action( 'wp_ajax_swps_backlink_delete', array( $this, 'ajax_delete' ) );
		add_action( 'wp_ajax_swps_backlink_verify', array( $this, 'ajax_verify' ) );
		add_action( 'wp_ajax_swps_backlink_import', array( $this, 'ajax_import' ) );
		add_action( 'wp_ajax_swps_backlink_export', array( $this, 'ajax_export' ) );

		add_action( self::CRON_HOOK, array( $this, 'cron_verify_all' ) );
	}

	// ---------- Schema ----------

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	public static function create_tables(): void {
		global $wpdb;
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source_url   VARCHAR(2048) NOT NULL,
            source_host  VARCHAR(255) NOT NULL DEFAULT '',
            target_url   VARCHAR(2048) NOT NULL DEFAULT '',
            anchor_text  VARCHAR(500) NOT NULL DEFAULT '',
            status       VARCHAR(20)  NOT NULL DEFAULT 'pending',
            http_status  SMALLINT     NOT NULL DEFAULT 0,
            first_seen   DATETIME     NULL,
            last_seen    DATETIME     NULL,
            last_checked DATETIME     NULL,
            notes        TEXT         NULL,
            created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY source_url (source_url(191)),
            KEY status (status),
            KEY source_host (source_host),
            KEY last_checked (last_checked)
        ) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Remove exact-duplicate source_url rows, keeping the oldest (lowest id).
	 * Runs before the v2 unique index is added; near-duplicates (www/scheme/
	 * slash variants) are left alone — only code-level checks catch those.
	 */
	public static function dedupe_existing(): void {
		global $wpdb;
		$table = self::table_name();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}
		$wpdb->query( "DELETE a FROM {$table} a INNER JOIN {$table} b ON a.source_url = b.source_url AND a.id > b.id" );
        // phpcs:enable
	}

	/**
	 * dbDelta silently skips an ALTER that fails (e.g. duplicates present when
	 * adding the unique key), so verify the index exists and retry if not.
	 */
	public static function ensure_unique_index(): void {
		global $wpdb;
		$table = self::table_name();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}
		$exists = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Key_name = 'source_url'" );
		if ( empty( $exists ) ) {
			$wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY source_url (source_url(191))" );
		}
        // phpcs:enable
	}

	public static function schedule_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function unschedule_cron(): void {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
		wp_unschedule_hook( self::CRON_HOOK );
	}

	public function maybe_schedule_cron(): void {
		self::schedule_cron();
	}

	// ---------- Admin menu / assets ----------

	public function register_menu(): void {
		add_submenu_page(
			'stratawp-seo',
			__( 'Backlinks', 'stratawp-seo' ),
			__( 'Backlinks', 'stratawp-seo' ),
			'manage_options',
			'swps-backlinks',
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'stratawp-seo' ) );
		}
		require SWPS_PLUGIN_DIR . 'templates/backlinks-page.php';
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'stratawp-seo_page_swps-backlinks' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'swps-page-backlinks',
			SWPS_PLUGIN_URL . 'admin/css/pages/backlinks.css',
			array( 'swps-tokens', 'swps-components', 'swps-templates' ),
			SWPS_VERSION
		);
		wp_enqueue_script(
			'swps-backlinks',
			SWPS_PLUGIN_URL . 'admin/js/backlinks.js',
			array( 'jquery' ),
			SWPS_VERSION,
			true
		);
		wp_localize_script(
			'swps-backlinks',
			'swpsBacklinks',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'swps_nonce' ),
				'i18n'    => array(
					'verifying'     => __( 'Verifying...', 'stratawp-seo' ),
					'verifyingAll'  => __( 'Verifying all backlinks...', 'stratawp-seo' ),
					'saving'        => __( 'Saving...', 'stratawp-seo' ),
					'importing'     => __( 'Importing...', 'stratawp-seo' ),
					'failed'        => __( 'Request failed.', 'stratawp-seo' ),
					'invalidUrl'    => __( 'Please enter a valid http(s) URL.', 'stratawp-seo' ),
					'confirmDelete' => __( 'Delete this backlink?', 'stratawp-seo' ),
					'imported'      => __( 'Imported %d backlinks.', 'stratawp-seo' ),
					'noNewLinks'    => __( 'No new links found in import.', 'stratawp-seo' ),
				),
			)
		);
	}

	// ---------- AJAX ----------

	public function ajax_save(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}

		$id     = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$source = isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : '';
		$target = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( $_POST['target_url'] ) ) : '';
		$anchor = isset( $_POST['anchor_text'] ) ? sanitize_text_field( wp_unslash( $_POST['anchor_text'] ) ) : '';

		if ( '' === $source || ! preg_match( '#^https?://#i', $source ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid http(s) URL.', 'stratawp-seo' ) ) );
		}

		$dupe_id = $this->find_duplicate_id( $source, $id );
		if ( $dupe_id > 0 ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d: id of the existing backlink row */
						__( 'Already tracking this source URL (entry #%d).', 'stratawp-seo' ),
						$dupe_id
					),
				)
			);
		}

		if ( $id > 0 ) {
			$this->update_row(
				$id,
				array(
					'source_url'  => $source,
					'source_host' => $this->host_of( $source ),
					'target_url'  => $target,
					'anchor_text' => $anchor,
				)
			);
		} else {
			$id = $this->insert_row(
				array(
					'source_url'  => $source,
					'source_host' => $this->host_of( $source ),
					'target_url'  => $target,
					'anchor_text' => $anchor,
					'status'      => 'pending',
					'created_at'  => current_time( 'mysql' ),
				)
			);
			if ( ! $id ) {
				wp_send_json_error( array( 'message' => __( 'Save failed.', 'stratawp-seo' ) ) );
			}
		}

		// Verify immediately so the row shows fresh data.
		$this->verify_one( $id );
		wp_send_json_success(
			array(
				'row'   => $this->get_row( $id ),
				'stats' => $this->get_stats(),
			)
		);
	}

	public function ajax_delete(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid id.', 'stratawp-seo' ) ) );
		}
		global $wpdb;
		$wpdb->delete( self::table_name(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( array( 'stats' => $this->get_stats() ) );
	}

	public function ajax_verify(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}

		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		if ( $id > 0 ) {
			$this->verify_one( $id );
			wp_send_json_success(
				array(
					'row'   => $this->get_row( $id ),
					'stats' => $this->get_stats(),
				)
			);
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 );
		}
		$offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
		$batch  = $this->get_ids_for_verify( $offset, self::VERIFY_BATCH );
		foreach ( $batch as $row_id ) {
			$this->verify_one( (int) $row_id );
		}
		$remaining = max( 0, $this->count_total() - ( $offset + count( $batch ) ) );
		wp_send_json_success(
			array(
				'processed' => count( $batch ),
				'next'      => $offset + count( $batch ),
				'remaining' => $remaining,
				'stats'     => $this->get_stats(),
			)
		);
	}

	public function ajax_import(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		$raw = isset( $_POST['csv'] ) ? (string) wp_unslash( $_POST['csv'] ) : '';
		if ( '' === trim( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to import.', 'stratawp-seo' ) ) );
		}

		$imported = $this->import_csv( $raw );
		wp_send_json_success(
			array(
				'imported' => $imported,
				'stats'    => $this->get_stats(),
			)
		);
	}

	public function ajax_export(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'stratawp-seo' ) );
		}
		$rows = $this->get_all();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="stratawp-backlinks-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'source_url', 'target_url', 'anchor_text', 'status', 'http_status', 'first_seen', 'last_seen', 'last_checked' ) );
		foreach ( $rows as $r ) {
			fputcsv(
				$out,
				array(
					$r['source_url'],
					$r['target_url'],
					$r['anchor_text'],
					$r['status'],
					$r['http_status'],
					$r['first_seen'],
					$r['last_seen'],
					$r['last_checked'],
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	// ---------- CSV ----------

	/**
	 * Import CSV. Accepts either:
	 *   - GSC "Top linking sites" export (single column of source domains)
	 *   - Generic source_url[,target_url[,anchor_text]] CSV
	 *   - One URL per line
	 *
	 * Returns count of newly inserted rows. Existing source_urls are skipped,
	 * compared in normalized form so www/scheme/trailing-slash variants of an
	 * already-tracked URL don't create near-duplicate rows.
	 */
	public function import_csv( string $raw ): int {
		$raw   = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		$lines = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );

		$existing = array();
		foreach ( $this->get_all_source_urls() as $url ) {
			$existing[ self::normalize_source_url( $url ) ] = true;
		}
		$count = 0;

		foreach ( $lines as $i => $line ) {
			// Skip header rows (first non-URL row).
			if ( 0 === $i && false === stripos( $line, 'http' ) ) {
				continue;
			}
			$cols = str_getcsv( $line );
			if ( empty( $cols ) ) {
				continue;
			}
			$source = trim( (string) $cols[0] );
			if ( '' === $source ) {
				continue;
			}
			// Bare-domain rows from GSC — promote to https://.
			if ( ! preg_match( '#^https?://#i', $source ) ) {
				if ( preg_match( '#^[a-z0-9.-]+\.[a-z]{2,}$#i', $source ) ) {
					$source = 'https://' . ltrim( $source, '/' );
				} else {
					continue;
				}
			}
			$norm = self::normalize_source_url( $source );
			if ( isset( $existing[ $norm ] ) ) {
				continue;
			}
			$target = isset( $cols[1] ) ? trim( (string) $cols[1] ) : '';
			$anchor = isset( $cols[2] ) ? trim( (string) $cols[2] ) : '';

			$id = $this->insert_row(
				array(
					'source_url'  => esc_url_raw( $source ),
					'source_host' => $this->host_of( $source ),
					'target_url'  => $target ? esc_url_raw( $target ) : '',
					'anchor_text' => sanitize_text_field( $anchor ),
					'status'      => 'pending',
					'created_at'  => current_time( 'mysql' ),
				)
			);
			if ( $id ) {
				$existing[ $norm ] = true;
				++$count;
			}
		}
		return $count;
	}

	// ---------- Cron ----------

	public function cron_verify_all(): void {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}
		$offset = 0;
		do {
			$batch = $this->get_ids_for_verify( $offset, self::VERIFY_BATCH );
			foreach ( $batch as $id ) {
				$this->verify_one( (int) $id );
				usleep( 250000 ); // 0.25s — be polite.
			}
			$offset += count( $batch );
		} while ( ! empty( $batch ) );
	}

	// ---------- Verify ----------

	/**
	 * Map a verification fetch result to a backlink status.
	 *
	 * @param int    $http_code   HTTP response code (0 if the request failed).
	 * @param bool   $link_found  Whether a link to this site was found in the body.
	 * @param string $source_host Host of the source page.
	 * @return string One of 'live', 'lost', 'blocked', 'broken'.
	 */
	public static function classify_check( int $http_code, bool $link_found, string $source_host ): string {
		if ( in_array( $http_code, self::BLOCKED_HTTP_CODES, true ) ) {
			return 'blocked';
		}
		if ( $http_code < 200 || $http_code >= 400 ) {
			return 'broken';
		}
		if ( $link_found ) {
			return 'live';
		}
		if ( self::is_authwalled_host( $source_host ) ) {
			return 'blocked';
		}
		return 'lost';
	}

	/**
	 * Whether $host is (a subdomain of) a platform that login-walls
	 * anonymous requests.
	 *
	 * @param string $host Host of the source page.
	 */
	private static function is_authwalled_host( string $host ): bool {
		$host = strtolower( $host );
		foreach ( self::AUTHWALLED_HOSTS as $walled ) {
			if ( $host === $walled || str_ends_with( $host, '.' . $walled ) ) {
				return true;
			}
		}
		return false;
	}

	public function verify_one( int $id ): array {
		$row = $this->get_row( $id );
		if ( ! $row ) {
			return array();
		}

		$source = (string) $row['source_url'];
		$now    = current_time( 'mysql' );
		$resp   = wp_remote_get(
			$source,
			array(
				'timeout'     => self::HTTP_TIMEOUT,
				'redirection' => 4,
				'user-agent'  => 'StrataWP-SEO/' . SWPS_VERSION . ' (+https://stratawpseo.com; backlink verifier)',
				'headers'     => array( 'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8' ),
			)
		);

		$update = array(
			'last_checked' => $now,
			'http_status'  => 0,
			'status'       => 'broken',
			'anchor_text'  => $row['anchor_text'],
			'target_url'   => $row['target_url'],
		);

		if ( is_wp_error( $resp ) ) {
			$update['notes'] = mb_substr( (string) $resp->get_error_message(), 0, 200 );
		} else {
			$code                  = (int) wp_remote_retrieve_response_code( $resp );
			$update['http_status'] = $code;

			$found = null;
			if ( $code >= 200 && $code < 400 ) {
				$found = $this->find_link( (string) wp_remote_retrieve_body( $resp ) );
			}

			$status           = self::classify_check( $code, null !== $found, $this->host_of( $source ) );
			$update['status'] = $status;

			if ( 'live' === $status ) {
				$update['anchor_text'] = '' !== ( $found['anchor'] ?? '' ) ? $found['anchor'] : $row['anchor_text'];
				$update['target_url']  = '' !== ( $found['href'] ?? '' ) ? $found['href'] : $row['target_url'];
				$update['notes']       = '';
				if ( empty( $row['first_seen'] ) ) {
					$update['first_seen'] = $now;
				}
				$update['last_seen'] = $now;
			} elseif ( 'blocked' === $status ) {
				$update['notes'] = in_array( $code, self::BLOCKED_HTTP_CODES, true )
					? sprintf( /* translators: %d HTTP status */ __( 'Site blocks automated link checkers (HTTP %d) — verify manually.', 'stratawp-seo' ), $code )
					: __( 'Site shows a login wall to automated checkers — verify manually.', 'stratawp-seo' );
			} elseif ( 'lost' === $status ) {
				$update['notes'] = __( 'Page loaded but contained no link to this site.', 'stratawp-seo' );
			} else {
				$update['notes'] = sprintf( /* translators: %d HTTP status */ __( 'HTTP %d', 'stratawp-seo' ), $code );
			}
		}

		$this->update_row( $id, $update );
		return $this->get_row( $id );
	}

	/**
	 * Look for any anchor in $html whose href contains the home host. Returns
	 * the first match's href + anchor text, or null.
	 *
	 * @return array{href:string, anchor:string}|null
	 */
	private function find_link( string $html ): ?array {
		$home_host = $this->home_host();
		if ( '' === $home_host ) {
			return null;
		}

		if ( ! preg_match_all( '#<a\b([^>]*?)href\s*=\s*["\']([^"\']+)["\']([^>]*)>(.*?)</a>#is', $html, $m, PREG_SET_ORDER ) ) {
			return null;
		}

		foreach ( $m as $match ) {
			$href = html_entity_decode( trim( $match[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( 0 === strpos( $href, '//' ) ) {
				$href = 'https:' . $href;
			}
			// The page is third-party: only a real web link counts, never
			// javascript:, data: or other schemes that happen to parse a host.
			if ( ! preg_match( '#^https?://#i', $href ) ) {
				continue;
			}
			$href_host = $this->host_of( $href );
			if ( '' !== $href_host && $this->hosts_match( $href_host, $home_host ) ) {
				$anchor = trim( wp_strip_all_tags( $match[4] ) );
				if ( mb_strlen( $anchor ) > 200 ) {
					$anchor = mb_substr( $anchor, 0, 200 );
				}
				return array(
					'href'   => esc_url_raw( $href ),
					'anchor' => $anchor,
				);
			}
		}
		return null;
	}

	private function hosts_match( string $a, string $b ): bool {
		$a = strtolower( preg_replace( '/^www\./i', '', $a ) ?: $a );
		$b = strtolower( preg_replace( '/^www\./i', '', $b ) ?: $b );
		return $a === $b;
	}

	private function host_of( string $url ): string {
		$h = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $h ) ? strtolower( $h ) : '';
	}

	private function home_host(): string {
		return $this->host_of( home_url() );
	}

	// ---------- Storage ----------

	public function insert_row( array $data ): int {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( self::table_name(), $data );
		return (int) $wpdb->insert_id;
	}

	public function update_row( int $id, array $data ): void {
		if ( $id <= 0 || empty( $data ) ) {
			return;
		}
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( self::table_name(), $data, array( 'id' => $id ) );
	}

	public function get_row( int $id ): ?array {
		global $wpdb;
		$table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function get_all( string $status_filter = '', string $order_by = 'last_checked DESC' ): array {
		global $wpdb;
		$table = self::table_name();
		$allow = array( 'last_checked DESC', 'last_seen DESC', 'first_seen DESC', 'source_host ASC' );
		if ( ! in_array( $order_by, $allow, true ) ) {
			$order_by = 'last_checked DESC';
		}
		if ( '' !== $status_filter ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY {$order_by}", $status_filter ), ARRAY_A );
		} else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY {$order_by}", ARRAY_A );
		}
		return is_array( $rows ) ? $rows : array();
	}

	public function get_all_source_urls(): array {
		global $wpdb;
		$table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return array_map( 'strval', (array) $wpdb->get_col( "SELECT source_url FROM {$table}" ) );
	}

	/**
	 * Reduce a URL to its dedupe identity: host + path (+ query), with the
	 * scheme, www. prefix, fragment, and trailing slash stripped, so
	 * http://www.example.com/page/ and https://example.com/page count as the
	 * same backlink. Path and query casing are preserved (case-sensitive
	 * servers exist); hosts are not.
	 */
	public static function normalize_source_url( string $url ): string {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return strtolower( rtrim( $url, '/' ) );
		}
		$host = strtolower( (string) $parts['host'] );
		$host = preg_replace( '/^www\./', '', $host ) ?: $host;
		if ( ! empty( $parts['port'] ) ) {
			$host .= ':' . (int) $parts['port'];
		}
		$norm = $host . rtrim( (string) ( $parts['path'] ?? '' ), '/' );
		if ( ! empty( $parts['query'] ) ) {
			$norm .= '?' . $parts['query'];
		}
		return $norm;
	}

	/**
	 * Id of an existing row tracking the same source URL (in normalized form),
	 * or 0 if none. $exclude_id skips the row being edited so updating a row
	 * without changing its URL doesn't match itself.
	 */
	public function find_duplicate_id( string $source_url, int $exclude_id = 0 ): int {
		$norm = self::normalize_source_url( $source_url );
		if ( '' === $norm ) {
			return 0;
		}
		global $wpdb;
		$table = self::table_name();
		// Normalization can't be expressed as an index lookup; the table is a
		// hand-curated list (tens to hundreds of rows), so scan it.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( "SELECT id, source_url FROM {$table}", ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$row_id = (int) $row['id'];
			if ( $row_id === $exclude_id ) {
				continue;
			}
			if ( self::normalize_source_url( (string) $row['source_url'] ) === $norm ) {
				return $row_id;
			}
		}
		return 0;
	}

	public function get_ids_for_verify( int $offset, int $limit ): array {
		global $wpdb;
		$table  = self::table_name();
		$offset = max( 0, $offset );
		$limit  = max( 1, min( 100, $limit ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM {$table} ORDER BY (last_checked IS NULL) DESC, last_checked ASC LIMIT %d, %d",
					$offset,
					$limit
				)
			)
		);
	}

	public function count_total(): int {
		global $wpdb;
		$table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	public function get_stats(): array {
		global $wpdb;
		$table = self::table_name();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$by_status = $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$table} GROUP BY status", ARRAY_A );
		$stats     = array(
			'total'   => 0,
			'live'    => 0,
			'lost'    => 0,
			'broken'  => 0,
			'blocked' => 0,
			'pending' => 0,
		);
		foreach ( $by_status as $r ) {
			$key             = (string) $r['status'];
			$stats[ $key ]   = (int) $r['c'];
			$stats['total'] += (int) $r['c'];
		}

		$now30                   = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) ?: time() );
		$stats['new_30d']        = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE first_seen IS NOT NULL AND first_seen >= %s",
				$now30
			)
		);
		$stats['lost_30d']       = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = 'lost' AND last_checked >= %s",
				$now30
			)
		);
		$stats['unique_domains'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT source_host) FROM {$table} WHERE source_host <> ''" );
        // phpcs:enable

		return $stats;
	}

	/**
	 * 3 most-recently-changed backlinks for the dashboard tile.
	 *
	 * @return array<int, array{label:string,url:string,status:string,when:string}>
	 */
	public function get_dashboard_recent( int $limit = 3 ): array {
		global $wpdb;
		$table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_host, source_url, status, last_checked FROM {$table} WHERE last_checked IS NOT NULL ORDER BY last_checked DESC LIMIT %d",
				max( 1, min( 10, $limit ) )
			),
			ARRAY_A
		);
		return array_map(
			static function ( $r ) {
				return array(
					'label'  => '' !== $r['source_host'] ? $r['source_host'] : $r['source_url'],
					'url'    => $r['source_url'],
					'status' => $r['status'],
					'when'   => $r['last_checked'],
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}
}
