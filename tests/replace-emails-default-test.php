<?php
/**
 * Email addresses on the old domain are left alone unless the person turns the option on.
 *
 * Run: php tests/replace-emails-default-test.php
 */

require __DIR__ . '/bootstrap.php';

use Jisento\Migration\Import\Importer;
use Jisento\Migration\Replace\Serializer;

if ( ! function_exists( 'home_url' ) ) {
	function home_url() {
		return 'https://dest.example';
	}
}

// Importer::normalize_options() is private, so call it through reflection.
$ref      = new ReflectionClass( Importer::class );
$importer = $ref->newInstanceWithoutConstructor();
$method   = $ref->getMethod( 'normalize_options' );
$method->setAccessible( true );

$defaults = $method->invoke( $importer, array() );
check( 'emails are not replaced by default', false === $defaults['replace_emails'] );
$on = $method->invoke( $importer, array( 'replace_emails' => true ) );
check( 'emails are replaced when the option is on', true === $on['replace_emails'] );
$off = $method->invoke( $importer, array( 'replace_emails' => false ) );
check( 'emails are not replaced when the option is off', false === $off['replace_emails'] );

// With the option off the map holds URLs only: nothing starting with "@".
$map = Serializer::build_replacements( 'https://awssolicitors.com', 'https://temp.example', false );
$at  = array_filter( array_keys( $map ), static function ( $k ) { return 0 === strpos( (string) $k, '@' ); } );
check( 'the replacement map has no @domain entry when off', array() === $at );
check( 'URLs are still replaced when off', isset( $map['https://awssolicitors.com'] ) );
$map_on = Serializer::build_replacements( 'https://awssolicitors.com', 'https://temp.example', true );
check( 'the @domain entry exists when on', isset( $map_on['@awssolicitors.com'] ) );

jisento_test_finish();
