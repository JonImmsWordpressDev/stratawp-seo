<?php
/**
 * Stamps the next version and its changelog into stratawp-seo.php and readme.txt.
 *
 * Usage: php bin/nightly-release.php VERSION README PULLS NOTES
 *
 *   VERSION  Version of the last release, such as 4.37.0.
 *   README   Path to the last release's readme.txt.
 *   PULLS    Path to a JSON list of the pull requests merged since, newest
 *            first: [{"title": "...", "body": "..."}].
 *   NOTES    Path to write the release notes to.
 *
 * Prints the new version. Run by .github/workflows/release.yml.
 *
 * @package StrataWP_SEO
 */

require_once __DIR__ . '/class-swps-nightly-release.php';

if ( 5 !== $argc ) {
	fwrite( STDERR, "Usage: php bin/nightly-release.php VERSION README PULLS NOTES\n" );
	exit( 2 );
}

list( , $released, $released_readme, $pulls, $notes ) = $argv;

$root    = dirname( __DIR__ );
$plugin  = (string) file_get_contents( $root . '/stratawp-seo.php' );
$readme  = (string) file_get_contents( $root . '/readme.txt' );
$entries = array();
foreach ( json_decode( (string) file_get_contents( $pulls ), true, 512, JSON_THROW_ON_ERROR ) as $pull ) {
	array_push( $entries, ...SWPS_Nightly_Release::entries( (string) $pull['body'], (string) $pull['title'] ) );
}
$entries = $entries ? $entries : array( 'Improved: internal changes only.' );

$version = SWPS_Nightly_Release::version( $released, SWPS_Nightly_Release::header_version( $plugin ), $entries );
$readme  = SWPS_Nightly_Release::readme( $readme, (string) file_get_contents( $released_readme ), $version, $entries );

file_put_contents( $root . '/stratawp-seo.php', SWPS_Nightly_Release::plugin_file( $plugin, $version ) );
file_put_contents( $root . '/readme.txt', $readme );
file_put_contents( $notes, SWPS_Nightly_Release::section( $readme, $version ) . "\n" );

echo $version, "\n";
