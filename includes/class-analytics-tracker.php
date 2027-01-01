<?php
/**
 * On-site analytics tracking.
 *
 * Lightweight page view tracking with time on page, scroll depth,
 * and bounce detection. Cookie-free, GDPR-friendly.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Analytics_Tracker {

	private const RAW_TABLE   = 'swps_analytics';
	private const DAILY_TABLE = 'swps_analytics_daily';
	private const CRON_HOOK   = 'swps_analytics_aggregate';

	public function __construct() {
		// Record endpoint — available to all visitors (nopriv).
		add_action( 'wp_ajax_swps_track', array( $this, 'ajax_track' ) );
		add_action( 'wp_ajax_nopriv_swps_track', array( $this, 'ajax_track' ) );

		// Frontend tracking script.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracker' ) );

		// Aggregation cron.
		add_action( self::CRON_HOOK, array( $this, 'aggregate_and_prune' ) );
	}

	/**
	 * Create custom database tables. Called on activation.
	 */
	public static function create_tables(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$raw     = $wpdb->prefix . self::RAW_TABLE;
		$daily   = $wpdb->prefix . self::DAILY_TABLE;

		$sql_raw = "CREATE TABLE {$raw} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            page_url VARCHAR(500) NOT NULL DEFAULT '',
            referrer VARCHAR(500) NOT NULL DEFAULT '',
            time_on_page SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            scroll_depth TINYINT UNSIGNED NOT NULL DEFAULT 0,
            is_bounce TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            ai_source VARCHAR(32) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_created_at (created_at),
            KEY idx_post_id (post_id),
            KEY idx_ai_source (ai_source)
        ) {$charset};";

		$sql_daily = "CREATE TABLE {$daily} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            date DATE NOT NULL,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            avg_time_on_page SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            avg_scroll_depth TINYINT UNSIGNED NOT NULL DEFAULT 0,
            bounces INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY idx_post_date (post_id, date)
        ) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_raw );
		dbDelta( $sql_daily );
	}

	/**
	 * Schedule the daily aggregation cron.
	 */
	public static function schedule_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule the aggregation cron.
	 */
	public static function unschedule_cron(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );

		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	/**
	 * Enqueue the frontend tracking snippet.
	 */
	public function enqueue_tracker(): void {
		if ( is_admin() ) {
			return;
		}

		if ( ! get_option( 'swps_analytics_enabled', 1 ) ) {
			return;
		}

		// Exclude admin users if configured.
		if ( get_option( 'swps_analytics_exclude_admins', 1 ) && current_user_can( 'manage_options' ) ) {
			return;
		}

		$post_id = is_singular() ? get_the_ID() : 0;

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_script(
			'swps-analytics-tracker',
			SWPS_PLUGIN_URL . "admin/js/analytics-tracker{$suffix}.js",
			array(),
			SWPS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);

		wp_localize_script(
			'swps-analytics-tracker',
			'swpsTracker',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'post_id'  => $post_id,
				'nonce'    => wp_create_nonce( 'swps_track' ),
			)
		);
	}

	/**
	 * AJAX handler: Record a page hit.
	 */
	public function ajax_track(): void {
		// No nonce on purpose. Every visitor is handed the same anonymous
		// nonce, so it proves nothing about who is calling — and pages served
		// from a page cache carry a nonce that expires after 12-24h, which
		// silently stopped all tracking on cached sites. What protects the
		// table instead: same-site Origin, a real published post, a same-site
		// page URL, and a per-visitor cap.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		global $wpdb;

		// Tracking switched off: store nothing, even from pages still in a
		// page cache that keep sending pings. Same reply, so they log no error.
		if ( ! get_option( 'swps_analytics_enabled', 1 ) ) {
			self::respond_ignored();
			return;
		}

		$server   = $_SERVER; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared, never stored or echoed.
		$home     = home_url();
		$post_id  = absint( $_POST['post_id'] ?? 0 );
		$page_url = esc_url_raw( wp_unslash( (string) ( $_POST['page_url'] ?? '' ) ) );
		$referrer = esc_url_raw( wp_unslash( (string) ( $_POST['referrer'] ?? '' ) ) );

		if ( ! self::origin_allowed( (string) ( $server['HTTP_ORIGIN'] ?? '' ), $home )
			|| ! self::same_site_url( $page_url, $home )
			|| ( $post_id > 0 && 'publish' !== get_post_status( $post_id ) ) ) {
			self::respond_ignored();
			return;
		}

		$ip = SWPS_Crawler_Verification::client_ip( $server, (string) get_option( 'swps_trusted_proxy_header', 'none' ) );
		if ( ! $this->within_visitor_cap( $ip ) ) {
			self::respond_ignored();
			return;
		}

		$time_on_page = min( absint( $_POST['time_on_page'] ?? 0 ), 3600 );
		$scroll_depth = min( absint( $_POST['scroll_depth'] ?? 0 ), 100 );
		$is_bounce    = absint( $_POST['is_bounce'] ?? 1 ) ? 1 : 0;
		$ai_source    = SWPS_AI_Referrals::classify_visit( $referrer, $page_url );

		$data = array(
			'post_id'      => $post_id,
			'page_url'     => $page_url,
			'referrer'     => $referrer,
			'time_on_page' => $time_on_page,
			'scroll_depth' => $scroll_depth,
			'is_bounce'    => $is_bounce,
			'ai_source'    => $ai_source,
		);

		/**
		 * Filter tracking data before storage.
		 *
		 * Return empty array to block this hit.
		 *
		 * @param array $data    Tracking data.
		 * @param int   $post_id Post ID.
		 */
		$data = SWPS_Hooks::filter_analytics_track( $data, $post_id );

		if ( empty( $data ) ) {
			wp_send_json_success();
			return;
		}

		// page_url and referrer are VARCHAR(500): wpdb refuses the whole row,
		// rather than cutting, when a value is longer than its column.
		foreach ( array( 'page_url', 'referrer' ) as $field ) {
			if ( isset( $data[ $field ] ) && is_string( $data[ $field ] ) ) {
				$data[ $field ] = self::fit_url( $data[ $field ] );
			}
		}

		$table = $wpdb->prefix . self::RAW_TABLE;

		$wpdb->insert(
			$table,
			$data,
			array(
				'%d',
				'%s',
				'%s',
				'%d',
				'%d',
				'%d',
				'%s',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		wp_send_json_success();
	}

	/** Length of the page_url and referrer columns. */
	public const URL_MAX_LEN = 500;

	/**
	 * Shorten a URL to fit a column of $max characters: drop the fragment,
	 * then the query string, then cut the path at a character boundary
	 * without leaving half a percent-escape.
	 *
	 * @param string $url The sanitized URL.
	 * @param int    $max Maximum length in bytes (never more characters).
	 */
	public static function fit_url( string $url, int $max = self::URL_MAX_LEN ): string {
		if ( strlen( $url ) <= $max ) {
			return $url;
		}

		$hash = strpos( $url, '#' );
		if ( false !== $hash ) {
			$url = substr( $url, 0, $hash );
			if ( strlen( $url ) <= $max ) {
				return $url;
			}
		}

		$query = strpos( $url, '?' );
		if ( false !== $query ) {
			$url = substr( $url, 0, $query );
			if ( strlen( $url ) <= $max ) {
				return $url;
			}
		}

		$url = mb_strcut( $url, 0, max( 0, $max ), 'UTF-8' );

		// A '%' in the last two bytes starts an escape the cut left incomplete.
		$percent = strrpos( substr( $url, -2 ), '%' );
		if ( false !== $percent ) {
			$url = substr( $url, 0, strlen( $url ) - 2 + $percent );
		}

		return $url;
	}

	/** Hits one visitor (salted IP hash) may record per window. */
	public const VISITOR_CAP = 60;

	/** Window for VISITOR_CAP, in seconds. */
	public const VISITOR_WINDOW = 600;

	/**
	 * Pure: may a tracking ping with this Origin header be recorded?
	 *
	 * Browsers send Origin on every POST, including sendBeacon, so a page on
	 * another site can't make visitors' browsers pad our numbers. An absent
	 * Origin (old browsers, non-browser clients) is allowed; the other
	 * checks still apply.
	 *
	 * @param string $origin Origin header value, '' when absent.
	 * @param string $home   home_url().
	 */
	public static function origin_allowed( string $origin, string $home ): bool {
		if ( '' === $origin ) {
			return true;
		}
		$o = wp_parse_url( $origin );
		$h = wp_parse_url( $home );
		if ( empty( $o['host'] ) || empty( $h['host'] ) ) {
			return false;
		}
		return strtolower( $o['host'] ) === strtolower( $h['host'] )
			&& (int) ( $o['port'] ?? 0 ) === (int) ( $h['port'] ?? 0 );
	}

	/**
	 * Pure: is $url a page on this site (same host as home)?
	 *
	 * @param string $url  Candidate page URL.
	 * @param string $home home_url().
	 */
	public static function same_site_url( string $url, string $home ): bool {
		$u = wp_parse_url( $url );
		$h = wp_parse_url( $home );
		return ! empty( $u['host'] ) && ! empty( $h['host'] ) && strtolower( $u['host'] ) === strtolower( $h['host'] );
	}

	/**
	 * Count this hit against the visitor's cap; false once over it.
	 *
	 * Keyed by a salted hash so raw IPs are never stored.
	 *
	 * @param string $ip Client IP.
	 */
	private function within_visitor_cap( string $ip ): bool {
		if ( '' === $ip ) {
			return true;
		}
		$key   = 'swps_trk_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 24 );
		$count = (int) get_transient( $key );
		if ( $count >= self::VISITOR_CAP ) {
			return false;
		}
		set_transient( $key, $count + 1, self::VISITOR_WINDOW );
		return true;
	}

	/**
	 * Same reply as a recorded hit, so a flood can't probe which rule tripped.
	 */
	private static function respond_ignored(): void {
		wp_send_json_success();
	}

	/**
	 * Aggregate raw hits older than 7 days into daily summary, then prune.
	 *
	 * Only whole UTC days are rolled up, so each day normally lands in one
	 * run. When a day does arrive in two parts (an older daily row, or a
	 * late hit), the merge weights each part's averages by its views. The
	 * averages are assigned before views, because MySQL applies the
	 * assignments left to right.
	 */
	public function aggregate_and_prune(): void {
		global $wpdb;

		$raw   = $wpdb->prefix . self::RAW_TABLE;
		$daily = $wpdb->prefix . self::DAILY_TABLE;

		$cutoff = gmdate( 'Y-m-d 00:00:00', strtotime( '-7 days' ) );

		// Aggregate raw rows into daily summary.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$daily} (post_id, date, views, avg_time_on_page, avg_scroll_depth, bounces)
             SELECT post_id, DATE(created_at), COUNT(*), AVG(time_on_page), AVG(scroll_depth), SUM(is_bounce)
             FROM {$raw}
             WHERE created_at < %s
             GROUP BY post_id, DATE(created_at)
             ON DUPLICATE KEY UPDATE
                avg_time_on_page = (avg_time_on_page * views + VALUES(avg_time_on_page) * VALUES(views)) / (views + VALUES(views)),
                avg_scroll_depth = (avg_scroll_depth * views + VALUES(avg_scroll_depth) * VALUES(views)) / (views + VALUES(views)),
                views = views + VALUES(views),
                bounces = bounces + VALUES(bounces)",
				$cutoff
			)
		);

		// Roll up AI referral data BEFORE deleting raw rows.
		SWPS_AI_Referrals::aggregate( $cutoff );

		// Delete aggregated raw rows.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$raw} WHERE created_at < %s",
				$cutoff
			)
		);

		// Prune daily summary beyond retention.
		$retention_days = (int) get_option( 'swps_analytics_retention', 90 );
		$prune_date     = gmdate( 'Y-m-d', strtotime( "-{$retention_days} days" ) );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$daily} WHERE date < %s",
				$prune_date
			)
		);
	}

	/**
	 * Total views over the last $days days and the $days before that.
	 *
	 * Counts raw hits and the daily rollup together, since the rollup moves
	 * hits older than a week out of the raw table.
	 *
	 * @param int $days Days in each period.
	 * @return array{views: int, prev_views: int}
	 */
	public static function view_totals( int $days ): array {
		global $wpdb;

		$raw        = $wpdb->prefix . self::RAW_TABLE;
		$daily      = $wpdb->prefix . self::DAILY_TABLE;
		$since      = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
		$prev_since = gmdate( 'Y-m-d', strtotime( '-' . ( $days * 2 ) . ' days' ) );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(CASE WHEN date >= %s THEN views ELSE 0 END) AS views,
                        SUM(CASE WHEN date < %s THEN views ELSE 0 END) AS prev_views
                 FROM (
                     SELECT DATE(created_at) AS date, 1 AS views
                     FROM {$raw}
                     WHERE DATE(created_at) >= %s
                     UNION ALL
                     SELECT date, views
                     FROM {$daily}
                     WHERE date >= %s
                 ) combined",
				$since,
				$since,
				$prev_since,
				$prev_since
			),
			ARRAY_A
		);
        // phpcs:enable

		return array(
			'views'      => (int) ( $row['views'] ?? 0 ),
			'prev_views' => (int) ( $row['prev_views'] ?? 0 ),
		);
	}

	/**
	 * Get page view stats for the dashboard.
	 *
	 * @param int $days Number of days to look back.
	 * @return array Daily view data.
	 */
	public function get_daily_stats( int $days = 30 ): array {
		global $wpdb;

		$raw   = $wpdb->prefix . self::RAW_TABLE;
		$daily = $wpdb->prefix . self::DAILY_TABLE;
		$since = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		// Combine raw (recent) + daily (aggregated) data.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT date, SUM(views) as views, SUM(avg_time * views) / SUM(views) as avg_time,
                    SUM(avg_scroll * views) / SUM(views) as avg_scroll, SUM(bounces) as bounces
             FROM (
                 SELECT DATE(created_at) as date, 1 as views, time_on_page as avg_time,
                        scroll_depth as avg_scroll, is_bounce as bounces
                 FROM {$raw}
                 WHERE DATE(created_at) >= %s
                 UNION ALL
                 SELECT date, views, avg_time_on_page as avg_time,
                        avg_scroll_depth as avg_scroll, bounces
                 FROM {$daily}
                 WHERE date >= %s
             ) combined
             GROUP BY date
             ORDER BY date ASC",
				$since,
				$since
			),
			ARRAY_A
		);

		return $results ?: array();
	}

	/**
	 * Get top pages by views.
	 *
	 * @param int $days  Number of days.
	 * @param int $limit Max pages.
	 * @return array Top pages data.
	 */
	public function get_top_pages( int $days = 30, int $limit = 20 ): array {
		global $wpdb;

		$raw   = $wpdb->prefix . self::RAW_TABLE;
		$daily = $wpdb->prefix . self::DAILY_TABLE;
		$since = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, SUM(views) as views, SUM(avg_time * views) / SUM(views) as avg_time_on_page,
                    SUM(avg_scroll * views) / SUM(views) as avg_scroll_depth, SUM(bounces) as bounces
             FROM (
                 SELECT post_id, 1 as views, time_on_page as avg_time,
                        scroll_depth as avg_scroll, is_bounce as bounces
                 FROM {$raw}
                 WHERE DATE(created_at) >= %s AND post_id > 0
                 UNION ALL
                 SELECT post_id, views, avg_time_on_page as avg_time,
                        avg_scroll_depth as avg_scroll, bounces
                 FROM {$daily}
                 WHERE date >= %s AND post_id > 0
             ) combined
             GROUP BY post_id
             ORDER BY views DESC
             LIMIT %d",
				$since,
				$since,
				$limit
			),
			ARRAY_A
		);

		return $results ?: array();
	}

	/**
	 * Get stats for a single post.
	 *
	 * @param int $post_id Post ID.
	 * @param int $days    Number of days.
	 * @return array Post stats.
	 */
	public function get_post_stats( int $post_id, int $days = 30 ): array {
		global $wpdb;

		$raw   = $wpdb->prefix . self::RAW_TABLE;
		$daily = $wpdb->prefix . self::DAILY_TABLE;
		$since = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(views) as views, SUM(avg_time * views) / SUM(views) as avg_time_on_page,
                    SUM(avg_scroll * views) / SUM(views) as avg_scroll_depth, SUM(bounces) as bounces
             FROM (
                 SELECT 1 as views, time_on_page as avg_time,
                        scroll_depth as avg_scroll, is_bounce as bounces
                 FROM {$raw}
                 WHERE post_id = %d AND DATE(created_at) >= %s
                 UNION ALL
                 SELECT views, avg_time_on_page as avg_time,
                        avg_scroll_depth as avg_scroll, bounces
                 FROM {$daily}
                 WHERE post_id = %d AND date >= %s
             ) combined",
				$post_id,
				$since,
				$post_id,
				$since
			),
			ARRAY_A
		);

		if ( ! $result || ! $result['views'] ) {
			return array(
				'views'            => 0,
				'avg_time_on_page' => 0,
				'avg_scroll_depth' => 0,
				'bounce_rate'      => 0,
			);
		}

		return array(
			'views'            => (int) $result['views'],
			'avg_time_on_page' => (int) round( $result['avg_time_on_page'] ),
			'avg_scroll_depth' => (int) round( $result['avg_scroll_depth'] ),
			'bounce_rate'      => $result['views'] > 0
				? round( ( $result['bounces'] / $result['views'] ) * 100 )
				: 0,
		);
	}

	/**
	 * Get a prepared LEFT JOIN clause exposing summed views per post over
	 * the last $days days as `swps_views_sort.views`.
	 *
	 * Combines raw (recent) + daily (aggregated) data the same way as
	 * get_post_stats(), so sorting matches the displayed view counts.
	 * Used by the posts list "Views (30d)" column sort.
	 *
	 * @param int $days Number of days to look back.
	 * @return string Prepared SQL JOIN clause.
	 */
	public function get_views_orderby_join( int $days = 30 ): string {
		global $wpdb;

		$raw   = $wpdb->prefix . self::RAW_TABLE;
		$daily = $wpdb->prefix . self::DAILY_TABLE;
		$since = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->prepare(
			" LEFT JOIN (
                 SELECT post_id, SUM(views) as views
                 FROM (
                     SELECT post_id, 1 as views
                     FROM {$raw}
                     WHERE DATE(created_at) >= %s AND post_id > 0
                     UNION ALL
                     SELECT post_id, views
                     FROM {$daily}
                     WHERE date >= %s AND post_id > 0
                 ) combined
                 GROUP BY post_id
             ) swps_views_sort ON swps_views_sort.post_id = {$wpdb->posts}.ID",
			$since,
			$since
		);
	}

	/**
	 * Drop custom tables. Called on uninstall.
	 */
	public static function drop_tables(): void {
		global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}" . self::RAW_TABLE );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}" . self::DAILY_TABLE );
	}
}
