<?php
/**
 * WordPress admin screens.
 *
 * @package Jisento\Migration
 */

namespace Jisento\Migration\Admin;

use Jisento\Migration\Plugin;
use Jisento\Migration\Security\Capabilities;
use Jisento\Migration\Security\Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Large migration package streams cannot use WP_Filesystem.


class Admin {

	const DOWNLOAD_CHUNK = 1048576;

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		// menu.php checks access at the end of admin_menu. Hiding the legacy
		// items here would make WordPress look up the wrong hook and deny the URL.
		add_action( 'admin_init', array( $this, 'hide_legacy_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_jisento_download', array( $this, 'download' ) );
		add_action( 'admin_post_jisento_log', array( $this, 'download_log' ) );
		add_filter( 'plugin_action_links_' . JISENTO_BASENAME, array( $this, 'action_links' ) );
	}

	public function menu() {
		$cap = Capabilities::CAP;
		add_menu_page(
			__( 'Jisento Migration', 'jisento-migration' ),
			__( 'Jisento Migration', 'jisento-migration' ),
			$cap,
			'jisento',
			array( $this, 'page_migration' ),
			$this->menu_icon_data_uri(),
			58
		);
		// Page title is the main screen title. Menu title stays "Migration" so WordPress
		// does not repeat the long top-level label as the first submenu item.
		add_submenu_page( 'jisento', __( 'Jisento Migration', 'jisento-migration' ), __( 'Migration', 'jisento-migration' ), $cap, 'jisento', array( $this, 'page_migration' ) );
		add_submenu_page( 'jisento', __( 'Backups', 'jisento-migration' ), __( 'Backups', 'jisento-migration' ), $cap, 'jisento-backups', array( $this, 'page_backups' ) );
		add_submenu_page( 'jisento', __( 'Import', 'jisento-migration' ), __( 'Import', 'jisento-migration' ), $cap, 'jisento-import', array( $this, 'page_import' ) );
		// Registered so old URLs keep their capability check, then removed from the menu.
		// The hub cards open these flows in place. The callbacks redirect to that panel.
		add_submenu_page( 'jisento', __( 'Migrate using key', 'jisento-migration' ), __( 'Migrate using key', 'jisento-migration' ), $cap, 'jisento-key-send', array( $this, 'page_key_send' ) );
		add_submenu_page( 'jisento', __( 'Receive from key', 'jisento-migration' ), __( 'Receive from key', 'jisento-migration' ), $cap, 'jisento-key-receive', array( $this, 'page_key_receive' ) );
		add_submenu_page( 'jisento', __( 'Migration Keys', 'jisento-migration' ), __( 'Migration Keys', 'jisento-migration' ), $cap, 'jisento-keys', array( $this, 'page_keys' ) );
		add_submenu_page( 'jisento', __( 'Settings', 'jisento-migration' ), __( 'Settings', 'jisento-migration' ), $cap, 'jisento-settings', array( $this, 'page_settings' ) );
		add_submenu_page( 'jisento', __( 'Logs', 'jisento-migration' ), __( 'Logs', 'jisento-migration' ), $cap, 'jisento-logs', array( $this, 'page_logs' ) );
	}

	/**
	 * Hide the old key screens after WordPress has allowed the URL.
	 *
	 * remove_submenu_page() only drops the visible row. It must run on admin_init,
	 * which is after menu.php's access check. Doing it inside menu() leaves the
	 * registered hook as jisento-migration_page_{slug} while the access check
	 * looks up admin_page_{slug} and dies with "Sorry, you are not allowed to
	 * access this page." Backup and Import stay in the menu, so they still open.
	 */
	public function hide_legacy_pages() {
		remove_submenu_page( 'jisento', 'jisento-keys' );
		remove_submenu_page( 'jisento', 'jisento-key-send' );
		remove_submenu_page( 'jisento', 'jisento-key-receive' );
	}

