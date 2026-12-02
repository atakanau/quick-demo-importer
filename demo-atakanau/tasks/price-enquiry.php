<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_Price_Enquiry {
	private const OPTION_PAGE_ID      = 'ppeqrcfw-cf7-page-id';
	private const OPTION_BTN_CLASS    = 'ppeqrcfw-btn-class-name';
	private const META_SWITCH_ENABLED = 'ppeqrcfw-switch-enabled';
	private const SAMPLE_SKUS         = [
		'AU-LAP-001',
		'AU-PHN-001',
		'AU-AUD-001',
	];

	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	/**
	 * Configure the inquiry form page, plugin options, and sample inquiry products idempotently.
	 *
	 * @return string|WP_Error
	 */
	public function prepare_demo_setup() {
		if ( ! function_exists( 'wc_get_product_id_by_sku' ) || ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error(
				'qdimp_wc_missing',
				'WooCommerce product functions are not available.'
			);
		}

		$cf7_shortcode = $this->resolve_cf7_shortcode();
		$slug          = QDIMP_Tasks_demo_atakanau::PRICE_ENQUIRY_PAGE_SLUG;

		$content = implode(
			"\n\n",
			[
				'<p>Request a price quote or ask a question about the selected product. When arriving from a product link, the product name and product ID are populated into the form fields.</p>',
				$cf7_shortcode,
			]
		);

		$page_id = $this->upsert_demo_page(
			$slug,
			'Price Enquiry',
			$content
		);

		if ( $page_id <= 0 ) {
			return new WP_Error(
				'qdimp_price_enquiry_page_failed',
				'Could not create or update price enquiry page.'
			);
		}

		update_option( self::OPTION_PAGE_ID, $page_id );

		if ( '' === (string) get_option( self::OPTION_BTN_CLASS, '' ) ) {
			update_option( self::OPTION_BTN_CLASS, '' );
		}

		$configured_skus = [];
		foreach ( self::SAMPLE_SKUS as $sku ) {
			$product_id = (int) wc_get_product_id_by_sku( $sku );
			if ( $product_id <= 0 ) {
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) ) {
				continue;
			}

			update_post_meta( $product_id, self::META_SWITCH_ENABLED, '1' );
			$configured_skus[] = $sku;
		}

		if ( empty( $configured_skus ) ) {
			return new WP_Error(
				'qdimp_price_enquiry_no_products',
				'No matching simple demo products found for price enquiry setup.'
			);
		}

		return sprintf(
			'Prepared price enquiry page (ID=%d, slug=%s) for SKUs: %s.',
			$page_id,
			$slug,
			implode( ', ', $configured_skus )
		);
	}

	/**
	 * Resolve or create a Contact Form 7 form containing the supported inquiry fields.
	 */
	private function resolve_cf7_shortcode(): string {
		if ( ! post_type_exists( 'wpcf7_contact_form' ) ) {
			return '[contact-form-7 title="Product Price Enquiry"]';
		}

		$existing = get_posts(
			[
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'title'          => 'Product Price Enquiry',
				'no_found_rows'  => true,
			]
		);

		$form_id = 0;
		if ( ! empty( $existing ) && $existing[0] instanceof WP_Post ) {
			$form_id = (int) $existing[0]->ID;
		} else {
			$form_template = implode(
				"\n",
				[
					'<label> Your Name',
					'    [text* your-name] </label>',
					'',
					'<label> Your Email',
					'    [email* your-email] </label>',
					'',
					'<label> Product Name',
					'    [text* product_name readonly] </label>',
					'',
					'[hidden product_id]',
					'',
					'<label> Your Message',
					'    [textarea your-message] </label>',
					'',
					'[submit "Request Quote"]',
				]
			);

			$mail_body = implode(
				"\n",
				[
					'From: [your-name] <[your-email]>',
					'Product: [product_name] (ID: [product_id])',
					'',
					'Message:',
					'[your-message]',
				]
			);

			$created_id = wp_insert_post(
				[
					'post_type'    => 'wpcf7_contact_form',
					'post_title'   => 'Product Price Enquiry',
					'post_status'  => 'publish',
					'post_content' => '',
					'meta_input'   => [
						'_form' => $form_template,
						'_mail' => [
							'subject' => 'Price Enquiry: [product_name]',
							'sender'  => '[your-name] <noreply@example.invalid>',
							'body'    => $mail_body,
						],
					],
				],
				true
			);

			if ( ! is_wp_error( $created_id ) && $created_id ) {
				$form_id = (int) $created_id;
			}
		}

		if ( $form_id > 0 ) {
			return sprintf( '[contact-form-7 id="%d" title="Product Price Enquiry"]', $form_id );
		}

		return '[contact-form-7 title="Product Price Enquiry"]';
	}

	/**
	 * Create or update a published WordPress page by slug idempotently.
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