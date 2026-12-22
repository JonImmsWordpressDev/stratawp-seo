<?php
/**
 * Frontend Breadcrumbs — HTML output with inline schema markup.
 *
 * Provides: swps_breadcrumbs() template function, [swps_breadcrumbs] shortcode.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Breadcrumbs {

	public function __construct() {
		add_shortcode( 'swps_breadcrumbs', array( $this, 'shortcode' ) );
	}

	/**
	 * Shortcode handler.
	 */
	public function shortcode(): string {
		ob_start();
		$this->render();
		return ob_get_clean();
	}

	/**
	 * Render breadcrumbs HTML with schema markup.
	 */
	public function render(): void {
		if ( ! get_option( 'swps_breadcrumbs_enabled', 1 ) ) {
			return;
		}

		// Skip on front page.
		if ( is_front_page() ) {
			return;
		}

		$crumbs    = $this->build_crumbs();
		$separator = get_option( 'swps_breadcrumbs_separator', '&raquo;' );
		$class     = get_option( 'swps_breadcrumbs_class', 'swps-breadcrumbs' );

		if ( empty( $crumbs ) ) {
			return;
		}

		$this->enqueue_styles( $class );

		echo '<nav aria-label="Breadcrumb" class="' . esc_attr( $class ) . '">';
		echo '<ol itemscope itemtype="https://schema.org/BreadcrumbList">';

		$position = 0;
		$last     = count( $crumbs ) - 1;

		foreach ( $crumbs as $i => $crumb ) {
			++$position;
			echo '<li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">';

			if ( $i < $last && ! empty( $crumb['url'] ) ) {
				printf(
					'<a itemprop="item" href="%s"><span itemprop="name">%s</span></a>',
					esc_url( $crumb['url'] ),
					esc_html( $crumb['label'] )
				);
			} elseif ( $i === $last ) {
				printf( '<span itemprop="name" aria-current="page">%s</span>', esc_html( $crumb['label'] ) );
			} else {
				printf( '<span itemprop="name">%s</span>', esc_html( $crumb['label'] ) );
			}

			printf( '<meta itemprop="position" content="%d">', (int) $position );

			// The separator lives inside the <li>: an <ol> may only hold <li> children.
			if ( $i < $last ) {
				printf( ' <span class="swps-breadcrumb-sep" aria-hidden="true">%s</span>', wp_kses_post( $separator ) );
			}

			echo '</li> ';
		}

		echo '</ol>';
		echo '</nav>';
	}

	/**
	 * Front-end styles for the trail: inline, no list numbers.
	 *
	 * Attached to a source-less style handle, so WordPress prints it once per
	 * page however many trails render. Themes can change or drop it with the
	 * `swps_breadcrumbs_css` filter (return '' to print nothing).
	 *
	 * @param string $wrapper_class The configured wrapper class(es).
	 */
	private function enqueue_styles( string $wrapper_class ): void {
		$classes  = preg_split( '/\s+/', trim( $wrapper_class ) );
		$selector = sanitize_html_class( (string) ( $classes[0] ?? '' ) );
		if ( '' === $selector ) {
			return;
		}

		$s   = '.' . $selector;
		$css = $s . '{font-size:0.875em;padding:8px 0}'
			. $s . ' ol{list-style:none;padding:0;margin:0;display:flex;flex-wrap:wrap;gap:4px;align-items:center}'
			. $s . ' li{display:inline}'
			. $s . ' a{color:inherit;text-decoration:none}'
			. $s . ' a:hover{text-decoration:underline}'
			. $s . ' .swps-breadcrumb-sep{margin:0 2px;opacity:0.6}';

		$css = (string) apply_filters( 'swps_breadcrumbs_css', $css, $selector );
		if ( '' === trim( $css ) ) {
			return;
		}

		if ( ! wp_style_is( 'swps-breadcrumbs', 'registered' ) ) {
			wp_register_style( 'swps-breadcrumbs', false, array(), SWPS_VERSION );
			wp_add_inline_style( 'swps-breadcrumbs', $css );
		}
		wp_enqueue_style( 'swps-breadcrumbs' );
	}

	/**
	 * Build the breadcrumb trail.
	 *
	 * @return array<array{label: string, url: string}>
	 */
	private function build_crumbs(): array {
		$home_label = get_option( 'swps_breadcrumbs_home_label', __( 'Home', 'stratawp-seo' ) );
		$crumbs     = array(
			array(
				'label' => $home_label,
				'url'   => home_url( '/' ),
			),
		);

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( ! $post ) {
				return $crumbs;
			}

			// Posts: add primary category.
			if ( 'post' === $post->post_type ) {
				// Same resolution as the JSON-LD breadcrumb path in SWPS_Schema
				// and %%category%% in titles, so all of them show one category.
				$primary = SWPS_Hooks::primary_category( $post );
				if ( $primary ) {
					$crumbs[] = array(
						'label' => $primary->name,
						'url'   => get_category_link( $primary->term_id ),
					);
				}
			}

			// CPTs: add post type archive.
			$post_type = get_post_type_object( $post->post_type );
			if ( $post_type && $post_type->has_archive && 'post' !== $post->post_type ) {
				$crumbs[] = array(
					'label' => $post_type->labels->name,
					'url'   => get_post_type_archive_link( $post->post_type ),
				);
			}

			// Hierarchical types (pages and CPTs): add the parent chain after
			// the archive, in the same order as the JSON-LD trail in SWPS_Schema.
			if ( $post_type && $post_type->hierarchical && $post->post_parent ) {
				$ancestors = array_reverse( get_post_ancestors( $post ) );
				foreach ( $ancestors as $ancestor_id ) {
					$crumbs[] = array(
						'label' => get_the_title( $ancestor_id ),
						'url'   => get_permalink( $ancestor_id ),
					);
				}
			}

			// Current post — use breadcrumb title override if set.
			$breadcrumb_title = get_post_meta( $post->ID, '_swps_breadcrumb_title', true );
			$crumbs[]         = array(
				'label' => ! empty( $breadcrumb_title ) ? $breadcrumb_title : $post->post_title,
				'url'   => '',
			);

		} elseif ( is_home() && ! is_front_page() ) {
			// Posts page under a static front page: name it like a page.
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page > 0 ) {
				$breadcrumb_title = get_post_meta( $posts_page, '_swps_breadcrumb_title', true );
				$crumbs[]         = array(
					'label' => ! empty( $breadcrumb_title ) ? $breadcrumb_title : get_the_title( $posts_page ),
					'url'   => '',
				);
			}
		} elseif ( is_category() ) {
			$term = get_queried_object();
			// Parent categories, shared with the JSON-LD trail in SWPS_Schema.
			foreach ( SWPS_Hooks::term_ancestors( $term ) as $ancestor ) {
				$crumbs[] = array(
					'label' => $ancestor->name,
					'url'   => get_category_link( $ancestor->term_id ),
				);
			}
			$crumbs[] = array(
				'label' => $term->name,
				'url'   => '',
			);

		} elseif ( is_tag() ) {
			$crumbs[] = array(
				'label' => single_tag_title( '', false ),
				'url'   => '',
			);

		} elseif ( is_tax() ) {
			$term = get_queried_object();
			// Parent terms of hierarchical custom taxonomies.
			foreach ( SWPS_Hooks::term_ancestors( $term ) as $ancestor ) {
				$link = get_term_link( $ancestor );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$crumbs[] = array(
					'label' => $ancestor->name,
					'url'   => $link,
				);
			}
			$crumbs[] = array(
				'label' => $term->name,
				'url'   => '',
			);

		} elseif ( is_author() ) {
			$crumbs[] = array(
				'label' => get_the_author(),
				'url'   => '',
			);

		} elseif ( is_date() ) {
			if ( is_year() ) {
				$crumbs[] = array(
					'label' => get_the_date( 'Y' ),
					'url'   => '',
				);
			} elseif ( is_month() ) {
				$crumbs[] = array(
					'label' => get_the_date( 'Y' ),
					'url'   => get_year_link( get_the_date( 'Y' ) ),
				);
				$crumbs[] = array(
					'label' => get_the_date( 'F' ),
					'url'   => '',
				);
			} elseif ( is_day() ) {
				$crumbs[] = array(
					'label' => get_the_date( 'Y' ),
					'url'   => get_year_link( get_the_date( 'Y' ) ),
				);
				$crumbs[] = array(
					'label' => get_the_date( 'F' ),
					'url'   => get_month_link( get_the_date( 'Y' ), get_the_date( 'm' ) ),
				);
				$crumbs[] = array(
					'label' => get_the_date( 'j' ),
					'url'   => '',
				);
			}
		} elseif ( is_search() ) {
			$crumbs[] = array(
				'label' => sprintf( __( 'Search: %s', 'stratawp-seo' ), get_search_query() ),
				'url'   => '',
			);

		} elseif ( is_404() ) {
			$crumbs[] = array(
				'label' => __( 'Page Not Found', 'stratawp-seo' ),
				'url'   => '',
			);

		} elseif ( is_post_type_archive() ) {
			$crumbs[] = array(
				'label' => post_type_archive_title( '', false ),
				'url'   => '',
			);
		}

		return $crumbs;
	}
}

/**
 * Template function — call in theme templates.
 */
function swps_breadcrumbs(): void {
	$plugin = stratawp_seo();
	if ( isset( $plugin->breadcrumbs ) ) {
		$plugin->breadcrumbs->render();
	}
}
