<?php
/**
 * Uninstall cleanup.
 *
 * Always removed: role and user capabilities, cron hooks whose names start
 * with jisento_, and the mu-plugin guard (wp-content/mu-plugins/jisento-live-url.php
 * and its tmp/json files). User data is kept: options, custom tables, transients,
 * uploads/jisento-* folders, and other user meta.
 *
 * With "Delete backups on uninstall" on, also removed: custom tables, options
 * whose names start with jisento_, jisento_ transients, user meta whose keys
 * start with jisento_, and every uploads/jisento-* directory (storage suffix,
 * job tokens, live-url.json). Paths are deleted only when realpath stays inside
 * wp-content/uploads or wp-content/mu-plugins.
 *
 * Replacing the plugin zip without deactivating does not run this file.
 * The next request still upgrades storage and heals a missing capability.
 *
 * @package Jisento\Migration
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- Uninstall runs without WP_Filesystem / plugin bootstrap.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Run uninstall cleanup in function scope so no unprefixed globals are created.
 */
function jisento_uninstall() {
	$jisento_settings       = get_option( 'jisento_settings', array() );
	$jisento_delete_backups = is_array( $jisento_settings ) && ! empty( $jisento_settings['delete_backups_on_uninstall'] );

	jisento_uninstall_clear_cron();

	if ( $jisento_delete_backups ) {
		jisento_uninstall_delete_data();
	}

	jisento_uninstall_remove_mu();

	$jisento_caps_file = dirname( __FILE__ ) . '/includes/Security/Capabilities.php';
	if ( is_readable( $jisento_caps_file ) ) {
		require_once $jisento_caps_file;
		if ( class_exists( 'Jisento\\Migration\\Security\\Capabilities' ) ) {
			\Jisento\Migration\Security\Capabilities::remove_caps();
		}
	}
	jisento_uninstall_remove_user_caps();
}

/**
 * Drop scheduled hooks that belong to this plugin.
 */
function jisento_uninstall_clear_cron() {
	wp_clear_scheduled_hook( 'jisento_maintenance' );
	wp_clear_scheduled_hook( 'jisento_job_tick' );
	if ( ! function_exists( '_get_cron_array' ) ) {
		return;
	}
	$jisento_cron = _get_cron_array();
	if ( ! is_array( $jisento_cron ) ) {
		return;
	}
	foreach ( $jisento_cron as $jisento_hooks ) {
		if ( ! is_array( $jisento_hooks ) ) {
			continue;
		}
		foreach ( array_keys( $jisento_hooks ) as $jisento_hook ) {
			if ( is_string( $jisento_hook ) && 0 === strpos( $jisento_hook, 'jisento_' ) ) {
				wp_clear_scheduled_hook( $jisento_hook );
			}
		}
	}
}

/**
 * Delete tables, options, transients, jisento_ user meta, and uploads/jisento-*.
 */
function jisento_uninstall_delete_data() {
	global $wpdb;

	$jisento_tables = array(
		$wpdb->prefix . 'jisento_jobs',
		$wpdb->prefix . 'jisento_logs',
		$wpdb->prefix . 'jisento_keys',
		$wpdb->prefix . 'jisento_sessions',
		$wpdb->prefix . 'jisento_packages',
		$wpdb->prefix . 'jisento_locks',
	);
	foreach ( $jisento_tables as $jisento_table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct drop table; no WordPress API for this export, restore, or job query, and a cached result would be stale
		$wpdb->query( "DROP TABLE IF EXISTS {$jisento_table}" );
	}

	delete_option( 'jisento_settings' );
	delete_option( 'jisento_db_version' );
	delete_option( 'jisento_storage_suffix' );
	delete_option( 'jisento_plugin_version' );

	if ( isset( $wpdb->options ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'esc_like' ) ) {
		$jisento_option_like = $wpdb->esc_like( 'jisento_' ) . '%';
		$jisento_transients  = array(
			$wpdb->esc_like( '_transient_jisento_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_jisento_' ) . '%',
			$wpdb->esc_like( '_site_transient_jisento_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_jisento_' ) . '%',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $jisento_option_like ) );
		foreach ( $jisento_transients as $jisento_like ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $jisento_like ) );
		}
	}

	if ( isset( $wpdb->usermeta ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'esc_like' ) ) {
		$jisento_meta_like = array(
			$wpdb->esc_like( 'jisento_' ) . '%',
			$wpdb->esc_like( $wpdb->prefix . 'jisento_' ) . '%',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $jisento_meta_like[0], $jisento_meta_like[1] ) );
	}

	jisento_uninstall_delete_storage();
}

/**
 * Delete uploads/jisento-* directories. Never follows a path outside uploads.
 */
function jisento_uninstall_delete_storage() {
	if ( ! function_exists( 'wp_upload_dir' ) ) {
		return;
	}
	$jisento_uploads = wp_upload_dir( null, false );
	if ( empty( $jisento_uploads['basedir'] ) ) {
		return;
	}
	$jisento_root = rtrim( str_replace( '\\', '/', (string) $jisento_uploads['basedir'] ), '/' );
	$jisento_hits = glob( $jisento_root . '/jisento-*' );
	if ( ! is_array( $jisento_hits ) ) {
		return;
	}
	foreach ( $jisento_hits as $jisento_hit ) {
		if ( is_link( $jisento_hit ) ) {
			$jisento_parent = realpath( dirname( $jisento_hit ) );
			if ( jisento_uninstall_contained( $jisento_parent, $jisento_root ) || rtrim( str_replace( '\\', '/', (string) $jisento_parent ), '/' ) === $jisento_root ) {
				@unlink( $jisento_hit );
			}
			continue;
		}
		if ( is_dir( $jisento_hit ) ) {
			jisento_uninstall_delete_tree( $jisento_hit, $jisento_root );
		}
	}
}

