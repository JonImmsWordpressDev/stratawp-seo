<?php
/**
 * Full XML Sitemap Manager.
 *
 * Generates sitemap index with sub-sitemaps for post types, taxonomies,
 * authors and (opt-in) Google News. Supports per-URL priority/changefreq and image entries.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Sitemap_Manager {

	/**
	 * Query var value for the Google News sitemap. Served at
	 * /google-news-sitemap.xml rather than /news-sitemap.xml so it can never
	 * shadow a public post type or taxonomy named `news`.
	 */
	const NEWS_TYPE = 'google-news';

	/**
	 * Google News only reads articles published in the last two days, and
	 * caps a news sitemap at 1,000 URLs.
	 */
	const NEWS_WINDOW_SECONDS = 2 * DAY_IN_SECONDS;
	const NEWS_MAX_URLS       = 1000;

	/**
	 * Rendered sitemaps are cached in transients (the object cache when one is
	 * present). Keys carry a generation number; any content or settings change
	 * bumps it, so every cached sitemap goes stale at once and old entries just
	 * expire. Not a swps_sitemap_* name: changes to those options flush the
	 * cache, and bumping must not flush itself.
	 */
	const CACHE_GEN_OPTION = 'swps_sitemap_gen';
	const CACHE_TTL        = DAY_IN_SECONDS;

	/**
	 * Post objects loaded per batch while rendering a post type sitemap, so a
	 * 50,000-URL sitemap never holds every post (and its content) at once.
	 */
	const RENDER_BATCH = 200;

	/**
	 * Post and term meta keys that change a sitemap entry.
	 */
	const CACHE_META_KEYS = array( '_swps_sitemap_exclude', '_swps_robots', '_swps_sitemap_priority', '_swps_sitemap_changefreq', '_thumbnail_id', '_wp_attachment_image_alt' );

	/**
	 * Core options that change sitemap URLs or content.
	 */
	const CACHE_CORE_OPTIONS = array( 'show_on_front', 'page_on_front', 'permalink_structure', 'category_base', 'tag_base', 'home', 'siteurl' );

	/**
	 * Whether the cache was already invalidated in this request.
	 *
	 * @var bool
	 */
	private bool $cache_flushed = false;

	private function get_urls_per_sitemap(): int {
		return max( 100, min( 50000, (int) get_option( 'swps_sitemap_urls_per_page', 1000 ) ) );
	}

	/**
	 * Number of sub-sitemap pages for a URL count. Always at least 1.
	 *
	 * @param int $count    Items to list.
	 * @param int $per_page URLs per sitemap.
	 */
	public static function page_count( int $count, int $per_page ): int {
		return max( 1, (int) ceil( max( 0, $count ) / max( 1, $per_page ) ) );
	}

	/**
	 * Number of sitemap pages for a post type. A post type with nothing
	 * published has none (it is left out of the index and its sitemap is a
	 * 404), except the one whose first sitemap also lists the homepage.
	 *
	 * @param string $post_type     Post type.
	 * @param int    $count         Published items.
	 * @param int    $per_page      URLs per sitemap.
	 * @param string $homepage_type Post type that lists the homepage (see homepage_sitemap_type()).
	 */
	public static function post_type_page_count( string $post_type, int $count, int $per_page, string $homepage_type = 'page' ): int {
		if ( $count < 1 && $homepage_type !== $post_type ) {
			return 0;
		}
		return self::page_count( $count, $per_page );
	}

	/**
	 * Query offset for a 1-based sitemap page.
	 *
	 * @param int $page     Page number, 1-based.
	 * @param int $per_page URLs per sitemap.
	 */
	public static function page_offset( int $page, int $per_page ): int {
		return ( max( 1, $page ) - 1 ) * max( 1, $per_page );
	}

	/**
	 * Whether a post type is left out of the sitemap.
	 *
	 * @param string $post_type Post type name.
	 */
	private static function is_post_type_hidden_from_sitemap( string $post_type ): bool {
		return 'attachment' === $post_type
			|| (bool) get_option( "swps_sitemap_exclude_{$post_type}", 0 )
			|| (bool) get_option( "swps_noindex_{$post_type}", 0 );
	}

	/**
	 * The archive URL to list in a post type's sitemap, or '' when there is
	 * none. A public custom post type with an archive gets its archive
	 * listed, unless that archive is the homepage. The post archive is the
	 * posts page, which the page sitemap already lists.
	 *
	 * @param string $post_type    Post type name.
	 * @param bool   $is_public    Whether the post type is public.
	 * @param bool   $has_archive  Whether the post type has an archive.
	 * @param string $archive_link get_post_type_archive_link() for the type ('' when it has none).
	 * @param string $home         The homepage URL.
	 */
	public static function post_type_archive_url( string $post_type, bool $is_public, bool $has_archive, string $archive_link, string $home ): string {
		if ( 'post' === $post_type || ! $is_public || ! $has_archive || '' === $archive_link ) {
			return '';
		}
		return self::is_same_url( $archive_link, $home ) ? '' : $archive_link;
	}

	/**
	 * The post_type_archive_url() of a registered post type, after the
	 * swps_sitemap_post_type_archive filter.
	 *
	 * @param string $post_type Post type name.
	 */
	private static function current_post_type_archive_url( string $post_type ): string {
		$object = get_post_type_object( $post_type );
		if ( ! $object ) {
			return '';
		}
		$link = get_post_type_archive_link( $post_type );
		$url  = self::post_type_archive_url(
			$post_type,
			(bool) $object->public,
			! empty( $object->has_archive ),
			is_string( $link ) ? $link : '',
			home_url( '/' )
		);
		if ( '' === $url ) {
			return '';
		}

		/**
		 * Filters whether a post type's archive is listed in its sitemap.
		 *
		 * @param bool   $include   Whether to list the archive. Default true.
		 * @param string $post_type Post type name.
		 */
		return apply_filters( 'swps_sitemap_post_type_archive', true, $post_type ) ? $url : '';
	}

	/**
	 * Whether the site lets search engines in (Settings > Reading). Matches
	 * core, which serves no sitemaps when blog_public is off; a missing
	 * option counts as public.
	 */
	public static function is_site_public(): bool {
		return (bool) get_option( 'blog_public', 1 );
	}

	/**
	 * The post type whose first sitemap lists the homepage, or '' when the
	 * homepage is not listed.
	 *
	 * A static front page is listed only when it passes is_post_indexable(),
	 * like every other URL. A latest-posts homepage is no post, so it is
	 * always listed: in the page sitemap, or the post sitemap when pages are
	 * hidden, so hiding pages does not drop it.
	 *
	 * @param string              $show_on_front The show_on_front option.
	 * @param WP_Post|object|null $front_page    The static front page, if one is set.
	 */
	public static function homepage_sitemap_type( string $show_on_front, $front_page ): string {
		if ( 'page' === $show_on_front && is_object( $front_page ) ) {
			return self::is_post_indexable( $front_page ) ? 'page' : '';
		}
		foreach ( array( 'page', 'post' ) as $post_type ) {
			if ( ! self::is_post_type_hidden_from_sitemap( $post_type ) ) {
				return $post_type;
			}
		}
		return '';
	}

	/**
	 * The homepage_sitemap_type() for the site's current Reading settings.
	 */
	private static function current_homepage_sitemap_type(): string {
		$show_on_front = (string) get_option( 'show_on_front' );
		$front_page_id = (int) get_option( 'page_on_front' );
		$front_page    = ( 'page' === $show_on_front && $front_page_id ) ? get_post( $front_page_id ) : null;
		return self::homepage_sitemap_type( $show_on_front, $front_page );
	}

	private static function is_taxonomy_hidden_from_sitemap( string $taxonomy ): bool {
		return 'post_format' === $taxonomy
			|| (bool) get_option( "swps_sitemap_exclude_{$taxonomy}", 0 )
			|| (bool) get_option( "swps_noindex_{$taxonomy}", 0 );
	}

	/**
	 * Canonical "is this URL part of the sitemap" predicate, shared with IndexNow
	 * and render_post_type_sitemap().
	 *
	 * @param WP_Post|object $post Post object with ID, post_status, post_type.
	 */
	public static function is_post_indexable( $post ): bool {
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return false;
		}
		if ( 'publish' !== ( $post->post_status ?? '' ) ) {
			return false;
		}
		if ( self::is_post_type_hidden_from_sitemap( (string) ( $post->post_type ?? '' ) ) ) {
			return false;
		}
		if ( get_post_meta( $post->ID, '_swps_sitemap_exclude', true ) ) {
			return false;
		}
		$robots = get_post_meta( $post->ID, '_swps_robots', true );
		if ( ! empty( $robots ) && str_contains( (string) $robots, 'noindex' ) ) {
			return false;
		}
		// Crawlers only see the password form.
		if ( '' !== (string) ( $post->post_password ?? '' ) ) {
			return false;
		}
		$canonical = (string) get_post_meta( $post->ID, '_swps_canonical_url', true );
		if ( '' !== $canonical && ! self::is_same_url( $canonical, (string) get_permalink( $post ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Term eligibility, shared with IndexNow and render_taxonomy_sitemap().
	 * Also rejects terms whose taxonomy is hidden from the sitemap, so this
	 * is a self-contained, taxonomy-aware public API (later tasks call it
	 * directly on term-change hooks).
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name the term belongs to.
	 */
	public static function is_term_indexable( int $term_id, string $taxonomy ): bool {
		if ( self::is_taxonomy_hidden_from_sitemap( $taxonomy ) ) {
			return false;
		}
		if ( get_term_meta( $term_id, '_swps_sitemap_exclude', true ) ) {
			return false;
		}
		$robots = get_term_meta( $term_id, '_swps_robots', true );
		if ( ! empty( $robots ) && str_contains( (string) $robots, 'noindex' ) ) {
			return false;
		}
		$canonical = (string) get_term_meta( $term_id, '_swps_canonical_url', true );
		if ( '' !== $canonical ) {
			$link = get_term_link( $term_id, $taxonomy );
			if ( is_wp_error( $link ) || ! self::is_same_url( $canonical, (string) $link ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a canonical override points at the URL itself. Ignores scheme,
	 * host case, a trailing slash, any fragment and how the path and query are
	 * percent-encoded (`%C3%A9`, `%c3%a9` and `é` match); otherwise the path and
	 * query must match.
	 *
	 * @param string $a First URL.
	 * @param string $b Second URL.
	 */
	public static function is_same_url( string $a, string $b ): bool {
		return self::comparable_url( $a ) === self::comparable_url( $b );
	}

	/**
	 * Host, port, path without trailing slash, and query of a URL.
	 *
	 * @param string $url URL to reduce.
	 */
	private static function comparable_url( string $url ): string {
		$parts = wp_parse_url( trim( $url ) );
		if ( ! is_array( $parts ) ) {
			return $url;
		}
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path  = rtrim( rawurldecode( (string) ( $parts['path'] ?? '' ) ), '/' );
		$query = isset( $parts['query'] ) ? '?' . rawurldecode( $parts['query'] ) : '';
		return $host . $port . $path . $query;
	}

	/**
	 * Full indexable URL set (posts + pages + CPTs + taxonomies + authors),
	 * applying the same eligibility rules as the sitemap. Used by "Resubmit all".
	 *
	 * @return string[] Absolute URLs, deduped.
	 */
	public static function get_indexable_urls(): array {
		// Like the sitemap, leave out a homepage it leaves out (a noindexed
		// static front page, or both Pages and Posts hidden).
		$urls = '' !== self::current_homepage_sitemap_type() ? array( home_url( '/' ) ) : array();

		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			if ( self::is_post_type_hidden_from_sitemap( $post_type ) ) {
				continue;
			}
			$archive_url = self::current_post_type_archive_url( $post_type );
			if ( '' !== $archive_url ) {
				$urls[] = $archive_url;
			}
			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $posts as $post_id ) {
				$post = get_post( $post_id );
				if ( $post && self::is_post_indexable( $post ) ) {
					$urls[] = get_permalink( $post );
				}
			}
		}

		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			if ( self::is_taxonomy_hidden_from_sitemap( $taxonomy ) ) {
				continue;
			}
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				if ( self::is_term_indexable( (int) $term->term_id, $taxonomy ) ) {
					$link = get_term_link( $term );
					if ( ! is_wp_error( $link ) ) {
						$urls[] = $link;
					}
				}
			}
		}

		if ( ! self::is_author_sitemap_hidden() ) {
			$authors = get_users(
				array(
					'has_published_posts' => self::author_post_types(),
					'fields'              => 'ID',
				)
			);
			foreach ( $authors as $author_id ) {
				$urls[] = get_author_posts_url( (int) $author_id );
			}
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * The canonical, provider-aware sitemap URL to advertise in robots.txt and
	 * llms.txt. Single source of truth so the advertised location can never
	 * drift from what is actually served (see issue #48).
	 *
	 * StrataWP SEO serves its own index at /sitemap_index.xml (see
	 * register_rewrite_rules() and serve_sitemap()). When a major third-party
	 * SEO plugin is active we defer to its well-known sitemap location instead.
	 */
	public static function get_sitemap_url(): string {
		// Yoast SEO and Rank Math both serve their index at /sitemap_index.xml.
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) ) {
			return home_url( '/sitemap_index.xml' );
		}
		// All in One SEO serves its index at /sitemap.xml.
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return home_url( '/sitemap.xml' );
		}
		// StrataWP SEO disables WP core sitemaps and serves its own index.
		return home_url( '/sitemap_index.xml' );
	}

	/**
	 * Whether a resolved sitemap "type" is the legacy /swps-sitemap.xml URL
	 * that should 301 to the canonical index.
	 *
	 * The dedicated rewrite maps `swps-sitemap.xml` to `legacy_redirect`, but
	 * the generic `{type}-sitemap(\d*).xml` rule matches the same URL and can
	 * win the ordering, yielding the raw prefix `swps` instead. Treating both
	 * as the legacy redirect makes /swps-sitemap.xml resolve regardless of
	 * which rewrite rule fires first (no public post type/taxonomy is named
	 * `swps`, so there is nothing legitimate to shadow).
	 *
	 * @param string $type The resolved swps_sitemap query var.
	 */
	public static function is_legacy_redirect_type( string $type ): bool {
		return 'legacy_redirect' === $type || 'swps' === $type;
	}

	/**
	 * Where a request for WordPress core's sitemap index should go instead.
	 *
	 * Core's root rewrite maps /sitemap.xml (and /wp-sitemap.xml) to
	 * `sitemap=index`, and redirect_canonical() then sends /sitemap.xml to
	 * /wp-sitemap.xml. With core sitemaps switched off that URL is a 404, so
	 * crawlers that guess /sitemap.xml land on a dead end. Point them at the
	 * index this plugin serves. Other core sitemap routes are left alone.
	 *
	 * @param string $core_sitemap The core `sitemap` query var.
	 * @return string|null Redirect target, or null to leave the request alone.
	 */
	public static function core_sitemap_redirect_target( string $core_sitemap ): ?string {
		return 'index' === $core_sitemap ? home_url( '/sitemap_index.xml' ) : null;
	}

	/**
	 * Whether author archives are kept out of the sitemap: excluded outright,
	 * or noindexed (a sitemap must not advertise noindex URLs).
	 */
	public static function is_author_sitemap_hidden(): bool {
		return (bool) get_option( 'swps_sitemap_exclude_author', 0 )
			|| (bool) get_option( 'swps_noindex_author', 0 );
	}

	/**
	 * Post types whose published items put an author in the author sitemap.
	 *
	 * An author archive's main query lists posts only, so a user who has
	 * published only pages (or other public post types) has an empty
	 * archive. Sites that add post types to author archives (with
	 * pre_get_posts) can widen the list with the filter.
	 *
	 * @return string[]
	 */
	public static function author_post_types(): array {
		/**
		 * Filter the post types that qualify a user for the author sitemap.
		 *
		 * @param string[] $post_types Default: array( 'post' ).
		 */
		$post_types = (array) apply_filters( 'swps_author_sitemap_post_types', array( 'post' ) );
		$post_types = array_values( array_filter( array_map( 'strval', $post_types ), fn( string $pt ): bool => '' !== $pt ) );
		return $post_types ? $post_types : array( 'post' );
	}

	/**
	 * Whether the opt-in Google News sitemap is switched on.
	 */
	public static function is_news_sitemap_enabled(): bool {
		return (bool) get_option( 'swps_sitemap_news_enabled', 0 );
	}

	/**
	 * Publication name for <news:name>. Must match the name Google News knows
	 * the site by, so it defaults to the site title.
	 */
	public static function get_news_publication_name(): string {
		$name = trim( (string) get_option( 'swps_sitemap_news_name', '' ) );
		return '' !== $name ? $name : (string) get_bloginfo( 'name' );
	}

	/**
	 * Convert a WordPress locale (en_US, pt_BR, zh_TW) to the ISO 639 code
	 * Google News expects in <news:language>. Chinese is the one language
	 * Google wants with a region: zh-cn (simplified) or zh-tw (traditional).
	 *
	 * @param string $locale WordPress locale, e.g. from get_locale().
	 */
	public static function news_language_code( string $locale ): string {
		$locale = strtolower( str_replace( '-', '_', trim( $locale ) ) );
		if ( '' === $locale ) {
			return 'en';
		}
		if ( str_starts_with( $locale, 'zh' ) ) {
			return in_array( $locale, array( 'zh_tw', 'zh_hk', 'zh_mo' ), true ) ? 'zh-tw' : 'zh-cn';
		}
		$parts = explode( '_', $locale );
		return $parts[0];
	}

	/**
	 * Render the <url> entries of a Google News sitemap.
	 *
	 * @param array<int, array{loc: string, title: string, published: int}> $items       Articles, newest first.
	 * @param string                                                        $publication Publication name.
	 * @param string                                                        $language    ISO 639 code from news_language_code().
	 */
	public static function render_news_entries( array $items, string $publication, string $language ): string {
		$out = '';
		foreach ( array_slice( $items, 0, self::NEWS_MAX_URLS ) as $item ) {
			$out .= "<url>\n";
			$out .= sprintf( "  <loc>%s</loc>\n", esc_url( $item['loc'] ) );
			$out .= "  <news:news>\n";
			$out .= "    <news:publication>\n";
			$out .= sprintf( "      <news:name>%s</news:name>\n", esc_xml( $publication ) );
			$out .= sprintf( "      <news:language>%s</news:language>\n", esc_xml( $language ) );
			$out .= "    </news:publication>\n";
			$out .= sprintf( "    <news:publication_date>%s</news:publication_date>\n", gmdate( 'Y-m-d\TH:i:s+00:00', (int) $item['published'] ) );
			$out .= sprintf( "    <news:title>%s</news:title>\n", esc_xml( $item['title'] ) );
			$out .= "  </news:news>\n";
			$out .= "</url>\n";
		}
		return $out;
	}

	public function __construct() {
		// Disable WP core sitemaps to prevent conflict detection from blocking us.
		add_filter( 'wp_sitemaps_enabled', '__return_false' );

		// Rewrite rules.
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );

		// Auto-flush after a plugin upgrade so cached rewrite_rules pick up
		// new sitemap URLs without the user manually visiting Settings →
		// Permalinks. Runs once per version change.
		add_action( 'wp_loaded', array( $this, 'maybe_flush_rewrites' ) );

		// Serve sitemaps.
		add_action( 'template_redirect', array( $this, 'serve_sitemap' ), 1 );

		// Invalidate cached sitemaps when anything they list changes.
		add_action( 'save_post', array( $this, 'on_save_post' ), 10, 2 );
		add_action( 'deleted_post', array( $this, 'flush_cache' ) );
		add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 10, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta', 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_meta_change' ), 10, 3 );
		}
		foreach ( array( 'created_term', 'edited_term', 'delete_term', 'user_register', 'profile_update', 'deleted_user' ) as $hook ) {
			add_action( $hook, array( $this, 'flush_cache' ) );
		}
		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $hook ) {
			add_action( $hook, array( $this, 'on_option_change' ) );
		}
	}

	/**
	 * Transient key for a rendered sitemap.
	 *
	 * @param string $type Sitemap type (index, a post type, a taxonomy, author).
	 * @param int    $page Page number.
	 */
	public static function cache_key( string $type, int $page ): string {
		$gen     = (int) get_option( self::CACHE_GEN_OPTION, 0 );
		$version = defined( 'SWPS_VERSION' ) ? SWPS_VERSION : '';
		return 'swps_sitemap_' . md5( $version . '|' . $gen . '|' . $type . '|' . $page );
	}

	/**
	 * The Google News sitemap is not cached: its 48-hour window moves with
	 * time, not with edits, and it is capped at 1,000 URLs anyway.
	 *
	 * @param string $type Sitemap type.
	 */
	public static function is_cacheable_type( string $type ): bool {
		return self::NEWS_TYPE !== $type;
	}

	/**
	 * Whether an option change affects sitemap output.
	 *
	 * @param string $option Option name.
	 */
	public static function is_sitemap_option( string $option ): bool {
		if ( self::CACHE_GEN_OPTION === $option ) {
			return false;
		}
		return str_starts_with( $option, 'swps_sitemap_' )
			|| str_starts_with( $option, 'swps_noindex_' )
			|| in_array( $option, self::CACHE_CORE_OPTIONS, true );
	}

	/**
	 * Make every cached sitemap stale. Runs at most once per request.
	 */
	public function flush_cache(): void {
		if ( $this->cache_flushed ) {
			return;
		}
		$this->cache_flushed = true;
		update_option( self::CACHE_GEN_OPTION, (int) get_option( self::CACHE_GEN_OPTION, 0 ) + 1, false );
	}

	/**
	 * Flush on post save, ignoring revisions and autosaves.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post object.
	 */
	public function on_save_post( $post_id, $post = null ): void {
		if ( $post && 'revision' === $post->post_type ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		$this->flush_cache();
	}

	/**
	 * Flush when a post changes status (publish, unpublish, trash, restore).
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 */
	public function on_transition_post_status( $new_status, $old_status ): void {
		if ( $new_status !== $old_status ) {
			$this->flush_cache();
		}
	}

	/**
	 * Flush when post or term meta that shapes a sitemap entry changes.
	 *
	 * @param int|int[] $meta_ids  Meta ID(s).
	 * @param int       $object_id Post or term ID.
	 * @param string    $meta_key  Meta key.
	 */
	public function on_meta_change( $meta_ids, $object_id, $meta_key ): void {
		if ( in_array( (string) $meta_key, self::CACHE_META_KEYS, true ) ) {
			$this->flush_cache();
		}
	}

	/**
	 * Flush when a sitemap, noindex or permalink-related option changes.
	 *
	 * @param string $option Option name.
	 */
	public function on_option_change( $option ): void {
		if ( self::is_sitemap_option( (string) $option ) ) {
			$this->flush_cache();
		}
	}

	/**
	 * The XML for one sitemap, from cache when possible.
	 *
	 * @param string $type Sitemap type: index, author, google-news, a public taxonomy or post type.
	 * @param int    $page Page number (post type sitemaps only).
	 * @return string|null XML, or null when this type is not served (404).
	 */
	public function get_sitemap_xml( string $type, int $page = 1 ): ?string {
		$page = max( 1, $page );
		if ( ! $this->is_servable_type( $type ) ) {
			return null;
		}

		if ( ! $this->is_paged_type( $type ) ) {
			$page = 1;
		} elseif ( $page > $this->get_sitemap_page_count( $type ) ) {
			// A page past the last one is a 404, so made-up page numbers
			// cannot fill the options table with transients either.
			return null;
		}

		$cacheable = self::is_cacheable_type( $type );
		if ( $cacheable ) {
			$key    = self::cache_key( $type, $page );
			$cached = get_transient( $key );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		ob_start();
		$this->render_type( $type, $page );
		$xml = (string) ob_get_clean();

		if ( $cacheable ) {
			set_transient( $key, $xml, self::CACHE_TTL );
		}
		return $xml;
	}

	/**
	 * Whether a sitemap type is served (anything else is a 404).
	 *
	 * @param string $type Sitemap type.
	 */
	private function is_servable_type( string $type ): bool {
		if ( 'index' === $type ) {
			return true;
		}
		if ( 'author' === $type ) {
			return ! self::is_author_sitemap_hidden();
		}
		if ( self::NEWS_TYPE === $type ) {
			return self::is_news_sitemap_enabled();
		}
		if ( in_array( $type, get_taxonomies( array( 'public' => true ) ), true ) && ! self::is_taxonomy_hidden_from_sitemap( $type ) ) {
			return true;
		}
		return in_array( $type, get_post_types( array( 'public' => true ) ), true ) && ! self::is_post_type_hidden_from_sitemap( $type );
	}

	/**
	 * Whether a type is a (paged) post type sitemap rather than the index,
	 * author, news or a taxonomy sitemap.
	 *
	 * @param string $type Sitemap type.
	 */
	private function is_post_type_sitemap( string $type ): bool {
		return ! in_array( $type, array( 'index', 'author', self::NEWS_TYPE ), true )
			&& ! in_array( $type, get_taxonomies( array( 'public' => true ) ), true );
	}

	/**
	 * Whether a sitemap type is split into pages: post type and taxonomy
	 * sitemaps are, the index, author and news sitemaps are not.
	 *
	 * @param string $type Sitemap type.
	 */
	private function is_paged_type( string $type ): bool {
		return ! in_array( $type, array( 'index', 'author', self::NEWS_TYPE ), true );
	}

	/**
	 * Number of pages a post type or taxonomy sitemap has.
	 *
	 * @param string $type Post type or taxonomy.
	 */
	private function get_sitemap_page_count( string $type ): int {
		if ( $this->is_post_type_sitemap( $type ) ) {
			return $this->get_post_type_page_count( $type );
		}
		return self::page_count( $this->get_taxonomy_term_count( $type ), $this->get_urls_per_sitemap() );
	}

	/**
	 * Number of sub-sitemap pages the index lists for a post type.
	 *
	 * @param string $post_type Post type.
	 */
	private function get_post_type_page_count( string $post_type ): int {
		return self::post_type_page_count( $post_type, $this->get_post_type_count( $post_type ), $this->get_urls_per_sitemap(), self::current_homepage_sitemap_type() );
	}

	/**
	 * Echo the XML for a servable sitemap type.
	 *
	 * @param string $type Sitemap type.
	 * @param int    $page Page number.
	 */
	private function render_type( string $type, int $page ): void {
		if ( 'index' === $type ) {
			$this->render_sitemap_index();
		} elseif ( 'author' === $type ) {
			$this->render_author_sitemap();
		} elseif ( self::NEWS_TYPE === $type ) {
			$this->render_news_sitemap();
		} elseif ( $this->is_post_type_sitemap( $type ) ) {
			$this->render_post_type_sitemap( $type, $page );
		} else {
			$this->render_taxonomy_sitemap( $type, $page );
		}
	}

	/**
	 * Register rewrite rules for all sitemap URLs.
	 */
	public function register_rewrite_rules(): void {
		// Sitemap index.
		add_rewrite_rule( 'sitemap_index\.xml$', 'index.php?swps_sitemap=index', 'top' );

		// Post type sitemaps.
		add_rewrite_rule( '([a-z0-9_-]+)-sitemap(\d*)\.xml$', 'index.php?swps_sitemap=$matches[1]&swps_sitemap_page=$matches[2]', 'top' );

		// Google News sitemap.
		add_rewrite_rule( 'google-news-sitemap\.xml$', 'index.php?swps_sitemap=' . self::NEWS_TYPE, 'top' );

		// Author sitemap.
		add_rewrite_rule( 'author-sitemap\.xml$', 'index.php?swps_sitemap=author', 'top' );

		// Legacy URL redirect.
		add_rewrite_rule( 'swps-sitemap\.xml$', 'index.php?swps_sitemap=legacy_redirect', 'top' );

		add_filter(
			'query_vars',
			function ( array $vars ): array {
				$vars[] = 'swps_sitemap';
				$vars[] = 'swps_sitemap_page';
				return $vars;
			}
		);
	}

	/**
	 * Flush rewrite rules once per plugin version so users do not have to
	 * manually re-save permalinks after every upgrade.
	 *
	 * Only on a normal admin page load or in WP-CLI. On Heartbeat, other
	 * admin-ajax, cron, REST or front-end requests some plugins have not
	 * registered their admin-only or conditional rules yet, so a flush there
	 * can drop them (and 404 the sitemaps). The pending flush waits for the
	 * next admin page load instead.
	 */
	public function maybe_flush_rewrites(): void {
		if ( get_option( 'swps_rewrite_version' ) === SWPS_VERSION ) {
			return;
		}
		if ( ! self::is_safe_flush_context( self::current_request_context() ) ) {
			return;
		}
		update_option( 'swps_rewrite_version', SWPS_VERSION, false );
		flush_rewrite_rules( false );
		if ( class_exists( 'SWPS_Rewrite_Health' ) ) {
			delete_transient( SWPS_Rewrite_Health::CACHE_KEY );
		}
	}

	/**
	 * What kind of request this is, for is_safe_flush_context().
	 *
	 * @return array{admin: bool, ajax: bool, cron: bool, rest: bool, cli: bool}
	 */
	public static function current_request_context(): array {
		return array(
			'admin' => is_admin(),
			'ajax'  => wp_doing_ajax(),
			'cron'  => wp_doing_cron(),
			'rest'  => ( defined( 'REST_REQUEST' ) && REST_REQUEST )
				|| ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ),
			'cli'   => defined( 'WP_CLI' ) && WP_CLI,
		);
	}

	/**
	 * Whether a request may flush rewrite rules: WP-CLI, or an admin page
	 * load that is not admin-ajax (Heartbeat), cron or REST.
	 *
	 * @param array{admin?: bool, ajax?: bool, cron?: bool, rest?: bool, cli?: bool} $context From current_request_context().
	 */
	public static function is_safe_flush_context( array $context ): bool {
		if ( ! empty( $context['cli'] ) ) {
			return true;
		}
		return ! empty( $context['admin'] )
			&& empty( $context['ajax'] )
			&& empty( $context['cron'] )
			&& empty( $context['rest'] );
	}

	/**
	 * Serve the appropriate sitemap based on the query var.
	 */
	public function serve_sitemap(): void {
		// Skip if another SEO plugin is actively handling sitemaps.
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}

		// Like core, serve no sitemaps while the site discourages search
		// engines. Core answers its own sitemap URLs with a 404 then.
		if ( ! self::is_site_public() ) {
			if ( '' !== (string) get_query_var( 'swps_sitemap', '' ) ) {
				status_header( 404 );
				nocache_headers();
				exit;
			}
			return;
		}

		// Runs before redirect_canonical() (priority 10), which would send
		// /sitemap.xml on to the disabled core index.
		$core_target = self::core_sitemap_redirect_target( (string) get_query_var( 'sitemap', '' ) );
		if ( null !== $core_target ) {
			wp_safe_redirect( $core_target, 301 );
			exit;
		}

		$type = get_query_var( 'swps_sitemap', '' );
		if ( empty( $type ) ) {
			return;
		}

		// Legacy redirect.
		if ( self::is_legacy_redirect_type( $type ) ) {
			wp_redirect( home_url( '/sitemap_index.xml' ), 301 );
			exit;
		}

		$page = (int) get_query_var( 'swps_sitemap_page', 1 );
		if ( $page < 1 ) {
			$page = 1;
		}

		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		$xml = $this->get_sitemap_xml( (string) $type, $page );
		if ( null === $xml ) {
			status_header( 404 );
			exit;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built by the render_* methods, which escape every value.
		echo $xml;
		exit;
	}

	/**
	 * Render the sitemap index.
	 */
	private function render_sitemap_index(): void {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		// Post type sitemaps.
		$post_types = get_post_types( array( 'public' => true ) );
		foreach ( $post_types as $pt ) {
			if ( self::is_post_type_hidden_from_sitemap( $pt ) ) {
				continue;
			}

			$pages = $this->get_post_type_page_count( $pt );

			for ( $i = 1; $i <= $pages; $i++ ) {
				$suffix = $i > 1 ? $i : '';
				printf(
					"<sitemap>\n  <loc>%s</loc>\n  <lastmod>%s</lastmod>\n</sitemap>\n",
					esc_url( home_url( "/{$pt}-sitemap{$suffix}.xml" ) ),
					esc_xml( $this->get_post_type_page_lastmod( $pt, $i ) )
				);
			}
		}

		// Taxonomy sitemaps.
		$taxonomies = get_taxonomies( array( 'public' => true ) );
		foreach ( $taxonomies as $tax ) {
			if ( self::is_taxonomy_hidden_from_sitemap( $tax ) ) {
				continue;
			}

			$count = $this->get_taxonomy_term_count( $tax );
			if ( $count < 1 ) {
				continue;
			}

			$pages = self::page_count( $count, $this->get_urls_per_sitemap() );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$suffix = $i > 1 ? $i : '';
				printf(
					"<sitemap>\n  <loc>%s</loc>\n  <lastmod>%s</lastmod>\n</sitemap>\n",
					esc_url( home_url( "/{$tax}-sitemap{$suffix}.xml" ) ),
					esc_xml( $this->get_site_lastmod() )
				);
			}
		}

		// Author sitemap.
		if ( ! self::is_author_sitemap_hidden() ) {
			printf(
				"<sitemap>\n  <loc>%s</loc>\n  <lastmod>%s</lastmod>\n</sitemap>\n",
				esc_url( home_url( '/author-sitemap.xml' ) ),
				$this->get_site_lastmod()
			);
		}

		// Google News sitemap (opt-in).
		if ( self::is_news_sitemap_enabled() ) {
			printf(
				"<sitemap>\n  <loc>%s</loc>\n  <lastmod>%s</lastmod>\n</sitemap>\n",
				esc_url( home_url( '/google-news-sitemap.xml' ) ),
				esc_xml( $this->get_site_lastmod() )
			);
		}

		echo '</sitemapindex>';
	}

	/**
	 * Render a post type sub-sitemap.
	 */
	private function render_post_type_sitemap( string $post_type, int $page ): void {
		if ( self::is_post_type_hidden_from_sitemap( $post_type ) ) {
			return;
		}

		$offset = self::page_offset( $page, $this->get_urls_per_sitemap() );

		$post_ids    = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $this->get_urls_per_sitemap(),
				'offset'         => $offset,
				// A stable order keeps each post on the same page for life,
				// so an edit changes only its own page (issue #320).
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'fields'         => 'ids',
			)
		);
		$with_images = ! get_option( 'swps_sitemap_exclude_images', 0 );

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
		echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		// The homepage opens the first page of one post type sitemap
		// (usually page), when it is indexable.
		$front_page_id = 0;
		if ( 1 === $page ) {
			if ( self::current_homepage_sitemap_type() === $post_type ) {
				printf(
					"<url>\n  <loc>%s</loc>\n  <lastmod>%s</lastmod>\n  <priority>1.0</priority>\n</url>\n",
					esc_url( home_url( '/' ) ),
					esc_xml( $this->get_site_lastmod() )
				);
			}

			// A custom post type's archive (its listing page) comes next.
			$archive_url = self::current_post_type_archive_url( $post_type );
			if ( '' !== $archive_url ) {
				printf(
					"<url>\n  <loc>%s</loc>\n  <lastmod>%s</lastmod>\n</url>\n",
					esc_url( $archive_url ),
					esc_xml( $this->get_post_type_lastmod( $post_type ) )
				);
			}

			// The static front page's permalink is home_url('/'), which is
			// emitted above (or left out on purpose), so skip it in the loop
			// below so it is never listed twice or under its own entry.
			if ( 'page' === $post_type && 'page' === (string) get_option( 'show_on_front' ) ) {
				$front_page_id = (int) get_option( 'page_on_front' );
			}
		}

		foreach ( array_chunk( array_map( 'intval', $post_ids ), self::RENDER_BATCH ) as $batch ) {
			$loaded = $this->load_post_batch( $batch, $with_images );
			foreach ( $batch as $post_id ) {
				$post = get_post( $post_id );
				if ( $post ) {
					$this->render_post_entry( $post, $post_type, $front_page_id, $with_images );
				}
			}
			$this->release_post_batch( $loaded );
		}

		echo '</urlset>';
	}

	/**
	 * Load one batch of posts, their meta and (when needed) their featured
	 * images in a few queries instead of several per post.
	 *
	 * @param int[] $post_ids    Post IDs.
	 * @param bool  $with_images Whether image entries are rendered.
	 * @return int[] Every post ID loaded, for release_post_batch().
	 */
	private function load_post_batch( array $post_ids, bool $with_images ): array {
		_prime_post_caches( $post_ids, true, true );
		if ( ! $with_images ) {
			return $post_ids;
		}
		$thumb_ids = array();
		foreach ( $post_ids as $post_id ) {
			$thumb_id = (int) get_post_meta( $post_id, '_thumbnail_id', true );
			if ( $thumb_id ) {
				$thumb_ids[] = $thumb_id;
			}
		}
		if ( $thumb_ids ) {
			_prime_post_caches( $thumb_ids, false, true );
		}
		return array_merge( $post_ids, $thumb_ids );
	}

	/**
	 * Drop a rendered batch from the in-memory cache so memory stays flat
	 * across the sitemap. Skipped with a persistent object cache, where a
	 * delete would also evict the shared copy.
	 *
	 * @param int[] $post_ids Post IDs from load_post_batch().
	 */
	private function release_post_batch( array $post_ids ): void {
		if ( wp_using_ext_object_cache() ) {
			return;
		}
		foreach ( $post_ids as $post_id ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
		}
	}

	/**
	 * Echo one <url> entry of a post type sitemap.
	 *
	 * @param WP_Post|object $post          Post.
	 * @param string         $post_type     Post type of the sitemap.
	 * @param int            $front_page_id Static front page ID, or 0.
	 * @param bool           $with_images   Whether to add image entries.
	 */
	private function render_post_entry( $post, string $post_type, int $front_page_id, bool $with_images ): void {
		// Skip the static front page; already emitted as the homepage URL.
		if ( $front_page_id && (int) $post->ID === $front_page_id ) {
			return;
		}

		if ( ! self::is_post_indexable( $post ) ) {
			return;
		}

		$modified = get_post_modified_time( 'U', true, $post );
		$priority = get_post_meta( $post->ID, '_swps_sitemap_priority', true );
		if ( empty( $priority ) ) {
			$priority = 'page' === $post_type ? '0.8' : '0.6';
		}
		$changefreq = get_post_meta( $post->ID, '_swps_sitemap_changefreq', true );
		if ( empty( $changefreq ) ) {
			$changefreq = 'weekly';
		}

		echo "<url>\n";
		printf( "  <loc>%s</loc>\n", esc_url( get_permalink( $post ) ) );
		printf( "  <lastmod>%s</lastmod>\n", esc_xml( gmdate( 'Y-m-d\TH:i:s+00:00', $modified ) ) );
		printf( "  <changefreq>%s</changefreq>\n", esc_xml( $changefreq ) );
		printf( "  <priority>%s</priority>\n", esc_attr( $priority ) );

		// Image entries.
		if ( $with_images ) {
			$this->render_image_entries( $post->ID );
		}

		echo "</url>\n";
	}

	/**
	 * Render a taxonomy sub-sitemap.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $page     1-based page number.
	 */
	private function render_taxonomy_sitemap( string $taxonomy, int $page = 1 ): void {
		if ( self::is_taxonomy_hidden_from_sitemap( $taxonomy ) ) {
			return;
		}

		$args  = $this->taxonomy_sitemap_query_args( $taxonomy ) + array(
			'number'  => $this->get_urls_per_sitemap(),
			'offset'  => self::page_offset( $page, $this->get_urls_per_sitemap() ),
			'orderby' => 'term_id',
			'order'   => 'ASC',
		);
		$terms = get_terms( $args );

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( ! self::is_term_indexable( (int) $term->term_id, $taxonomy ) ) {
					continue;
				}

				echo "<url>\n";
				printf( "  <loc>%s</loc>\n", esc_url( get_term_link( $term ) ) );
				printf( "  <changefreq>weekly</changefreq>\n" );
				printf( "  <priority>0.4</priority>\n" );
				echo "</url>\n";
			}
		}

		echo '</urlset>';
	}

	/**
	 * Render author sub-sitemap.
	 */
	private function render_author_sitemap(): void {
		$authors = get_users(
			array(
				'has_published_posts' => self::author_post_types(),
				'fields'              => array( 'ID', 'user_nicename' ),
			)
		);

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $authors as $author ) {
			echo "<url>\n";
			printf( "  <loc>%s</loc>\n", esc_url( get_author_posts_url( $author->ID ) ) );
			printf( "  <changefreq>weekly</changefreq>\n" );
			printf( "  <priority>0.3</priority>\n" );
			echo "</url>\n";
		}

		echo '</urlset>';
	}

	/**
	 * Post types whose articles go in the Google News sitemap.
	 *
	 * @return string[]
	 */
	private function get_news_post_types(): array {
		/**
		 * Filter the post types included in the Google News sitemap.
		 *
		 * @param string[] $post_types Default: array( 'post' ).
		 */
		$post_types = (array) apply_filters( 'swps_news_sitemap_post_types', array( 'post' ) );
		return array_values(
			array_filter(
				array_map( 'strval', $post_types ),
				fn( string $pt ): bool => ! self::is_post_type_hidden_from_sitemap( $pt )
			)
		);
	}

	/**
	 * Render the Google News sitemap: indexable articles published in the
	 * last 48 hours, newest first. An empty <urlset> is valid when nothing
	 * was published in the window.
	 */
	private function render_news_sitemap(): void {
		$items      = array();
		$post_types = $this->get_news_post_types();

		if ( $post_types ) {
			$posts = get_posts(
				array(
					'post_type'      => $post_types,
					'post_status'    => 'publish',
					'posts_per_page' => self::NEWS_MAX_URLS,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'no_found_rows'  => true,
					'date_query'     => array(
						array(
							'column' => 'post_date_gmt',
							'after'  => gmdate( 'Y-m-d H:i:s', time() - self::NEWS_WINDOW_SECONDS ),
						),
					),
				)
			);

			foreach ( $posts as $post ) {
				if ( ! self::is_post_indexable( $post ) ) {
					continue;
				}
				$items[] = array(
					'loc'       => (string) get_permalink( $post ),
					'title'     => wp_strip_all_tags( get_the_title( $post ) ),
					'published' => (int) get_post_time( 'U', true, $post ),
				);
			}
		}

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
		echo '        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped in render_news_entries().
		echo self::render_news_entries( $items, self::get_news_publication_name(), self::news_language_code( (string) get_locale() ) );
		echo '</urlset>';
	}

	/**
	 * Render image entries for a post.
	 */
	private function render_image_entries( int $post_id ): void {
		// Featured image.
		$thumb_id = get_post_thumbnail_id( $post_id );
		if ( $thumb_id ) {
			$img_url = wp_get_attachment_url( $thumb_id );
			if ( $img_url ) {
				echo "  <image:image>\n";
				printf( "    <image:loc>%s</image:loc>\n", esc_url( $img_url ) );
				$alt = get_post_meta( $thumb_id, '_wp_attachment_image_alt', true );
				if ( $alt ) {
					printf( "    <image:title>%s</image:title>\n", esc_xml( $alt ) );
				}
				echo "  </image:image>\n";
			}
		}

		// In-content images.
		$post = get_post( $post_id );
		if ( $post && preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $post->post_content, $matches ) ) {
			$seen = array( $thumb_id ? wp_get_attachment_url( $thumb_id ) : '' );
			foreach ( $matches[1] as $img_url ) {
				// The regex captures whatever literal sits in src="…" — including
				// relative paths, lazy-load placeholders, and non-URL strings from
				// code samples. Only absolute http(s) URLs belong in the image
				// sitemap, and they must match the site's scheme (a stray http://
				// theme-asset URL on an https site is a mixed-scheme signal).
				if ( ! preg_match( '#^https?://#i', $img_url ) ) {
					continue;
				}
				if ( is_ssl() ) {
					$img_url = set_url_scheme( $img_url, 'https' );
				}
				if ( in_array( $img_url, $seen, true ) ) {
					continue;
				}
				$seen[] = $img_url;
				echo "  <image:image>\n";
				printf( "    <image:loc>%s</image:loc>\n", esc_url( $img_url ) );
				echo "  </image:image>\n";
			}
		}
	}

	/**
	 * Get post count for a post type (excluding sitemap-excluded posts).
	 */
	private function get_post_type_count( string $post_type ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'",
				$post_type
			)
		);
	}

	/**
	 * Shared get_terms() args for a taxonomy sitemap, so the page count and
	 * the pages themselves select the same terms.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array<string, mixed>
	 */
	private function taxonomy_sitemap_query_args( string $taxonomy ): array {
		return array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
		);
	}

	/**
	 * Count the terms a taxonomy sitemap lists.
	 *
	 * For hierarchical taxonomies get_terms() also keeps empty parents of
	 * non-empty children, which a 'count' query does not, so count the IDs
	 * the sitemap query itself returns.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	private function get_taxonomy_term_count( string $taxonomy ): int {
		$args = $this->taxonomy_sitemap_query_args( $taxonomy );
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$ids = get_terms( $args + array( 'fields' => 'ids' ) );
			return is_array( $ids ) ? count( $ids ) : 0;
		}
		$count = wp_count_terms( $args );
		return is_wp_error( $count ) ? 0 : (int) $count;
	}

	/**
	 * Get the most recent lastmod for a post type.
	 */
	private function get_post_type_lastmod( string $post_type ): string {
		global $wpdb;
		$date = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'",
				$post_type
			)
		);
		// Only the type that lists the homepage is listed with nothing
		// published, so fall back to the site lastmod rather than the current time.
		return $date ? gmdate( 'Y-m-d\TH:i:s+00:00', strtotime( $date ) ) : $this->get_site_lastmod();
	}

	/**
	 * Lastmod for one page of a post type sitemap: the latest change among
	 * the posts on that page, in the order render_post_type_sitemap() uses.
	 *
	 * @param string $post_type Post type.
	 * @param int    $page      Page number, from 1.
	 */
	private function get_post_type_page_lastmod( string $post_type, int $page ): string {
		global $wpdb;
		$per_page = $this->get_urls_per_sitemap();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the index that calls this is cached as a whole.
		$date = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(post_modified_gmt) FROM ( SELECT post_modified_gmt FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY ID ASC LIMIT %d OFFSET %d ) AS swps_page",
				$post_type,
				$per_page,
				self::page_offset( $page, $per_page )
			)
		);
		if ( ! $date ) {
			return $this->get_post_type_lastmod( $post_type );
		}
		$lastmod = gmdate( 'Y-m-d\TH:i:s+00:00', strtotime( $date ) );

		// Page 1 of the sitemap that lists the homepage is dated by the
		// site lastmod too, so that file changes whenever the site does.
		if ( 1 === $page && self::current_homepage_sitemap_type() === $post_type ) {
			$lastmod = max( $lastmod, $this->get_site_lastmod() );
		}
		// Page 1 of a type that lists its archive is dated by the archive,
		// whose lastmod is the type's latest change on any page.
		if ( 1 === $page && '' !== self::current_post_type_archive_url( $post_type ) ) {
			$lastmod = max( $lastmod, $this->get_post_type_lastmod( $post_type ) );
		}
		return $lastmod;
	}

	/**
	 * Site-wide last modification timestamp for sitemap entries that
	 * aggregate many objects (taxonomy/author sub-sitemaps, homepage URL).
	 *
	 * Previously these were stamped gmdate(now), which changed on every
	 * request — a volatile lastmod is an unreliable crawl-scheduling signal.
	 */
	private function get_site_lastmod(): string {
		$modified = get_lastpostmodified( 'gmt' );
		return $modified
			? gmdate( 'Y-m-d\TH:i:s+00:00', strtotime( $modified ) )
			: gmdate( 'Y-m-d\TH:i:s+00:00' );
	}
}
