<?php
/**
 * The storage suffix file must not reveal the suffix over HTTP, and an older
 * plain-text suffix file must be moved into the guarded format.
 *
 * Run: php tests/suffix-file-test.php
 */

$root = sys_get_temp_dir() . '/jisento-suffix-test-' . getmypid();
@mkdir( $root . '/wp-content/uploads', 0777, true );
define( 'WP_CONTENT_DIR', $root . '/wp-content' );
// A .php name selects the guarded format (the default file is storage-suffix.php).
define( 'JISENTO_SUFFIX_FILE', $root . '/storage-suffix.php' );
require __DIR__ . '/bootstrap.php';

use Jisento\Migration\Storage\Local_Storage;

$file   = JISENTO_SUFFIX_FILE;
$legacy = $root . '/storage-suffix';

// 1. A fresh install writes the guarded file.
$suffix = Local_Storage::suffix();
$raw    = (string) file_get_contents( $file );
check( 'a fresh suffix is valid', 1 === preg_match( '/^[a-z0-9]{8,32}$/', $suffix ) );
check( 'the file starts with the PHP guard', 0 === strpos( $raw, Local_Storage::SUFFIX_FILE_GUARD ) );
check( 'the file holds the suffix', substr( $raw, strlen( Local_Storage::SUFFIX_FILE_GUARD ) ) === $suffix );

// 2. Running the file (what a web request does) prints nothing.
$out = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) . ' 2>&1' );
check( 'executing the file prints nothing', '' === trim( (string) $out ), (string) $out );

// 3. The guarded file is read back.
$GLOBALS['jisento_test_options']['jisento_storage_suffix'] = 'otheropt1';
check( 'the file wins over a swapped option', Local_Storage::suffix() === $suffix );
check( 'the option is reset to the file value', $GLOBALS['jisento_test_options']['jisento_storage_suffix'] === $suffix );

// 4. An older plain-text file is migrated and removed.
unlink( $file );
file_put_contents( $legacy, 'legacy1234' );
check( 'the legacy suffix is used', 'legacy1234' === Local_Storage::suffix() );
check( 'the legacy file is removed', ! file_exists( $legacy ) );
check( 'the guarded file now holds it', Local_Storage::SUFFIX_FILE_GUARD . 'legacy1234' === (string) file_get_contents( $file ) );

// 4b. A file written by the first build (old guard) is still read.
file_put_contents( $file, '<?php exit; ?>oldguard99' );
check( 'the old guard is still accepted', 'oldguard99' === Local_Storage::suffix() );
check( 'the old guard is rewritten to the ABSPATH guard', Local_Storage::SUFFIX_FILE_GUARD . 'oldguard99' === (string) file_get_contents( $file ) );
check( 'the guard blocks direct access', false !== strpos( Local_Storage::SUFFIX_FILE_GUARD, 'ABSPATH' ) );

// 5. A bad value in the file is ignored.
file_put_contents( $file, '<?php exit; ?>../../etc' );
$GLOBALS['jisento_test_options']['jisento_storage_suffix'] = 'optvalid99';
check( 'a path-like suffix is not trusted', 'optvalid99' === Local_Storage::suffix() );

jisento_test_finish();
