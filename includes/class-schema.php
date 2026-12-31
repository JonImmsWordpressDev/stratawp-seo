<?php
/**
 * Schema / Structured Data output.
 *
 * Outputs a single JSON-LD @graph block on every frontend page when StrataWP
 * SEO's schema module is active (i.e. no Yoast / RankMath / AIOSEO active).
 * Graph composition:
 *   - Front page:  Organization, WebSite
 *   - All pages:   BreadcrumbList (when HTML breadcrumbs disabled)
 *   - Singular post: Article (→ author Person, publisher Organization)
 *   - Author archive: ProfilePage (→ Person mainEntity)
 *   - FAQ / Key Takeaways post meta: absorbed as graph nodes when this module
 *     is active; standalone fallback from stratawp-seo.php when deferred.
 *
 * Three defer policies (unchanged from pre-graph):
 *   1. Legacy schema set (Organisation/WebSite/Article/Breadcrumb):
 *      bail entirely when Yoast / RankMath / AIOSEO is active.
 *   2. AEO post schema (HowTo/Recipe/…): always registers; defers per-type via
 *      is_aeo_schema_deferred() unless swps_schema_override is on.
 *   3. FAQ / Takeaways: absorbed into graph when active; standalone fallback in
 *      stratawp-seo.php only fires when this module is deferred (duplicate-safe).
 *
 * INTENTIONAL DIVERGENCE — AEO stays outside the @graph:
 *   AEO types (HowTo/Recipe/Product/Review/FAQPage from _swps_aeo_schema_json)
 *   are emitted as a SEPARATE standalone ld+json block at wp_head priority 10,
 *   not merged into the @graph. Their defer logic is independent of the main
 *   module: the swps_schema_override option can re-enable AEO output even when
 *   the @graph is fully deferred to Yoast/RankMath/AIOSEO. Merging them would
 *   couple the two defer policies and break the override path. So a page with
 *   an AEO type assigned legitimately carries TWO ld+json blocks: one @graph
 *   (when active) + one AEO block.
 *
 * Legacy filter back-compat:
 *   swps_schema_article, swps_schema_breadcrumb, swps_schema_organization each
 *   receive a standalone-shaped copy of the node (with @context injected before
 *   the filter, stripped after). The returned data is normalised and merged into
 *   the graph. Third-party consumers may modify the node body as before; the
 *   one behavioral difference is that output now appears inside one @graph block.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SWPS_Schema
 *
 * Two hook registrations on construction (see __construct):
 *   - maybe_render_aeo_schema at wp_head priority 10 (always, internal defer)
 *   - output_schema at wp_head priority 1 (only when no other SEO plugin active)
 */
class SWPS_Schema {

	/**
	 * References to this page's VideoObject nodes, by their ids.
	 *
	 * @var array<int,array<string,string>>
	 */
	private array $video_refs = array();

