<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_Order_Picking {
	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	/**
	 * Publish the order picking demo page with the picking UI shortcode.
	 *
	 * @return string|WP_Error
	 */
	public function prepare_demo_page() {
		$slug      = QDIMP_Tasks_demo_atakanau::ORDER_PICKING_PAGE_SLUG;
		$shortcode = QDIMP_Tasks_demo_atakanau::ORDER_PICKING_SHORTCODE;
		$content   = implode(
			"\n\n",
			[
				'<p>Order Product Picking For WooCommerce helps fulfillment staff manage WooCommerce orders from a mobile-friendly interface. You can select an order, view its line items, and update picked quantities directly on the page.</p>',
				$shortcode,
			]
		);

		$page_id = $this->upsert_demo_page( $slug, 'Order Picking Demo', $content );
		if ( $page_id <= 0 ) {
			return new WP_Error(
				'qdimp_order_picking_page_failed',
				'Could not create or update order picking demo page.'
			);
		}

		return "Prepared order picking demo page (ID={$page_id}, slug={$slug}).";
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
}