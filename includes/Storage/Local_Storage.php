<?php
/**
 * Local filesystem storage under wp-content/uploads/jisento-{suffix}/.
 *
 * The random suffix is generated once and stored in the jisento_storage_suffix option
 * so the folder is not a predictable public uploads path. A copy also lives in a small file
 * under uploads/jisento-migration/ that the database swap cannot replace: otherwise the
 * restored option points at a different folder, the job token no longer matches, and the
 * live-url pin is left behind. Exports skip it and imports never restore it (uploads/jisento-*).
 * On upgrade, data is moved from the legacy wp-content/jisento/ location so existing
 * backups stay listed.
 *
 * @package Jisento\Migration
 */

namespace Jisento\Migration\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Large migration package streams cannot use WP_Filesystem.


class Local_Storage implements Storage_Adapter {

	const SUFFIX_OPTION = 'jisento_storage_suffix';

	/** First bytes of the suffix file. PHP exits here, so the file prints nothing when requested over HTTP. */
	const SUFFIX_FILE_GUARD = "<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>";

	/** Guard written by the first build; still accepted when reading so existing sites keep their folder. */
	const OLD_SUFFIX_FILE_GUARD = '<?php exit; ?>';

	/**
	 * Absolute path to the plugin data root (uploads/jisento-{suffix}).
	 *
	 * @return string
	 */
	public function root() {
		return self::root_path();
	}

	/**
	 * Absolute path without requiring an instance (used by Live_Url early on load).
	 *
	 * @return string
	 */
	public static function root_path() {
		$basedir = self::uploads_basedir();
		return rtrim( str_replace( '\\', '/', $basedir ), '/' ) . '/jisento-' . self::suffix();
	}

	/**
	 * Random folder suffix, created once and stored in an option.
	 *
	 * @return string
	 */
	public static function suffix() {
		$from_file = self::read_suffix_file();
		if ( '' !== $from_file ) {
			$stored = function_exists( 'get_option' ) ? get_option( self::SUFFIX_OPTION, '' ) : '';
			if ( $stored !== $from_file && function_exists( 'update_option' ) ) {
				update_option( self::SUFFIX_OPTION, $from_file, false );
			}
			return $from_file;
		}
		$stored = function_exists( 'get_option' ) ? get_option( self::SUFFIX_OPTION, '' ) : '';
		if ( is_string( $stored ) && self::valid_suffix( $stored ) ) {
			self::write_suffix_file( $stored );
			return $stored;
		}
		try {
			$fresh = bin2hex( random_bytes( 16 ) );
		} catch ( \Exception $e ) {
			$fresh = substr( md5( uniqid( (string) mt_rand(), true ) ), 0, 32 );
		}
		self::write_suffix_file( $fresh );
		if ( function_exists( 'update_option' ) ) {
			update_option( self::SUFFIX_OPTION, $fresh, false );
		}
		return $fresh;
	}

	/**
	 * File that keeps the destination suffix across a database swap.
	 * It lives in uploads/jisento-migration/ (a folder named after the plugin slug). Exports skip
	 * every uploads/jisento-* folder and imports never restore one, so a package cannot replace it.
	 * Tests may point the constant at a temp file.
	 *
	 * The default file is a PHP file that exits at once, so a web request for it prints
	 * nothing and the random storage folder name is not exposed (a plain text file would be
	 * downloadable, and nginx ignores .htaccess).
	 *
	 * @return string
	 */
	private static function suffix_file() {
		if ( defined( 'JISENTO_SUFFIX_FILE' ) ) {
			return (string) JISENTO_SUFFIX_FILE;
		}
		return rtrim( str_replace( '\\', '/', self::uploads_basedir() ), '/' ) . '/jisento-migration/storage-suffix.php';
	}

	/**
	 * Suffix files that releases before 1.0.1 kept inside the plugin folder.
	 * They are read once, copied to the uploads location, and removed.
	 *
	 * @return string[]
	 */
	private static function plugin_folder_suffix_files() {
		if ( defined( 'JISENTO_SUFFIX_FILE' ) || ! defined( 'JISENTO_PATH' ) ) {
			return array();
		}
		$base = rtrim( str_replace( '\\', '/', JISENTO_PATH ), '/' );
		return array( $base . '/storage-suffix.php', $base . '/storage-suffix' );
	}

