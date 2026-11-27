<?php
/**
 * Reinstall access.
 *
 * WordPress allows a plugin page only when $_registered_pages contains the hook
 * from get_plugin_page_hookname(). That hook uses the parent found in $submenu.
 * Removing jisento-key-send inside admin_menu (before menu.php's access check)
 * makes the parent lookup fail, so WordPress looks up admin_page_jisento-key-send
 * instead of jisento-migration_page_jisento-key-send and dies with
 * "Sorry, you are not allowed to access this page."
 * Backup and Import stay in $submenu, so those URLs still open.
 *
 * An administrator with manage_options but without the stored cap is denied every
 * page, because add_submenu_page() checks current_user_can( 'jisento_migrate' )
 * and does not call Capabilities::current_user_can(). That is a different failure.
 *
 * Run: php tests/reinstall-access-test.php
 */

function current_user_can( $cap ) {
	return ! empty( $GLOBALS['jisento_caps'][ (string) $cap ] );
}

function user_can( $user_id, $cap ) {
	return ! empty( $GLOBALS['jisento_user_caps'][ (int) $user_id ][ (string) $cap ] );
}

function is_super_admin( $user_id = 0 ) {
	$id = $user_id ? (int) $user_id : 0;
	return ! empty( $GLOBALS['jisento_super'][ $id ] );
}

require __DIR__ . '/bootstrap.php';

use Jisento\Migration\Security\Capabilities;

class Jisento_Cap_Role {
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

class Jisento_Cap_User {
	public $caps;
	public $allcaps;
	public $granted = 0;
	public $removed = 0;

	public function __construct( array $caps ) {
		$this->caps    = $caps;
		$this->allcaps = $caps;
	}

	public function has_cap( $cap ) {
		return ! empty( $this->caps[ $cap ] );
	}

	public function add_cap( $cap ) {
		$this->caps[ $cap ]    = true;
		$this->allcaps[ $cap ] = true;
		$this->granted++;
	}

