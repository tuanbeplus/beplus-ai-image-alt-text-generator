<?php
/**
 * LogsTab — view and clear the plugin error log.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

use BeplusAiImageAltTextGenerator\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LogsTab {

	/**
	 * Render the logs tab.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		$lines = Logger::read( 300 );
		$files = Logger::get_files();
		?>
		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Generation Errors', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Failed generations are appended here: provider rejections, image encoding problems, and missing API keys. API keys are never written to the log.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<p class="description">
				<?php
				printf(
					/* translators: %s: absolute log file path */
					esc_html__( 'File: %s', 'beplus-ai-image-alt-text-generator' ),
					esc_html( Logger::get_file() )
				);
				?>
			</p>

		<div class="beplus-log-actions">
			<button type="button" class="button" id="beplus-refresh-logs"><?php esc_html_e( 'Refresh', 'beplus-ai-image-alt-text-generator' ); ?></button>
			<button type="button" class="button button-link-delete" id="beplus-clear-logs"><?php esc_html_e( 'Clear log', 'beplus-ai-image-alt-text-generator' ); ?></button>
			<span class="beplus-test-status" id="beplus-logs-status"></span>
		</div>

		<textarea id="beplus-log-output" class="beplus-log-output" rows="22" readonly><?php echo esc_textarea( implode( "\n", $lines ) ); ?></textarea>

		<?php if ( count( $files ) > 1 ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: %d: number of log files */
					esc_html__( '%d log files stored (older files are kept as .1 backups).', 'beplus-ai-image-alt-text-generator' ),
					count( $files )
				);
				?>
			</p>
		<?php endif; ?>
		</div>
		<?php
	}
}
