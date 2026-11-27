<?php
/**
 * Uninstall with "Delete backups on uninstall" off keeps user data.
 * With it on, plugin options, tables, transients, storage folders, and
 * jisento_ user meta are removed. Both cases remove capabilities, cron,
 * and the mu-plugin guard. Nothing outside uploads or mu-plugins is deleted.
 *
 * Run: php tests/uninstall-cleanup-test.php
 */

$jisento_root = sys_get_temp_dir() . '/jisento-uninst-' . getmypid();
define( 'WP_CONTENT_DIR', $jisento_root . '/wp-content' );
define( 'WPMU_PLUGIN_DIR', $jisento_root . '/wp-content/mu-plugins' );
define( 'WP_UNINSTALL_PLUGIN', true );
define( 'JISENTO_UNINSTALL_TEST', true );

require __DIR__ . '/bootstrap.php';

use Jisento\Migration\Security\Capabilities;

class Jisento_Uninstall_Wpdb {
	public $prefix   = 'wp_';
	public $options  = 'wp_options';
	public $usermeta = 'wp_usermeta';
	public $queries  = array();

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	public function prepare( $query ) {
		$args = array_slice( func_get_args(), 1 );
		$i    = 0;
		return preg_replace_callback(
			'/%s/',
			static function () use ( &$args, &$i ) {
				return "'" . str_replace( "'", "\\'", (string) $args[ $i++ ] ) . "'";
			},
			$query
		);
	}

	public function query( $sql ) {
		$this->queries[] = $sql;
		return 1;
	}
}

class Jisento_Uninstall_Role {
	public $capabilities = array();

	public function has_cap( $cap ) {
		return ! empty( $this->capabilities[ $cap ] );
	}

	public function add_cap( $cap ) {
		$this->capabilities[ $cap ] = true;
	}

	public function remove_cap( $cap ) {
		unset( $this->capabilities[ $cap ] );
	}
}

class Jisento_Uninstall_User {
	public $caps = array();
	public $removed = 0;

	public function has_cap( $cap ) {
		return ! empty( $this->caps[ $cap ] );
	}

	public function remove_cap( $cap ) {
		unset( $this->caps[ $cap ] );
		$this->removed++;
	}
}

function wp_roles() {
	return (object) array( 'role_objects' => $GLOBALS['jisento_un_roles'] );
}

function wp_clear_scheduled_hook( $hook ) {
	$GLOBALS['jisento_cleared_cron'][] = $hook;
}

function _get_cron_array() {
	return array(
		1 => array(
			'jisento_custom_hook' => array( 1 ),
			'wp_version_check'    => array( 1 ),
		),
	);
}

function get_users() {
	return array( 4 );
}

function get_userdata( $id ) {
	unset( $id );
	return $GLOBALS['jisento_un_user'];
}

function jisento_un_file( $dir, $name ) {
	if ( ! is_dir( $dir ) ) {
		mkdir( $dir, 0777, true );
	}
	file_put_contents( $dir . '/' . $name, 'keep' );
}

function jisento_un_reset_files() {
	$uploads = WP_CONTENT_DIR . '/uploads';
	jisento_un_file( $uploads . '/jisento-abcd1234/jobs', 'token.continue' );
	jisento_un_file( $uploads . '/jisento-abcd1234', 'storage-suffix' );
	jisento_un_file( $uploads . '/jisento-abcd1234', 'live-url.json' );
	jisento_un_file( $uploads . '/jisento-zzzz9999', 'package.jisento' );
	jisento_un_file( $uploads . '/not-jisento', 'keep.txt' );
	jisento_un_file( WP_CONTENT_DIR . '/jisento', 'legacy.txt' );
	jisento_un_file( dirname( WP_CONTENT_DIR ) . '/outside', 'jisento-evil.txt' );
	jisento_un_file( dirname( WP_CONTENT_DIR ) . '/plugins/jisento-migration', 'storage-suffix' );
	jisento_un_file( WPMU_PLUGIN_DIR, 'jisento-live-url.php' );
	jisento_un_file( WPMU_PLUGIN_DIR, 'jisento-live-url.json' );
	jisento_un_file( WPMU_PLUGIN_DIR, 'jisento-live-url.php.jisento-tmp' );
	jisento_un_file( WPMU_PLUGIN_DIR, 'other-mu.php' );
}

require dirname( __DIR__ ) . '/uninstall.php';

$GLOBALS['wpdb'] = new Jisento_Uninstall_Wpdb();
$GLOBALS['jisento_un_roles'] = array(
	'administrator' => new Jisento_Uninstall_Role(),
	'editor'        => new Jisento_Uninstall_Role(),
);
$GLOBALS['jisento_un_roles']['administrator']->capabilities = array( 'manage_options' => true, 'jisento_migrate' => true );
$GLOBALS['jisento_un_roles']['editor']->capabilities        = array( 'edit_posts' => true );
$GLOBALS['jisento_un_user'] = new Jisento_Uninstall_User();
$GLOBALS['jisento_un_user']->caps = array( 'jisento_migrate' => true );
Capabilities::$heal_users = array( $GLOBALS['jisento_un_user'] );

$GLOBALS['jisento_test_options']['jisento_settings']        = array( 'delete_backups_on_uninstall' => false );
$GLOBALS['jisento_test_options']['jisento_storage_suffix']  = 'abcd1234';
$GLOBALS['jisento_test_options']['jisento_plugin_version']  = '1.0.0';
$GLOBALS['jisento_cleared_cron'] = array();
jisento_un_reset_files();
jisento_uninstall();