	/**
	 * Version string for an admin asset: the plugin version plus the file's modified time, so a changed
	 * file is never served from a browser or CDN cache that still holds the same plugin version.
	 *
	 * @param string $relative Path inside the plugin folder, e.g. admin/js/admin.js.
	 * @return string
	 */
	private static function asset_version( $relative ) {
		$file  = JISENTO_PATH . $relative;
		$mtime = is_readable( $file ) ? (int) filemtime( $file ) : 0;
		return $mtime ? JISENTO_MIGRATION_VERSION . '.' . $mtime : JISENTO_MIGRATION_VERSION;
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'jisento' ) ) {
			return;
		}
		wp_enqueue_style( 'jisento-admin', JISENTO_URL . 'admin/css/admin.css', array(), self::asset_version( 'admin/css/admin.css' ) );
		wp_enqueue_script( 'jisento-file-picker', JISENTO_URL . 'admin/js/file-picker.js', array(), self::asset_version( 'admin/js/file-picker.js' ), true );
		wp_enqueue_script( 'jisento-admin', JISENTO_URL . 'admin/js/admin.js', array( 'jisento-file-picker' ), self::asset_version( 'admin/js/admin.js' ), true );
		wp_localize_script(
			'jisento-admin',
			'jisento_admin',
			array(
				'root'     => esc_url_raw( rest_url( 'jisento/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'home'     => home_url(),
				'site'     => site_url(),
				'loginUrl' => wp_login_url( admin_url( 'admin.php?page=jisento-import' ) ),
				'i18n'     => array(
					'export_running'    => __( 'Export in Progress', 'jisento-migration' ),
					'export_complete'   => __( 'Export Completed', 'jisento-migration' ),
					'export_failed'     => __( 'Export Failed', 'jisento-migration' ),
					'export_paused'     => __( 'Export Paused', 'jisento-migration' ),
					'export_resume'     => __( 'Resume Export', 'jisento-migration' ),
					'export_cancel'     => __( 'Cancel Export', 'jisento-migration' ),
					'export_report'     => __( 'View Export Log', 'jisento-migration' ),
					'running'           => __( 'Migration in Progress', 'jisento-migration' ),
					'complete'          => __( 'Migration Completed Successfully', 'jisento-migration' ),
					'failed'            => __( 'Migration Failed', 'jisento-migration' ),
					'paused'            => __( 'Migration Interrupted', 'jisento-migration' ),
					'resume'            => __( 'Resume Migration', 'jisento-migration' ),
					'cancel'            => __( 'Cancel Migration', 'jisento-migration' ),
					'report'            => __( 'View Migration Report', 'jisento-migration' ),
					'import_running'    => __( 'Import in Progress', 'jisento-migration' ),
					'import_complete'   => __( 'Import Completed', 'jisento-migration' ),
					'import_failed'     => __( 'Import Failed', 'jisento-migration' ),
					'import_paused'     => __( 'Import Paused', 'jisento-migration' ),
					'import_resume'     => __( 'Resume Import', 'jisento-migration' ),
					'import_cancel'     => __( 'Cancel Import', 'jisento-migration' ),
					'import_report'     => __( 'View Import Log', 'jisento-migration' ),
					'stages'            => array(
						'created'            => __( 'Preparing website', 'jisento-migration' ),
						'preparing'          => __( 'Preparing website', 'jisento-migration' ),
						'exporting_database' => __( 'Exporting database', 'jisento-migration' ),
						'exporting_files'    => __( 'Exporting wp-content', 'jisento-migration' ),
						'packaging'          => __( 'Adding files to package', 'jisento-migration' ),
						'validating'         => __( 'Validating package', 'jisento-migration' ),
						'compatibility'      => __( 'Compatibility check', 'jisento-migration' ),
						'safety_backup'      => __( 'Creating safety backup', 'jisento-migration' ),
						'extracting'         => __( 'Extracting package', 'jisento-migration' ),
						'importing_database' => __( 'Restoring database', 'jisento-migration' ),
						'importing_files'    => __( 'Restoring files', 'jisento-migration' ),
						'replacing_urls'     => __( 'Updating URLs', 'jisento-migration' ),
						'uploading'          => __( 'Transferring package', 'jisento-migration' ),
						'finalizing'         => __( 'Finalizing', 'jisento-migration' ),
						'completed'          => __( 'Backup completed', 'jisento-migration' ),
						'failed'             => __( 'Failed', 'jisento-migration' ),
						'cancelled'          => __( 'Cancelled', 'jisento-migration' ),
						'paused'             => __( 'Paused', 'jisento-migration' ),
					),
				),
			)
		);
		// Progress polling uses the job token after Replace swaps users; hide the session-expired modal.
		wp_add_inline_script(
			'jisento-admin',
			'document.addEventListener("DOMContentLoaded",function(){if(window.jQuery){jQuery(document).off("heartbeat-tick.wp-auth-check");jQuery(document).off("heartbeat-send.wp-auth-check");}});',
			'before'
		);
		wp_dequeue_style( 'wp-auth-check' );
	}

	/**
	 * Base64 SVG data URI for the admin menu (filled black paths for svg-painter).
	 *
	 * @return string
	 */
	private function menu_icon_data_uri() {
		$path = JISENTO_PATH . 'assets/icons/menu-icon.svg';
		if ( ! is_readable( $path ) ) {
			return 'dashicons-migrate';
		}
		$svg = (string) file_get_contents( $path );
		$svg = preg_replace( '/<!--.*?-->/s', '', $svg );
		$svg = trim( preg_replace( '/\s+/', ' ', $svg ) );
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	public function page_migration() {
		$this->render( 'migration' );
	}

	public function page_backups() {
		$this->render( 'backups' );
	}

	public function page_import() {
		$this->render( 'import' );
	}

	public function page_key_send() {
		$this->redirect_to_hub( 'migrate-key' );
	}

	public function page_key_receive() {
		$this->redirect_to_hub( 'receive' );
	}

	/**
	 * Send an old key-screen URL to the hub with that panel open.
	 *
	 * The submenu entry is hidden, but WordPress still enforces $cap before this runs.
	 *
	 * @param string $action Hub panel id: migrate-key or receive.
	 */
	private function redirect_to_hub( $action ) {
		if ( ! Capabilities::current_user_can() ) {
			\Jisento\Migration\Security\Job_Continuation::log_denial( 'admin', array( 'capability' ) );
			wp_die( \esc_html( \Jisento\Migration\Security\Guard::denial_message( array( 'capability' ) ) ) );
		}
		$allowed = array( 'export', 'migrate-key', 'import', 'receive' );
		if ( ! in_array( $action, $allowed, true ) ) {
			$action = '';
		}
		$url = admin_url( 'admin.php?page=jisento' );
		if ( '' !== $action ) {
			$url = add_query_arg( 'action', $action, $url );
		}
		if ( ! headers_sent() ) {
			wp_safe_redirect( $url );
			exit;
		}
		echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Continue to Migration', 'jisento-migration' ) . '</a></p>';
	}

	public function page_keys() {
		$this->render( 'keys' );
	}

	public function page_settings() {
		$jisento_settings = Plugin::instance()->settings->all();
		$this->render( 'settings', array( 'jisento_settings' => $jisento_settings ) );
	}

	public function page_logs() {
		$jisento_history = $this->migration_history( 50 );
		$this->render( 'logs', array( 'jisento_history' => $jisento_history ) );
	}

	/**
	 * Build Migration history rows for the Logs screen.
	 *
	 * @param int $limit Max jobs.
	 * @return array<int,array<string,mixed>>
	 */
	private function migration_history( $limit = 50 ) {
		$jobs = Plugin::instance()->jobs->list_recent( max( 1, (int) $limit ) );
		$out  = array();
		foreach ( (array) $jobs as $job ) {
			$full = Plugin::instance()->jobs->get( $job->job_id );
			$state = ( $full && is_array( $full->state ) ) ? $full->state : array();
			$opts  = isset( $state['options'] ) && is_array( $state['options'] ) ? $state['options'] : array();
			$type  = (string) $job->type;
			$mode  = isset( $opts['destination_mode'] ) ? (string) $opts['destination_mode'] : '';
			if ( 'export' === $type ) {
				$type_label = __( 'Export', 'jisento-migration' );
			} elseif ( 'receive' === $type ) {
				$type_label = __( 'Key transfer', 'jisento-migration' );
			} elseif ( 'import' === $type && 'replace' === $mode ) {
				$type_label = __( 'Import replace', 'jisento-migration' );
			} elseif ( 'import' === $type && 'preserve' === $mode ) {
				$type_label = __( 'Import preserve', 'jisento-migration' );
			} elseif ( 'import' === $type ) {
				$type_label = __( 'Import', 'jisento-migration' );
			} else {
				$type_label = ucfirst( $type );
			}

			$status = (string) $job->status;
			$result_map = array(
				'completed' => __( 'Completed', 'jisento-migration' ),
				'failed'    => __( 'Failed', 'jisento-migration' ),
				'cancelled' => __( 'Cancelled', 'jisento-migration' ),
				'paused'    => __( 'Paused', 'jisento-migration' ),
				'running'   => __( 'Running', 'jisento-migration' ),
				'created'   => __( 'Created', 'jisento-migration' ),
				'preparing' => __( 'Preparing', 'jisento-migration' ),
			);
			$result = isset( $result_map[ $status ] ) ? $result_map[ $status ] : $status;

			$created = strtotime( (string) $job->created_at );
			$updated = strtotime( (string) $job->updated_at );
			$seconds = ( $created && $updated && $updated >= $created ) ? ( $updated - $created ) : 0;
			if ( $seconds < 60 ) {
				$duration = sprintf(
					/* translators: %d: seconds */
					_n( '%d second', '%d seconds', $seconds, 'jisento-migration' ),
					$seconds
				);
			} elseif ( $seconds < 3600 ) {
				$mins = (int) round( $seconds / 60 );
				$duration = sprintf(
					/* translators: %d: minutes */
					_n( '%d minute', '%d minutes', $mins, 'jisento-migration' ),
					$mins
				);
			} else {
				$hours = (int) floor( $seconds / 3600 );
				$mins  = (int) round( ( $seconds % 3600 ) / 60 );
				$duration = sprintf(
					/* translators: 1: hours, 2: minutes */
					__( '%1$d h %2$d min', 'jisento-migration' ),
					$hours,
					$mins
				);
			}

			$lines = array();
			if ( ! empty( $state['timings'] ) && is_array( $state['timings'] ) ) {
				$lines = \Jisento\Migration\Core\Timings::readable_list( $state['timings'] );
			}
			if ( in_array( $status, array( 'failed', 'cancelled' ), true ) ) {
				$summary = (string) ( $job->error_summary ? $job->error_summary : '' );
				if ( $summary ) {
					$lines[] = $summary;
				} elseif ( ! empty( $job->stage ) ) {
					$lines[] = sprintf(
						/* translators: %s: stage slug */
						__( 'Stopped during: %s', 'jisento-migration' ),
						(string) $job->stage
					);
				}
			}

			$log_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=jisento_log&migration_id=' . rawurlencode( (string) $job->job_id ) ),
				'jisento_log'
			);

			$out[] = array(
				'job_id'        => (string) $job->job_id,
				'date'          => (string) $job->created_at,
				'type_label'    => $type_label,
				'result'        => $result,
				'duration'      => $duration,
				'details_lines' => $lines,
				'log_url'       => $log_url,
			);
		}
		return $out;
	}

	private function render( $view, array $data = array() ) {
		if ( ! Capabilities::current_user_can() ) {
			\Jisento\Migration\Security\Job_Continuation::log_denial( 'admin', array( 'capability' ) );
			wp_die( \esc_html( \Jisento\Migration\Security\Guard::denial_message( array( 'capability' ) ) ) );
		}
		extract( $data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		include JISENTO_PATH . 'admin/views/layout-start.php';
		include JISENTO_PATH . 'admin/views/' . $view . '.php';
		include JISENTO_PATH . 'admin/views/layout-end.php';
	}

	public function action_links( $links ) {
		$url     = admin_url( 'admin.php?page=jisento' );
		$links[] = '<a href="' . esc_url( $url ) . '">' . \esc_html__( 'Open', 'jisento-migration' ) . '</a>';
		return $links;
	}

	public function download() {
		if ( ! Capabilities::current_user_can() ) {
			wp_die( \esc_html__( 'Forbidden', 'jisento-migration' ), 403 );
		}
		check_admin_referer( 'jisento_download' );

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( function_exists( 'session_status' ) && PHP_SESSION_ACTIVE === session_status() ) {
			session_write_close();
		}

		$plugin   = Plugin::instance();
		$registry = new \Jisento\Migration\Package\Package_Registry();
		$id       = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$file     = isset( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : '';
		$path     = '';
		$filename = 'backup.jisento';
		$key      = '';

		if ( $id ) {
			$row = $registry->get( $id );
			if ( $row ) {
				$key      = $row->storage_key;
				$filename = $row->filename;
				$resolved = $plugin->storage->resolve( $key );
				$path     = $resolved ? $resolved['path'] : $plugin->storage->get_path( $key );
			}
		}

		if ( ! $path && $file ) {
			$safe = Guard::sanitize_archive_path( $file );
			if ( ! is_wp_error( $safe ) ) {
				$resolved = $plugin->storage->resolve( $safe );
				if ( $resolved ) {
					$path     = $resolved['path'];
					$key      = $resolved['key'];
					$filename = basename( $path );
				}
			}
		}

		$check = $registry->verify_file( $path );
		if ( empty( $check['ok'] ) ) {
			wp_die( \esc_html( $check['reason'] ? $check['reason'] : __( 'Backup unavailable', 'jisento-migration' ) ) );
		}

		$size   = (int) $check['size'];
		$range  = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		// A strong ETag and Last-Modified let a browser resume an interrupted download of a large
		// package with a Range request instead of leaving a cut-off file.
		$mtime         = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$etag          = self::download_etag( $size, $mtime, basename( $path ) );
		$last_modified = gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT';
		$if_range      = isset( $_SERVER['HTTP_IF_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_RANGE'] ) ) : '';
		if ( '' !== $range && ! self::if_range_matches( $if_range, $etag, $last_modified ) ) {
			$range = ''; // The file changed since the first request: send all of it.
		}
		$parsed = self::parse_byte_range( $range, $size );
		if ( is_wp_error( $parsed ) ) {
			status_header( 416 );
			nocache_headers();
			header( 'Accept-Ranges: bytes' );
			header( 'Content-Range: bytes */' . $size );
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
			header( 'X-Accel-Buffering: no' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Cache-Control: no-store, no-cache, must-revalidate' );
			exit;
		}

		$start   = $parsed['start'];
		$end     = $parsed['end'];
		$length  = $end - $start + 1;
		$partial = ! empty( $parsed['partial'] );

		nocache_headers();
		if ( $partial ) {
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Transfer-Encoding: binary' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . $length );
		header( 'Accept-Ranges: bytes' );
		header( 'ETag: ' . $etag );
		header( 'Last-Modified: ' . $last_modified );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'X-Accel-Buffering: no' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );

		$fp = fopen( $path, 'rb' );
		if ( ! $fp ) {
			wp_die( \esc_html__( 'Unable to read the package file.', 'jisento-migration' ) );
		}
		self::stream_file_range( $fp, $start, $length );
		fclose( $fp );
		exit;
	}

	/**
	 * Strong ETag for a package download. Changes when the file size or time changes.
	 *
	 * @param int    $size  File size in bytes.
	 * @param int    $mtime Modified time.
	 * @param string $name  File name.
	 * @return string Quoted ETag.
	 */
	public static function download_etag( $size, $mtime, $name ) {
		return '"' . md5( (int) $size . '-' . (int) $mtime . '-' . (string) $name ) . '"';
	}

	/**
	 * Whether a Range request may be answered with a partial response. With no If-Range
	 * header it may. With one, it must match the current ETag or Last-Modified exactly.
	 *
	 * @param string $if_range      If-Range header, or ''.
	 * @param string $etag          Current ETag (quoted).
	 * @param string $last_modified Current Last-Modified value.
	 * @return bool
	 */
	public static function if_range_matches( $if_range, $etag, $last_modified ) {
		$if_range = trim( (string) $if_range );
		if ( '' === $if_range ) {
			return true;
		}
		return $if_range === (string) $etag || $if_range === (string) $last_modified;
	}

	/**
	 * Parse a single HTTP Range request for a download.
	 *
	 * @param string $header Raw Range header (e.g. "bytes=100-199"), or empty for the whole file.
	 * @param int    $size   File size in bytes.
	 * @return array{start:int,end:int,partial:bool}|\WP_Error
	 */
	public static function parse_byte_range( $header, $size ) {
		$size = (int) $size;
		if ( $size <= 0 ) {
			return new \WP_Error( 'jisento_range', \esc_html( 'empty' ));
		}
		$header = trim( (string) $header );
		if ( '' === $header ) {
			return array(
				'start'   => 0,
				'end'     => $size - 1,
				'partial' => false,
			);
		}
		// Reject multi-range and non-bytes units.
		if ( ! preg_match( '/^bytes=\s*(\d*)\s*-\s*(\d*)\s*$/i', $header, $m ) ) {
			return new \WP_Error( 'jisento_range', \esc_html( 'invalid' ));
		}
		if ( '' === $m[1] && '' === $m[2] ) {
			return new \WP_Error( 'jisento_range', \esc_html( 'invalid' ));
		}
		if ( '' === $m[1] ) {
			$suffix = (int) $m[2];
			if ( $suffix <= 0 ) {
				return new \WP_Error( 'jisento_range', \esc_html( 'invalid' ));
			}
			$start = max( 0, $size - $suffix );
			$end   = $size - 1;
		} elseif ( '' === $m[2] ) {
			$start = (int) $m[1];
			$end   = $size - 1;
		} else {
			$start = (int) $m[1];
			$end   = (int) $m[2];
		}
		if ( $start < 0 || $end < $start || $start >= $size ) {
			return new \WP_Error( 'jisento_range', \esc_html( 'unsatisfiable' ));
		}
		if ( $end >= $size ) {
			$end = $size - 1;
		}
		return array(
			'start'   => $start,
			'end'     => $end,
			'partial' => ( 0 !== $start || $end !== $size - 1 ),
		);
	}

	/**
	 * Stream $length bytes from $start. Stops on connection abort or fread failure.
	 *
	 * @param resource $fp     Open file handle.
	 * @param int      $start  Byte offset.
	 * @param int      $length Bytes to send.
	 * @return int Bytes written.
	 */
	public static function stream_file_range( $fp, $start, $length ) {
		$length = (int) $length;
		$start  = (int) $start;
		if ( $length <= 0 || ! is_resource( $fp ) ) {
			return 0;
		}
		if ( 0 !== fseek( $fp, $start ) ) {
			return 0;
		}
		$sent = 0;
		while ( $sent < $length ) {
			if ( connection_aborted() ) {
				break;
			}
			$want  = min( self::DOWNLOAD_CHUNK, $length - $sent );
			$chunk = fread( $fp, $want );
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$sent += strlen( $chunk );
			if ( function_exists( 'flush' ) ) {
				flush();
			}
		}
		return $sent;
	}

	public function download_log() {
		if ( ! Capabilities::current_user_can() ) {
			wp_die( \esc_html__( 'Forbidden', 'jisento-migration' ), 403 );
		}
		check_admin_referer( 'jisento_log' );
		$id = isset( $_GET['migration_id'] ) ? sanitize_text_field( wp_unslash( $_GET['migration_id'] ) ) : '';
		$text = Plugin::instance()->logger->export_text( $id );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="jisento-debug-log.txt"' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
