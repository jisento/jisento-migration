<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<label><?php esc_html_e( 'Migration key', 'jisento-migration' ); ?>
	<input type="text" id="jisento-connect-key" class="regular-text" placeholder="https://source.example/#JIS-8F92-KD71-XXXX" autocomplete="off"></label>
<label><?php esc_html_e( 'Source site URL (if not included in the key)', 'jisento-migration' ); ?>
	<input type="url" id="jisento-connect-url" class="regular-text" placeholder="https://source.example"></label>
<p><button type="button" class="button button-primary" id="jisento-connect"><?php esc_html_e( 'Connect', 'jisento-migration' ); ?></button></p>
<div id="jisento-source-info" class="jisento-connection-result" hidden></div>
