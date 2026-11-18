<?php
/**
 * ProductEditorMeta — Adds AI Alt Text actions to WooCommerce product editor.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Admin
 */

namespace BeplusAiImageAltTextGenerator\Admin;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductEditorMeta extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_product_metabox' ) );
	}

	/**
	 * Register product metabox.
	 *
	 * @return void
	 */
	public function add_product_metabox(): void {
		add_meta_box(
			'beplus_product_alt_text_meta',
			__( 'Beplus AI Image Alt Text', 'beplus-ai-image-alt-text-generator' ),
			array( $this, 'render_metabox' ),
			'product',
			'side',
			'low'
		);
	}

	/**
	 * Render metabox contents.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public function render_metabox( \WP_Post $post ): void {
		$product_id = $post->ID;
		$thumbnail_id = get_post_thumbnail_id( $product_id );
		$gallery_ids = array();

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$gallery_ids = $product->get_gallery_image_ids();
			}
		}

		$all_ids = array_filter( array_merge( array( $thumbnail_id ), $gallery_ids ) );
		?>
		<div class="beplus-product-meta-box">
			<p>
				<?php
				printf(
					/* translators: %d: Image count */
					esc_html__( 'This product has %d image(s) linked.', 'beplus-ai-image-alt-text-generator' ),
					count( $all_ids )
				);
				?>
			</p>
			<?php if ( ! empty( $all_ids ) ) : ?>
				<button type="button" class="button button-primary beplus-btn-generate-product-images" data-product-id="<?php echo esc_attr( $product_id ); ?>" data-attachment-ids="<?php echo esc_attr( implode( ',', $all_ids ) ); ?>" style="width:100%;margin-bottom:8px;">
					<span class="dashicons dashicons-superhero-alt" style="vertical-align:middle;"></span>
					<?php esc_html_e( 'Generate Alt for All Images', 'beplus-ai-image-alt-text-generator' ); ?>
				</button>
				<div class="beplus-product-gen-status" style="display:none;margin-top:6px;font-size:12px;"></div>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Add a featured image or gallery images first.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
