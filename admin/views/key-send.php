<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="jisento-card" id="jisento-key-send">
	<h2 id="jisento-key-send-heading" tabindex="-1"><?php esc_html_e( 'Migrate using migration key', 'jisento-migration' ); ?></h2>
	<p><?php esc_html_e( 'Generate a short-lived key on this site, then paste it on the other site.', 'jisento-migration' ); ?></p>
	<ol class="jisento-step-list">
		<li><?php esc_html_e( 'Generate a migration key on this site.', 'jisento-migration' ); ?></li>
		<li><?php esc_html_e( 'Paste it on the other site.', 'jisento-migration' ); ?></li>
		<li><?php esc_html_e( 'Start the migration on the other site.', 'jisento-migration' ); ?></li>
	</ol>
	<p><button type="button" class="button button-primary" id="jisento-generate-key"><?php esc_html_e( 'Generate migration key', 'jisento-migration' ); ?></button></p>
	<div id="jisento-key-display" class="jisento-key-box" hidden></div>
</section>

<section class="jisento-card">
	<h2><?php esc_html_e( 'Active keys', 'jisento-migration' ); ?></h2>
	<table class="widefat striped" id="jisento-keys-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Hint', 'jisento-migration' ); ?></th>
				<th><?php esc_html_e( 'Status', 'jisento-migration' ); ?></th>
				<th><?php esc_html_e( 'Expires', 'jisento-migration' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'jisento-migration' ); ?></th>
			</tr>
		</thead>
		<tbody></tbody>
	</table>
</section>
