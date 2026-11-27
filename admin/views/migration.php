<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="jisento-grid" id="jisento-hub-cards">
	<section class="jisento-card">
		<h2><?php esc_html_e( 'Export / Migrate Site', 'jisento-migration' ); ?></h2>
		<p><?php esc_html_e( 'Package this website into a .jisento backup or generate a key for direct server-to-server transfer.', 'jisento-migration' ); ?></p>
		<div class="jisento-actions">
			<button type="button" class="button button-primary button-hero" id="jisento-open-export" data-jisento-open="export" aria-controls="jisento-panel-export" aria-expanded="false"><?php esc_html_e( 'Create .jisento Backup', 'jisento-migration' ); ?></button>
			<button type="button" class="button button-hero" id="jisento-open-key-send" data-jisento-open="migrate-key" aria-controls="jisento-panel-migrate-key" aria-expanded="false"><?php esc_html_e( 'Migrate using migration key', 'jisento-migration' ); ?></button>
		</div>
	</section>
	<section class="jisento-card">
		<h2><?php esc_html_e( 'Import / Restore Site', 'jisento-migration' ); ?></h2>
		<p><?php esc_html_e( 'Restore from a .jisento file or receive a migration from another site.', 'jisento-migration' ); ?></p>
		<div class="jisento-actions">
			<button type="button" class="button button-primary button-hero" id="jisento-open-import" data-jisento-open="import" aria-controls="jisento-panel-restore" aria-expanded="false"><?php esc_html_e( 'Import .jisento File', 'jisento-migration' ); ?></button>
			<button type="button" class="button button-hero" id="jisento-open-key-receive" data-jisento-open="receive" aria-controls="jisento-panel-restore" aria-expanded="false"><?php esc_html_e( 'Receive migration from key', 'jisento-migration' ); ?></button>
		</div>
	</section>
</div>

