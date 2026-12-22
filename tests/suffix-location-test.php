<?php
/**
 * The default suffix file lives in uploads/jisento-migration/, not in the plugin folder.
 * A suffix kept in the plugin folder by an earlier release is moved there and removed.
 *
 * Run: php tests/suffix-location-test.php
 */

$root   = sys_get_temp_dir() . '/jisento-suffix-loc-' . getmypid();
$plugin = $root . '/plugin';
@mkdir( $root . '/wp-content/uploads', 0777, true );
@mkdir( $plugin, 0777, true );
symlink( dirname( __DIR__ ) . '/includes', $plugin . '/includes' );
define( 'WP_CONTENT_DIR', $root . '/wp-content' );
define( 'JISENTO_PATH', $plugin . '/' );
define( 'JISENTO_TEST_DEFAULT_SUFFIX_FILE', true ); // Use the real default location.
require __DIR__ . '/bootstrap.php';

use Jisento\Migration\Storage\Local_Storage;

$new_file = $root . '/wp-content/uploads/jisento-migration/storage-suffix.php';

// 1. A fresh install writes into uploads/jisento-migration/ and nothing into the plugin folder.
$suffix = Local_Storage::suffix();
check( 'a fresh suffix is valid', 1 === preg_match( '/^[a-f0-9]{32}$/', $suffix ) );
check( 'the file is in uploads/jisento-migration', is_file( $new_file ) );
check( 'the plugin folder gets no suffix file', ! is_file( $plugin . '/storage-suffix.php' ) && ! is_file( $plugin . '/storage-suffix' ) );
check( 'the folder is protected', is_file( dirname( $new_file ) . '/index.php' ) && is_file( dirname( $new_file ) . '/.htaccess' ) );
$out = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $new_file ) . ' 2>&1' );
check( 'executing the file prints nothing', '' === trim( (string) $out ), (string) $out );

// 2. A suffix kept in the plugin folder by an earlier release is moved and removed.
unlink( $new_file );
file_put_contents( $plugin . '/storage-suffix.php', Local_Storage::SUFFIX_FILE_GUARD . 'fromplugin1' );
check( 'the plugin-folder suffix is used', 'fromplugin1' === Local_Storage::suffix() );
check( 'it is now stored in uploads', Local_Storage::SUFFIX_FILE_GUARD . 'fromplugin1' === (string) file_get_contents( $new_file ) );
check( 'the plugin-folder copy is removed', ! is_file( $plugin . '/storage-suffix.php' ) );

// 3. The plain-text file of the very first release is handled too.
unlink( $new_file );
file_put_contents( $plugin . '/storage-suffix', 'plainold99' );
check( 'the plain old suffix is used', 'plainold99' === Local_Storage::suffix() );
check( 'the plain old file is removed', ! is_file( $plugin . '/storage-suffix' ) );

jisento_test_finish();
