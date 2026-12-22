<?php
/**
 * Term stubs shared by the breadcrumb trail tests (#261). Loaded only inside
 * a test's separate process, next to that test's own stubs.
 *
 * State lives in $GLOBALS['swps_terms']: 'terms' (id => term object with
 * term_id, name, taxonomy, parent) and 'hierarchical' (taxonomy => bool).
 * Links are https://example.com/<taxonomy>/<term_id>/.
 *
 * @package StrataWP_SEO
 */

function swps_terms_add( int $id, string $taxonomy, string $name, int $parent = 0 ): object {
	$term = (object) array(
		'term_id'  => $id,
		'name'     => $name,
		'taxonomy' => $taxonomy,
		'parent'   => $parent,
	);
	$GLOBALS['swps_terms']['terms'][ $id ] = $term;
	return $term;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function is_taxonomy_hierarchical( $taxonomy ) {
	return ! empty( $GLOBALS['swps_terms']['hierarchical'][ $taxonomy ] );
}
function get_term( $term, $taxonomy = '' ) {
	$id = is_object( $term ) ? (int) $term->term_id : (int) $term;
	return $GLOBALS['swps_terms']['terms'][ $id ] ?? null;
}
function get_ancestors( $object_id = 0, $object_type = '', $resource_type = '' ) {
	$ids  = array();
	$term = get_term( $object_id );
	while ( $term && $term->parent ) {
		$ids[] = $term->parent;
		$term  = get_term( $term->parent );
	}
	return $ids;
}
function get_term_link( $term, $taxonomy = '' ) {
	$term = get_term( $term );
	return $term ? 'https://example.com/' . $term->taxonomy . '/' . $term->term_id . '/' : new WP_Error();
}
function get_category_link( $category ) {
	return get_term_link( (int) $category );
}
