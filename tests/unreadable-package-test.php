<?php
/**
 * A package ZipArchive cannot open gets a specific reason and next step.
 *
 * Run: php tests/unreadable-package-test.php
 */

require __DIR__ . '/bootstrap.php';

use Jisento\Migration\Package\Archive;

if ( ! class_exists( 'ZipArchive' ) ) {
	echo "SKIP  ZipArchive is not installed\n";
	jisento_test_finish();
	return;
}

$dir = sys_get_temp_dir() . '/jisento-unreadable-' . getmypid();
@mkdir( $dir, 0777, true );

// A real ZIP, then the same file cut in half (what an interrupted export or download leaves).
$good = $dir . '/good.jisento';
$zip  = new ZipArchive();
$zip->open( $good, ZipArchive::CREATE );
$zip->addFromString( 'files/a.txt', str_repeat( 'abc', 50000 ) );
$zip->addFromString( 'files/b.txt', str_repeat( 'xyz', 50000 ) );
$zip->close();
$cut = $dir . '/cut.jisento';
file_put_contents( $cut, substr( (string) file_get_contents( $good ), 0, (int) ( filesize( $good ) / 2 ) ) );

$html = $dir . '/page.jisento';
file_put_contents( $html, '<!DOCTYPE html><html><body>Please log in</body></html>' . str_repeat( ' ', 100 ) );
$gz = $dir . '/gz.jisento';
file_put_contents( $gz, gzencode( str_repeat( 'hello', 1000 ) ) );
$tiny = $dir . '/tiny.jisento';
file_put_contents( $tiny, 'PK' );
$junk = $dir . '/junk.jisento';
file_put_contents( $junk, str_repeat( "\x00\x01\x02", 100 ) );

$archive = new Archive();
foreach ( array( 'cut' => $cut, 'html' => $html, 'gz' => $gz, 'tiny' => $tiny, 'junk' => $junk ) as $name => $path ) {
	$result = $archive->inspect( $path );
	check( "$name: inspect returns an error", is_wp_error( $result ) );
	check( "$name: keeps the original sentence", is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'The file is not a readable ZIP container.' ) );
}

check( 'cut-off file says the end is missing', false !== strpos( $archive->inspect( $cut )->get_error_message(), 'end of the ZIP container is missing' ) );
check( 'web page is named as a web page', false !== strpos( $archive->inspect( $html )->get_error_message(), 'is a web page' ) );
check( 'gzip is named as gzip', false !== strpos( $archive->inspect( $gz )->get_error_message(), 'gzip file' ) );
check( 'tiny file says empty or cut off', false !== strpos( $archive->inspect( $tiny )->get_error_message(), 'empty or cut off' ) );
check( 'other junk says it is not a ZIP', false !== strpos( $archive->inspect( $junk )->get_error_message(), 'does not start like a ZIP' ) );
check( 'a good ZIP without a Jisento marker is not called unreadable', false === strpos( $archive->inspect( $good )->get_error_message(), 'readable ZIP container' ) );

jisento_test_finish();
