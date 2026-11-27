<?php
/**
 * Capability registration.
 *
 * @package Jisento\Migration
 */

namespace Jisento\Migration\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Capabilities {

	const CAP = 'jisento_migrate';

	/**
	 * Users passed to heal_administrators() during tests. Null in production.
	 *
	 * @var array<int,object>|null
	 */
	public static $heal_users = null;

	public static function register() {
		if ( function_exists( 'wp_roles' ) ) {
			$wp_roles = wp_roles();
			if ( is_object( $wp_roles ) && isset( $wp_roles->role_objects ) && is_array( $wp_roles->role_objects ) ) {
				foreach ( $wp_roles->role_objects as $role ) {
					self::grant_role( $role );
				}
				return;
			}
		}
		if ( function_exists( 'get_role' ) ) {
			self::grant_role( get_role( 'administrator' ) );
		}
	}

	/**
	 * Add the cap to one role that already has manage_options.
	 *
	 * @param object|null $role Role object.
	 */
	private static function grant_role( $role ) {
		if ( ! is_object( $role ) || ! method_exists( $role, 'has_cap' ) || ! method_exists( $role, 'add_cap' ) ) {
			return;
		}
		if ( ! $role->has_cap( 'manage_options' ) || $role->has_cap( self::CAP ) ) {
			return;
		}
		$role->add_cap( self::CAP );
	}

	public static function add_caps() {
		self::register();
	}

	/**
	 * Give jisento_migrate to every user who can manage_options and does not have it yet.
	 * Never grants the cap to a user without manage_options. Does not change who may start a job.
	 */
	public static function heal_administrators() {
		self::register();
		foreach ( self::heal_user_objects() as $user ) {
			if ( ! is_object( $user ) || ! method_exists( $user, 'has_cap' ) || ! method_exists( $user, 'add_cap' ) ) {
				continue;
			}
			if ( ! $user->has_cap( 'manage_options' ) || self::has_stored_cap( $user, self::CAP ) ) {
				continue;
			}
			$user->add_cap( self::CAP );
		}
	}

	/**
	 * Run the heal after a plugin update. Reactivation always calls heal_administrators() itself.
	 */
	public static function maybe_heal_on_update() {
		$seen = function_exists( 'get_option' ) ? (string) get_option( 'jisento_plugin_version', '' ) : '';
		$version = defined( 'JISENTO_MIGRATION_VERSION' ) ? (string) JISENTO_MIGRATION_VERSION : '';
		if ( '' === $version || $seen === $version ) {
			return;
		}
		self::heal_administrators();
		if ( function_exists( 'update_option' ) ) {
			update_option( 'jisento_plugin_version', $version, false );
		}
	}

	/**
	 * Heal on admin_init when the stored version changed, or when this administrator
	 * has manage_options but the cap was never stored. Returns immediately otherwise.
	 * Does not query users on that cheap path.
	 */
	public static function maybe_heal_on_admin() {
		$version         = defined( 'JISENTO_MIGRATION_VERSION' ) ? (string) JISENTO_MIGRATION_VERSION : '';
		$seen            = function_exists( 'get_option' ) ? (string) get_option( 'jisento_plugin_version', '' ) : '';
		$version_differs = ( '' !== $version && $seen !== $version );
		$admin_lacks     = self::current_admin_lacks_stored_cap();
		if ( ! $version_differs && ! $admin_lacks ) {
			return;
		}
		self::heal_administrators();
		if ( $version_differs && function_exists( 'update_option' ) ) {
			update_option( 'jisento_plugin_version', $version, false );
		}
	}

	/**
	 * WordPress menu and admin-page checks call current_user_can( 'jisento_migrate' ).
	 * Map that cap onto the same rule as current_user_can(): manage_options, or a
	 * multisite super admin. Never calls current_user_can() for this cap.
	 *
	 * @param string[] $caps    Required primitive caps.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User ID.
	 * @param mixed[]  $args    Extra arguments.
	 * @return string[]
	 */
	public static function map_cap( $caps, $cap, $user_id, $args = array() ) {
		unset( $args );
		if ( self::CAP !== $cap ) {
			return $caps;
		}
		return self::user_is_allowed( (int) $user_id ) ? array( 'exist' ) : array( 'do_not_allow' );
	}

