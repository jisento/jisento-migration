<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<nav class="jisento-wizard-nav" id="jisento-wizard-nav" aria-label="<?php esc_attr_e( 'Receive migration steps', 'jisento-migration' ); ?>">
	<ol class="jisento-wizard-steps">
		<li>
			<button type="button" class="jisento-wizard-step jisento-is-current" data-jisento-wizard-goto="1" aria-current="step">
				<span class="jisento-wizard-num">1</span>
				<span class="jisento-wizard-label"><?php esc_html_e( 'Key', 'jisento-migration' ); ?></span>
			</button>
		</li>
		<li>
			<button type="button" class="jisento-wizard-step" data-jisento-wizard-goto="2" disabled>
				<span class="jisento-wizard-num">2</span>
				<span class="jisento-wizard-label"><?php esc_html_e( 'Mode', 'jisento-migration' ); ?></span>
			</button>
		</li>
		<li>
			<button type="button" class="jisento-wizard-step" data-jisento-wizard-goto="3" disabled>
				<span class="jisento-wizard-num">3</span>
				<span class="jisento-wizard-label"><?php esc_html_e( 'Review', 'jisento-migration' ); ?></span>
			</button>
		</li>
	</ol>
</nav>

<section class="jisento-wizard-panel jisento-card" id="jisento-wizard-step-1" data-jisento-wizard-step="1">
	<h2><?php esc_html_e( 'Receive migration from key', 'jisento-migration' ); ?></h2>
	<p><?php esc_html_e( 'Paste the migration key from the source site (URL#key or the key alone with the source URL).', 'jisento-migration' ); ?></p>
	<ol class="jisento-step-list">
		<li><?php esc_html_e( 'Generate a key on the source site.', 'jisento-migration' ); ?></li>
		<li><?php esc_html_e( 'Paste it here.', 'jisento-migration' ); ?></li>
		<li><?php esc_html_e( 'Start the migration. Replacing overwrites the current site.', 'jisento-migration' ); ?></li>
	</ol>
	<?php include JISENTO_PATH . 'admin/views/partials/receive-source.php'; ?>
</section>

<?php include JISENTO_PATH . 'admin/views/partials/mode-review.php'; ?>

<div id="jisento-progress" class="jisento-panel" hidden aria-live="polite"></div>
<div id="jisento-result" class="jisento-panel" hidden></div>
