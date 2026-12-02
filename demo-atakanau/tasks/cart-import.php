<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_Cart_Import {
	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	/**
	 * Publish the cart import demo page with CSV download links.
	 *
	 * @return string|WP_Error
	 */
	public function prepare_demo_page() {
		$demo_root = dirname( __DIR__ );
		$samples   = [
			[
				'file'  => wp_normalize_path( $demo_root . '/data/cart-import.csv' ),
				'label' => 'cart-import.csv – Valid sample',
			],
			[
				'file'  => wp_normalize_path( $demo_root . '/data/cart-import-invalid-sku.csv' ),
				'label' => 'cart-import-invalid-sku.csv – Invalid SKU test sample',
			],
		];

		$links = [];

		foreach ( $samples as $sample ) {
			$url = $this->publish_sample_csv_to_media( $sample['file'] );
			if ( '' === $url ) {
				return new WP_Error(
					'qdimp_csv_publish_failed',
					'Could not publish CSV sample to media library: ' . basename( $sample['file'] )
				);
			}

			$links[] = sprintf(
				'<li><a href="%s" download>%s</a></li>',
				esc_url( $url ),
				esc_html( $sample['label'] )
			);
		}

		$slug      = QDIMP_Tasks_demo_atakanau::CART_IMPORT_PAGE_SLUG;
		$shortcode = QDIMP_Tasks_demo_atakanau::CART_IMPORT_SHORTCODE;
		$content   = implode(
			"\n\n",
			[
				'<p>Automated Import Products to Cart lets shoppers bulk-add products to their WooCommerce cart from a CSV file with <code>SKU</code> and <code>Quantity</code> columns; rows with invalid SKUs are skipped.</p>',
				'<p>Select a CSV file from your device or drag and drop it into the upload area below to add items directly to the cart.</p>',
				'<ul>' . "\n" . implode( "\n", $links ) . "\n" . '</ul>',
				$shortcode,
			]
		);

		$page_id = $this->upsert_demo_page( $slug, 'Cart Import Demo', $content );
		if ( $page_id <= 0 ) {
			return new WP_Error(
				'qdimp_cart_page_failed',
				'Could not create or update cart import demo page.'
			);
		}

		return "Prepared cart import demo page (ID={$page_id}, slug={$slug}).";
	}

	/**
	 * Create or update a published WordPress page by slug.
	 */
	private function upsert_demo_page( string $slug, string $title, string $content ): int {
		$existing = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $existing instanceof WP_Post ) {
			wp_update_post(
				[
					'ID'           => (int) $existing->ID,
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => 'publish',
				]
			);
			return (int) $existing->ID;
		}

		$created = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $content,
				'post_status'  => 'publish',
			],
			true
		);

		return is_wp_error( $created ) ? 0 : (int) $created;
	}

	/**
	 * Copy a CSV sample into the uploads directory and register it as a media attachment.
	 */
	private function publish_sample_csv_to_media( string $source_path ): string {
		if ( ! is_readable( $source_path ) ) {
			return '';
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['path'] ) ) {
			return '';
		}

		if ( ! wp_mkdir_p( $upload['path'] ) ) {
			return '';
		}

		$filename = wp_unique_filename( $upload['path'], basename( $source_path ) );
		$dest     = trailingslashit( $upload['path'] ) . $filename;

		if ( ! copy( $source_path, $dest ) ) {
			return '';
		}

		$filetype = wp_check_filetype( $filename, [ 'csv' => 'text/csv' ] );
		$att_id   = wp_insert_attachment(
			[
				'post_mime_type' => $filetype['type'] ?: 'text/csv',
				'post_title'     => pathinfo( $filename, PATHINFO_FILENAME ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			],
			$dest
		);

		if ( is_wp_error( $att_id ) || ! $att_id ) {
			return '';
		}

		$url = wp_get_attachment_url( (int) $att_id );
		return is_string( $url ) ? $url : '';
	}
}