$uploads = WP_CONTENT_DIR . '/uploads';
check( 'without the setting, storage folders stay', is_dir( $uploads . '/jisento-abcd1234' ) && is_file( $uploads . '/jisento-abcd1234/live-url.json' ) && is_file( $uploads . '/jisento-zzzz9999/package.jisento' ) );
check( 'without the setting, options stay', 'abcd1234' === get_option( 'jisento_storage_suffix' ) && is_array( get_option( 'jisento_settings' ) ) );
check( 'without the setting, tables are not dropped', false === strpos( implode( "\n", $GLOBALS['wpdb']->queries ), 'DROP TABLE' ) );
check( 'without the setting, the mu-plugin guard is removed', ! is_file( WPMU_PLUGIN_DIR . '/jisento-live-url.php' ) && ! is_file( WPMU_PLUGIN_DIR . '/jisento-live-url.json' ) && ! is_file( WPMU_PLUGIN_DIR . '/jisento-live-url.php.jisento-tmp' ) );
check( 'without the setting, other mu-plugins stay', is_file( WPMU_PLUGIN_DIR . '/other-mu.php' ) );
check( 'without the setting, capabilities are removed', ! $GLOBALS['jisento_un_roles']['administrator']->has_cap( 'jisento_migrate' ) && ! $GLOBALS['jisento_un_user']->has_cap( 'jisento_migrate' ) );
check( 'without the setting, the editor role is untouched', $GLOBALS['jisento_un_roles']['editor']->has_cap( 'edit_posts' ) && ! $GLOBALS['jisento_un_roles']['editor']->has_cap( 'jisento_migrate' ) );
check( 'cron hooks that start with jisento_ are cleared', in_array( 'jisento_maintenance', $GLOBALS['jisento_cleared_cron'], true ) && in_array( 'jisento_custom_hook', $GLOBALS['jisento_cleared_cron'], true ) && ! in_array( 'wp_version_check', $GLOBALS['jisento_cleared_cron'], true ) );
check( 'a folder outside uploads is not deleted', is_file( dirname( WP_CONTENT_DIR ) . '/outside/jisento-evil.txt' ) && is_file( WP_CONTENT_DIR . '/jisento/legacy.txt' ) && is_file( dirname( WP_CONTENT_DIR ) . '/plugins/jisento-migration/storage-suffix' ) );
check( 'unrelated uploads stay', is_file( $uploads . '/not-jisento/keep.txt' ) );

$GLOBALS['wpdb']->queries = array();
$GLOBALS['jisento_test_options']['jisento_settings']       = array( 'delete_backups_on_uninstall' => true );
$GLOBALS['jisento_test_options']['jisento_storage_suffix'] = 'abcd1234';
$GLOBALS['jisento_test_options']['jisento_plugin_version'] = '1.0.0';
$GLOBALS['jisento_test_options']['jisento_db_version']     = '1.1.0';
$GLOBALS['jisento_un_roles']['administrator']->add_cap( 'jisento_migrate' );
$GLOBALS['jisento_un_user']->caps['jisento_migrate'] = true;
Capabilities::$heal_users = array( $GLOBALS['jisento_un_user'] );
jisento_un_reset_files();
jisento_uninstall();

$sql = implode( "\n", $GLOBALS['wpdb']->queries );
check( 'with the setting, storage folders under uploads are removed', ! is_dir( $uploads . '/jisento-abcd1234' ) && ! is_file( $uploads . '/jisento-abcd1234/storage-suffix' ) && ! is_dir( $uploads . '/jisento-zzzz9999' ) );
check( 'with the setting, options are removed', false === get_option( 'jisento_storage_suffix', false ) && false === get_option( 'jisento_plugin_version', false ) && false === get_option( 'jisento_settings', false ) );
check( 'with the setting, tables are dropped', false !== strpos( $sql, 'DROP TABLE IF EXISTS wp_jisento_jobs' ) && false !== strpos( $sql, 'DROP TABLE IF EXISTS wp_jisento_locks' ) );
check(
	'with the setting, jisento_ options and transients are deleted',
	false !== strpos( $sql, 'option_name LIKE' ) && false !== strpos( $sql, 'jisento\\_%' ) && false !== strpos( $sql, 'transient\\_jisento' ) && false !== strpos( $sql, 'timeout\\_jisento' ),
	$sql
);
check( 'with the setting, jisento_ user meta is deleted', false !== strpos( $sql, 'usermeta' ) && false !== strpos( $sql, 'jisento\\_%' ) );
check( 'with the setting, the mu-plugin guard is removed', ! is_file( WPMU_PLUGIN_DIR . '/jisento-live-url.php' ) );
check( 'with the setting, capabilities are removed', ! $GLOBALS['jisento_un_roles']['administrator']->has_cap( 'jisento_migrate' ) && ! $GLOBALS['jisento_un_user']->has_cap( 'jisento_migrate' ) );
check( 'with the setting, paths outside uploads and mu-plugins stay', is_file( dirname( WP_CONTENT_DIR ) . '/outside/jisento-evil.txt' ) && is_file( WP_CONTENT_DIR . '/jisento/legacy.txt' ) && is_file( dirname( WP_CONTENT_DIR ) . '/plugins/jisento-migration/storage-suffix' ) && is_file( $uploads . '/not-jisento/keep.txt' ) && is_dir( $uploads ) && is_file( WPMU_PLUGIN_DIR . '/other-mu.php' ) );

Capabilities::$heal_users = null;

$remove = jisento_uninstall_contained( $uploads . '/not-jisento/keep.txt', $uploads );
check( 'a file inside uploads is contained', '' !== $remove && false !== strpos( $remove, 'not-jisento' ) );
check( 'the uploads directory itself is not a deletion target', '' === jisento_uninstall_contained( $uploads, $uploads ) );

jisento_test_finish();