	/**
	 * Detects whether the main schema module (legacy set + graph) is deferred
	 * to another SEO plugin.
	 *
	 * @return bool True when Yoast / RankMath / AIOSEO is active.
	 */
	public static function is_main_schema_deferred(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * Constructor — bail if schema is disabled or another SEO plugin handles it.
	 */
	public function __construct() {
		if ( is_admin() ) {
			return;
		}

		if ( ! get_option( 'swps_schema_enabled', 1 ) ) {
			return;
		}

		// AEO schema (v4.6) always registers — it does its own per-type
		// deferral check inside the callback.
		add_action( 'wp_head', array( $this, 'maybe_render_aeo_schema' ), 10 );

		// Defer the legacy schema set (and @graph) to other SEO plugins.
		if ( self::is_main_schema_deferred() ) {
			return;
		}

		add_action( 'wp_head', array( $this, 'output_schema' ), 1 );
	}

	// -------------------------------------------------------------------------
	// Main output
	// -------------------------------------------------------------------------

	/**
	 * Main wp_head callback — builds and emits a single @graph block.
	 *
	 * Organization is emitted on every page so Article/WebPage nodes can
	 * reference it by @id without creating orphan refs. WebSite is front-page
	 * only (it carries the SearchAction sitelinks box).
	 */
	public function output_schema(): void {
		$graph = new SWPS_Schema_Graph();

		// Organization always present — referenced by Article.publisher and WebPage.
		$this->add_organization_node( $graph );

		if ( is_front_page() ) {
			$this->add_website_node( $graph );
		}

		// LocalBusiness absorbed into the graph on the front page when Local SEO
		// is on. Front page only — emitting it on the posts page too duplicated
		// the business entity on /blog/.
		if ( is_front_page() ) {
			$this->add_local_business_node( $graph );
		}

		// Videos embedded in a singular, referenced as `video` from the Article
		// node on posts and from the WebPage node elsewhere.
		$video_nodes      = is_singular() ? $this->video_nodes() : array();
		$this->video_refs = array_map(
			static fn( array $node ): array => array( '@id' => $node['@id'] ),
			$video_nodes
		);

		// WebPage node on every non-front-page so Article.mainEntityOfPage resolves.
		if ( ! is_front_page() ) {
			$this->add_webpage_node( $graph );
		}

		if ( is_singular( 'post' ) ) {
			$this->add_article_node( $graph );
		}

		foreach ( $video_nodes as $video_node ) {
			$graph->add_node( $video_node );
		}

		// JSON-LD breadcrumbs — Google's preferred breadcrumb format. Previously
		// gated on the HTML breadcrumbs toggle being OFF, which meant a default
		// install (toggle on, but theme never calling swps_breadcrumbs()) shipped
		// no BreadcrumbList markup at all. Now emitted by default; sites whose
		// theme renders the microdata trail can turn this off to avoid the
		// harmless duplicate.
		if ( ! is_front_page() && get_option( 'swps_breadcrumbs_jsonld', 1 ) ) {
			$this->add_breadcrumb_node( $graph );
		}

		if ( is_author() ) {
			$this->add_author_nodes( $graph );
		}

		// FAQ / Key Takeaways — absorb into graph when schema is active.
		// The standalone hooks in stratawp-seo.php are gated on is_main_schema_deferred()
		// so they fire ONLY under Yoast/RankMath/AIOSEO; this path handles the
		// active-schema case, preventing duplicate emission.
		if ( is_singular( 'post' ) ) {
			$this->add_faq_node( $graph );
			$this->add_takeaways_node( $graph );
		}

		$graph->output();
	}

	// -------------------------------------------------------------------------
	// AEO (unchanged from pre-graph)
	// -------------------------------------------------------------------------

	/**
	 * Render dynamic AEO JSON-LD on singulars if the post has a schema type assigned.
	 *
	 * Reads _swps_aeo_schema_type + _swps_aeo_schema_json post meta. Respects
	 * the swps_aeo_enabled_schema_types option. Defers when another SEO plugin
	 * is active unless the swps_schema_override toggle is on.
	 *
	 * Filterable via swps_schema_{type} (e.g. swps_schema_recipe).
	 */
	public function maybe_render_aeo_schema(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}

		// The stored AEO JSON is generated from the post body, so a
		// password-protected post would print its hidden text as JSON-LD.
		if ( SWPS_Hooks::is_protected( $post_id ) ) {
			return;
		}

		$type = (string) get_post_meta( $post_id, '_swps_aeo_schema_type', true );
		if ( '' === $type ) {
			return;
		}

		$enabled = (array) get_option(
			'swps_aeo_enabled_schema_types',
			array( 'howto', 'recipe', 'product', 'review', 'faqpage' )
		);
		if ( ! in_array( $type, $enabled, true ) ) {
			return;
		}

		if ( $this->is_aeo_schema_deferred() ) {
			return;
		}

		$raw = (string) get_post_meta( $post_id, '_swps_aeo_schema_json', true );
		if ( '' === $raw ) {
			return;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return;
		}

		// Sanitization gate — last line of defense for already-stored schema.
		// Strips non-schema telemetry keys (the AI provider appends _usage
		// token counts to every response, which leaked into public JSON-LD)
		// and refuses to emit deprecated types (Google retired HowTo rich
		// results in 2023).
		$decoded = self::sanitize_aeo_schema( $decoded );
		if ( empty( $decoded ) ) {
			return;
		}

		// FAQ markup must mirror visible questions; drop stored summary
		// questions that are not on the page (and the node if none remain).
		$decoded = SWPS_Schema_Graph::filter_faq_to_visible( $decoded, (string) get_post_field( 'post_content', $post_id ) );
		if ( empty( $decoded ) ) {
			return;
		}

		/**
		 * Filter the AEO-generated schema array before output.
		 *
		 * @param array $decoded Schema array.
		 * @param int   $post_id Post ID being rendered.
		 */
		$decoded = (array) apply_filters( "swps_schema_{$type}", $decoded, $post_id );

		$this->output_jsonld( $decoded );
	}