	/**
	 * Older releases kept the suffix in a plain text file with the same name but no .php.
	 *
	 * @param string $file Current suffix file path.
	 * @return string Legacy path, or '' when there is none.
	 */
	private static function legacy_suffix_file( $file ) {
		if ( '' !== $file && '.php' === substr( $file, -4 ) ) {
			return substr( $file, 0, -4 );
		}
		return '';
	}

	/**
	 * Read a suffix from a file. Accepts the PHP guard line or a bare suffix.
	 *
	 * @param string $file File path.
	 * @return string Valid suffix, or ''.
	 */
	private static function read_suffix_from( $file ) {
		if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			return '';
		}
		$raw = trim( (string) file_get_contents( $file ) );
		foreach ( array( self::SUFFIX_FILE_GUARD, self::OLD_SUFFIX_FILE_GUARD ) as $guard ) {
			if ( 0 === strpos( $raw, $guard ) ) {
				$raw = trim( substr( $raw, strlen( $guard ) ) );
				break;
			}
		}
		return self::valid_suffix( $raw ) ? $raw : '';
	}

	/**
	 * @param string $suffix Folder suffix.
	 * @return bool
	 */
	private static function valid_suffix( $suffix ) {
		return is_string( $suffix ) && 1 === preg_match( '/^[a-z0-9]{8,32}$/', $suffix );
	}

	/**
	 * @return string
	 */
	private static function read_suffix_file() {
		$file   = self::suffix_file();
		$suffix = self::read_suffix_from( $file );
		if ( '' !== $suffix ) {
			// A file written by the first build has the short guard; rewrite it with the ABSPATH guard.
			if ( 0 === strpos( ltrim( (string) file_get_contents( $file ) ), self::OLD_SUFFIX_FILE_GUARD ) ) {
				self::write_suffix_file( $suffix );
			}
			return $suffix;
		}
		// Move a suffix stored by an older release into the guarded file, then remove the old copy.
		$legacy = self::legacy_suffix_file( $file );
		$suffix = self::read_suffix_from( $legacy );
		if ( '' !== $suffix && self::write_suffix_file( $suffix ) ) {
			@unlink( $legacy ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes the plugin's own legacy suffix file.
		}
		if ( '' !== $suffix ) {
			return $suffix;
		}
		// Move a suffix kept in the plugin folder by an earlier release into uploads, then remove the old copies.
		$old_files = self::plugin_folder_suffix_files();
		foreach ( $old_files as $old_file ) {
			$suffix = self::read_suffix_from( $old_file );
			if ( '' === $suffix ) {
				continue;
			}
			if ( self::write_suffix_file( $suffix ) ) {
				foreach ( $old_files as $remove ) {
					if ( is_file( $remove ) ) {
						@unlink( $remove ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removes the plugin's own legacy suffix file.
					}
				}
			}
			return $suffix;
		}
		return '';
	}

	/**
	 * @param string $suffix Folder suffix.
	 * @return bool
	 */
	private static function write_suffix_file( $suffix ) {
		if ( ! self::valid_suffix( $suffix ) ) {
			return false;
		}
		$file = self::suffix_file();
		if ( '' === $file ) {
			return false;
		}
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) ) {
			if ( function_exists( 'wp_mkdir_p' ) ) {
				wp_mkdir_p( $dir );
			} elseif ( ! @mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
				return false;
			}
		}
		if ( ! defined( 'JISENTO_SUFFIX_FILE' ) ) {
			self::protect_suffix_dir( $dir );
		}
		$guard   = ( '.php' === substr( $file, -4 ) ) ? self::SUFFIX_FILE_GUARD : '';
		$written = file_put_contents( $file, $guard . $suffix, LOCK_EX );
		return false !== $written;
	}

	/**
	 * Keep the suffix folder from being listed or read over HTTP (Apache, IIS), and silent elsewhere.
	 *
	 * @param string $dir Folder holding the suffix file.
	 */
	private static function protect_suffix_dir( $dir ) {
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Deny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" );
		}
	}

	/**
	 * Path of this storage root relative to the site (for export excludes), e.g. wp-content/uploads/jisento-abc123.
	 *
	 * @return string
	 */
	public static function relative_content_path() {
		$root = self::root_path();
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$content = rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' );
			$norm    = rtrim( str_replace( '\\', '/', $root ), '/' );
			if ( 0 === strpos( $norm, $content . '/' ) ) {
				return 'wp-content/' . substr( $norm, strlen( $content ) + 1 );
			}
		}
		return 'wp-content/uploads/jisento-' . self::suffix();
	}

	/**
	 * @return string Absolute uploads basedir.
	 */
	private static function uploads_basedir() {
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir( null, false );
			if ( is_array( $uploads ) && ! empty( $uploads['basedir'] ) && empty( $uploads['error'] ) ) {
				return (string) $uploads['basedir'];
			}
		}
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			return WP_CONTENT_DIR . '/uploads';
		}
		return sys_get_temp_dir() . '/jisento-uploads';
	}

	/**
	 * Legacy data root used by plugin versions before the uploads relocation.
	 *
	 * @return string
	 */
	public static function legacy_root() {
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			return WP_CONTENT_DIR . '/jisento';
		}
		return '';
	}

	public function ensure_directories() {
		$this->maybe_migrate_legacy();

		$dirs = array(
			$this->root(),
			$this->root() . '/packages',
			$this->root() . '/chunks',
			$this->root() . '/jobs',
			$this->root() . '/logs',
			$this->root() . '/temp',
			$this->root() . '/backups',
			$this->root() . '/uploads',
			$this->root() . '/tmp',
		);

		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			$this->protect_dir( $dir );
		}
	}

	/**
	 * Move wp-content/jisento/* into the new uploads root so old backups remain listed.
	 */
	public function maybe_migrate_legacy() {
		$legacy = self::legacy_root();
		$dest   = $this->root();
		if ( '' === $legacy || ! is_dir( $legacy ) ) {
			return;
		}
		$legacy_real = realpath( $legacy );
		$dest_real   = is_dir( $dest ) ? realpath( $dest ) : false;
		if ( $legacy_real && $dest_real && $legacy_real === $dest_real ) {
			return;
		}

		if ( ! is_dir( $dest ) ) {
			wp_mkdir_p( $dest );
		}
		$this->protect_dir( $dest );

		$items = @scandir( $legacy );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$from = $legacy . '/' . $item;
			$to   = $dest . '/' . $item;
			if ( is_file( $to ) || is_dir( $to ) ) {
				// Prefer the newer copy; leave the legacy entry for a later pass / manual cleanup.
				continue;
			}
			if ( ! @rename( $from, $to ) ) {
				if ( ! $this->copy_tree( $from, $to ) ) {
					// Keep the legacy copy: deleting it now would lose the backup.
					continue;
				}
				if ( is_dir( $from ) ) {
					$this->delete_tree( $from );
				} elseif ( is_file( $from ) ) {
					@unlink( $from );
				}
			}
		}

		// Remove empty legacy tree (keep if anything remains).
		$left = @scandir( $legacy );
		if ( is_array( $left ) ) {
			$left = array_diff( $left, array( '.', '..' ) );
			if ( empty( $left ) ) {
				@rmdir( $legacy );
			}
		}
	}

	/**
	 * Copy a file or folder tree.
	 *
	 * @param string $from Source path.
	 * @param string $to   Destination path.
	 * @return bool True only when everything was copied.
	 */
	private function copy_tree( $from, $to ) {
		if ( is_file( $from ) ) {
			wp_mkdir_p( dirname( $to ) );
			return @copy( $from, $to );
		}
		if ( ! is_dir( $from ) ) {
			return true;
		}
		wp_mkdir_p( $to );
		$items = @scandir( $from );
		if ( ! is_array( $items ) ) {
			return false;
		}
		$ok = true;
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			if ( ! $this->copy_tree( $from . '/' . $item, $to . '/' . $item ) ) {
				$ok = false;
			}
		}
		return $ok;
	}

	private function protect_dir( $dir ) {
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Deny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" );
		}
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
		$webconfig = $dir . '/web.config';
		if ( ! file_exists( $webconfig ) ) {
			file_put_contents(
				$webconfig,
				"<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n"
			);
		}
	}

	public function put( $relative, $contents ) {
		$path = $this->get_path( $relative );
		wp_mkdir_p( dirname( $path ) );
		return false !== file_put_contents( $path, $contents );
	}

	public function put_stream( $relative, $source_path ) {
		$path = $this->get_path( $relative );
		wp_mkdir_p( dirname( $path ) );
		return @copy( $source_path, $path );
	}

	public function get_path( $relative ) {
		$relative = ltrim( str_replace( '\\', '/', $relative ), '/' );
		return $this->root() . '/' . $relative;
	}

	public function exists( $relative ) {
		return file_exists( $this->get_path( $relative ) );
	}

	public function delete( $relative ) {
		$path = $this->get_path( $relative );
		if ( is_file( $path ) ) {
			$removed = @unlink( $path );
			if ( is_file( $path . '.json' ) ) {
				@unlink( $path . '.json' );
			}
			return $removed;
		}
		return false;
	}

	public function list_files( $relative_dir = '' ) {
		$dir = $this->get_path( $relative_dir );
		$out = array();
		if ( ! is_dir( $dir ) ) {
			return $out;
		}
		$items = scandir( $dir );
		if ( ! $items ) {
			return $out;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_file( $path ) && preg_match( '/\.jisento$/i', $item ) ) {
				$out[] = array(
					'name'     => $item,
					'relative' => trim( $relative_dir . '/' . $item, '/' ),
					'size'     => filesize( $path ),
					'modified' => filemtime( $path ),
					'download' => $item,
				);
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['modified'] <=> $a['modified'];
			}
		);
		return $out;
	}

	public function size( $relative ) {
		$path = $this->get_path( $relative );
		if ( ! is_file( $path ) ) {
			return 0;
		}
		clearstatcache( true, $path );
		return (int) filesize( $path );
	}

	public function stream( $relative ) {
		$path = $this->get_path( $relative );
		if ( ! is_readable( $path ) ) {
			return false;
		}
		$fp = fopen( $path, 'rb' );
		if ( ! $fp ) {
			return false;
		}
		while ( ! feof( $fp ) ) {
			$buffer = fread( $fp, 1048576 );
			if ( false === $buffer ) {
				break;
			}
			echo $buffer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( function_exists( 'flush' ) ) {
				flush();
			}
		}
		fclose( $fp );
		return true;
	}

	public function resolve( $relative ) {
		$relative   = ltrim( str_replace( '\\', '/', (string) $relative ), '/' );
		$candidates = array(
			$relative,
			'packages/' . basename( $relative ),
			'backups/' . basename( $relative ),
			'uploads/' . basename( $relative ),
			'temp/' . basename( $relative ),
		);
		// Also look in the legacy root so pre-migration absolute registry keys still resolve.
		$roots = array( $this->root() );
		$legacy = self::legacy_root();
		if ( '' !== $legacy && is_dir( $legacy ) ) {
			$roots[] = $legacy;
		}
		foreach ( $roots as $root ) {
			foreach ( array_unique( $candidates ) as $key ) {
				$path = rtrim( $root, '/\\' ) . '/' . $key;
				if ( is_readable( $path ) && is_file( $path ) && filesize( $path ) > 0 ) {
					return array(
						'key'  => $key,
						'path' => $path,
					);
				}
			}
		}
		return null;
	}

	public function tmp_dir( $job_id ) {
		$dir = $this->root() . '/temp/' . sanitize_file_name( $job_id );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	public function enforce_retention( $keep ) {
		$keep     = max( 1, (int) $keep );
		$now      = time();
		$registry = new \Jisento\Migration\Package\Package_Registry();
		foreach ( array( 'packages', 'backups' ) as $dir ) {
			$eligible = array();
			foreach ( $this->list_files( $dir ) as $file ) {
				$mtime = (int) $file['modified'];
				$path  = $this->get_path( $file['relative'] );
				if ( $mtime <= 0 || ! is_file( $path . '.json' ) || ( $now - $mtime ) < 3600 ) {
					continue;
				}
				$eligible[] = $file;
			}
			if ( count( $eligible ) <= $keep ) {
				continue;
			}
			$remove = array_slice( $eligible, $keep );
			foreach ( $remove as $file ) {
				$this->delete( $file['relative'] );
				$registry->delete_by_storage_key( $file['relative'] );
			}
		}
	}

	public function delete_tree( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$allowed = array( $this->root(), self::legacy_root() );
		$norm    = str_replace( '\\', '/', $dir );
		$ok      = false;
		foreach ( $allowed as $root ) {
			if ( '' === $root ) {
				continue;
			}
			$root_n = str_replace( '\\', '/', $root );
			if ( 0 === strpos( $norm, $root_n ) ) {
				$ok = true;
				break;
			}
		}
		if ( ! $ok ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() );
			} else {
				@unlink( $item->getPathname() );
			}
		}
		@rmdir( $dir );
	}
}