/**
 * Remove the live-URL mu-plugin and its temporary files.
 */
function jisento_uninstall_remove_mu() {
	if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
		return;
	}
	$jisento_mu = rtrim( str_replace( '\\', '/', (string) WPMU_PLUGIN_DIR ), '/' );
	if ( '' === $jisento_mu || ! is_dir( $jisento_mu ) ) {
		return;
	}
	$jisento_names = array( 'jisento-live-url.php', 'jisento-live-url.json', 'jisento-live-url.php.jisento-tmp' );
	$jisento_extra = glob( $jisento_mu . '/jisento-live-url.php*' );
	if ( is_array( $jisento_extra ) ) {
		foreach ( $jisento_extra as $jisento_file ) {
			$jisento_names[] = basename( $jisento_file );
		}
	}
	foreach ( array_unique( $jisento_names ) as $jisento_name ) {
		$jisento_allowed = is_string( $jisento_name ) && ( 0 === strpos( $jisento_name, 'jisento-live-url.php' ) || 'jisento-live-url.json' === $jisento_name );
		if ( ! $jisento_allowed ) {
			continue;
		}
		$jisento_path = $jisento_mu . '/' . $jisento_name;
		if ( ! is_file( $jisento_path ) && ! is_link( $jisento_path ) ) {
			continue;
		}
		$jisento_parent = realpath( dirname( $jisento_path ) );
		$jisento_mu_real = realpath( $jisento_mu );
		if ( false === $jisento_parent || false === $jisento_mu_real ) {
			continue;
		}
		if ( rtrim( str_replace( '\\', '/', $jisento_parent ), '/' ) !== rtrim( str_replace( '\\', '/', $jisento_mu_real ), '/' ) ) {
			continue;
		}
		@unlink( $jisento_path );
	}
}

/**
 * @param string $dir  Directory to remove.
 * @param string $root Allowed parent. The root itself is never removed.
 */
function jisento_uninstall_delete_tree( $dir, $root ) {
	$jisento_real = jisento_uninstall_contained( $dir, $root );
	if ( '' === $jisento_real || ! is_dir( $jisento_real ) ) {
		return;
	}
	$jisento_items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $jisento_real, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $jisento_items as $jisento_item ) {
		$jisento_path = $jisento_item->getPathname();
		if ( $jisento_item->isLink() ) {
			$jisento_link_parent = realpath( dirname( $jisento_path ) );
			if ( jisento_uninstall_contained( $jisento_link_parent, $root ) || rtrim( str_replace( '\\', '/', (string) $jisento_link_parent ), '/' ) === rtrim( str_replace( '\\', '/', (string) realpath( $root ) ), '/' ) ) {
				@unlink( $jisento_path );
			}
			continue;
		}
		if ( '' === jisento_uninstall_contained( $jisento_path, $root ) && ! $jisento_item->isDir() ) {
			continue;
		}
		if ( $jisento_item->isDir() ) {
			if ( '' !== jisento_uninstall_contained( $jisento_path, $root ) ) {
				@rmdir( $jisento_path );
			}
		} else {
			@unlink( $jisento_path );
		}
	}
	if ( '' !== jisento_uninstall_contained( $jisento_real, $root ) ) {
		@rmdir( $jisento_real );
	}
}

/**
 * Real path of $path when it is strictly inside $root.
 *
 * @param string $path Candidate file or directory.
 * @param string $root Allowed directory.
 * @return string
 */
function jisento_uninstall_contained( $path, $root ) {
	$jisento_root = realpath( $root );
	$jisento_path = realpath( $path );
	if ( false === $jisento_root || false === $jisento_path ) {
		return '';
	}
	$jisento_root = rtrim( str_replace( '\\', '/', $jisento_root ), '/' );
	$jisento_path = rtrim( str_replace( '\\', '/', $jisento_path ), '/' );
	if ( $jisento_path === $jisento_root ) {
		return '';
	}
	if ( 0 !== strpos( $jisento_path . '/', $jisento_root . '/' ) ) {
		return '';
	}
	return $jisento_path;
}

/**
 * Remove a user-level jisento_migrate grant. Role caps are already gone, so has_cap
 * here is the stored user meta value and not the manage_options map.
 */
function jisento_uninstall_remove_user_caps() {
	if ( ! function_exists( 'get_users' ) || ! function_exists( 'get_userdata' ) ) {
		return;
	}
	$jisento_ids = get_users(
		array(
			'fields' => 'ID',
			'number' => -1,
		)
	);
	foreach ( (array) $jisento_ids as $jisento_id ) {
		$jisento_user = get_userdata( (int) $jisento_id );
		if ( ! is_object( $jisento_user ) || ! method_exists( $jisento_user, 'has_cap' ) || ! method_exists( $jisento_user, 'remove_cap' ) ) {
			continue;
		}
		if ( $jisento_user->has_cap( 'jisento_migrate' ) ) {
			$jisento_user->remove_cap( 'jisento_migrate' );
		}
	}
}

if ( ! defined( 'JISENTO_UNINSTALL_TEST' ) ) {
	jisento_uninstall();
}
