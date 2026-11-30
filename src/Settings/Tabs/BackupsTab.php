<?php
/**
 * BackupsTab — Displays backup snapshots and allows 1-click rollback.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

use BeplusAiImageAltTextGenerator\Storage\BackupManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BackupsTab {

	/**
	 * Render backups tab.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		$backups = BackupManager::get_backups();
		?>
		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Snapshots', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Before a bulk write, the plugin stores a JSON snapshot of the current alt texts. Restore or delete any snapshot from this list.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>

		<?php if ( empty( $backups ) ) : ?>
			<div class="beplus-empty-state">
				<p><?php esc_html_e( 'No backup snapshots found yet. Backups will appear here when you run a bulk generation job.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Backup ID / Date', 'beplus-ai-image-alt-text-generator' ); ?></th>
						<th><?php esc_html_e( 'Images Stored', 'beplus-ai-image-alt-text-generator' ); ?></th>
						<th><?php esc_html_e( 'File Size', 'beplus-ai-image-alt-text-generator' ); ?></th>
						<th><?php esc_html_e( 'Note', 'beplus-ai-image-alt-text-generator' ); ?></th>
						<th class="beplus-backup-col-actions"><?php esc_html_e( 'Actions', 'beplus-ai-image-alt-text-generator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $backups as $b ) : ?>
						<tr id="backup-row-<?php echo esc_attr( $b['id'] ); ?>">
							<td>
								<strong><?php echo esc_html( $b['id'] ); ?></strong>
								<br>
								<small class="description"><?php echo esc_html( $b['date'] ); ?></small>
							</td>
							<td><?php echo esc_html( number_format_i18n( $b['count'] ) ); ?></td>
							<td><?php echo esc_html( $b['size'] ); ?></td>
							<td><?php echo esc_html( $b['note'] ?: '—' ); ?></td>
							<td>
								<button type="button" class="button button-small beplus-view-backup-btn" data-backup-id="<?php echo esc_attr( $b['id'] ); ?>">
									<?php esc_html_e( 'View file', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
								<button type="button" class="button button-small button-primary beplus-rollback-btn" data-backup-id="<?php echo esc_attr( $b['id'] ); ?>">
									<?php esc_html_e( 'Rollback / Restore', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
								<button type="button" class="button button-small beplus-delete-backup-btn" data-backup-id="<?php echo esc_attr( $b['id'] ); ?>">
									<?php esc_html_e( 'Delete', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<div class="beplus-backup-viewer" id="beplus-backup-viewer" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="beplus-backup-viewer-title">
			<div class="beplus-backup-viewer__panel">
				<div class="beplus-backup-viewer__head">
					<h3 id="beplus-backup-viewer-title"><?php esc_html_e( 'Snapshot contents', 'beplus-ai-image-alt-text-generator' ); ?></h3>
					<button type="button" class="beplus-backup-viewer__close" aria-label="<?php esc_attr_e( 'Close', 'beplus-ai-image-alt-text-generator' ); ?>">&times;</button>
				</div>
				<p class="beplus-backup-viewer__file" id="beplus-backup-viewer-file"></p>
				<pre class="beplus-backup-viewer__body" id="beplus-backup-viewer-body"></pre>
			</div>
		</div>
		</div>
		<?php
	}
}
