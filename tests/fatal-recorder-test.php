<?php
/**
 * Fatal_Recorder keeps the real PHP error of a failed job request.
 *
 * Run: php tests/fatal-recorder-test.php
 */

require __DIR__ . '/bootstrap.php';

use Jisento\Migration\Core\Fatal_Recorder;

$dir  = sys_get_temp_dir() . '/jisento-fatal-' . getmypid();
@mkdir( $dir, 0777, true );
$file = $dir . '/php-fatal.log';

check( 'no error records nothing', '' === Fatal_Recorder::record( null, 'jisento_mig_abc12345', $file ) && ! is_file( $file ) );
check( 'a warning records nothing', '' === Fatal_Recorder::record( array( 'type' => E_WARNING, 'message' => 'x', 'file' => 'a.php', 'line' => 1 ), 'jisento_mig_abc12345', $file ) && ! is_file( $file ) );

$text = Fatal_Recorder::record(
	array(
		'type'    => E_ERROR,
		'message' => "Uncaught Error: Class \"Foo\" not found\nStack trace",
		'file'    => rtrim( ABSPATH, '/' ) . '/wp-content/plugins/x/y.php',
		'line'    => 42,
	),
	'jisento_mig_abc12345',
	$file
);
$saved = is_file( $file ) ? (string) file_get_contents( $file ) : '';
check( 'a fatal is recorded', false !== strpos( $text, 'Class "Foo" not found' ) );
check( 'the path is relative to WordPress', false !== strpos( $text, 'in wp-content/plugins/x/y.php on line 42' ) && false === strpos( $text, ABSPATH ) );
check( 'the file holds the job id and message', false !== strpos( $saved, 'jisento_mig_abc12345' ) && false !== strpos( $saved, 'PHP fatal error' ) );
check( 'newlines are flattened', 1 === substr_count( rtrim( $saved ), "\n" ) + 1 );
check( 'a missing folder does not break it', '' !== Fatal_Recorder::record( array( 'type' => E_ERROR, 'message' => 'm', 'file' => 'f', 'line' => 1 ), 'jisento_mig_abc12345', $dir . '/nope/php-fatal.log' ) );
check( 'register does nothing without a job id', null === Fatal_Recorder::register( '', $file ) );

jisento_test_finish();
