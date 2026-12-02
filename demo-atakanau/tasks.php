<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QDIMP_Tasks_demo_atakanau {
	public const VERSION_META            = '_atakanau_demo_version';
	public const DEMO_VERSION            = '1.0.0-woo-stage';
	public const MANAGED_META            = '_atakanau_demo_managed';
	public const ORDER_REF_META          = '_atakanau_demo_order_ref';
	public const CATALOG_DIR_NAME        = 'atakanau-demo';
	public const CATALOG_FILE_NAME       = 'product-catalog.csv';
	public const CART_IMPORT_PAGE_SLUG   = 'cart-import-demo';
	public const CART_IMPORT_SHORTCODE   = '[atakanau_woo_cart_dropfile]';
	public const ORDER_PICKING_PAGE_SLUG = 'order-picking-demo';
	public const ORDER_PICKING_SHORTCODE = '[oppckngfw_picking_ui_lite]';
	public const PRICE_ENQUIRY_PAGE_SLUG = 'price-enquiry';
	public const CATEGORY_MENU_PAGE_SLUG = 'hierarchical-category-menu-demo';
	public const BLOG_CATEGORY_SHORTCODE = '[autocategorymenu hide_empty="0"]';
	public const PROD_CATEGORY_SHORTCODE = '[autocategorymenu taxonomy="product_cat" hide_empty="0"]';

	/**
	 * Single source of truth for demo page references (slug => title).
	 */
	public const DEMO_PAGE_REFS = [
		self::CART_IMPORT_PAGE_SLUG   => 'Cart Import Demo',
		self::ORDER_PICKING_PAGE_SLUG => 'Order Picking Demo',
		self::PRICE_ENQUIRY_PAGE_SLUG => 'Price Enquiry Demo',
		self::CATEGORY_MENU_PAGE_SLUG => 'Hierarchical Demo',
	];

	public const EXPECTED_CUSTOMERS = 8;
	public const EXPECTED_PRODUCTS  = 21;
	public const EXPECTED_ORDERS    = 10;

	public const CATEGORY_SLUGS = [
		'electronics',
		'computing',
		'laptops',
		'tablets',
		'mobile',
		'smartphones',
		'audio',
		'headphones',
		'speakers',
		'accessories',
		'power',
		'chargers',
		'connectivity',
		'usb-hubs',
		'protection',
		'cases-sleeves',
		'displays',
		'monitors',
	];

	/**
	 * Load a contextual task handler once and bind the demo orchestrator.
	 */
	private function load_task_handler( string $relative_path, string $class_name ): object {
		$full_path = wp_normalize_path( __DIR__ . '/' . ltrim( $relative_path, '/' ) );
		require_once $full_path;

		return new $class_name( $this );
	}

	/**
	 * Normalize handler results to string|WP_Error for Quick Demo Importer.
	 *
	 * @param mixed $result Return value from a handler method.
	 * @return string|WP_Error
	 */
	private function normalize_task_result( $result, string $default_error_code = 'qdimp_task_failed' ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( is_string( $result ) ) {
			return $result;
		}

		if ( is_array( $result ) ) {
			$message = isset( $result['message'] ) && is_string( $result['message'] ) && '' !== $result['message']
				? $result['message']
				: 'Task completed.';

			if ( array_key_exists( 'ok', $result ) && false === (bool) $result['ok'] ) {
				return new WP_Error( $default_error_code, $message );
			}

			return $message;
		}

		return 'Task completed.';
	}

	private function woo(): QDIMP_Task_WooCommerce {
		/** @var QDIMP_Task_WooCommerce $handler */
		$handler = $this->load_task_handler( 'tasks/woocommerce.php', 'QDIMP_Task_WooCommerce' );
		return $handler;
	}

	private function cart_import(): QDIMP_Task_Cart_Import {
		/** @var QDIMP_Task_Cart_Import $handler */
		$handler = $this->load_task_handler( 'tasks/cart-import.php', 'QDIMP_Task_Cart_Import' );
		return $handler;
	}

	private function order_picking(): QDIMP_Task_Order_Picking {
		/** @var QDIMP_Task_Order_Picking $handler */
		$handler = $this->load_task_handler( 'tasks/order-picking.php', 'QDIMP_Task_Order_Picking' );
		return $handler;
	}

	private function price_enquiry(): QDIMP_Task_Price_Enquiry {
		/** @var QDIMP_Task_Price_Enquiry $handler */
		$handler = $this->load_task_handler( 'tasks/price-enquiry.php', 'QDIMP_Task_Price_Enquiry' );
		return $handler;
	}

	private function category_menu(): QDIMP_Task_Category_Menu {
		/** @var QDIMP_Task_Category_Menu $handler */
		$handler = $this->load_task_handler( 'tasks/category-menu.php', 'QDIMP_Task_Category_Menu' );
		return $handler;
	}

	private function menu(): QDIMP_Task_Menu {
		/** @var QDIMP_Task_Menu $handler */
		$handler = $this->load_task_handler( 'tasks/menu.php', 'QDIMP_Task_Menu' );
		return $handler;
	}

	private function gallery_lightbox(): QDIMP_Task_Gallery_Lightbox {
		/** @var QDIMP_Task_Gallery_Lightbox $handler */
		$handler = $this->load_task_handler( 'tasks/gallery-lightbox.php', 'QDIMP_Task_Gallery_Lightbox' );
		return $handler;
	}

	public function prepare_gallery_lightbox_demo_post() {
		return $this->normalize_task_result(
			$this->gallery_lightbox()->prepare_demo_post(),
			'qdimp_gallery_lightbox_failed'
		);
	}

	private function image_sync_media(): QDIMP_Task_Image_Sync_Media {
		/** @var QDIMP_Task_Image_Sync_Media $handler */
		$handler = $this->load_task_handler( 'tasks/image-sync-media.php', 'QDIMP_Task_Image_Sync_Media' );
		return $handler;
	}

	public function prepare_image_sync_media() {
		return $this->normalize_task_result(
			$this->image_sync_media()->prepare_sync_media(),
			'qdimp_image_sync_media_failed'
		);
	}

	public function sync_demo_products_lookup() {
		return $this->normalize_task_result( $this->woo()->sync_demo_products_lookup(), 'qdimp_sync_products_failed' );
	}
	public function prepare_demo_customers() {
		return $this->normalize_task_result( $this->woo()->prepare_demo_customers(), 'qdimp_prepare_customers_failed' );
	}
	public function create_demo_orders() {
		return $this->normalize_task_result( $this->woo()->create_demo_orders(), 'qdimp_create_orders_failed' );
	}
	public function generate_product_catalog() {
		return $this->normalize_task_result( $this->woo()->generate_product_catalog(), 'qdimp_generate_catalog_failed' );
	}
	public function verify_woocommerce_data() {
		return $this->normalize_task_result( $this->woo()->verify_woocommerce_data(), 'qdimp_verify_woo_failed' );
	}
	public function prepare_cart_import_demo_page() {
		return $this->normalize_task_result( $this->cart_import()->prepare_demo_page(), 'qdimp_cart_import_page_failed' );
	}
	public function prepare_order_picking_demo_page() {
		return $this->normalize_task_result( $this->order_picking()->prepare_demo_page(), 'qdimp_order_picking_page_failed' );
	}
	public function prepare_price_enquiry_demo() {
		return $this->normalize_task_result( $this->price_enquiry()->prepare_demo_setup(), 'qdimp_price_enquiry_failed' );
	}
	public function ensure_demo_category_menu_page() {
		return $this->normalize_task_result( $this->category_menu()->prepare_demo_page(), 'qdimp_category_menu_failed' );
	}
	public function configure_primary_menu() {
		return $this->normalize_task_result( $this->menu()->configure_primary_menu(), 'qdimp_configure_menu_failed' );
	}
}