<?php
/**
 * WordPress stubs for MetaEditorOgUrlTest. Loaded only inside the test's
 * separate process, so they never collide with other suite stubs.
 *
 * State lives in $GLOBALS['swps_og_url_meta'] (ID => key => value).
 *
 * @package StrataWP_SEO
 */

function get_post_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['swps_og_url_meta'][ $id ][ $key ] ?? '';
}
function get_permalink( $post = 0 ) {
	return 'https://example.com/hello-world/';
}