	/**
	 * Sanitize a stored AEO schema array before public output.
	 *
	 * @param array $schema Decoded schema array.
	 * @return array Sanitized schema, or empty array when the type is deprecated.
	 */
	public static function sanitize_aeo_schema( array $schema ): array {
		$schema = self::strip_private_keys( $schema );

		/**
		 * Filter the list of deprecated schema @types that must not be emitted.
		 *
		 * @param string[] $types Deprecated type names.
		 */
		$deprecated = (array) apply_filters( 'swps_schema_deprecated_types', array( 'HowTo' ) );

		foreach ( (array) ( $schema['@type'] ?? array() ) as $node_type ) {
			if ( in_array( (string) $node_type, $deprecated, true ) ) {
				return array();
			}
		}

		return $schema;
	}

	/**
	 * Recursively remove underscore-prefixed keys (non-schema telemetry).
	 *
	 * @param array $data Schema data.
	 * @return array
	 */
	private static function strip_private_keys( array $data ): array {
		$clean = array();

		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && str_starts_with( $key, '_' ) ) {
				continue;
			}
			$clean[ $key ] = is_array( $value ) ? self::strip_private_keys( $value ) : $value;
		}

		return $clean;
	}

	/**
	 * Count the words in post content for Article wordCount.
	 *
	 * @param string $content Post content (HTML).
	 * @return int
	 */
	public static function word_count( string $content ): int {
		return SWPS_Word_Count::count( $content );
	}

	/**
	 * Decode HTML entities and strip tags for JSON-LD text fields.
	 *
	 * WP display functions (get_the_title, get_the_excerpt, term names)
	 * return entity-encoded strings (&amp;, &#8217;). JSON-LD strings should
	 * carry real Unicode, not double-encoded entities.
	 *
	 * @param mixed $text Raw text.
	 * @return string
	 */
	private static function plain_text( $text ): string {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Should AEO schema defer to another SEO plugin?
	 *
	 * True when Yoast / RankMath / AIOSEO is active AND the user has NOT
	 * enabled the swps_schema_override toggle.
	 */
	private function is_aeo_schema_deferred(): bool {
		if ( self::is_main_schema_deferred() ) {
			return ! (bool) get_option( 'swps_schema_override', false );
		}
		return false;
	}

	// -------------------------------------------------------------------------
	// Graph node builders
	// -------------------------------------------------------------------------

	/**
	 * Add the Organization (or Person for personal-brand sites) node.
	 *
	 * Legacy filter: swps_schema_organization receives a standalone-shaped copy
	 * (with @context). The returned array is stripped of @context and merged.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_organization_node( SWPS_Schema_Graph $graph ): void {
		$entity_type = get_option( 'swps_schema_entity_type', 'Organization' );
		$name        = get_option( 'swps_schema_name', '' );

		if ( empty( $name ) ) {
			$name = get_bloginfo( 'name' );
		}

		$node = array(
			'@context' => 'https://schema.org',
			'@type'    => $entity_type,
			'@id'      => SWPS_Schema_Graph::org_id(),
			'name'     => self::plain_text( $name ),
			'url'      => home_url( '/' ),
		);

		if ( 'Organization' === $entity_type ) {
			$logo_url = get_option( 'swps_schema_logo', '' );
			if ( ! empty( $logo_url ) ) {
				$node['logo'] = array(
					'@type' => 'ImageObject',
					'url'   => $logo_url,
				);
			}
		}

		$social_raw = get_option( 'swps_schema_social_profiles', '' );
		if ( ! empty( $social_raw ) ) {
			$urls = array_values( array_filter( array_map( 'trim', explode( "\n", $social_raw ) ) ) );
			if ( ! empty( $urls ) ) {
				$node['sameAs'] = $urls;
			}
		}

		// Personal-brand sites: describe the human so the entity is unambiguous.
		// worksFor only points at #localbusiness when that node will actually be
		// emitted (same gate as add_local_business_node, including its
		// front-page-only call site in output_schema), so the graph never
		// carries a dangling reference.
		if ( 'Person' === $entity_type ) {
			$local          = (array) get_option( 'swps_local_seo', array() );
			$emits_business = is_front_page()
				&& class_exists( 'SWPS_Local_SEO' )
				&& ! empty( $local['enabled'] )
				&& '' !== trim( (string) ( $local['name'] ?? '' ) )
				&& '' !== trim( (string) ( $local['locality'] ?? '' ) )
				&& (bool) apply_filters( 'swps_local_seo_emit', true );

			$node = array_merge(
				$node,
				SWPS_Schema_Graph::person_details(
					array(
						'job_title'   => (string) get_option( 'swps_schema_person_job_title', '' ),
						'description' => (string) get_option( 'swps_schema_person_description', '' ),
						'image'       => (string) get_option( 'swps_schema_person_image', '' ),
						'knows_about' => (string) get_option( 'swps_schema_person_knows_about', '' ),
					),
					$local,
					$emits_business ? SWPS_Schema_Graph::local_business_id() : ''
				)
			);
		}

		// Legacy filter shim — receives standalone-shaped copy with @context; see class-hooks.php.
		$node = SWPS_Schema_Graph::normalize_node(
			SWPS_Hooks::filter_schema_organization( $node ),
			SWPS_Schema_Graph::org_id()
		);

		$graph->add_node( $node );
	}

	/**
	 * Add a WebPage node for the current URL.
	 *
	 * Emitted on every non-front-page so Article.mainEntityOfPage resolves
	 * within the same @graph without creating orphan @id refs.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_webpage_node( SWPS_Schema_Graph $graph ): void {
		$url = (string) ( is_singular() ? get_permalink() : get_pagenum_link() );
		if ( '' === $url ) {
			return;
		}

		// wp_get_document_title() gives the full rendered title (with the site
		// name interpolated). The previous wp_title( '|', ... ) call returned
		// only the contextual part with the separator appended, so every
		// WebPage.name ended in a dangling " |".
		$page_title = self::plain_text( wp_get_document_title() );
		$node       = array(
			'@type' => 'WebPage',
			'@id'   => SWPS_Schema_Graph::webpage_id( $url ),
			'url'   => $url,
			'name'  => '' !== $page_title ? $page_title : self::plain_text( get_bloginfo( 'name' ) ),
		);

		// On posts the Article node carries the videos instead.
		if ( ! empty( $this->video_refs ) && is_singular() && ! is_singular( 'post' ) ) {
			$node['video'] = $this->video_refs;
		}

		$graph->add_node( $node );
	}

	/**
	 * Add the WebSite node.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_website_node( SWPS_Schema_Graph $graph ): void {
		$name = get_option( 'swps_schema_name', '' );
		if ( empty( $name ) ) {
			$name = get_bloginfo( 'name' );
		}

		$node = array(
			'@type' => 'WebSite',
			'@id'   => SWPS_Schema_Graph::website_id(),
			'name'  => self::plain_text( $name ),
			'url'   => home_url( '/' ),
		);

		if ( get_option( 'swps_schema_searchbox', 1 ) ) {
			$node['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			);
		}

		$graph->add_node( $node );
	}

	/**
	 * Absorb the Local SEO LocalBusiness node into the graph (homepage only).
	 *
	 * The node carries a stable @id and a link to the site entity, so it is
	 * connected within the @graph rather than emitted as a disconnected block.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_local_business_node( SWPS_Schema_Graph $graph ): void {
		if ( ! class_exists( 'SWPS_Local_SEO' ) ) {
			return;
		}

		$opts = get_option( 'swps_local_seo', array() );
		if ( empty( $opts['enabled'] ) ) {
			return;
		}

		// Same "meaningful data" threshold as SWPS_Local_SEO::is_enabled() —
		// without it, enabled + name but no locality emitted a thin,
		// address-less LocalBusiness node.
		if ( '' === trim( (string) ( $opts['name'] ?? '' ) ) || '' === trim( (string) ( $opts['locality'] ?? '' ) ) ) {
			return;
		}

		/** This filter mirrors the legacy standalone emitter's context gate. */
		if ( ! (bool) apply_filters( 'swps_local_seo_emit', true ) ) {
			return;
		}

		$node = SWPS_Local_SEO::graph_node();
		if ( ! empty( $node ) ) {
			$graph->add_node(
				SWPS_Schema_Graph::normalize_node( $node, SWPS_Schema_Graph::local_business_id() )
			);
		}
	}

	/**
	 * Add the Article node (references author Person by @id).
	 *
	 * Legacy filter: swps_schema_article receives a standalone-shaped copy
	 * (with @context). The returned array is stripped of @context and merged.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_article_node( SWPS_Schema_Graph $graph ): void {
		$post = get_post();
		if ( ! $post ) {
			return;
		}

		$article_type = get_option( 'swps_schema_article_type', 'Article' );
		$author       = get_userdata( $post->post_author );
		$permalink    = (string) get_permalink( $post );
		$excerpt      = get_the_excerpt( $post );

		if ( empty( $excerpt ) ) {
			$excerpt = wp_trim_words( SWPS_Hooks::content_as_text( $post->post_content ), 25, '...' );
		}

		$node = array(
			'@context'         => 'https://schema.org',
			'@type'            => $article_type,
			'@id'              => SWPS_Schema_Graph::article_id( $permalink ),
			'headline'         => self::plain_text( get_the_title( $post ) ),
			'description'      => self::plain_text( $excerpt ),
			'datePublished'    => get_the_date( 'c', $post ),
			'dateModified'     => get_the_modified_date( 'c', $post ),
			'mainEntityOfPage' => array( '@id' => SWPS_Schema_Graph::webpage_id( $permalink ) ),
			'wordCount'        => self::word_count( (string) $post->post_content ),
		);

		// The body of a protected post is hidden from crawlers, so the
		// excerpt is core's "no excerpt" notice and the count describes
		// text nobody can see.
		if ( SWPS_Hooks::is_protected( $post ) ) {
			unset( $node['description'], $node['wordCount'] );
		}

		// Where core counts characters, not words (Chinese, Japanese), a word
		// count means nothing, so leave it out.
		if ( function_exists( 'wp_get_word_count_type' ) && 'words' !== wp_get_word_count_type() ) {
			unset( $node['wordCount'] );
		}

		// Publisher — schema.org (and Google's Article documentation) accept
		// Organization OR Person for Article.publisher, so reference the site
		// entity regardless of its type. Previously publisher was omitted
		// entirely on personal-brand (Person) sites, leaving every Article
		// without a publisher.
		$node['publisher'] = array( '@id' => SWPS_Schema_Graph::org_id() );

		// Author node: store inline for the filter shim (back-compat), then
		// replace with an @id reference after the filter runs. That way
		// swps_schema_article filter consumers can still read/modify author data.
		if ( $author ) {
			$node['author'] = $this->build_person_node( $author );
			// Organization-entity sites get a standalone author Person node. On
			// personal-brand (Person) sites the site entity (#person) IS the author,
			// so we skip the duplicate node and point author at the main entity after
			// the filter runs — keeping one coherent Person across the whole graph.
			if ( 'Person' !== get_option( 'swps_schema_entity_type', 'Organization' ) ) {
				$person_node = array_merge(
					array( '@id' => SWPS_Schema_Graph::person_id( $author->ID ) ),
					$node['author']
				);
				$graph->add_node( $person_node );
			}
		}

		if ( ! empty( $this->video_refs ) ) {
			$node['video'] = $this->video_refs;
		}

		$thumb_id = get_post_thumbnail_id( $post );
		if ( $thumb_id ) {
			$img_data = wp_get_attachment_image_src( $thumb_id, 'full' );
			if ( $img_data ) {
				$node['image'] = array(
					'@type'  => 'ImageObject',
					'url'    => $img_data[0],
					'width'  => $img_data[1],
					'height' => $img_data[2],
				);
			}
		}

		/**
		 * Filter the Article schema before output (legacy shim).
		 *
		 * Receives a standalone-shaped copy with @context. The @context is
		 * stripped after the filter; output location changes from a separate
		 * <script> tag to a node inside the @graph envelope.
		 *
		 * @param array $node    Article schema array.
		 * @param int   $post_id Post ID.
		 */
		$node = SWPS_Schema_Graph::normalize_node(
			SWPS_Hooks::filter_schema_article( $node, $post->ID ),
			SWPS_Schema_Graph::article_id( $permalink )
		);

		// After filter: replace inline author object with an @id reference so the
		// graph stays interlinked. On personal-brand (Person) sites that @id is the
		// single #person entity; on Organization sites it's the standalone author node.
		if ( $author && isset( $node['author'] ) && is_array( $node['author'] ) ) {
			$node['author'] = array(
				'@id' => 'Person' === get_option( 'swps_schema_entity_type', 'Organization' )
					? SWPS_Schema_Graph::org_id()
					: SWPS_Schema_Graph::person_id( $author->ID ),
			);
		}

		$graph->add_node( $node );
	}

	/**
	 * VideoObject nodes for the YouTube and Vimeo videos embedded in the
	 * current singular (see SWPS_Video_Schema::find_videos()).
	 *
	 * None for a password-protected or noindexed page. A Vimeo video gets a
	 * node only when the post has a featured image to use as its thumbnail,
	 * because Google requires one and Vimeo's needs an API request.
	 *
	 * @return array[] Nodes, each with an @id.
	 */
	private function video_nodes(): array {
		$post = get_post();
		if ( ! $post || SWPS_Hooks::is_protected( $post ) ) {
			return array();
		}

		$robots = apply_filters( 'wp_robots', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		if ( is_array( $robots ) && ! empty( $robots['noindex'] ) ) {
			return array();
		}

		$videos = SWPS_Video_Schema::find_videos( parse_blocks( (string) $post->post_content ) );
		if ( empty( $videos ) ) {
			return array();
		}

		$permalink   = (string) get_permalink( $post );
		$title       = self::plain_text( get_the_title( $post ) );
		$description = $this->video_description( $post->ID );
		$featured    = (string) get_the_post_thumbnail_url( $post, 'full' );

		$nodes = array();
		foreach ( $videos as $video ) {
			$thumbnail = SWPS_Video_Schema::thumbnail_url( $video );
			if ( '' === $thumbnail ) {
				$thumbnail = $featured;
			}
			if ( '' === $thumbnail ) {
				continue;
			}

			$caption = $video['caption'];
			$nodes[] = array(
				'@type'        => 'VideoObject',
				'@id'          => trailingslashit( $permalink ) . '#video-' . ( count( $nodes ) + 1 ),
				'name'         => '' !== $caption ? $caption : $title,
				'description'  => '' !== $caption ? $caption : ( '' !== $description ? $description : $title ),
				'thumbnailUrl' => $thumbnail,
				'uploadDate'   => get_the_date( 'c', $post ),
				'embedUrl'     => SWPS_Video_Schema::embed_url( $video ),
			);
		}

		/**
		 * Filter the VideoObject nodes for a page's embedded videos.
		 *
		 * Return an empty array to print none. A node without a type or an id
		 * is dropped.
		 *
		 * @param array[] $nodes   VideoObject nodes, in page order.
		 * @param int     $post_id Post ID.
		 */
		$nodes = apply_filters( 'swps_video_schema', $nodes, $post->ID );
		if ( ! is_array( $nodes ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$nodes,
				static fn( $node ): bool => is_array( $node ) && ! empty( $node['@type'] ) && ! empty( $node['@id'] ) && is_string( $node['@id'] )
			)
		);
	}

	/**
	 * The post's meta description as printed in the head: the stored SEO
	 * description, else the post type's description template, through the
	 * swps_meta_description filter.
	 *
	 * @param int $post_id Post ID.
	 */
	private function video_description( int $post_id ): string {
		$desc = SWPS_Meta_Editor::resolve_vars( (string) get_post_meta( $post_id, '_swps_meta_description', true ) );
		if ( '' === trim( $desc ) ) {
			$template = (string) get_option( 'swps_desc_template_' . get_post_type( $post_id ), '%%excerpt%%' );
			$desc     = SWPS_Search_Appearance::resolve_variables( $template );
		}
		return self::plain_text( SWPS_Hooks::filter_meta_description( (string) $desc, $post_id ) );
	}

	/**
	 * Add the BreadcrumbList node.
	 *
	 * Legacy filter: swps_schema_breadcrumb receives a standalone-shaped copy.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_breadcrumb_node( SWPS_Schema_Graph $graph ): void {
		$items = array();
		$url   = (string) ( is_singular() ? get_permalink() : '' );

		// Root crumb uses the same brand name as the WebSite node.
		$root_name = (string) get_option( 'swps_schema_name', '' );
		if ( '' === trim( $root_name ) ) {
			$root_name = get_bloginfo( 'name' );
		}
		$items[] = array(
			'name' => $root_name,
			'url'  => home_url( '/' ),
		);

		if ( is_singular( 'post' ) ) {
			$post     = get_post();
			$category = $this->get_primary_category( $post );
			if ( $category ) {
				$items[] = array(
					'name' => $category->name,
					'url'  => get_category_link( $category->term_id ),
				);
			}
			$items[] = array(
				'name' => $this->breadcrumb_name( $post ),
				'url'  => get_permalink( $post ),
			);
		} elseif ( is_page() ) {
			$post      = get_post();
			$ancestors = array_reverse( get_post_ancestors( $post ) );
			foreach ( $ancestors as $ancestor_id ) {
				$items[] = array(
					'name' => get_the_title( $ancestor_id ),
					'url'  => get_permalink( $ancestor_id ),
				);
			}
			$items[] = array(
				'name' => $this->breadcrumb_name( $post ),
				'url'  => get_permalink( $post ),
			);
		} elseif ( is_singular() ) {
			// Custom post types: archive (when it has one), parent chain
			// (hierarchical types), then the post. Mirrors the HTML trail.
			$post = get_post();
			if ( $post ) {
				$post_type = get_post_type_object( $post->post_type );
				if ( $post_type && $post_type->has_archive ) {
					$archive_url = get_post_type_archive_link( $post->post_type );
					if ( $archive_url ) {
						$items[] = array(
							'name' => $post_type->labels->name,
							'url'  => $archive_url,
						);
					}
				}
				if ( $post_type && $post_type->hierarchical ) {
					foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
						$items[] = array(
							'name' => get_the_title( $ancestor_id ),
							'url'  => get_permalink( $ancestor_id ),
						);
					}
				}
				$items[] = array(
					'name' => $this->breadcrumb_name( $post ),
					'url'  => get_permalink( $post ),
				);
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term ) {
				// Parent terms first, as in the HTML trail (SWPS_Breadcrumbs).
				foreach ( SWPS_Hooks::term_ancestors( $term ) as $ancestor ) {
					$link = get_term_link( $ancestor );
					if ( is_wp_error( $link ) ) {
						continue;
					}
					$items[] = array(
						'name' => $ancestor->name,
						'url'  => $link,
					);
				}
				$items[] = array(
					'name' => $term->name,
					'url'  => get_term_link( $term ),
				);
			}
		} elseif ( is_author() ) {
			$author = get_queried_object();
			if ( $author ) {
				$items[] = array(
					'name' => $author->display_name,
					'url'  => get_author_posts_url( $author->ID ),
				);
			}
		}

		if ( count( $items ) < 2 ) {
			return;
		}

		$list_items = array();
		foreach ( $items as $position => $item ) {
			$list_items[] = array(
				'@type'    => 'ListItem',
				'position' => $position + 1,
				'name'     => self::plain_text( $item['name'] ),
				'item'     => $item['url'],
			);
		}

		$bc_id = SWPS_Schema_Graph::breadcrumb_id( '' !== $url ? $url : home_url( '/' ) );

		$node = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'@id'             => $bc_id,
			'itemListElement' => $list_items,
		);

		// Legacy filter shim — receives standalone-shaped copy with @context; see class-hooks.php.
		$node = SWPS_Schema_Graph::normalize_node(
			SWPS_Hooks::filter_schema_breadcrumb( $node ),
			$bc_id
		);

		$graph->add_node( $node );
	}

	/**
	 * Add the ProfilePage + Person nodes for author archives.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_author_nodes( SWPS_Schema_Graph $graph ): void {
		$author = get_queried_object();
		if ( ! ( $author instanceof WP_User ) ) {
			return;
		}

		$author_url     = get_author_posts_url( $author->ID );
		$is_person_site = 'Person' === get_option( 'swps_schema_entity_type', 'Organization' );

		// On personal-brand (Person) sites the site entity (#person) IS the
		// author — reference it instead of emitting a second Person node with
		// a different @id for the same human. This mirrors the reconciliation
		// add_article_node already does for Article.author. Organization sites
		// keep a standalone author Person node.
		$person_id = $is_person_site
			? SWPS_Schema_Graph::org_id()
			: SWPS_Schema_Graph::person_id( $author->ID );

		if ( ! $is_person_site ) {
			$person = array_merge(
				array( '@id' => $person_id ),
				$this->build_person_node( $author )
			);
			$graph->add_node( $person );
		}

		// ProfilePage referencing Person.
		$profile_node = array(
			'@type'      => 'ProfilePage',
			'@id'        => SWPS_Schema_Graph::profile_page_id( $author_url ),
			'name'       => sprintf(
				/* translators: %s: author display name */
				__( 'Author: %s', 'stratawp-seo' ),
				self::plain_text( $author->display_name )
			),
			'url'        => $author_url,
			'mainEntity' => array( '@id' => $person_id ),
		);
		$graph->add_node( $profile_node );
	}

	/**
	 * Add FAQ schema as a graph node (when post meta is present).
	 *
	 * This absorbs the FAQ/takeaways emission that previously came from
	 * standalone hooks in stratawp-seo.php. Those standalone hooks still fire
	 * ONLY when the main schema module is deferred (under Yoast/RankMath/AIOSEO)
	 * — see the gating condition added in stratawp-seo.php — so emission is
	 * always exactly once.
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_faq_node( SWPS_Schema_Graph $graph ): void {
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		// The FAQ is generated from the post body, so a password-protected
		// post would print its hidden answers as JSON-LD (#384).
		if ( SWPS_Hooks::is_protected( $post_id ) ) {
			return;
		}

		// Re-use the normalisation logic from stratawp-seo.php. That method is
		// on the main plugin class which isn't available here, so we call
		// the FAQ schema helper directly via the plugin instance or duplicate
		// the minimal normalization inline.
		$schema = get_post_meta( $post_id, '_swps_faq_schema', true );
		$node   = SWPS_Schema_Graph::normalize_faq_schema( $schema );

		if ( empty( $node ) ) {
			return;
		}

		// Assign @id and strip standalone @context for graph inclusion.
		$permalink   = (string) get_permalink( $post_id );
		$node['@id'] = trailingslashit( $permalink ) . '#faqpage';
		unset( $node['@context'] );

		$graph->add_node( $node );
	}

	/**
	 * Add Key Takeaways ItemList node (when post meta is present).
	 *
	 * Same duplicate-prevention guarantee as add_faq_node().
	 *
	 * @param SWPS_Schema_Graph $graph Target graph.
	 */
	private function add_takeaways_node( SWPS_Schema_Graph $graph ): void {
		if ( ! get_option( 'swps_takeaways_schema', 1 ) ) {
			return;
		}

		$post_id = get_the_ID();
		if ( ! $post_id || SWPS_Hooks::is_protected( $post_id ) ) {
			return;
		}

		$takeaways = get_post_meta( $post_id, '_swps_key_takeaways', true );

		if ( empty( $takeaways ) || ! is_array( $takeaways ) ) {
			return;
		}

		$items = array();
		foreach ( $takeaways as $index => $takeaway ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => $takeaway,
			);
		}

		$permalink = (string) get_permalink( $post_id );

		$node = array(
			'@type'           => 'ItemList',
			'@id'             => trailingslashit( $permalink ) . '#takeaways',
			'name'            => __( 'Key Takeaways', 'stratawp-seo' ),
			'numberOfItems'   => count( $takeaways ),
			'itemListElement' => $items,
		);

		// Legacy filter shim — same public filter (swps_takeaways_schema) the
		// standalone path applies; receives the graph-shaped node (with @id).
		$node = SWPS_Hooks::filter_takeaways_schema( $node, $takeaways );

		$graph->add_node( $node );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Build a Person schema node for an author, including E-E-A-T fields when set.
	 *
	 * Always includes @type, name, url. Adds sameAs/jobTitle/description only
	 * when the meta values are non-empty (no empty strings in JSON-LD).
	 *
	 * @param WP_User $author The author user object.
	 * @return array Person schema node (no @context, no @id).
	 */
	private function build_person_node( WP_User $author ): array {
		$node = array(
			'@type' => 'Person',
			'name'  => self::plain_text( $author->display_name ),
			'url'   => get_author_posts_url( $author->ID ),
		);

		$sameas      = SWPS_Author_Profile::get_sameas( $author->ID );
		$job_title   = SWPS_Author_Profile::get_job_title( $author->ID );
		$credentials = SWPS_Author_Profile::get_credentials( $author->ID );

		if ( ! empty( $sameas ) ) {
			$node['sameAs'] = $sameas;
		}
		if ( '' !== $job_title ) {
			$node['jobTitle'] = $job_title;
		}
		if ( '' !== $credentials ) {
			$node['description'] = $credentials;
		}

		return $node;
	}

	/**
	 * Name of a post's own crumb: its Breadcrumb Title when set, else its
	 * title. Matches the HTML trail in SWPS_Breadcrumbs.
	 *
	 * @param WP_Post|null $post The post.
	 * @return string
	 */
	private function breadcrumb_name( $post ): string {
		if ( ! $post ) {
			return '';
		}
		$breadcrumb_title = (string) get_post_meta( $post->ID, '_swps_breadcrumb_title', true );
		return '' !== trim( $breadcrumb_title ) ? $breadcrumb_title : (string) get_the_title( $post );
	}

	/**
	 * Get the primary category for a post (see SWPS_Hooks::primary_category()).
	 *
	 * @param WP_Post $post Post object.
	 * @return WP_Term|null Category term or null.
	 */
	private function get_primary_category( WP_Post $post ): ?WP_Term {
		$category = SWPS_Hooks::primary_category( $post );
		return $category instanceof WP_Term ? $category : null;
	}

	/**
	 * Output a JSON-LD script tag from a schema array.
	 *
	 * Used by maybe_render_aeo_schema() for standalone AEO nodes that are
	 * intentionally emitted outside the @graph (AEO has its own defer logic).
	 *
	 * @param array $schema Schema data array.
	 */
	private function output_jsonld( array $schema ): void {
		if ( empty( $schema ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD script tag.
		echo '<script type="application/ld+json">'
			. wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG )
			. '</script>' . "\n";
	}
}
