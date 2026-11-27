<?php
/**
 * Legacy Migration Keys slug — opens the hub key panel.
 *
 * @package Jisento\Migration
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! headers_sent() ) {
	wp_safe_redirect( admin_url( 'admin.php?page=jisento&action=migrate-key' ) );
	exit;
}
?>
<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=jisento&action=migrate-key' ) ); ?>"><?php esc_html_e( 'Continue to migrate using migration key', 'jisento-migration' ); ?></a></p>