	public function remove_cap( $cap ) {
		unset( $this->caps[ $cap ], $this->allcaps[ $cap ] );
		$this->removed++;
	}
}

function jisento_cap_roles() {
	return (object) array(
		'role_objects' => array(
			'administrator' => $GLOBALS['jisento_role_admin'],
			'editor'        => $GLOBALS['jisento_role_editor'],
		),
	);
}

function wp_roles() {
	return jisento_cap_roles();
}

function wp_get_current_user() {
	return $GLOBALS['jisento_current_user'];
}

function get_users() {
	$GLOBALS['jisento_get_users_calls']++;
	return array();
}

/**
 * WordPress 6.7.1 menu access for one slug.
 * $remove_before is the bug: remove_submenu_page() during admin_menu.
 *
 * @param bool $stored_cap User passes current_user_can( 'jisento_migrate' ).
 * @param bool $remove_before Remove hidden slugs before the access check.
 * @return array<string,bool>
 */
function jisento_wp67_access( $stored_cap, $remove_before ) {
	$pages  = array( 'jisento', 'jisento-backups', 'jisento-import', 'jisento-key-send', 'jisento-key-receive', 'jisento-keys' );
	$hidden = array( 'jisento-key-send', 'jisento-key-receive', 'jisento-keys' );
	$menu   = array( array( 'Jisento Migration', 'jisento_migrate', 'jisento', 'Jisento Migration' ) );
	$sub    = array();
	$nopriv = array();
	$reg    = array( 'toplevel_page_jisento' => true );
	$hooks  = array( 'jisento' => 'jisento-migration' );
	foreach ( $pages as $slug ) {
		if ( ! $stored_cap ) {
			$nopriv['jisento'][ $slug ] = true;
			continue;
		}
		$sub['jisento'][]            = array( $slug, 'jisento_migrate', $slug, $slug );
		$reg[ 'jisento-migration_page_' . $slug ] = true;
	}
	if ( $remove_before ) {
		foreach ( $hidden as $slug ) {
			if ( empty( $sub['jisento'] ) ) {
				continue;
			}
			$sub['jisento'] = array_values(
				array_filter(
					$sub['jisento'],
					static function ( $item ) use ( $slug ) {
						return $item[2] !== $slug;
					}
				)
			);
		}
	}
	$allowed = array();
	foreach ( $pages as $slug ) {
		$parent = '';
		foreach ( $menu as $item ) {
			if ( $item[2] === $slug ) {
				$parent = $slug;
			}
		}
		if ( '' === $parent && ! empty( $sub ) ) {
			foreach ( $sub as $parent_slug => $items ) {
				foreach ( $items as $item ) {
					if ( $item[2] === $slug ) {
						$parent = $parent_slug;
					}
				}
			}
		}
		if ( isset( $nopriv[ $parent ][ $slug ] ) ) {
			$allowed[ $slug ] = false;
			continue;
		}
		$page_type = 'admin';
		if ( '' === $parent || isset( $hooks[ $slug ] ) ) {
			if ( isset( $hooks[ $slug ] ) ) {
				$page_type = 'toplevel';
			} elseif ( isset( $hooks[ $parent ] ) ) {
				$page_type = $hooks[ $parent ];
			}
		} elseif ( isset( $hooks[ $parent ] ) ) {
			$page_type = $hooks[ $parent ];
		}
		$hook = $page_type . '_page_' . $slug;
		if ( 'jisento' === $slug ) {
			$hook = 'toplevel_page_jisento';
		}
		$allowed[ $slug ] = isset( $reg[ $hook ] ) && ( $stored_cap || 'jisento' === $slug );
		if ( ! $stored_cap ) {
			$allowed[ $slug ] = false;
		}
	}
	return $allowed;
}

$admin_src  = (string) file_get_contents( dirname( __DIR__ ) . '/includes/Admin/Admin.php' );
$plugin_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/Plugin.php' );
$un_src     = (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );

if ( preg_match( "/function menu\\(\\) \\{(.*?)\\n\\t\\}/s", $admin_src, $menu_body ) ) {
	check( 'menu() does not remove hidden pages before the access check', false === strpos( $menu_body[1], 'remove_submenu_page' ) );
} else {
	check( 'menu() does not remove hidden pages before the access check', false );
}
check( 'hidden key pages are removed on admin_init', false !== strpos( $admin_src, "add_action( 'admin_init', array( \$this, 'hide_legacy_pages' ) )" ) && false !== strpos( $admin_src, "remove_submenu_page( 'jisento', 'jisento-key-send' )" ) );
check( 'boot maps jisento_migrate through the same rule', false !== strpos( $plugin_src, "'map_meta_cap'" ) && false !== strpos( $plugin_src, "'map_cap'" ) );
check( 'boot heals on admin_init', false !== strpos( $plugin_src, "'maybe_heal_on_admin'" ) );
check( 'activation still adds the capability', false !== strpos( $plugin_src, 'Capabilities::add_caps()' ) && false !== strpos( $plugin_src, 'Capabilities::heal_administrators()' ) );
check( 'uninstall removes the capability', false !== strpos( $un_src, 'Capabilities::remove_caps()' ) && false !== strpos( $un_src, 'jisento_uninstall_remove_user_caps' ) );

$with_cap_bug = jisento_wp67_access( true, true );
check( 'with the cap, removing the key page early denies jisento-key-send', empty( $with_cap_bug['jisento-key-send'] ) );
check( 'with the cap, Backup still opens when the key page was removed early', ! empty( $with_cap_bug['jisento-backups'] ) );
check( 'with the cap, Import still opens when the key page was removed early', ! empty( $with_cap_bug['jisento-import'] ) );
check( 'with the cap, the hub still opens when the key page was removed early', ! empty( $with_cap_bug['jisento'] ) );

$with_cap_fix = jisento_wp67_access( true, false );
check( 'with the cap, jisento-key-send opens when the row stays until after the check', ! empty( $with_cap_fix['jisento-key-send'] ) );
check( 'with the cap, Backup still opens after the fix', ! empty( $with_cap_fix['jisento-backups'] ) );

$no_cap = jisento_wp67_access( false, false );
check( 'without the stored cap, WordPress denies Backup too', empty( $no_cap['jisento-backups'] ) && empty( $no_cap['jisento-import'] ) && empty( $no_cap['jisento-key-send'] ) );

$GLOBALS['jisento_user_caps'] = array(
	2 => array( 'manage_options' => true ),
	3 => array( 'edit_posts' => true ),
);
check( 'map grants jisento_migrate to a manage_options user', array( 'exist' ) === Capabilities::map_cap( array( 'jisento_migrate' ), 'jisento_migrate', 2 ) );
check( 'map denies jisento_migrate without manage_options', array( 'do_not_allow' ) === Capabilities::map_cap( array( 'jisento_migrate' ), 'jisento_migrate', 3 ) );
check( 'map leaves other caps alone', array( 'edit_posts' ) === Capabilities::map_cap( array( 'edit_posts' ), 'edit_posts', 3 ) );

$GLOBALS['jisento_test_multisite'] = true;
$GLOBALS['jisento_super']          = array( 2 => false, 9 => true );
check( 'multisite site admin is not allowed', array( 'do_not_allow' ) === Capabilities::map_cap( array( 'jisento_migrate' ), 'jisento_migrate', 2 ) );
check( 'multisite super admin is allowed', array( 'exist' ) === Capabilities::map_cap( array( 'jisento_migrate' ), 'jisento_migrate', 9 ) );
$GLOBALS['jisento_test_multisite'] = false;

$GLOBALS['jisento_role_admin']  = new Jisento_Cap_Role();
$GLOBALS['jisento_role_admin']->capabilities = array( 'manage_options' => true );
$GLOBALS['jisento_role_editor'] = new Jisento_Cap_Role();
$GLOBALS['jisento_role_editor']->capabilities = array( 'edit_posts' => true );
$editor_user = new Jisento_Cap_User( array( 'edit_posts' => true ) );
$admin_user  = new Jisento_Cap_User( array( 'manage_options' => true ) );
Capabilities::$heal_users = array( $admin_user, $editor_user );
Capabilities::register();
check( 'activation grants the cap to the administrator role', $GLOBALS['jisento_role_admin']->has_cap( 'jisento_migrate' ) );
check( 'activation does not grant the cap to the editor role', ! $GLOBALS['jisento_role_editor']->has_cap( 'jisento_migrate' ) );
Capabilities::heal_administrators();
check( 'heal grants the stored cap to a manage_options user', $admin_user->has_cap( 'jisento_migrate' ) && 1 === $admin_user->granted );
check( 'heal does not grant the cap to a user without manage_options', ! $editor_user->has_cap( 'jisento_migrate' ) && 0 === $editor_user->granted );

$GLOBALS['jisento_get_users_calls'] = 0;
$GLOBALS['jisento_test_options']['jisento_plugin_version'] = 'test';
$GLOBALS['jisento_current_user'] = new Jisento_Cap_User( array( 'manage_options' => true, 'jisento_migrate' => true ) );
Capabilities::$heal_users = null;
Capabilities::maybe_heal_on_admin();
check( 'admin_init does not query users when the version matches and the cap is stored', 0 === $GLOBALS['jisento_get_users_calls'] );

$GLOBALS['jisento_current_user'] = new Jisento_Cap_User( array( 'edit_posts' => true ) );
Capabilities::maybe_heal_on_admin();
check( 'admin_init does not query users for someone without manage_options', 0 === $GLOBALS['jisento_get_users_calls'] );
check( 'that request still does not give the editor role the cap', ! $GLOBALS['jisento_role_editor']->has_cap( 'jisento_migrate' ) );

$GLOBALS['jisento_role_admin']->remove_cap( 'jisento_migrate' );
$missing = new Jisento_Cap_User( array( 'manage_options' => true ) );
$GLOBALS['jisento_current_user'] = $missing;
Capabilities::$heal_users = array( $missing, $editor_user );
Capabilities::maybe_heal_on_admin();
check( 'admin_init grants the cap when an administrator lacks it and the version already matches', $missing->has_cap( 'jisento_migrate' ) && $GLOBALS['jisento_role_admin']->has_cap( 'jisento_migrate' ) );
check( 'that heal still skips the user without manage_options', 0 === $editor_user->granted );

$GLOBALS['jisento_get_users_calls'] = 0;
$GLOBALS['jisento_test_options']['jisento_plugin_version'] = 'old';
$GLOBALS['jisento_current_user'] = new Jisento_Cap_User( array( 'edit_posts' => true ) );
Capabilities::$heal_users = array( $editor_user );
Capabilities::maybe_heal_on_admin();
check( 'a version change records the new version', 'test' === get_option( 'jisento_plugin_version' ) );
check( 'a version change does not grant the editor', ! $editor_user->has_cap( 'jisento_migrate' ) );

Capabilities::$heal_users = array( $missing, $editor_user );
$missing->add_cap( 'jisento_migrate' );
$editor_user->caps['jisento_migrate'] = true;
$editor_user->allcaps['jisento_migrate'] = true;
Capabilities::remove_caps();
check( 'uninstall removes the cap from every role', ! $GLOBALS['jisento_role_admin']->has_cap( 'jisento_migrate' ) && ! $GLOBALS['jisento_role_editor']->has_cap( 'jisento_migrate' ) );
check( 'uninstall removes a user-level cap', ! $missing->has_cap( 'jisento_migrate' ) && $missing->removed > 0 );
check( 'uninstall removes a stray user-level cap from a non-admin', ! $editor_user->has_cap( 'jisento_migrate' ) );
Capabilities::$heal_users = null;

jisento_test_finish();
