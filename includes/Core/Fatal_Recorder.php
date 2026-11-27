<?php
/**
 * Records a PHP fatal error that kills a Jisento job request.
 *
 * A fatal error returns HTTP 500 with no JSON, so the wizard can only say "PHP error".
 * This writes the real message to a small file in the Jisento storage folder and to the
 * Jisento logs table, so it shows on the Logs page and in "Download Debug Log".
 * It only runs for requests to /jisento/v1/jobs/{id}. Messages never contain keys or tokens.
 *
 * @package Jisento\Migration
 */

namespace Jisento\Migration\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- A fatal handler cannot rely on WP_Filesystem.

class Fatal_Recorder {

	/**
	 * Error types that end the request.
	 *
	 * @var int[]
	 */
	const FATAL_TYPES = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

	/**
	 * Register the shutdown handler when this request is a Jisento job request.
	 *
	 * @param string $job_id   Job id from the request URL, or '' when it is not a job request.
	 * @param string $log_file Absolute path of the file to append to.
	 */
	public static function register( $job_id, $log_file ) {
		if ( '' === (string) $job_id ) {
			return;
		}
		register_shutdown_function(
			static function () use ( $job_id, $log_file ) {
				Fatal_Recorder::record( error_get_last(), $job_id, $log_file );
			}
		);
	}

	/**
	 * Store one fatal error. Safe to call with null or a non-fatal error: it then does nothing.
	 *
	 * @param array|null $error    Result of error_get_last().
	 * @param string     $job_id   Job id.
	 * @param string     $log_file Absolute path of the file to append to.
	 * @return string The line that was recorded, or '' when nothing was recorded.
	 */
	public static function record( $error, $job_id, $log_file ) {
		if ( ! is_array( $error ) || ! isset( $error['type'] ) || ! in_array( (int) $error['type'], self::FATAL_TYPES, true ) ) {
			return '';
		}
		$message = self::short( isset( $error['message'] ) ? (string) $error['message'] : '', 1500 );
		$file    = self::relative_path( isset( $error['file'] ) ? (string) $error['file'] : '' );
		$line    = isset( $error['line'] ) ? (int) $error['line'] : 0;
		$text    = sprintf( 'PHP fatal error: %s in %s on line %d', $message, $file, $line );

		// A file first: after an out-of-memory error or a swapped database it is the only thing that is certain to work.
		if ( '' !== (string) $log_file && is_dir( dirname( $log_file ) ) ) {
			@file_put_contents( $log_file, gmdate( 'Y-m-d H:i:s' ) . ' UTC ' . $job_id . ' ' . $text . "\n", FILE_APPEND | LOCK_EX );
		}
		try {
			if ( class_exists( '\Jisento\Migration\Plugin' ) ) {
				$plugin = \Jisento\Migration\Plugin::instance();
				if ( isset( $plugin->logger ) && is_object( $plugin->logger ) ) {
					$plugin->logger->log( $job_id, 'runtime', 'php-fatal', '', 'error', $text );
				}
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // The file above already holds the message.
		}
		return $text;
	}

	/**
	 * @param string $text Text.
	 * @param int    $max  Maximum length.
	 * @return string
	 */
	private static function short( $text, $max ) {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		return strlen( $text ) > $max ? substr( $text, 0, $max ) . '...' : $text;
	}

	/**
	 * Show paths relative to the WordPress folder so the log does not expose the server layout.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	private static function relative_path( $path ) {
		$path = str_replace( '\\', '/', $path );
		if ( defined( 'ABSPATH' ) ) {
			$root = rtrim( str_replace( '\\', '/', ABSPATH ), '/' ) . '/';
			if ( 0 === strpos( $path, $root ) ) {
				return substr( $path, strlen( $root ) );
			}
		}
		return $path;
	}
}
