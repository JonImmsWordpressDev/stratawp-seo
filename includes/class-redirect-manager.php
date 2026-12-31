<?php
/**
 * Redirect Manager — storage, matching, and execution.
 *
 * Intercepts requests via template_redirect at priority 1.
 * Supports exact and regex matching, 301/302/307/410 types.
 * Logs 404s for redirect suggestions.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Redirect_Manager {

	private const REDIRECTS_TABLE = 'swps_redirects';
	private const LOG_TABLE       = 'swps_404_log';
	private const CACHE_KEY       = 'swps_redirects_cache';

	/**
	 * Schema version of the two tables. Version 2 makes the 404 log's
	 * url(191) index non-unique, so URLs that share their first 191
	 * characters each get a row.
	 */
	public const DB_VERSION = '2';
	public const OPT_DB_VER = 'swps_redirects_db_version';

	/**
	 * Most descendants redirected when a hierarchical post's URL changes, so a
	 * huge page tree cannot stall a save.
	 */
	public const MAX_DESCENDANT_REDIRECTS = 200;

	/**
	 * Links of terms about to be edited, noted on edit_terms (before the
	 * update) and compared with the new link on edited_term.
	 *
	 * @var array<int, string>
	 */
	private array $term_links_before = array();

	/**
	 * Upgrade the tables when needed and register the hooks.
	 */
	public function __construct() {
		// Runtime upgrade for installs updated without reactivation.
		if ( self::DB_VERSION !== get_option( self::OPT_DB_VER ) ) {
			self::create_tables();
			update_option( self::OPT_DB_VER, self::DB_VERSION );
		}

		// Execute redirects — must be very early.
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );

		// Log 404s.
		add_action( 'template_redirect', array( $this, 'maybe_log_404' ), 99 );

		// Auto-redirect on slug change.
		if ( get_option( 'swps_auto_redirect_slug_change', 1 ) ) {
			add_action( 'post_updated', array( $this, 'detect_slug_change' ), 10, 3 );
			add_action( 'edit_terms', array( $this, 'note_term_link' ), 10, 2 );
			add_action( 'edited_term', array( $this, 'detect_term_slug_change' ), 10, 3 );
		}

		// AJAX handlers.
		add_action( 'wp_ajax_swps_add_redirect', array( $this, 'ajax_add_redirect' ) );
		add_action( 'wp_ajax_swps_delete_redirect', array( $this, 'ajax_delete_redirect' ) );
		add_action( 'wp_ajax_swps_get_redirects', array( $this, 'ajax_get_redirects' ) );
		add_action( 'wp_ajax_swps_get_404s', array( $this, 'ajax_get_404s' ) );
		add_action( 'wp_ajax_swps_delete_404', array( $this, 'ajax_delete_404' ) );
		add_action( 'wp_ajax_swps_suggest_redirect_target', array( $this, 'ajax_suggest_redirect_target' ) );
		add_action( 'wp_ajax_swps_bulk_delete_404s', array( $this, 'ajax_bulk_delete_404s' ) );
		add_action( 'wp_ajax_swps_bulk_redirect_404s', array( $this, 'ajax_bulk_redirect_404s' ) );
	}

	/**
	 * Check if current request matches a redirect and execute it.
	 */
	public function maybe_redirect(): void {
		if ( is_admin() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path is only matched against stored sources and cleaned by clean_path(); unchanged from before #217.
		$raw_path     = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
		$request_path = rtrim( $raw_path, '/' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared against stored, normalized query pairs (query_pairs()).
		$request_query = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY );
		$is_root       = '' === $request_path;

		if ( $is_root && '' === $request_query ) {
			return;
		}

		$redirects = $this->get_cached_redirects();

		// Exact sources are stored decoded (see clean_path()), and browsers send
		// the path percent-encoded, so compare against the decoded request path.
		$decoded_path = rtrim( self::clean_path( $request_path ), '/' );

		// Exact match first: sources with a query string, then path-only sources.
		$exact = self::match_exact_redirect( $redirects, $decoded_path, $request_query );
		if ( null !== $exact ) {
			$this->execute_redirect( $exact );
			return;
		}

		// The root only has query-string sources; regexes never ran on it.
		if ( $is_root ) {
			return;
		}

		// Regex match.
		$candidates = self::regex_candidate_paths( $raw_path );
		foreach ( $redirects as $redirect ) {
			if ( $redirect->is_regex ) {
				$target = self::match_regex_redirect( $redirect->source_url, $redirect->target_url, $candidates );
				if ( null !== $target ) {
					$redirect->target_url = $target;
					$this->execute_redirect( $redirect );
					return;
				}
			}
		}
	}

	/**
	 * The exact redirect a request matches, or null.
	 *
	 * A source with a query string matches when its path matches and the
	 * request carries every one of its parameters with the same value (extra
	 * parameters such as utm_* are allowed). Those sources win over a
	 * path-only source, and the one with the most parameters wins among them.
	 *
	 * @param array<int, object> $redirects     Rows with is_regex and source_url.
	 * @param string             $decoded_path  Request path, decoded by clean_path(), no trailing slash.
	 * @param string             $request_query Request query string as sent.
	 */
	public static function match_exact_redirect( array $redirects, string $decoded_path, string $request_query ): ?object {
		$request_pairs = null;
		$best          = null;
		$best_count    = 0;
		$path_only     = null;

		foreach ( $redirects as $redirect ) {
			if ( $redirect->is_regex ) {
				continue;
			}

			list( $path, $query ) = self::split_source( (string) $redirect->source_url );
			if ( rtrim( $path, '/' ) !== $decoded_path ) {
				continue;
			}

			if ( '' === $query ) {
				if ( null === $path_only ) {
					$path_only = $redirect;
				}
				continue;
			}

			if ( null === $request_pairs ) {
				$request_pairs = self::query_pairs( $request_query );
			}

			$pairs = self::query_pairs( $query );
			if ( count( $pairs ) > $best_count && ! array_diff( $pairs, $request_pairs ) ) {
				$best       = $redirect;
				$best_count = count( $pairs );
			}
		}

		return $best ?? $path_only;
	}

	/**
	 * Split a stored exact source into its path and query string.
	 *
	 * @param string $source Exact source, e.g. "/products?cat=shoes".
	 * @return array{0: string, 1: string}
	 */
	public static function split_source( string $source ): array {
		$pos = strpos( $source, '?' );
		if ( false === $pos ) {
			return array( $source, '' );
		}

		return array( substr( $source, 0, $pos ), substr( $source, $pos + 1 ) );
	}

	/**
	 * A query string as encoded "key=value" pairs, decoded and cleaned first
	 * so "a=b%20c" and "a=b+c" compare equal. Empty keys are dropped.
	 *
	 * @param string $query Query string without the leading "?".
	 * @return string[]
	 */
	public static function query_pairs( string $query ): array {
		$pairs = array();
		foreach ( explode( '&', $query ) as $part ) {
			if ( '' === $part ) {
				continue;
			}

			$kv  = explode( '=', $part, 2 );
			$key = self::clean_query_part( $kv[0] );
			if ( '' === $key ) {
				continue;
			}

			$pairs[] = rawurlencode( $key ) . '=' . rawurlencode( self::clean_query_part( $kv[1] ?? '' ) );
		}

		return array_values( array_unique( $pairs ) );
	}

	/**
	 * Canonical form stored for an exact source's query string: its pairs,
	 * sorted, so parameter order never matters.
	 *
	 * @param string $query Query string without the leading "?".
	 */
	public static function normalize_query( string $query ): string {
		$pairs = self::query_pairs( $query );
		sort( $pairs, SORT_STRING );

		return implode( '&', $pairs );
	}

	/**
	 * Whether a target URL carries every parameter of a source's query, so a
	 * request for the target would match the same source again. Always true
	 * for a source without a query.
	 *
	 * @param string $source_query Query part of an exact source.
	 * @param string $target       Target URL.
	 */
	public static function target_has_source_query( string $source_query, string $target ): bool {
		if ( '' === $source_query ) {
			return true;
		}

		$target_query = wp_parse_url( $target, PHP_URL_QUERY );

		return ! array_diff( self::query_pairs( $source_query ), self::query_pairs( is_string( $target_query ) ? $target_query : '' ) );
	}

	/**
	 * Decode one query key or value ("+" is a space) and strip tags and
	 * control characters. Invalid UTF-8 is kept as sent.
	 *
	 * @param string $part Raw key or value.
	 */
	private static function clean_query_part( string $part ): string {
		$decoded = urldecode( $part );
		if ( 1 !== preg_match( '//u', $decoded ) ) {
			return $part;
		}

		$decoded = wp_strip_all_tags( $decoded );

		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', $decoded ) );
	}

	/**
	 * Path forms a regex source is tested against, in order: the request path
	 * without its trailing slash (what regexes have always matched), with it,
	 * then the percent-decoded forms that exact sources use (see clean_path()).
	 * The first two come first so existing regexes keep their captures.
	 *
	 * @param string $raw_path Request path as sent, percent-encoded.
	 * @return string[]
	 */
	public static function regex_candidate_paths( string $raw_path ): array {
		$decoded = self::clean_path( $raw_path );
		$paths   = array(
			rtrim( $raw_path, '/' ),
			$raw_path,
			rtrim( $decoded, '/' ),
			$decoded,
		);

		return array_values( array_unique( array_filter( $paths, static fn( $p ) => '' !== $p ) ) );
	}

	/**
	 * Resolve a regex redirect against the candidate paths.
	 *
	 * @param string   $source Regex source, without delimiters.
	 * @param string   $target Target URL, may hold $1, $2 ... references.
	 * @param string[] $paths  Candidate paths from regex_candidate_paths().
	 * @return string|null The target with captures replaced, or null when no path matches.
	 */
	public static function match_regex_redirect( string $source, string $target, array $paths ): ?string {
		$pattern = '#' . str_replace( '#', '\#', $source ) . '#';
		foreach ( $paths as $path ) {
			// PREG_UNMATCHED_AS_NULL keeps trailing groups that did not
			// match, which preg_match() otherwise drops, leaving their
			// $N in the target.
			if ( preg_match( $pattern, $path, $matches, PREG_UNMATCHED_AS_NULL ) ) {
				$site_relative = 1 === preg_match( '#^(/|\$\d)#', $target );
				$target        = self::replace_captures( $target, $matches );
				// A site path must not become //host or /\host, which
				// browsers follow to another domain (open redirect).
				if ( $site_relative ) {
					$target = (string) preg_replace( '#^[/\\\\][/\\\\\s]*#', '/', $target );
				}
				return $target;
			}
		}

		return null;
	}

	/**
	 * Replace $1, $2 ... in a regex redirect target, in one pass so captured
	 * text holding "$1" is never substituted again. "$12" uses group 12 when
	 * it exists, otherwise group 1 followed by "2". A group that did not take
	 * part in the match becomes an empty string. $0 and references to groups
	 * the pattern does not have are left as they are.
	 *
	 * @param string         $target  Target URL with references.
	 * @param array<?string> $matches preg_match() result, with PREG_UNMATCHED_AS_NULL.
	 * @return string
	 */
	private static function replace_captures( string $target, array $matches ): string {
		return (string) preg_replace_callback(
			'/\$([1-9]\d*)/',
			static function ( array $ref ) use ( $matches ): string {
				$digits = $ref[1];
				for ( $len = strlen( $digits ); $len >= 1; $len-- ) {
					$group = (int) substr( $digits, 0, $len );
					if ( array_key_exists( $group, $matches ) ) {
						return (string) $matches[ $group ] . substr( $digits, $len );
					}
				}
				return $ref[0];
			},
			$target
		);
	}

	/**
	 * Execute a redirect.
	 */
	private function execute_redirect( object $redirect ): void {
		global $wpdb;
		$table = $wpdb->prefix . self::REDIRECTS_TABLE;

		// Update hit counter.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET hits = hits + 1, last_hit = NOW() WHERE id = %d",
				$redirect->id
			)
		);

		if ( 410 === (int) $redirect->type ) {
			$this->render_gone( $redirect );
			exit;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with the target path by paths_match(), never output or stored.
		$request_path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$source_query = $redirect->is_regex ? '' : self::split_source( (string) $redirect->source_url )[1];
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- carried to the target as sent; wp_redirect() sanitizes the final URL.
		$request_query = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY );

		/**
		 * Filter the query parameters a redirect carries over from the request.
		 *
		 * By default every parameter the visitor sent is kept (utm tags, ad
		 * click ids), except those a query-string source matched on and keys
		 * the target already sets. Return an empty array or false to carry
		 * none, or remove entries to drop single keys.
		 *
		 * @param string[] $parts    Raw "key=value" parts, as sent.
		 * @param object   $redirect The matched redirect row.
		 */
		$parts  = apply_filters( 'swps_redirect_pass_query', self::carried_query_parts( $request_query, $source_query, (string) $redirect->target_url ), $redirect );
		$target = self::append_query_parts( (string) $redirect->target_url, array_filter( (array) $parts, 'is_string' ) );

		if ( is_string( $request_path ) && $this->paths_match( $request_path, $target )
			&& self::target_has_source_query( $source_query, $target ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The target is a redirect the site owner saved, often on another host; only the request's query is added to it.
		wp_redirect( $target, (int) $redirect->type );
		exit;
	}

	/**
	 * The parts of a request's query string a redirect carries to its target:
	 * every "key=value" part as sent, except keys the source's query matched
	 * on and keys the target already sets. Empty keys are dropped.
	 *
	 * @param string $request_query Request query string as sent.
	 * @param string $source_query  Query part of an exact source, '' for none or a regex.
	 * @param string $target        Target URL.
	 * @return string[]
	 */
	public static function carried_query_parts( string $request_query, string $source_query, string $target ): array {
		$target_query = wp_parse_url( $target, PHP_URL_QUERY );
		$skip         = array_merge( self::query_keys( $source_query ), self::query_keys( is_string( $target_query ) ? $target_query : '' ) );

		$parts = array();
		foreach ( explode( '&', $request_query ) as $part ) {
			$key = self::clean_query_part( explode( '=', $part, 2 )[0] );
			if ( '' === $key || in_array( $key, $skip, true ) ) {
				continue;
			}
			$parts[] = $part;
		}

		return $parts;
	}

	/**
	 * Add query parts to a URL, after its own query and before any fragment.
	 *
	 * @param string   $url   Target URL.
	 * @param string[] $parts Raw "key=value" parts.
	 */
	public static function append_query_parts( string $url, array $parts ): string {
		$parts = array_values( array_filter( $parts, static fn( $p ) => '' !== $p ) );
		if ( ! $parts ) {
			return $url;
		}

		$fragment = '';
		$hash     = strpos( $url, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $url, $hash );
			$url      = substr( $url, 0, $hash );
		}

		if ( false === strpos( $url, '?' ) ) {
			$url .= '?';
		} elseif ( ! str_ends_with( $url, '?' ) && ! str_ends_with( $url, '&' ) ) {
			$url .= '&';
		}

		return $url . implode( '&', $parts ) . $fragment;
	}

	/**
	 * The decoded, cleaned keys of a query string.
	 *
	 * @param string $query Query string without the leading "?".
	 * @return string[]
	 */
	private static function query_keys( string $query ): array {
		$keys = array();
		foreach ( explode( '&', $query ) as $part ) {
			$key = self::clean_query_part( explode( '=', $part, 2 )[0] );
			if ( '' !== $key ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Answer a 410 Gone redirect with the theme's 404 page.
	 *
	 * Search engines only need the 410 status. Visitors get the page they
	 * would see on a 404, with the site's header, menu and search, instead
	 * of a bare fragment. Without a 404 template, wp_die() prints a full,
	 * translatable page with the same status. Does not exit.
	 *
	 * @param object $redirect The matched redirect row.
	 */
	public function render_gone( object $redirect ): void {
		global $wp_query;

		if ( $wp_query instanceof WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 410 );
		nocache_headers();

		$template = (string) get_query_template( '404' );
		if ( '' !== $template ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, applied as core's template loader does.
			$template = (string) apply_filters( 'template_include', $template );
		}

		/**
		 * Filter the template a 410 Gone redirect renders.
		 *
		 * Defaults to the theme's 404 template. Return '' to print the
		 * plain fallback page instead.
		 *
		 * @param string $template Template file path, or '' when the theme has none.
		 * @param object $redirect The matched redirect row.
		 */
		$template = (string) apply_filters( 'swps_gone_template', $template, $redirect );

		if ( '' !== $template && is_file( $template ) ) {
			include $template;
			return;
		}

		wp_die(
			esc_html__( 'This page has been permanently removed.', 'stratawp-seo' ),
			esc_html__( 'Gone', 'stratawp-seo' ),
			array( 'response' => 410 )
		);
	}

	/**
	 * Log 404 errors.
	 */
	public function maybe_log_404(): void {
		if ( ! is_404() ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_path() on the next line.
		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		// The url and referrer columns hold 500 characters; wpdb refuses the
		// whole row when a value is longer, so fit both before they are used.
		$url = is_string( $path ) ? SWPS_Analytics_Tracker::fit_url( self::clean_path( $path ) ) : '';

		if ( empty( $url ) ) {
			return;
		}

		// last_seen is UTC from PHP in both writes, so a URL hit once and a
		// URL hit twice read on the same clock, whatever the database's is.
		$now = current_time( 'mysql', true );

		// Upsert: increment count if exists, insert if not.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE url = %s",
				$url
			)
		);

		if ( $existing ) {
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is the plugin's own prefixed table name.
					"UPDATE {$table} SET count = count + 1, last_seen = %s WHERE id = %d",
					$now,
					$existing
				)
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'url'       => $url,
					'referrer'  => SWPS_Analytics_Tracker::fit_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ) ),
					'count'     => 1,
					'last_seen' => $now,
				),
				array( '%s', '%s', '%d', '%s' )
			);
		}
	}

	/**
	 * Detect slug and parent changes and auto-create 301 redirects.
	 *
	 * A hierarchical post's URL also changes when it moves under another
	 * parent, and every published descendant's URL changes with it, so those
	 * old URLs are redirected too.
	 *
	 * @param int      $post_id     Post ID.
	 * @param \WP_Post $post_after  The post after the update.
	 * @param \WP_Post $post_before The post before the update.
	 */
	public function detect_slug_change( int $post_id, \WP_Post $post_after, \WP_Post $post_before ): void {
		if ( 'publish' !== $post_before->post_status || 'publish' !== $post_after->post_status ) {
			return;
		}

		if ( $post_before->post_name === $post_after->post_name && (int) $post_before->post_parent === (int) $post_after->post_parent ) {
			return;
		}

		// $post_before still carries the old post_name and post_parent, so its permalink is the old URL.
		$paths = self::slug_change_paths( (string) get_permalink( $post_before ), (string) get_permalink( $post_id ) );

		if ( ! $paths ) {
			return;
		}

		$this->add_slug_change_redirect( $paths[0], $paths[1] );

		if ( is_post_type_hierarchical( $post_after->post_type ) ) {
			$this->redirect_descendants( $post_id, $post_after->post_type, $paths[0], $paths[1] );
		}
	}

	/**
	 * Note a public term's link before it is edited: on edited_term the term
	 * already carries its new slug and parent.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 */
	public function note_term_link( int $term_id, string $taxonomy ): void {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || empty( $tax->public ) ) {
			return;
		}

		$link = get_term_link( $term_id, $taxonomy );
		if ( is_string( $link ) && '' !== $link ) {
			$this->term_links_before[ $term_id ] = $link;
		}
	}

	/**
	 * Redirect a term's old archive URL when its slug or parent changed, and
	 * the old URLs of its child terms, whose paths changed with it.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy name.
	 */
	public function detect_term_slug_change( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( ! isset( $this->term_links_before[ $term_id ] ) ) {
			return;
		}

		$old_link = $this->term_links_before[ $term_id ];
		unset( $this->term_links_before[ $term_id ] );

		$new_link = get_term_link( $term_id, $taxonomy );
		if ( ! is_string( $new_link ) ) {
			return;
		}

		$paths = self::slug_change_paths( $old_link, $new_link );
		if ( ! $paths ) {
			return;
		}

		$this->add_slug_change_redirect( $paths[0], $paths[1] );

		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$this->redirect_child_terms( $term_id, $taxonomy, $paths[0], $paths[1] );
		}
	}

	/**
	 * Redirect the old URLs of a term's descendants after its path changed.
	 *
	 * @param int    $term_id  The term whose path changed.
	 * @param string $taxonomy Its taxonomy.
	 * @param string $old_path Its path before the change.
	 * @param string $new_path Its path after the change.
	 */
	private function redirect_child_terms( int $term_id, string $taxonomy, string $old_path, string $new_path ): void {
		$children = get_term_children( $term_id, $taxonomy );
		if ( ! is_array( $children ) || ! $children ) {
			return;
		}

		if ( count( $children ) > self::MAX_DESCENDANT_REDIRECTS ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operational warning for site owners.
			error_log(
				sprintf(
					'[StrataWP SEO] %s term %d changed URL with %d child terms; only the first %d were redirected.',
					$taxonomy,
					$term_id,
					count( $children ),
					self::MAX_DESCENDANT_REDIRECTS
				)
			);
			$children = array_slice( $children, 0, self::MAX_DESCENDANT_REDIRECTS );
		}

		foreach ( $children as $child_id ) {
			$child_link = get_term_link( (int) $child_id, $taxonomy );
			if ( ! is_string( $child_link ) ) {
				continue;
			}

			$child_new = wp_parse_url( $child_link, PHP_URL_PATH );
			if ( ! is_string( $child_new ) ) {
				continue;
			}

			$child_old = self::descendant_old_path( $old_path, $new_path, $child_new );
			if ( null !== $child_old ) {
				$this->add_slug_change_redirect( $child_old, $child_new );
			}
		}
	}

	/**
	 * Add one slug-change redirect, after clearing the redirects it conflicts with.
	 *
	 * @param string $old_path Path before the change.
	 * @param string $new_path Path after the change.
	 */
	protected function add_slug_change_redirect( string $old_path, string $new_path ): void {
		$this->clear_slug_change_conflicts( $old_path, $new_path );
		// The new path is the same live post, even when it is the posts page.
		$this->add_redirect( $old_path, $new_path, 301, false, true );
	}

	/**
	 * Redirect the old URLs of a hierarchical post's published descendants,
	 * whose paths all changed with their ancestor's.
	 *
	 * @param int    $post_id   The post whose path changed.
	 * @param string $post_type Its post type.
	 * @param string $old_path  Its path before the change.
	 * @param string $new_path  Its path after the change.
	 */
	private function redirect_descendants( int $post_id, string $post_type, string $old_path, string $new_path ): void {
		$descendants = get_pages(
			array(
				'child_of'    => $post_id,
				'post_type'   => $post_type,
				'post_status' => 'publish',
			)
		);

		if ( ! is_array( $descendants ) || ! $descendants ) {
			return;
		}

		if ( count( $descendants ) > self::MAX_DESCENDANT_REDIRECTS ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operational warning for site owners.
			error_log(
				sprintf(
					'[StrataWP SEO] %s %d changed URL with %d published descendants; only the first %d were redirected.',
					$post_type,
					$post_id,
					count( $descendants ),
					self::MAX_DESCENDANT_REDIRECTS
				)
			);
			$descendants = array_slice( $descendants, 0, self::MAX_DESCENDANT_REDIRECTS );
		}

		foreach ( $descendants as $descendant ) {
			$child_new = wp_parse_url( (string) get_permalink( $descendant ), PHP_URL_PATH );
			if ( ! is_string( $child_new ) ) {
				continue;
			}

			$child_old = self::descendant_old_path( $old_path, $new_path, $child_new );
			if ( null !== $child_old ) {
				$this->add_slug_change_redirect( $child_old, $child_new );
			}
		}
	}

	/**
	 * Old path of a descendant whose ancestor moved from $old_parent to
	 * $new_parent: its current path with the ancestor's new path swapped for
	 * the old one. Null when the descendant's path is not under the new
	 * ancestor path (a custom permalink filter, say), or nothing changed.
	 *
	 * @param string $old_parent Ancestor path before the change.
	 * @param string $new_parent Ancestor path after the change.
	 * @param string $child_new  Descendant path now.
	 */
	public static function descendant_old_path( string $old_parent, string $new_parent, string $child_new ): ?string {
		$old    = rtrim( $old_parent, '/' );
		$new    = rtrim( $new_parent, '/' );
		$prefix = $new . '/';

		if ( '' === $old || '' === $new || $old === $new || ! str_starts_with( $child_new, $prefix ) ) {
			return null;
		}

		$rest = substr( $child_new, strlen( $prefix ) );
		if ( '' === trim( $rest, '/' ) ) {
			return null;
		}

		return $old . '/' . $rest;
	}

	/**
	 * Before a slug-change redirect is added, delete exact redirects whose
	 * source is the post's new path (they would hide the live post, and a
	 * rename back would loop), and repoint exact redirects aimed at the old
	 * path to the new one, so a chain of renames stays one hop.
	 *
	 * @param string $old_path Path the post had before the rename.
	 * @param string $new_path Path the post has now.
	 */
	private function clear_slug_change_conflicts( string $old_path, string $new_path ): void {
		global $wpdb;
		$table = $wpdb->prefix . self::REDIRECTS_TABLE;

		// The table name is built from a constant, and the cache is cleared below.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows    = $wpdb->get_results( "SELECT id, source_url, target_url, type FROM {$table} WHERE is_regex = 0" );
		$changes = self::slug_change_conflicts(
			is_array( $rows ) ? $rows : array(),
			$old_path,
			$new_path,
			(string) wp_parse_url( home_url(), PHP_URL_HOST )
		);

		if ( ! $changes['delete'] && ! $changes['repoint'] ) {
			return;
		}

		foreach ( $changes['delete'] as $id ) {
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		$target = $this->normalize_target_url( $new_path, 301 );
		foreach ( $changes['repoint'] as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'target_url' => $target,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}

		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Which exact redirects a slug change makes wrong.
	 *
	 * `delete`: redirects whose source is the new path, which is now a live
	 * post. `repoint`: other redirects (not 410) whose target is the old path
	 * on this site, with no query or fragment to lose.
	 *
	 * @param array<int, object> $redirects Rows with id, source_url, target_url and type.
	 * @param string             $old_path  Path before the rename.
	 * @param string             $new_path  Path after the rename.
	 * @param string             $home_host The site's host, to tell on-site targets apart.
	 * @return array{delete: array<int, int>, repoint: array<int, int>}
	 */
	public static function slug_change_conflicts( array $redirects, string $old_path, string $new_path, string $home_host ): array {
		$old = rtrim( self::clean_path( $old_path ), '/' );
		$new = rtrim( self::clean_path( $new_path ), '/' );

		$changes = array(
			'delete'  => array(),
			'repoint' => array(),
		);

		if ( '' === $old || '' === $new || $old === $new ) {
			return $changes;
		}

		foreach ( $redirects as $redirect ) {
			$id = (int) $redirect->id;

			if ( rtrim( (string) $redirect->source_url, '/' ) === $new ) {
				$changes['delete'][] = $id;
				continue;
			}

			if ( 410 === (int) $redirect->type ) {
				continue;
			}

			$target = (string) $redirect->target_url;
			$parts  = wp_parse_url( $target );
			if ( ! is_array( $parts ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
				continue;
			}

			$host = $parts['host'] ?? '';
			if ( '' !== $host && ( '' === $home_host || strtolower( $host ) !== strtolower( $home_host ) ) ) {
				continue;
			}

			if ( isset( $parts['path'] ) && rtrim( self::clean_path( $parts['path'] ), '/' ) === $old ) {
				$changes['repoint'][] = $id;
			}
		}

		return $changes;
	}

	/**
	 * Old and new URL paths for a slug-change redirect, or null when there is
	 * nothing to redirect (a permalink is missing or both paths match).
	 *
	 * @param string $old_link Permalink before the slug change.
	 * @param string $new_link Permalink after the slug change.
	 * @return array{0: string, 1: string}|null
	 */
	public static function slug_change_paths( string $old_link, string $new_link ): ?array {
		$old_path = wp_parse_url( $old_link, PHP_URL_PATH );
		$new_path = wp_parse_url( $new_link, PHP_URL_PATH );

		if ( ! is_string( $old_path ) || ! is_string( $new_path ) || '' === $old_path || '' === $new_path || $old_path === $new_path ) {
			return null;
		}

		return array( $old_path, $new_path );
	}

	/**
	 * Add a redirect.
	 *
	 * @param bool $allow_hub Permit a redirect to the homepage or blog index,
	 *                        which validate_redirect() otherwise refuses.
	 */
	public function add_redirect( string $source, string $target, int $type = 301, bool $is_regex = false, bool $allow_hub = false ): int|false|WP_Error {
		global $wpdb;
		$table = $wpdb->prefix . self::REDIRECTS_TABLE;

		$validation = $this->validate_redirect( $source, $target, $type, $is_regex, $allow_hub );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$source = $validation['source'];
		$target = $validation['target'];
		$type   = $validation['type'];

		$result = $wpdb->insert(
			$table,
			array(
				'source_url' => $source,
				'target_url' => $target,
				'type'       => $type,
				'is_regex'   => $is_regex ? 1 : 0,
				'hits'       => 0,
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
		);

		delete_transient( self::CACHE_KEY );

		return $result ? $wpdb->insert_id : false;
	}

	/**
	 * Validate and normalize redirect data before storage.
	 */
	private function validate_redirect( string $source, string $target, int $type, bool $is_regex, bool $allow_hub = false ): array|WP_Error {
		$allowed_types = array( 301, 302, 307, 410 );
		if ( ! in_array( $type, $allowed_types, true ) ) {
			return new WP_Error( 'swps_invalid_redirect_type', __( 'Invalid redirect type.', 'stratawp-seo' ) );
		}

		$source = $this->normalize_source_url( $source, $is_regex );
		$target = $this->normalize_target_url( $target, $type );

		if ( '' === $source || '/' === $source ) {
			return new WP_Error( 'swps_invalid_redirect_source', __( 'Source URL must be a non-root path, or the root with a query string such as /?p=123.', 'stratawp-seo' ) );
		}

		list( $source_path, $source_query ) = $is_regex ? array( $source, '' ) : self::split_source( $source );

		if ( $is_regex ) {
			$pattern = '#' . str_replace( '#', '\#', $source ) . '#';
			if ( false === @preg_match( $pattern, '' ) ) {
				return new WP_Error( 'swps_invalid_redirect_regex', __( 'Source regex is not valid.', 'stratawp-seo' ) );
			}
		}

		if ( 410 !== $type && '' === $target ) {
			return new WP_Error( 'swps_invalid_redirect_target', __( 'Target URL is required unless the redirect type is 410 Gone.', 'stratawp-seo' ) );
		}

		if ( 410 !== $type && ! $is_regex && $this->paths_match( $source_path, $target )
			&& self::target_has_source_query( $source_query, $target ) ) {
			return new WP_Error( 'swps_redirect_loop', __( 'Source and target cannot resolve to the same path.', 'stratawp-seo' ) );
		}

		if ( 410 !== $type && ! $is_regex && ! $allow_hub
			&& self::is_hub_target( $target, $this->hub_paths(), (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return new WP_Error( 'swps_redirect_hub_target', self::hub_target_message() );
		}

		return array(
			'source' => $source,
			'target' => $target,
			'type'   => $type,
		);
	}

	/**
	 * Prepend https:// to scheme-less input whose first segment looks like a
	 * hostname ("jonimms.com/tag/foo"), so wp_parse_url() sees a host instead
	 * of treating the whole string as a path.
	 */
	private function maybe_add_scheme( string $url ): string {
		if ( '' === $url || '/' === $url[0] || wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return $url;
		}

		$first_segment = explode( '/', $url, 2 )[0];
		if ( preg_match( '/^([a-z0-9-]+\.)+[a-z]{2,}(:\d+)?$/i', $first_segment ) || 'localhost' === strtolower( $first_segment ) ) {
			return 'https://' . $url;
		}

		return $url;
	}

	/**
	 * Normalize a source URL to the path format used during request matching.
	 *
	 * Input must already be unslashed — callers reading $_POST are responsible
	 * for wp_unslash() at that boundary. Unslashing here would corrupt regex
	 * escape sequences (\d, \w) passed in by programmatic callers.
	 */
	private function normalize_source_url( string $source, bool $is_regex ): string {
		$source = trim( $source );

		if ( $is_regex ) {
			return $source;
		}

		$source = $this->maybe_add_scheme( $source );

		$query = wp_parse_url( $source, PHP_URL_QUERY );
		$query = self::normalize_query( is_string( $query ) ? $query : '' );

		$path = wp_parse_url( $source, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			$path = ( wp_parse_url( $source, PHP_URL_HOST ) || '' !== $query ) ? '/' : $source;
		}

		$path = '/' . ltrim( $path, '/' );
		$path = rtrim( $path, '/' );

		$path = self::clean_path( $path );
		$path = rtrim( $path, '/' );
		$path = '' === $path ? '/' : $path;

		// The query string is kept, sorted, so /products?cat=shoes only
		// redirects that query and not the live /products page.
		return '' === $query ? $path : $path . '?' . $query;
	}

	/**
	 * Read a submitted redirect source or target. Exact sources and all
	 * targets only lose tags and outer whitespace: add_redirect() cleans them
	 * (clean_path() and esc_url_raw()), and sanitize_text_field() would delete
	 * their %XX octets first, so /caf%C3%A9-menu became /caf-menu. Regex
	 * sources still get sanitize_text_field().
	 *
	 * @param mixed $value    Unslashed submitted value.
	 * @param bool  $is_regex Whether it is a regex source.
	 */
	public static function input_url( $value, bool $is_regex = false ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return $is_regex ? sanitize_text_field( (string) $value ) : trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Canonical form for exact paths: percent-decoded, tags and control
	 * characters removed. Not sanitize_text_field(), which deletes every %XX
	 * octet and so turns "/caf%C3%A9" into "/caf". Invalid UTF-8 yields ''.
	 *
	 * @param string $path URL path, percent-encoded or not.
	 */
	public static function clean_path( string $path ): string {
		$path = rawurldecode( $path );
		if ( 1 !== preg_match( '//u', $path ) ) {
			return '';
		}

		$path = wp_strip_all_tags( $path );
		$path = (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', $path );

		return trim( $path );
	}

	/**
	 * Normalize a target URL while preserving intentional external redirects.
	 */
	private function normalize_target_url( string $target, int $type ): string {
		if ( 410 === $type ) {
			return '';
		}

		$target = trim( $target );
		if ( '' === $target ) {
			return '';
		}

		$target = $this->maybe_add_scheme( $target );

		$scheme = wp_parse_url( $target, PHP_URL_SCHEME );
		if ( $scheme && ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ) {
			return '';
		}

		if ( ! $scheme ) {
			$target = '/' . ltrim( $target, '/' );
		}

		return esc_url_raw( $target );
	}

	/**
	 * Whether a redirect target is the homepage or blog index.
	 *
	 * Google treats a removed URL that 301s to a hub page as a soft 404, so
	 * these targets are refused unless the caller explicitly overrides.
	 * Off-site targets never count.
	 *
	 * @param string             $target    Normalized target URL or path.
	 * @param array<int, string> $hub_paths Hub paths, e.g. array( '/', '/blog/' ).
	 * @param string             $home_host This site's host, for full-URL targets.
	 */
	public static function is_hub_target( string $target, array $hub_paths, string $home_host = '' ): bool {
		if ( '' === $target ) {
			return false;
		}

		$host = wp_parse_url( $target, PHP_URL_HOST );
		if ( $host && strtolower( (string) $host ) !== strtolower( $home_host ) ) {
			return false;
		}

		$path = wp_parse_url( $target, PHP_URL_PATH );
		$path = '/' . trim( strtolower( is_string( $path ) ? $path : '' ), '/' );
		$path = '/' === $path ? '/' : $path . '/';

		foreach ( $hub_paths as $hub ) {
			$hub = '/' . trim( strtolower( $hub ), '/' );
			$hub = '/' === $hub ? '/' : $hub . '/';
			if ( $hub === $path ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Error text shown when a redirect to a hub page is refused.
	 */
	public static function hub_target_message(): string {
		return __( 'Redirecting a removed URL to the homepage or blog index makes Google treat it as a soft 404. Redirect it to a page on the same topic, or use 410 Gone if it has no replacement.', 'stratawp-seo' );
	}

	/**
	 * Paths that count as hub pages: the site root and the posts page.
	 *
	 * @return array<int, string>
	 */
	private function hub_paths(): array {
		$paths = array( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

		$posts_page = SWPS_Hooks::posts_page_id();
		if ( $posts_page > 0 ) {
			$permalink = get_permalink( $posts_page );
			if ( $permalink ) {
				$paths[] = (string) wp_parse_url( $permalink, PHP_URL_PATH );
			}
		}

		return array_values( array_unique( array_filter( $paths ) ) );
	}

	/**
	 * Compare source and target paths after trimming trailing slashes.
	 */
	private function paths_match( string $source, string $target ): bool {
		$target_host = wp_parse_url( $target, PHP_URL_HOST );
		$home_host   = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( $target_host && $home_host && strtolower( $target_host ) !== strtolower( $home_host ) ) {
			return false;
		}

		$target_path = wp_parse_url( $target, PHP_URL_PATH );
		if ( ! is_string( $target_path ) || '' === $target_path ) {
			return false;
		}

		return untrailingslashit( rawurldecode( $source ) ) === untrailingslashit( rawurldecode( $target_path ) );
	}

	/**
	 * Drop the cached redirect rows, so the next request reads the table.
	 */
	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Get cached redirects.
	 */
	private function get_cached_redirects(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table     = $wpdb->prefix . self::REDIRECTS_TABLE;
		$redirects = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY is_regex ASC, id ASC" );

		set_transient( self::CACHE_KEY, $redirects ?: array(), HOUR_IN_SECONDS );

		return $redirects ?: array();
	}

	// --- AJAX Handlers ---

	public function ajax_add_redirect(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$is_regex  = ! empty( $_POST['is_regex'] );
		$source    = self::input_url( wp_unslash( $_POST['source'] ?? '' ), $is_regex ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by input_url() and add_redirect().
		$target    = self::input_url( wp_unslash( $_POST['target'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by add_redirect() (esc_url_raw).
		$type      = (int) ( $_POST['type'] ?? 301 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cast to int.
		$allow_hub = ! empty( $_POST['allow_hub'] );

		if ( empty( $source ) ) {
			wp_send_json_error( 'Source URL is required.' );
		}

		$id = $this->add_redirect( $source, $target, $type, $is_regex, $allow_hub );
		if ( is_wp_error( $id ) ) {
			wp_send_json_error(
				array(
					'code'    => $id->get_error_code(),
					'message' => $id->get_error_message(),
				)
			);
		}

		if ( false === $id ) {
			wp_send_json_error( 'Could not save redirect.' );
		}

		wp_send_json_success( array( 'id' => $id ) );
	}

	public function ajax_delete_redirect(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		global $wpdb;
		$table = $wpdb->prefix . self::REDIRECTS_TABLE;
		$id    = (int) ( $_POST['id'] ?? 0 );

		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		delete_transient( self::CACHE_KEY );

		wp_send_json_success();
	}

	public function ajax_get_redirects(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		global $wpdb;
		$table     = $wpdb->prefix . self::REDIRECTS_TABLE;
		// A low cap hid older rules from the admin list entirely; 1000 covers
		// any realistic hand-managed table.
		$redirects = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 1000" );

		wp_send_json_success( $redirects );
	}

	public function ajax_get_404s(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		$logs  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY count DESC LIMIT 100" );

		foreach ( $logs as $log ) {
			$suggestions           = $this->find_similar_posts( $log->url );
			$log->suggested_target = ! empty( $suggestions ) ? $suggestions[0]['url'] : '';
			$log->suggestions      = $suggestions;
			$log->last_seen        = self::log_time_for_display( (string) $log->last_seen );
		}

		wp_send_json_success( $logs );
	}

	public function ajax_delete_404(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		$id    = (int) ( $_POST['id'] ?? 0 );

		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		wp_send_json_success();
	}

	/**
	 * Find existing posts/pages similar to a given 404 URL.
	 *
	 * @param string $url The 404 URL to find matches for.
	 * @return array<int, array{title: string, url: string}>
	 */
	private function find_similar_posts( string $url ): array {
		global $wpdb;

		// Extract slug from the last path segment.
		$path = wp_parse_url( $url, PHP_URL_PATH ) ?? '';
		$slug = basename( $path );

		// Strip common extensions.
		$slug = preg_replace( '/\.(html?|php|aspx)$/i', '', $slug );
		$slug = sanitize_title( $slug );

		if ( empty( $slug ) ) {
			return array();
		}

		$results = $this->query_posts_by_slug( $slug );

		// Fallback: split on hyphens and use the longest part (min 3 chars).
		if ( empty( $results ) && strpos( $slug, '-' ) !== false ) {
			$parts   = explode( '-', $slug );
			$longest = '';
			foreach ( $parts as $part ) {
				if ( strlen( $part ) >= 3 && strlen( $part ) > strlen( $longest ) ) {
					$longest = $part;
				}
			}
			if ( ! empty( $longest ) ) {
				$results = $this->query_posts_by_slug( $longest );
			}
		}

		$suggestions = array();
		foreach ( array_slice( $results, 0, 5 ) as $post ) {
			$suggestions[] = array(
				'title' => $post->post_title,
				'url'   => get_permalink( $post ),
			);
		}

		return $suggestions;
	}

	/**
	 * Query published posts/pages whose post_name matches a slug pattern.
	 *
	 * @param string $slug Slug to match against.
	 * @return array<int, \WP_Post>
	 */
	private function query_posts_by_slug( string $slug ): array {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $slug ) . '%';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->posts}
             WHERE post_status = 'publish'
               AND post_type IN ('post', 'page')
               AND post_name LIKE %s
             ORDER BY (post_name = %s) DESC, post_date DESC
             LIMIT 5",
				$like,
				$slug
			)
		) ?? array();
	}

	public function ajax_suggest_redirect_target(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$url         = sanitize_text_field( wp_unslash( $_POST['url'] ?? '' ) );
		$suggestions = $this->find_similar_posts( $url );

		wp_send_json_success( $suggestions );
	}

	public function ajax_bulk_delete_404s(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$ids = array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) );
		$ids = array_filter( $ids );

		if ( empty( $ids ) ) {
			wp_send_json_error( 'No IDs provided.' );
		}

		global $wpdb;
		$table        = $wpdb->prefix . self::LOG_TABLE;
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE id IN ({$placeholders})",
				...$ids
			)
		);

		wp_send_json_success();
	}

	public function ajax_bulk_redirect_404s(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$ids       = array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) );
		$ids       = array_filter( $ids );
		$target    = self::input_url( wp_unslash( $_POST['target'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by add_redirect() (esc_url_raw).
		$type      = 410 === (int) ( $_POST['type'] ?? 301 ) ? 410 : 301; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cast to int.
		$allow_hub = ! empty( $_POST['allow_hub'] );

		if ( empty( $ids ) || ( 301 === $type && empty( $target ) ) ) {
			wp_send_json_error( 'IDs and target are required.' );
		}

		// Check once up front so a hub target fails before any rule is written.
		if ( 301 === $type && ! $allow_hub
			&& self::is_hub_target( $target, $this->hub_paths(), (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			wp_send_json_error(
				array(
					'code'    => 'swps_redirect_hub_target',
					'message' => self::hub_target_message(),
				)
			);
		}

		global $wpdb;
		$table        = $wpdb->prefix . self::LOG_TABLE;
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, url FROM {$table} WHERE id IN ({$placeholders})",
				...$ids
			)
		);

		$created = 0;
		$errors  = array();
		$handled = array();

		foreach ( $rows as $row ) {
			$source = wp_parse_url( $row->url, PHP_URL_PATH );
			if ( $source ) {
				$result = $this->add_redirect( $source, $target, $type, false, $allow_hub );
				if ( is_wp_error( $result ) ) {
					$errors[] = $result->get_error_message();
				} elseif ( $result ) {
					++$created;
					$handled[] = (int) $row->id;
				}
			}
		}

		// Clear only the 404 entries that now have a rule, so failures stay visible.
		if ( $handled ) {
			$placeholders = implode( ',', array_fill( 0, count( $handled ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE id IN ({$placeholders})",
					...$handled
				)
			);
		}

		wp_send_json_success(
			array(
				'created' => $created,
				'errors'  => array_values( array_unique( $errors ) ),
			)
		);
	}

	/**
	 * Create database tables. Called on activation.
	 */
	public static function create_tables(): void {
		global $wpdb;

		$charset   = $wpdb->get_charset_collate();
		$redirects = $wpdb->prefix . self::REDIRECTS_TABLE;
		$log       = $wpdb->prefix . self::LOG_TABLE;

		$sql_redirects = "CREATE TABLE {$redirects} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source_url VARCHAR(500) NOT NULL DEFAULT '',
            target_url VARCHAR(500) NOT NULL DEFAULT '',
            type SMALLINT UNSIGNED NOT NULL DEFAULT 301,
            is_regex TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_hit DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_source_url (source_url(191))
        ) {$charset};";

		$sql_log = "CREATE TABLE {$log} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            url VARCHAR(500) NOT NULL DEFAULT '',
            referrer VARCHAR(500) NOT NULL DEFAULT '',
            count BIGINT UNSIGNED NOT NULL DEFAULT 1,
            last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_url (url(191))
        ) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_redirects );
		// Before dbDelta, which would otherwise try to add a second idx_url.
		self::ensure_plain_log_index();
		dbDelta( $sql_log );
	}

	/**
	 * Make the 404 log's url(191) index non-unique on tables created before
	 * DB_VERSION 2. dbDelta never drops or changes an existing index.
	 */
	public static function ensure_plain_log_index(): void {
		global $wpdb;
		$log = $wpdb->prefix . self::LOG_TABLE;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $log is the plugin's own prefixed table name; a schema change has nothing to cache.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $log ) ) !== $log ) {
			return;
		}
		$index = $wpdb->get_row( "SHOW INDEX FROM {$log} WHERE Key_name = 'idx_url'" );
		if ( ! $index ) {
			$wpdb->query( "ALTER TABLE {$log} ADD KEY idx_url (url(191))" );
		} elseif ( '0' === (string) $index->Non_unique ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- MySQL column name.
			$wpdb->query( "ALTER TABLE {$log} DROP INDEX idx_url, ADD KEY idx_url (url(191))" );
		}
		// phpcs:enable
	}

	/**
	 * A 404 log last_seen (UTC) in the site's timezone, as the rest of
	 * wp-admin shows times.
	 *
	 * @param string $utc The stored last_seen value.
	 */
	public static function log_time_for_display( string $utc ): string {
		if ( '' === $utc || '0000-00-00 00:00:00' === $utc ) {
			return $utc;
		}
		return get_date_from_gmt( $utc );
	}

	/**
	 * Prune old 404 logs (older than 90 days). Called via cron.
	 *
	 * The cutoff is UTC from PHP, the clock last_seen is written with, not
	 * the database server's NOW().
	 */
	public static function prune_404_logs(): void {
		global $wpdb;
		$table  = $wpdb->prefix . self::LOG_TABLE;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is the plugin's own prefixed table name; a cron delete has nothing to cache.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s", $cutoff ) );
	}
}