	/**
	 * True when this user may run migrations. Single site: manage_options.
	 * Multisite: super admin only.
	 *
	 * @param int $user_id User ID. 0 is the current user when user_can() is unavailable.
	 * @return bool
	 */
	public static function user_is_allowed( $user_id ) {
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			if ( ! function_exists( 'is_super_admin' ) ) {
				return false;
			}
			return $user_id > 0 ? is_super_admin( $user_id ) : is_super_admin();
		}
		if ( $user_id > 0 && function_exists( 'user_can' ) ) {
			return user_can( $user_id, 'manage_options' );
		}
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Drop jisento_migrate from every role and from user meta that stores it.
	 */
	public static function remove_caps() {
		if ( function_exists( 'wp_roles' ) ) {
			$wp_roles = wp_roles();
			if ( is_object( $wp_roles ) && isset( $wp_roles->role_objects ) && is_array( $wp_roles->role_objects ) ) {
				foreach ( $wp_roles->role_objects as $role ) {
					if ( is_object( $role ) && method_exists( $role, 'has_cap' ) && method_exists( $role, 'remove_cap' ) && $role->has_cap( self::CAP ) ) {
						$role->remove_cap( self::CAP );
					}
				}
			}
		}
		foreach ( self::users_with_stored_cap() as $user ) {
			if ( is_object( $user ) && method_exists( $user, 'remove_cap' ) ) {
				$user->remove_cap( self::CAP );
			}
		}
	}

	/**
	 * @return array<int,object>
	 */
	private static function heal_user_objects() {
		if ( is_array( self::$heal_users ) ) {
			return self::$heal_users;
		}
		if ( ! function_exists( 'get_users' ) || ! function_exists( 'get_userdata' ) ) {
			return array();
		}
		$ids = get_users(
			array(
				'capability' => 'manage_options',
				'fields'     => 'ID',
				'number'     => -1,
			)
		);
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$users = array();
		foreach ( $ids as $id ) {
			$user = get_userdata( (int) $id );
			if ( $user ) {
				$users[] = $user;
			}
		}
		return $users;
	}

	/**
	 * Stored cap only. allcaps includes the role grant and is not affected by map_meta_cap.
	 *
	 * @param object $user User.
	 * @param string $cap  Capability.
	 * @return bool
	 */
	private static function has_stored_cap( $user, $cap ) {
		if ( ! is_object( $user ) ) {
			return false;
		}
		if ( isset( $user->allcaps ) && is_array( $user->allcaps ) ) {
			return ! empty( $user->allcaps[ $cap ] );
		}
		if ( isset( $user->caps ) && is_array( $user->caps ) ) {
			return ! empty( $user->caps[ $cap ] );
		}
		return method_exists( $user, 'has_cap' ) && $user->has_cap( $cap );
	}

	/**
	 * @return bool
	 */
	private static function current_admin_lacks_stored_cap() {
		if ( ! function_exists( 'wp_get_current_user' ) ) {
			return false;
		}
		$user = wp_get_current_user();
		if ( ! self::has_stored_cap( $user, 'manage_options' ) ) {
			return false;
		}
		return ! self::has_stored_cap( $user, self::CAP );
	}

	/**
	 * @return array<int,object>
	 */
	private static function users_with_stored_cap() {
		if ( is_array( self::$heal_users ) ) {
			$out = array();
			foreach ( self::$heal_users as $user ) {
				if ( self::has_stored_cap( $user, self::CAP ) ) {
					$out[] = $user;
				}
			}
			return $out;
		}
		return array();
	}

	public static function current_user_can() {
		// On multisite, a site administrator has manage_options but must not be able to replace network tables.
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			return function_exists( 'is_super_admin' ) && is_super_admin();
		}
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}
}
