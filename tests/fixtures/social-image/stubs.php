<?php
/**
 * WordPress stubs for SWPS_Social_Image::get() and its cleanup (#246).
 *
 * Attachment metadata, URLs and post meta come from globals, and the
 * image editor "converts" by copying the source bytes to the destination.
 *
 * @package StrataWP_SEO
 */

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['swps_si_actions'][ $hook ][] = $callback;
}

function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}

function wp_get_upload_dir() {
	return array(
		'basedir' => $GLOBALS['swps_si_basedir'],
		'baseurl' => 'https://ex.test/wp-content/uploads',
	);
}

function wp_get_attachment_metadata( $id ) {
	return $GLOBALS['swps_si_attachments'][ $id ]['meta'] ?? false;
}

function wp_get_attachment_url( $id ) {
	return $GLOBALS['swps_si_attachments'][ $id ]['url'] ?? false;
}

function get_post_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['swps_si_meta'][ $id ][ $key ] ?? '';
}

function update_post_meta( $id, $key, $value ) {
	$GLOBALS['swps_si_meta'][ $id ][ $key ] = $value;
	return true;
}

function delete_post_meta( $id, $key ) {
	unset( $GLOBALS['swps_si_meta'][ $id ][ $key ] );
	return true;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function wp_delete_file( $file ) {
	@unlink( $file );
}

function wp_get_image_editor( $path ) {
	return new SWPS_Test_Copy_Editor( $path );
}

/**
 * Fake image editor: saves a copy of the source and reports its size.
 */
class SWPS_Test_Copy_Editor {
	private string $path;

	public function __construct( string $path ) {
		$this->path = $path;
	}

	public function save( $dest, $mime ) {
		copy( $this->path, $dest );
		$GLOBALS['swps_si_conversions'][] = $this->path;
		$size = $GLOBALS['swps_si_sizes'][ basename( $this->path ) ] ?? array( 1200, 800 );
		return array(
			'path'   => $dest,
			'width'  => $size[0],
			'height' => $size[1],
		);
	}
}
