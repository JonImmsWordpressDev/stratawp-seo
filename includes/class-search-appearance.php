<?php
/**
 * Search Appearance — title/description templates and frontend output.
 *
 * Hooks document_title_parts at priority 10 (before Meta Editor at 20)
 * so per-post overrides always win. Handles all non-singular pages
 * (archives, taxonomies, search, 404) and provides template fallbacks
 * for singular pages without per-post meta.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Search_Appearance {

	/**
	 * Supported template variables.
	 */
	public const VARIABLES = array(
		'%%title%%',
		'%%sitename%%',
		'%%sep%%',
		'%%excerpt%%',
		'%%category%%',
		'%%tag%%',
		'%%author%%',
		'%%date%%',
		'%%page%%',
		'%%searchphrase%%',
		'%%pt_single%%',
		'%%pt_plural%%',
	);

	/**
	 * Yoast-style variable names mapped to their StrataWP equivalents.
	 *
	 * Templates imported from Yoast (and older migrations that stored Yoast
	 * names verbatim) use these; without aliasing they hit the unknown-variable
	 * strip in resolve_variables() and vanish from rendered titles — every tag
	 * archive ends up titled just "Archives – Site".
	 */
	private const LEGACY_ALIASES = array(
		'%%term_title%%'       => '%%title%%',
		'%%archive_title%%'    => '%%title%%',
		'%%name%%'             => '%%author%%',
		'%%primary_category%%' => '%%category%%',
		'%%pagenumber%%'       => '%%page%%',
	);

	/**
	 * Rewrite legacy (Yoast-style) variable names to supported ones.
	 */
	public static function normalize_legacy_vars( string $template ): string {
		return str_replace(
			array_keys( self::LEGACY_ALIASES ),
			array_values( self::LEGACY_ALIASES ),
			$template
		);
	}

	public function __construct() {
		if ( is_admin() ) {
			return;
		}

		// Conflict detection — defer when competing plugins active.
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}

		// Title template — priority 10 (Meta Editor overrides at 20).
		add_filter( 'document_title_parts', array( $this, 'filter_title_parts' ), 10 );
		add_filter( 'document_title_separator', array( $this, 'filter_separator' ), 10 );

		// Meta description for non-singular pages — priority 2 (same as Meta Editor).
		add_action( 'wp_head', array( $this, 'output_meta_description' ), 2 );

		// Self-referencing canonicals for non-singular views — neither core
		// nor the Canonical module covers the posts page or archives.
		add_action( 'wp_head', array( $this, 'output_canonical' ), 1 );

		// Open Graph / Twitter for non-singular pages — priority 5 (Meta Editor
		// covers singular views at priority 2; the audit OG module covers
		// singular views at priority 5 when the Meta Editor is disabled).
		add_action( 'wp_head', array( $this, 'output_og_tags' ), 5 );

		// Robots directives from Search Appearance noindex controls — merged
		// into WordPress core's single robots meta tag instead of printing a
		// second <meta name="robots"> alongside core's.
		add_filter( 'wp_robots', array( $this, 'filter_robots' ) );

		// Attachment pages: priority 3, after crawler enforcement (0), the
		// redirect manager (1) and the term base redirect (2), so a blocked
		// bot or a redirect the site owner set by hand wins.
		add_action( 'template_redirect', array( $this, 'redirect_attachment_page' ), 3 );
	}

	/**
	 * Sanitize the swps_attachment_pages option.
	 *
	 * @param mixed $value Submitted or stored value.
	 * @return string 'file', 'parent' or 'none'. Anything else is 'file'.
	 */
	public static function sanitize_attachment_pages( $value ): string {
		return in_array( $value, array( 'file', 'parent', 'none' ), true ) ? $value : 'file';
	}

	/**
	 * Sanitize a single-line title template or SEO title.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_template( $value ): string {
		return self::sanitize_keeping_percent( $value, 'sanitize_text_field' );
	}

	/**
	 * Sanitize a description template or SEO description (newlines kept).
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_template_textarea( $value ): string {
		return self::sanitize_keeping_percent( $value, 'sanitize_textarea_field' );
	}

	/**
	 * Run a core text sanitizer without its last step, which deletes anything
	 * shaped like a percent-encoded octet and so turns %%category%% into
	 * %tegory%% and %%date%% into %te%%. Every % is swapped for a private-use
	 * character first and swapped back after.
	 *
	 * @param mixed    $value     Submitted value.
	 * @param callable $sanitizer sanitize_text_field or sanitize_textarea_field.
	 * @return string
	 */
	private static function sanitize_keeping_percent( $value, callable $sanitizer ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$placeholder = "\u{E000}";
		$value       = str_replace( array( $placeholder, '%' ), array( '', $placeholder ), (string) $value );
		return str_replace( $placeholder, '%', (string) call_user_func( $sanitizer, $value ) );
	}

	/**
	 * Where one attachment page redirects to in the given mode.
	 *
	 * @param WP_Post $attachment Attachment post.
	 * @param string  $mode       'file', 'parent' or 'none'.
	 * @return string Target URL, or '' for no redirect.
	 */
	public static function attachment_target( WP_Post $attachment, string $mode ): string {
		if ( 'none' === $mode ) {
			return '';
		}

		if ( 'parent' === $mode && $attachment->post_parent > 0 && 'publish' === get_post_status( $attachment->post_parent ) ) {
			$parent_url = get_permalink( $attachment->post_parent );
			if ( $parent_url ) {
				return $parent_url;
			}
		}

		$file_url = wp_get_attachment_url( $attachment->ID );

		return $file_url ? $file_url : '';
	}

	/**
	 * Redirect target for the current request.
	 *
	 * Empty unless the request is an attachment page and core's attachment
	 * pages are on: when wp_attachment_pages_enabled is 0 or missing, core's
	 * redirect_canonical() already sends attachment pages to the file.
	 *
	 * @return string Target URL, or '' for no redirect.
	 */
	public static function attachment_redirect_url(): string {
		if ( ! is_attachment() || ! get_option( 'wp_attachment_pages_enabled' ) ) {
			return '';
		}

		$attachment = get_queried_object();
		if ( ! $attachment instanceof WP_Post ) {
			return '';
		}

		return self::attachment_target( $attachment, self::sanitize_attachment_pages( get_option( 'swps_attachment_pages', 'file' ) ) );
	}

	/**
	 * Send attachment pages to the file or the parent post (301).
	 */
	public function redirect_attachment_page(): void {
		$target = self::attachment_redirect_url();
		if ( '' === $target ) {
			return;
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The target is the attachment's own file URL or its parent's permalink, both from WordPress and never from the request; wp_safe_redirect would refuse media offloaded to a CDN host.
		wp_redirect( $target, 301 );
		exit;
	}

	/**
	 * Apply a stored posts-page or term meta title to core's title parts.
	 *
	 * Split out as a pure static so the precedence is unit-testable without
	 * loading WordPress. An empty or whitespace-only stored title leaves the
	 * parts untouched so the template path can take over.
	 *
	 * @param array  $title_parts Core's title parts.
	 * @param string $meta_title  Stored _swps_meta_title for the posts page or queried term.
	 * @return array
	 */
	public static function apply_posts_page_title( array $title_parts, string $meta_title ): array {
		$meta_title = trim( $meta_title );

		if ( '' === $meta_title ) {
			return $title_parts;
		}

		$title_parts['title'] = $meta_title;

		// The stored title is the complete tag; core would otherwise append
		// the site name a second time.
		unset( $title_parts['site'], $title_parts['tagline'] );

		return $title_parts;
	}

	/**
	 * Choose the social image for a non-singular view.
	 *
	 * Pure so the precedence rule is unit-testable without WordPress: an
	 * explicit per-object override wins, otherwise the site-level fallback
	 * (schema logo or site icon) stands.
	 *
	 * @param string $fallback Site-level image URL.
	 * @param string $override Per-object image URL, may be empty.
	 * @return string
	 */
	public static function resolve_social_image( string $fallback, string $override ): string {
		$override = trim( $override );

		return '' !== $override ? $override : $fallback;
	}

	/**
	 * Filter the document title parts array.
	 */
	public function filter_title_parts( array $title_parts ): array {
		// Posts page: an explicit per-page meta title wins, mirroring how
		// resolve_description() sources the posts-page description. The Meta
		// Editor cannot cover this -- its title filters gate on is_singular(),
		// which the posts page never satisfies, so a title set on the page
		// assigned to "Posts page" was stored and shown in the editor but
		// never rendered.
		if ( is_home() && ! is_front_page() ) {
			$posts_page = (int) get_option( 'page_for_posts' );

			if ( $posts_page ) {
				$meta_title = (string) get_post_meta( $posts_page, '_swps_meta_title', true );
				$meta_title = (string) SWPS_Hooks::filter_meta_title( $meta_title, $posts_page );
				$applied    = self::apply_posts_page_title( $title_parts, $meta_title );

				if ( $applied !== $title_parts ) {
					return $applied;
				}
			}
		}

		// Category, tag and custom taxonomy archives: the Meta Title from the
		// term edit screen (also written by Site Crawl's meta title fixer)
		// wins over the taxonomy template, the same way a post's does.
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();

			if ( $term && ! empty( $term->term_id ) ) {
				$meta_title = (string) get_term_meta( (int) $term->term_id, '_swps_meta_title', true );
				$applied    = self::apply_posts_page_title( $title_parts, $meta_title );

				if ( $applied !== $title_parts ) {
					return $applied;
				}
			}
		}

		$template = $this->get_title_template();

		if ( empty( $template ) ) {
			return $title_parts;
		}

		$resolved             = $this->resolve_variables( $template );
		$title_parts['title'] = $resolved;

		// Remove site name from parts since template includes it.
		unset( $title_parts['site'], $title_parts['tagline'] );

		return self::drop_core_page_part( $title_parts, $template );
	}

	/**
	 * Drop core's "Page N" title part when the template places %%page%% itself.
	 *
	 * Core's wp_get_document_title() adds $title['page'] before the filter runs, so a
	 * template with %%page%% would otherwise print the number twice. Templates
	 * without %%page%% keep core's part, so page 2+ titles stay distinct.
	 *
	 * @param array<string, string> $title_parts Document title parts.
	 * @param string                $template    The raw title template.
	 * @return array<string, string>
	 */
	public static function drop_core_page_part( array $title_parts, string $template ): array {
		if ( false !== strpos( self::normalize_legacy_vars( $template ), '%%page%%' ) ) {
			unset( $title_parts['page'] );
		}

		return $title_parts;
	}

	/**
	 * Filter the title separator.
	 */
	public function filter_separator( string $sep ): string {
		$custom = get_option( 'swps_title_separator', '-' );
		return ! empty( $custom ) ? $custom : $sep;
	}

	/**
	 * Output meta description for non-singular pages.
	 * Singular pages with a stored description are handled by SWPS_Meta_Editor
	 * while it is enabled.
	 */
	public function output_meta_description(): void {
		// Paginated archive views (page 2+) would repeat page 1's description
		// verbatim — a duplicate-description flag in every crawler. Each page
		// already carries a self-referencing canonical, so omit it instead.
		if ( ! is_singular() && (int) get_query_var( 'paged' ) > 1 ) {
			return;
		}

		// Singular pages with a stored description: the Meta Editor prints it
		// when it is on. When it is off nothing else would (#434), so print it
		// here the way the Meta Editor does.
		if ( is_singular() ) {
			$post_id   = (int) get_the_ID();
			$post_desc = (string) get_post_meta( $post_id, '_swps_meta_description', true );
			if ( ! empty( $post_desc ) ) {
				if ( get_option( 'swps_meta_editor_enabled', 1 ) ) {
					return;
				}

				$post_desc = SWPS_Hooks::filter_meta_description( SWPS_Meta_Editor::resolve_vars( $post_desc ), $post_id );
				if ( ! empty( $post_desc ) ) {
					printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $post_desc ) );
				}
				return;
			}
		}

		$description = $this->get_description();

		if ( ! empty( $description ) ) {
			printf(
				'<meta name="description" content="%s" />' . "\n",
				esc_attr( wp_strip_all_tags( $description ) )
			);
		}
	}

	/**
	 * Merge Search Appearance visibility settings into core's robots meta tag.
	 *
	 * Using the wp_robots filter keeps the page on a single
	 * <meta name="robots"> tag (core's), so directives like
	 * max-image-preview:large are preserved alongside noindex.
	 *
	 * @param array $robots Core robots directives.
	 * @return array
	 */
	public function filter_robots( array $robots ): array {
		foreach ( $this->get_robots_directives() as $directive ) {
			$robots[ $directive ] = true;
		}

		return $robots;
	}

	/**
	 * Output Open Graph and Twitter Card tags for non-singular pages.
	 *
	 * Singular views are handled by SWPS_Meta_Editor (or the audit OG module
	 * when the Meta Editor is disabled). Without this, the blog index,
	 * category/tag/taxonomy archives, author archives, and post type archives
	 * shipped no social preview card at all.
	 */
	public function output_og_tags(): void {
		if ( is_singular() || is_search() || is_404() || is_admin() || is_feed() ) {
			return;
		}

		$title = wp_get_document_title();
		$desc  = $this->get_description();
		// The same URL rel=canonical declares, so shares and the canonical
		// collect on one URL (term Canonical URL override, page 2+).
		$url   = $this->get_canonical_url();
		$image = (string) get_option( 'swps_schema_logo', '' )
				?: (string) get_site_icon_url( 512 );

		// Term-level social overrides from Taxonomy Meta.
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$og_title = get_term_meta( $term->term_id, '_swps_og_title', true );
				$og_desc  = get_term_meta( $term->term_id, '_swps_og_description', true );
				$og_image = get_term_meta( $term->term_id, '_swps_og_image', true );
				$title    = ! empty( $og_title ) ? $og_title : $title;
				$desc     = ! empty( $og_desc ) ? $og_desc : $desc;
				$image    = ! empty( $og_image ) ? $og_image : $image;
			}
		}

		// Posts-page social override. is_home() is never is_singular(), so Meta
		// Editor's per-post path never runs here and the Social Image stored on
		// page_for_posts was ignored -- every share of the blog index fell back
		// to the site logo. Mirrors the term-override branch above, and the
		// is_home() branches resolve_description() and get_title_template()
		// already have.
		if ( is_home() && ! is_front_page() ) {
			$posts_page_id = (int) get_option( 'page_for_posts' );
			$image         = self::resolve_social_image(
				$image,
				$posts_page_id ? (string) get_post_meta( $posts_page_id, '_swps_social_image', true ) : ''
			);
		}

		SWPS_Meta_Editor::print_og_locale();
		printf( '<meta property="og:type" content="website" />' . "\n" );
		printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
		if ( ! empty( $desc ) ) {
			printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( wp_strip_all_tags( $desc ) ) );
		}
		if ( ! empty( $url ) ) {
			printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $url ) );
		}
		if ( ! empty( $image ) ) {
			printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
		}
		printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( get_bloginfo( 'name' ) ) );

		printf( '<meta name="twitter:card" content="%s" />' . "\n", $image ? 'summary_large_image' : 'summary' );
		SWPS_Meta_Editor::print_twitter_attribution();
		printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $title ) );
		if ( ! empty( $desc ) ) {
			printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( wp_strip_all_tags( $desc ) ) );
		}
		if ( ! empty( $image ) ) {
			printf( '<meta name="twitter:image" content="%s" />' . "\n", esc_url( $image ) );
		}
	}

	/**
	 * Output a self-referencing canonical on non-singular views.
	 *
	 * WordPress core's rel_canonical and the Canonical audit module are both
	 * singular-only, so the posts page, term archives, author archives, and
	 * post type archives shipped with no canonical at all. Paginated archives
	 * canonicalize to their own page URL.
	 */
	public function output_canonical(): void {
		if ( is_singular() || is_404() || is_search() ) {
			return;
		}

		// A manual term-level canonical override is emitted by Taxonomy Meta.
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term && get_term_meta( $term->term_id, '_swps_canonical_url', true ) ) {
				return;
			}
		}

		$url = $this->get_canonical_url();
		if ( '' === $url ) {
			return;
		}

		printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $url ) );
	}

	/**
	 * Canonical URL of the current non-singular view, used for both
	 * rel=canonical and og:url.
	 *
	 * A term's own Canonical URL wins as it is (Taxonomy Meta prints that
	 * canonical tag). Otherwise the context URL, pointed at the current page
	 * of a paginated archive and passed through swps_canonical_url.
	 */
	private function get_canonical_url(): string {
		$term_canonical = '';
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$term_canonical = (string) get_term_meta( $term->term_id, '_swps_canonical_url', true );
			}
		}

		$url = self::archive_canonical(
			$term_canonical,
			$this->get_context_url(),
			(int) get_query_var( 'paged' ),
			'' !== (string) get_option( 'permalink_structure' )
		);
		if ( '' === $url || '' !== $term_canonical ) {
			return $url;
		}

		/**
		 * Filters the archive canonical URL before output.
		 *
		 * Themes that paginate archives with a custom query arg instead of
		 * core's paged query var can append it here so paginated views keep
		 * a self-referencing canonical. The result is also the view's
		 * og:url. Return an empty string to suppress both tags.
		 *
		 * @param string $url Canonical URL for the current archive view.
		 */
		return (string) apply_filters( 'swps_canonical_url', $url );
	}

	/**
	 * Canonical URL of an archive view before the swps_canonical_url filter.
	 *
	 * The term's own Canonical URL as it is, on every page of the archive
	 * (that is what Taxonomy Meta's canonical tag prints). Otherwise the
	 * context URL, pointed at page $paged when paginated.
	 *
	 * @param string $term_canonical The term's _swps_canonical_url meta ('' when none).
	 * @param string $context_url    URL of the archive's first page ('' when unknown).
	 * @param int    $paged          Requested page number.
	 * @param bool   $pretty         Whether pretty permalinks are enabled.
	 */
	public static function archive_canonical( string $term_canonical, string $context_url, int $paged, bool $pretty ): string {
		if ( '' !== $term_canonical ) {
			return $term_canonical;
		}
		if ( '' === $context_url ) {
			return '';
		}
		return self::paginate_url( $context_url, $paged, $pretty );
	}

	/**
	 * Point an archive URL at page $paged of that archive.
	 *
	 * Pretty permalinks paginate with a /page/N/ path segment. Plain
	 * permalinks (and any archive whose URL is already a query string, such
	 * as a taxonomy registered with rewrite off) paginate with ?paged=N, so
	 * appending a path there would give ?cat=3/page/2 or a 404 /page/2.
	 *
	 * @param string $url    Canonical URL of the archive's first page.
	 * @param int    $paged  Requested page number.
	 * @param bool   $pretty Whether pretty permalinks are enabled.
	 */
	public static function paginate_url( string $url, int $paged, bool $pretty ): string {
		if ( $paged < 2 ) {
			return $url;
		}
		if ( ! $pretty || false !== strpos( $url, '?' ) ) {
			return add_query_arg( 'paged', $paged, $url );
		}
		return trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
	}

	/**
	 * Canonical URL for the current non-singular context.
	 */
	private function get_context_url(): string {
		if ( is_front_page() ) {
			return home_url( '/' );
		}

		if ( is_home() ) {
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( ! $posts_page ) {
				return home_url( '/' );
			}
			// The posts page's own Canonical URL, which the sitemap already obeys.
			return self::posts_page_url(
				(string) get_permalink( $posts_page ),
				(string) get_post_meta( $posts_page, '_swps_canonical_url', true )
			);
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$link = get_term_link( $term );
				return is_wp_error( $link ) ? '' : $link;
			}
		}

		if ( is_author() ) {
			$author = get_queried_object();
			return $author ? get_author_posts_url( $author->ID ) : '';
		}

		if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			if ( is_array( $post_type ) ) {
				$post_type = reset( $post_type );
			}
			return is_string( $post_type ) ? (string) get_post_type_archive_link( $post_type ) : '';
		}

		// Time and week archives have no link function of their own; the
		// year, month or day page would be a different page, so leave them.
		if ( is_date() && ! is_time() && ! get_query_var( 'w' ) ) {
			$date = self::date_archive_parts(
				(int) get_query_var( 'year' ),
				(int) get_query_var( 'monthnum' ),
				(int) get_query_var( 'day' ),
				(string) get_query_var( 'm' )
			);
			if ( $date['day'] ) {
				return (string) get_day_link( $date['year'], $date['month'], $date['day'] );
			}
			if ( $date['month'] ) {
				return (string) get_month_link( $date['year'], $date['month'] );
			}
			if ( $date['year'] ) {
				return (string) get_year_link( $date['year'] );
			}
		}

		return '';
	}

	/**
	 * Year, month and day of a date archive, from its query vars.
	 *
	 * The m query var (?m=202611, the form plain permalinks and the archives
	 * widget use) wins, as it does in WP_Query. A month needs a year and a
	 * day needs a month: the core link functions fill a missing part with
	 * today's date, which would point the canonical at a different archive.
	 * A part that is not set, or out of range, is 0.
	 *
	 * @param int    $year     The year query var.
	 * @param int    $monthnum The monthnum query var.
	 * @param int    $day      The day query var.
	 * @param string $m        The m query var (YYYY, YYYYMM or YYYYMMDD).
	 * @return array{year: int, month: int, day: int}
	 */
	public static function date_archive_parts( int $year, int $monthnum, int $day, string $m ): array {
		$m = preg_replace( '/[^0-9]/', '', $m );
		if ( '' !== $m ) {
			$year     = (int) substr( $m, 0, 4 );
			$monthnum = strlen( $m ) >= 6 ? (int) substr( $m, 4, 2 ) : 0;
			$day      = strlen( $m ) >= 8 ? (int) substr( $m, 6, 2 ) : 0;
		}

		$parts = array(
			'year'  => 0,
			'month' => 0,
			'day'   => 0,
		);
		if ( $year < 1 ) {
			return $parts;
		}
		$parts['year'] = $year;
		if ( $monthnum < 1 || $monthnum > 12 ) {
			return $parts;
		}
		$parts['month'] = $monthnum;
		if ( $day < 1 || $day > 31 ) {
			return $parts;
		}
		$parts['day'] = $day;

		return $parts;
	}

	/**
	 * Meta description for a term archive.
	 *
	 * The Meta Description typed on the term edit screen (or written by a Site
	 * Crawl fix) wins over the term's own description, the same order posts
	 * use, so filling in a category description never hides the SEO value.
	 *
	 * @param string $meta_desc The term's _swps_meta_description meta.
	 * @param string $term_desc The term's description, already trimmed for output.
	 * @return string
	 */
	public static function term_description( string $meta_desc, string $term_desc ): string {
		$meta_desc = trim( $meta_desc );

		return '' !== $meta_desc ? $meta_desc : $term_desc;
	}

	/**
	 * Search Appearance directives for a term archive or a singular post.
	 *
	 * The term screen only has noindex and nofollow checkboxes (no "index"
	 * choice), so a term value without noindex must not switch off the
	 * taxonomy-wide noindex. Posts follow the same rule against the post-type
	 * noindex. Directives in the term value itself are added by
	 * SWPS_Taxonomy_Meta::filter_robots(); this only returns what that misses.
	 *
	 * @param string $term_robots      The term's _swps_robots meta, e.g. "nofollow".
	 * @param bool   $taxonomy_noindex Whether Search Appearance noindexes the taxonomy.
	 * @return string[]
	 */
	public static function term_directives( string $term_robots, bool $taxonomy_noindex ): array {
		if ( ! $taxonomy_noindex || str_contains( $term_robots, 'noindex' ) ) {
			return array();
		}

		if ( str_contains( $term_robots, 'nofollow' ) ) {
			return array( 'noindex' );
		}

		return array( 'noindex', 'follow' );
	}

	/**
	 * Robots directives for the posts page (Settings > Reading).
	 *
	 * Its own Robots Meta (e.g. "noindex, follow"), minus "index", plus the
	 * page-type noindex under the same rule as singular posts.
	 *
	 * @param string $robots       The posts page's _swps_robots meta.
	 * @param bool   $page_noindex Whether Search Appearance noindexes pages.
	 * @return string[]
	 */
	public static function posts_page_directives( string $robots, bool $page_noindex ): array {
		$directives = array();
		// Same parsing as SWPS_Meta_Editor::filter_robots(): the default
		// "index, follow" adds nothing.
		$own = 'index, follow' === $robots ? array() : explode( ',', $robots );
		foreach ( array_map( 'trim', $own ) as $directive ) {
			if ( '' !== $directive && 'index' !== $directive ) {
				$directives[] = $directive;
			}
		}

		return array_values( array_unique( array_merge( $directives, self::term_directives( $robots, $page_noindex ) ) ) );
	}

	/**
	 * Canonical URL of the posts page: its Canonical URL field when set,
	 * otherwise its permalink.
	 *
	 * @param string $permalink The posts page's permalink.
	 * @param string $canonical The posts page's _swps_canonical_url meta.
	 */
	public static function posts_page_url( string $permalink, string $canonical ): string {
		$canonical = trim( $canonical );
		return '' !== $canonical ? $canonical : $permalink;
	}

	/**
	 * Resolve robots directives for the current request.
	 *
	 * Per-post and per-term explicit robots settings win; this method only fills
	 * in the global noindex controls from Search Appearance to avoid duplicate
	 * meta tags from the Meta Editor or Taxonomy Meta modules.
	 */
	private function get_robots_directives(): array {
		if ( is_singular() ) {
			$post_id = get_the_ID();
			if ( ! $post_id ) {
				return array();
			}

			// Same rule as terms: a per-post value without noindex (e.g.
			// "index, nofollow") must not switch off the post-type noindex.
			$post_type = get_post_type( $post_id );

			return self::term_directives(
				(string) get_post_meta( $post_id, '_swps_robots', true ),
				$post_type && get_option( "swps_noindex_{$post_type}", 0 )
			);
		}

		// The posts page is never is_singular(), so Meta Editor never applies
		// its Robots Meta. Add it here, plus the page-type noindex.
		if ( is_home() && ! is_front_page() ) {
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( ! $posts_page ) {
				return array();
			}

			return self::posts_page_directives(
				SWPS_Hooks::filter_meta_robots( (string) get_post_meta( $posts_page, '_swps_robots', true ), $posts_page ),
				(bool) get_option( 'swps_noindex_page', 0 )
			);
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term ) {
				return array();
			}

			return self::term_directives(
				(string) get_term_meta( $term->term_id, '_swps_robots', true ),
				(bool) get_option( "swps_noindex_{$term->taxonomy}", 0 )
			);
		}

		if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			if ( is_array( $post_type ) ) {
				$post_type = reset( $post_type );
			}

			if ( is_string( $post_type ) && get_option( "swps_noindex_{$post_type}", 0 ) ) {
				return array( 'noindex', 'follow' );
			}
		}

		if ( is_author() && get_option( 'swps_noindex_author', 0 ) ) {
			return array( 'noindex', 'follow' );
		}

		if ( is_date() && get_option( 'swps_noindex_date', 0 ) ) {
			return array( 'noindex', 'follow' );
		}

		return array();
	}

	/**
	 * Default title template for a context, used when its option is unset.
	 *
	 * The front end and the Search Appearance form both read this, so saving
	 * the form never changes a title the owner did not edit.
	 *
	 * @param string $context The option suffix: a post type or taxonomy name,
	 *                        `<post type>_archive`, `homepage`, `home`,
	 *                        `author`, `date`, `search` or `404`.
	 */
	public static function default_title_template( string $context ): string {
		$defaults = array(
			'homepage' => '%%sitename%%',
			'category' => '%%title%% Archives %%sep%% %%sitename%%',
			'author'   => '%%author%% %%sep%% %%sitename%%',
			'search'   => 'Search: %%searchphrase%% %%sep%% %%sitename%%',
			'404'      => 'Page Not Found %%sep%% %%sitename%%',
		);

		if ( isset( $defaults[ $context ] ) ) {
			return $defaults[ $context ];
		}

		if ( str_ends_with( $context, '_archive' ) ) {
			return '%%pt_plural%% %%sep%% %%sitename%%';
		}

		return '%%title%% %%sep%% %%sitename%%';
	}

	/**
	 * Get the title template for the current page context.
	 */
	private function get_title_template(): string {
		// Both homepage setups — "your latest posts" AND a static front page —
		// use the homepage template. The old is_front_page() && is_home() check
		// silently ignored the configured template on static front pages.
		if ( is_front_page() ) {
			return get_option( 'swps_title_template_homepage', self::default_title_template( 'homepage' ) );
		}

		// Posts page on a site with a static front page. Without this branch
		// the posts page matched nothing and fell through to the empty return,
		// leaving WordPress's untemplated default.
		if ( is_home() ) {
			return get_option( 'swps_title_template_home', self::default_title_template( 'home' ) );
		}

		if ( is_singular() ) {
			$post_type = get_post_type();
			return get_option( "swps_title_template_{$post_type}", self::default_title_template( $post_type ) );
		}

		if ( is_category() ) {
			return get_option( 'swps_title_template_category', self::default_title_template( 'category' ) );
		}

		if ( is_tag() ) {
			return get_option( 'swps_title_template_post_tag', self::default_title_template( 'post_tag' ) );
		}

		if ( is_tax() ) {
			$taxonomy = get_queried_object()->taxonomy ?? '';
			return get_option( "swps_title_template_{$taxonomy}", self::default_title_template( $taxonomy ) );
		}

		if ( is_author() ) {
			return get_option( 'swps_title_template_author', self::default_title_template( 'author' ) );
		}

		if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			if ( is_array( $post_type ) ) {
				$post_type = reset( $post_type );
			}
			return get_option( "swps_title_template_{$post_type}_archive", self::default_title_template( "{$post_type}_archive" ) );
		}

		if ( is_date() ) {
			return get_option( 'swps_title_template_date', self::default_title_template( 'date' ) );
		}

		if ( is_search() ) {
			return get_option( 'swps_title_template_search', self::default_title_template( 'search' ) );
		}

		if ( is_404() ) {
			return get_option( 'swps_title_template_404', self::default_title_template( '404' ) );
		}

		return '';
	}

	/**
	 * Get the meta description for the current page context.
	 */
	private function get_description(): string {
		/**
		 * Filters the resolved meta description before output.
		 *
		 * Applies everywhere the description is consumed (meta description,
		 * Open Graph, Twitter Card), letting themes correct or override the
		 * stored value for any view.
		 *
		 * Passes the same two arguments as the Meta Editor's call, so a
		 * callback registered with two accepted arguments works on every view.
		 *
		 * @param string $description Resolved description for the current view.
		 * @param int    $post_id     The post or page being viewed, or 0 outside
		 *                            single posts and pages (archives, home,
		 *                            blog index).
		 */
		$post_id = is_singular() ? (int) get_the_ID() : 0;
		return (string) apply_filters( 'swps_meta_description', $this->resolve_description(), $post_id );
	}

	/**
	 * Resolve the raw description from post meta, templates, and options.
	 */
	private function resolve_description(): string {
		// Blog-index homepage / posts page: previously returned nothing, so the
		// most-shared URL on a blog-style site had no meta description at all.
		if ( is_home() || ( is_front_page() && ! is_singular() ) ) {
			$posts_page = SWPS_Hooks::posts_page_id();
			if ( $posts_page ) {
				$meta_desc = get_post_meta( $posts_page, '_swps_meta_description', true );
				if ( ! empty( $meta_desc ) ) {
					return $meta_desc;
				}
			}

			$template = get_option( 'swps_desc_template_homepage', '' );
			if ( ! empty( $template ) ) {
				return $this->resolve_variables( $template );
			}

			return (string) get_bloginfo( 'description' );
		}

		if ( is_singular() ) {
			$post_type = get_post_type();
			$template  = get_option( "swps_desc_template_{$post_type}", '%%excerpt%%' );
			return $this->resolve_variables( $template );
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term ) {
				return self::term_description(
					(string) get_term_meta( $term->term_id, '_swps_meta_description', true ),
					empty( $term->description ) ? '' : wp_trim_words( $term->description, 30 )
				);
			}
		}

		if ( is_author() ) {
			$author = get_queried_object();
			if ( $author ) {
				return wp_trim_words( get_the_author_meta( 'description', $author->ID ), 30 );
			}
		}

		return '';
	}

	/**
	 * Resolve template variables to their current values.
	 */
	public static function resolve_variables( string $template ): string {
		$template = self::normalize_legacy_vars( $template );

		$sep      = get_option( 'swps_title_separator', '-' );
		$sitename = get_bloginfo( 'name' );

		$replacements = array(
			'%%sitename%%'     => $sitename,
			'%%sep%%'          => $sep,
			'%%searchphrase%%' => get_search_query(),
		);

		// Context-specific replacements.
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post ) {
				// A protected post's body and excerpt are hidden from visitors,
				// so no template may print them (#222).
				$excerpt = SWPS_Hooks::is_protected( $post )
					? ''
					: wp_trim_words( ! empty( $post->post_excerpt ) ? $post->post_excerpt : SWPS_Hooks::content_as_text( $post->post_content ), 30 );

				$replacements['%%title%%']   = $post->post_title;
				$replacements['%%excerpt%%'] = $excerpt;
				$replacements['%%author%%']  = get_the_author_meta( 'display_name', $post->post_author );
				$replacements['%%date%%']    = get_the_date( '', $post );

				$category                     = SWPS_Hooks::primary_category( $post );
				$replacements['%%category%%'] = $category ? $category->name : '';

				$tags                    = get_the_tags( $post->ID );
				$replacements['%%tag%%'] = ! empty( $tags ) ? $tags[0]->name : '';
			}
		} elseif ( is_home() && ! is_front_page() ) {
			// %%title%% on the posts page is the title of the page assigned to
			// it; without this the variable resolved to nothing and was then
			// stripped, collapsing the template to just the site name.
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page ) {
				$replacements['%%title%%'] = get_the_title( $posts_page );
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term ) {
				$replacements['%%title%%'] = $term->name;
			}
		} elseif ( is_author() ) {
			$author = get_queried_object();
			if ( $author ) {
				$replacements['%%title%%']  = $author->display_name;
				$replacements['%%author%%'] = $author->display_name;
			}
		} elseif ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			if ( is_array( $post_type ) ) {
				$post_type = reset( $post_type );
			}
			$pto = get_post_type_object( $post_type );
			if ( $pto ) {
				$replacements['%%title%%']     = $pto->labels->name;
				$replacements['%%pt_single%%'] = $pto->labels->singular_name;
				$replacements['%%pt_plural%%'] = $pto->labels->name;
			}
		} elseif ( is_date() ) {
			if ( is_year() ) {
				$replacements['%%title%%'] = get_the_date( 'Y' );
			} elseif ( is_month() ) {
				$replacements['%%title%%'] = get_the_date( 'F Y' );
			} else {
				$replacements['%%title%%'] = get_the_date();
			}
		}

		// Pagination.
		// Same number core puts in the title: archive pages (paged) or a post
		// split with <!--nextpage--> (page).
		$paged = max( (int) get_query_var( 'paged', 0 ), (int) get_query_var( 'page', 0 ) );
		/* translators: %d: page number. */
		$replacements['%%page%%'] = $paged > 1 ? sprintf( __( 'Page %d', 'stratawp-seo' ), $paged ) : '';

		$result = str_replace( array_keys( $replacements ), array_values( $replacements ), $template );

		// Clean up empty variables and the separators they leave behind.
		$result = preg_replace( '/%%\w+%%/', '', $result );

		return self::collapse_separators( $result, (string) $sep );
	}

	/**
	 * Collapse whitespace and drop separators left behind by empty variables.
	 *
	 * A run of separators becomes one, and a separator at the start or end is
	 * removed, so "About -  - Site" becomes "About - Site". Only a separator
	 * standing alone between spaces counts, so text like "C++" or "Wi-Fi" is
	 * never touched.
	 *
	 * @param string $text Resolved template.
	 * @param string $sep  The configured title separator.
	 */
	public static function collapse_separators( string $text, string $sep ): string {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		$sep  = trim( $sep );
		if ( '' === $sep ) {
			return $text;
		}

		$q    = preg_quote( $sep, '/' );
		$text = preg_replace( '/(?<!\S)' . $q . '(?: ' . $q . ')+(?!\S)/', $sep, $text );
		$text = preg_replace( '/^' . $q . '(?: |$)/', '', $text );
		$text = preg_replace( '/(?:^| )' . $q . '$/', '', $text );

		return trim( $text );
	}
}