<?php // Panels open under the cards. The URL ?action= names the open panel so Back and shared links work. ?>
<div id="jisento-hub-panels">
	<section class="jisento-card jisento-hub-panel" id="jisento-panel-export" data-jisento-panel="export" hidden aria-labelledby="jisento-export-heading">
		<p><button type="button" class="button" data-jisento-panel-back><?php esc_html_e( 'Back', 'jisento-migration' ); ?></button></p>
		<h2 id="jisento-export-heading" tabindex="-1"><?php esc_html_e( 'Create a .jisento backup', 'jisento-migration' ); ?></h2>
		<p><?php esc_html_e( 'Save a package of this site, then download it or import it on another site.', 'jisento-migration' ); ?></p>
		<label class="jisento-choice">
			<input type="radio" name="jisento_export_mode" value="full" checked>
			<strong><?php esc_html_e( 'Full Website', 'jisento-migration' ); ?></strong>
			<span><?php esc_html_e( 'Database, plugins, themes, uploads, and WordPress content.', 'jisento-migration' ); ?></span>
		</label>
		<h3><?php esc_html_e( 'Advanced Options', 'jisento-migration' ); ?></h3>
		<label><input type="checkbox" id="jisento-skip-cache" checked> <?php esc_html_e( 'Skip temporary/cache files', 'jisento-migration' ); ?></label>
		<label><input type="checkbox" id="jisento-skip-backups" checked> <?php esc_html_e( 'Exclude backup files', 'jisento-migration' ); ?></label>
		<label><?php esc_html_e( 'Exclude selected plugins (slugs, comma separated)', 'jisento-migration' ); ?>
			<input type="text" class="regular-text" id="jisento-exclude-plugins"></label>
		<label><?php esc_html_e( 'Exclude selected directories', 'jisento-migration' ); ?>
			<input type="text" class="regular-text" id="jisento-exclude-dirs"></label>
		<label><?php esc_html_e( 'Exclude selected database tables', 'jisento-migration' ); ?>
			<input type="text" class="regular-text" id="jisento-exclude-tables"></label>
		<p>
			<button type="button" class="button button-primary" id="jisento-start-export"><?php esc_html_e( 'Start Export', 'jisento-migration' ); ?></button>
			<button type="button" class="button" data-jisento-panel-back><?php esc_html_e( 'Cancel', 'jisento-migration' ); ?></button>
		</p>
	</section>

	<section class="jisento-card jisento-hub-panel" id="jisento-panel-migrate-key" data-jisento-panel="migrate-key" hidden aria-labelledby="jisento-key-send-heading">
		<p><button type="button" class="button" data-jisento-panel-back><?php esc_html_e( 'Back', 'jisento-migration' ); ?></button></p>
		<?php include JISENTO_PATH . 'admin/views/key-send.php'; ?>
	</section>

	<section class="jisento-card jisento-hub-panel" id="jisento-panel-restore" data-jisento-panel="restore" hidden aria-labelledby="jisento-restore-heading">
		<p><button type="button" class="button" data-jisento-panel-back><?php esc_html_e( 'Back', 'jisento-migration' ); ?></button></p>
		<h2 id="jisento-restore-heading" tabindex="-1"
			data-jisento-import-title="<?php echo esc_attr__( 'Import a .jisento file', 'jisento-migration' ); ?>"
			data-jisento-receive-title="<?php echo esc_attr__( 'Receive a migration from a key', 'jisento-migration' ); ?>"><?php esc_html_e( 'Import a .jisento file', 'jisento-migration' ); ?></h2>
		<p id="jisento-restore-lead"
			data-jisento-import-lead="<?php echo esc_attr__( 'Upload a package or pick one already stored on this site.', 'jisento-migration' ); ?>"
			data-jisento-receive-lead="<?php echo esc_attr__( 'Paste the key from the source site, then choose how this site should be updated.', 'jisento-migration' ); ?>"><?php esc_html_e( 'Upload a package or pick one already stored on this site.', 'jisento-migration' ); ?></p>
		<ol class="jisento-step-list" id="jisento-receive-steps" hidden>
			<li><?php esc_html_e( 'Generate a key on the source site.', 'jisento-migration' ); ?></li>
			<li><?php esc_html_e( 'Paste it here.', 'jisento-migration' ); ?></li>
			<li><?php esc_html_e( 'Start the migration. Replacing overwrites the current site.', 'jisento-migration' ); ?></li>
		</ol>
		<nav class="jisento-wizard-nav" id="jisento-wizard-nav" aria-label="<?php esc_attr_e( 'Restore steps', 'jisento-migration' ); ?>">
			<ol class="jisento-wizard-steps">
				<li>
					<button type="button" class="jisento-wizard-step jisento-is-current" data-jisento-wizard-goto="1" aria-current="step">
						<span class="jisento-wizard-num">1</span>
						<span class="jisento-wizard-label" id="jisento-wizard-step-label-1"
							data-jisento-import-label="<?php echo esc_attr__( 'Package', 'jisento-migration' ); ?>"
							data-jisento-receive-label="<?php echo esc_attr__( 'Key', 'jisento-migration' ); ?>"><?php esc_html_e( 'Package', 'jisento-migration' ); ?></span>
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
		<section class="jisento-wizard-panel" id="jisento-wizard-step-1" data-jisento-wizard-step="1">
			<div id="jisento-import-source">
				<h3><?php esc_html_e( 'Choose a package', 'jisento-migration' ); ?></h3>
				<?php include JISENTO_PATH . 'admin/views/partials/import-source.php'; ?>
			</div>
			<div id="jisento-receive-source" hidden>
				<?php include JISENTO_PATH . 'admin/views/partials/receive-source.php'; ?>
			</div>
		</section>
		<?php include JISENTO_PATH . 'admin/views/partials/mode-review.php'; ?>
	</section>
</div>

<div id="jisento-progress" class="jisento-panel" hidden aria-live="polite"></div>
<div id="jisento-result" class="jisento-panel" hidden></div>
