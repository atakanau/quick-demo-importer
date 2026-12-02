<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_WooCommerce {
	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	private function managed_meta_query(): array {
		return [
			[
				'key'     => QDIMP_Tasks_demo_atakanau::MANAGED_META,
				'value'   => '1',
				'compare' => '=',
			],
		];
	}

	/**
	 * @param string|array $status
	 * @return int[]|WP_Error
	 */
	private function get_managed_product_ids( $status ) {
		return wc_get_products( [
			'limit'      => -1,
			'status'     => $status,
			'return'     => 'ids',
			'meta_query' => $this->managed_meta_query(),
		] );
	}

	/**
	 * @param string[] $hooks
	 */
	private function toggle_order_emails( array $hooks, bool $enable ): void {
		$callback = '__return_false';
		foreach ( $hooks as $hook ) {
			if ( $enable ) {
				remove_filter( $hook, $callback, 999 );
			} else {
				add_filter( $hook, $callback, 999 );
			}
		}
	}

	/**
	 * @return string|WP_Error
	 */
	public function sync_demo_products_lookup() {
		if ( ! function_exists( 'wc_get_products' ) || ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'qdimp_wc_crud_missing', 'WooCommerce product CRUD functions are unavailable.' );
		}

		$product_ids = $this->get_managed_product_ids( [ 'publish', 'draft', 'private' ] );
		if ( is_wp_error( $product_ids ) ) {
			return $product_ids;
		}

		$synced = 0;
		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( (int) $pid );
			if ( ! $product || ! is_object( $product ) ) {
				continue;
			}
			if ( 'publish' !== $product->get_status() ) {
				$product->set_status( 'publish' );
			}
			$product->save();
			$synced++;
		}

		if ( class_exists( 'WC_Data_Store' ) && ! empty( $product_ids ) ) {
			try {
				$store = WC_Data_Store::load( 'product' );
				if ( is_object( $store ) && method_exists( $store, 'update_lookup_table' ) ) {
					foreach ( $product_ids as $pid ) {
						$store->update_lookup_table( (int) $pid, 'wc_product_meta_lookup' );
					}
				}
			} catch ( Throwable $e ) {
				return new WP_Error( 'qdimp_lookup_failed', 'Failed updating product lookup table: ' . $e->getMessage() );
			}
		}

		return "Synced {$synced} demo products via WooCommerce CRUD.";
	}

	/**
	 * @return string|WP_Error
	 */
	public function prepare_demo_customers() {
		if ( ! function_exists( 'wc_create_new_customer' ) ) {
			return new WP_Error( 'qdimp_wc_customer_missing', 'WooCommerce customer API is unavailable.' );
		}

		$customers = [
			[ 'email' => 'liam.carter@example.com',  'first' => 'Liam',   'last' => 'Carter',  'city' => 'Austin',   'postcode' => '78701', 'state' => 'TX', 'country' => 'US', 'addr' => '410 Congress Ave' ],
			[ 'email' => 'emma.bennett@example.com', 'first' => 'Emma',   'last' => 'Bennett', 'city' => 'Seattle',  'postcode' => '98101', 'state' => 'WA', 'country' => 'US', 'addr' => '1201 Pine St' ],
			[ 'email' => 'noah.brooks@example.com',  'first' => 'Noah',   'last' => 'Brooks',  'city' => 'Denver',   'postcode' => '80202', 'state' => 'CO', 'country' => 'US', 'addr' => '1600 Blake St' ],
			[ 'email' => 'olivia.hayes@example.com', 'first' => 'Olivia', 'last' => 'Hayes',   'city' => 'Boston',   'postcode' => '02108', 'state' => 'MA', 'country' => 'US', 'addr' => '85 Beacon St' ],
			[ 'email' => 'ethan.reed@example.com',   'first' => 'Ethan',  'last' => 'Reed',    'city' => 'Chicago',  'postcode' => '60601', 'state' => 'IL', 'country' => 'US', 'addr' => '233 N Michigan Ave' ],
			[ 'email' => 'ava.turner@example.com',   'first' => 'Ava',    'last' => 'Turner',  'city' => 'Portland', 'postcode' => '97205', 'state' => 'OR', 'country' => 'US', 'addr' => '900 SW 5th Ave' ],
			[ 'email' => 'lucas.foster@example.com', 'first' => 'Lucas',  'last' => 'Foster',  'city' => 'Atlanta',  'postcode' => '30303', 'state' => 'GA', 'country' => 'US', 'addr' => '75 Peachtree St' ],
			[ 'email' => 'mia.morgan@example.com',   'first' => 'Mia',    'last' => 'Morgan',  'city' => 'Miami',    'postcode' => '33131', 'state' => 'FL', 'country' => 'US', 'addr' => '701 Brickell Ave' ],
		];

		$prepared = 0;
		add_filter( 'woocommerce_email_enabled_customer_new_account', '__return_false', 999 );

		try {
			foreach ( $customers as $customer ) {
				$user = get_user_by( 'email', $customer['email'] );
				if ( $user ) {
					$user_id = (int) $user->ID;
					if ( '1' !== get_user_meta( $user_id, QDIMP_Tasks_demo_atakanau::MANAGED_META, true ) ) {
						return new WP_Error( 'qdimp_non_demo_user', 'Email belongs to a non-demo account: ' . $customer['email'] );
					}
				} else {
					$username = sanitize_user( current( explode( '@', $customer['email'] ) ), true );
					$user_id  = wc_create_new_customer( $customer['email'], $username, wp_generate_password( 20, true, false ) );
					if ( is_wp_error( $user_id ) ) {
						return $user_id;
					}
					if ( ! $user_id || ! is_numeric( $user_id ) ) {
						return new WP_Error( 'qdimp_customer_failed', 'Customer creation failed: ' . $customer['email'] );
					}
					$user_id = (int) $user_id;
				}

				update_user_meta( $user_id, 'first_name', $customer['first'] );
				update_user_meta( $user_id, 'last_name', $customer['last'] );
				update_user_meta( $user_id, QDIMP_Tasks_demo_atakanau::MANAGED_META, '1' );
				update_user_meta( $user_id, QDIMP_Tasks_demo_atakanau::VERSION_META, QDIMP_Tasks_demo_atakanau::DEMO_VERSION );

				foreach ( [ 'billing', 'shipping' ] as $prefix ) {
					$address_data = [
						'first_name' => $customer['first'],
						'last_name'  => $customer['last'],
						'address_1'  => $customer['addr'],
						'city'       => $customer['city'],
						'postcode'   => $customer['postcode'],
						'state'      => $customer['state'],
						'country'    => $customer['country'],
						'email'      => $customer['email'],
					];
					foreach ( $address_data as $key => $value ) {
						update_user_meta( $user_id, "{$prefix}_{$key}", $value );
					}
				}
				$prepared++;
			}
		} finally {
			remove_filter( 'woocommerce_email_enabled_customer_new_account', '__return_false', 999 );
		}

		return "Prepared {$prepared} demo customers.";
	}

	private function find_existing_order_id_by_ref( string $ref ): int {
		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders( [
				'limit'      => 1,
				'return'     => 'ids',
				'status'     => 'any',
				'meta_query' => [
					[
						'key'     => QDIMP_Tasks_demo_atakanau::ORDER_REF_META,
						'value'   => $ref,
						'compare' => '=',
					],
				],
			] );
			if ( ! is_wp_error( $orders ) && ! empty( $orders ) ) {
				return (int) reset( $orders );
			}
		}

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) ) {
			$post_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
					QDIMP_Tasks_demo_atakanau::ORDER_REF_META,
					$ref
				)
			);
			if ( $post_id ) {
				return (int) $post_id;
			}
		}

		return 0;
	}

	/**
	 * @return string|WP_Error
	 */
	public function create_demo_orders() {
		if ( ! function_exists( 'wc_create_order' ) || ! function_exists( 'wc_get_product_id_by_sku' ) || ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'qdimp_wc_order_missing', 'Required WooCommerce order or product functions are unavailable.' );
		}

		$orders_spec = [
			[ 'ref' => 'AU-ORD-001', 'email' => 'liam.carter@example.com',  'status' => 'processing', 'items' => [ [ 'AU-LAP-001', 1 ], [ 'AU-ACC-002', 1 ] ] ],
			[ 'ref' => 'AU-ORD-002', 'email' => 'emma.bennett@example.com', 'status' => 'processing', 'items' => [ [ 'AU-AUD-001', 3 ] ] ],
			[ 'ref' => 'AU-ORD-003', 'email' => 'noah.brooks@example.com',  'status' => 'processing', 'items' => [ [ 'AU-PHN-001', 1 ], [ 'AU-ACC-001', 2 ], [ 'AU-ACC-003', 1 ] ] ],
			[ 'ref' => 'AU-ORD-004', 'email' => 'liam.carter@example.com',  'status' => 'processing', 'items' => [ [ 'AU-TAB-001', 1 ], [ 'AU-ACC-004', 1 ] ] ],
			[ 'ref' => 'AU-ORD-005', 'email' => 'olivia.hayes@example.com', 'status' => 'completed',  'items' => [ [ 'AU-LAP-002', 1 ], [ 'AU-AUD-002', 1 ] ] ],
			[ 'ref' => 'AU-ORD-006', 'email' => 'ethan.reed@example.com',   'status' => 'completed',  'items' => [ [ 'AU-PHN-002', 1 ], [ 'AU-ACC-001', 1 ] ] ],
			[ 'ref' => 'AU-ORD-007', 'email' => 'ava.turner@example.com',   'status' => 'completed',  'items' => [ [ 'AU-DSP-001', 1 ], [ 'AU-ACC-002', 1 ] ] ],
			[ 'ref' => 'AU-ORD-008', 'email' => 'lucas.foster@example.com', 'status' => 'on-hold',    'items' => [ [ 'AU-LAP-003', 1 ], [ 'AU-ACC-004', 2 ] ] ],
			[ 'ref' => 'AU-ORD-009', 'email' => 'mia.morgan@example.com',   'status' => 'on-hold',    'items' => [ [ 'AU-AUD-003', 1 ], [ 'AU-AUD-004', 1 ] ] ],
			[ 'ref' => 'AU-ORD-010', 'email' => 'emma.bennett@example.com', 'status' => 'cancelled',  'items' => [ [ 'AU-TAB-004', 2 ] ] ],
		];

		$users_by_email    = [];
		$products_by_sku   = [];
		$missing_customers = [];
		$missing_products  = [];

		foreach ( $orders_spec as $spec ) {
			if ( ! isset( $users_by_email[ $spec['email'] ] ) ) {
				$user = get_user_by( 'email', $spec['email'] );
				if ( ! $user ) {
					$missing_customers[] = $spec['email'] . ' (user not found)';
				} elseif ( '1' !== get_user_meta( (int) $user->ID, QDIMP_Tasks_demo_atakanau::MANAGED_META, true ) ) {
					$missing_customers[] = $spec['email'] . ' (not demo-managed)';
				} else {
					$users_by_email[ $spec['email'] ] = $user;
				}
			}

			foreach ( $spec['items'] as $item ) {
				$sku = (string) $item[0];
				$qty = (int) $item[1];
				if ( $qty < 1 ) {
					return new WP_Error( 'qdimp_invalid_qty', "Invalid quantity ({$qty}) for SKU {$sku} in order {$spec['ref']}." );
				}
				if ( ! isset( $products_by_sku[ $sku ] ) ) {
					$product_id = wc_get_product_id_by_sku( $sku );
					$product    = $product_id ? wc_get_product( $product_id ) : false;
					if ( ! $product || ! is_object( $product ) ) {
						$missing_products[] = $sku;
					} else {
						$products_by_sku[ $sku ] = $product;
					}
				}
			}
		}

		$missing_customers = array_unique( $missing_customers );
		$missing_products  = array_unique( $missing_products );

		if ( ! empty( $missing_customers ) || ! empty( $missing_products ) ) {
			$errors = [];
			if ( ! empty( $missing_customers ) ) {
				$errors[] = 'Missing demo customers: ' . implode( ', ', $missing_customers );
			}
			if ( ! empty( $missing_products ) ) {
				$errors[] = 'Missing SKUs: ' . implode( ', ', $missing_products );
			}
			return new WP_Error( 'qdimp_order_preflight_failed', implode( ' | ', $errors ) );
		}

		$email_hooks = [
			'woocommerce_email_enabled_new_order',
			'woocommerce_email_enabled_customer_processing_order',
			'woocommerce_email_enabled_customer_completed_order',
			'woocommerce_email_enabled_customer_on_hold_order',
			'woocommerce_email_enabled_cancelled_order',
		];

		$created = 0;
		$skipped = 0;
		$this->toggle_order_emails( $email_hooks, false );

		try {
			foreach ( $orders_spec as $spec ) {
				if ( $this->find_existing_order_id_by_ref( $spec['ref'] ) > 0 ) {
					$skipped++;
					continue;
				}

				$user  = $users_by_email[ $spec['email'] ];
				$order = wc_create_order( [ 'customer_id' => (int) $user->ID ] );
				if ( is_wp_error( $order ) ) {
					return $order;
				}
				if ( ! $order || ! is_object( $order ) ) {
					return new WP_Error( 'qdimp_order_create_failed', "WooCommerce could not create order {$spec['ref']}." );
				}

				try {
					foreach ( $spec['items'] as [ $sku, $qty ] ) {
						if ( ! $order->add_product( $products_by_sku[ $sku ], (int) $qty ) ) {
							throw new RuntimeException( "Could not add SKU {$sku} (qty={$qty}) to order {$spec['ref']}." );
						}
					}

					$uid     = (int) $user->ID;
					$address = [
						'first_name' => (string) get_user_meta( $uid, 'billing_first_name', true ),
						'last_name'  => (string) get_user_meta( $uid, 'billing_last_name', true ),
						'address_1'  => (string) get_user_meta( $uid, 'billing_address_1', true ),
						'city'       => (string) get_user_meta( $uid, 'billing_city', true ),
						'state'      => (string) get_user_meta( $uid, 'billing_state', true ),
						'postcode'   => (string) get_user_meta( $uid, 'billing_postcode', true ),
						'country'    => (string) get_user_meta( $uid, 'billing_country', true ),
						'email'      => (string) $spec['email'],
					];

					$order->set_address( $address, 'billing' );
					$order->set_address( $address, 'shipping' );
					$order->calculate_totals();
					$order->update_meta_data( QDIMP_Tasks_demo_atakanau::ORDER_REF_META, $spec['ref'] );
					$order->update_meta_data( QDIMP_Tasks_demo_atakanau::MANAGED_META, '1' );
					$order->update_meta_data( QDIMP_Tasks_demo_atakanau::VERSION_META, QDIMP_Tasks_demo_atakanau::DEMO_VERSION );
					$order->set_status( $spec['status'] );
					$order->save();
					$created++;
				} catch ( Throwable $error ) {
					if ( method_exists( $order, 'delete' ) ) {
						$order->delete( true );
					}
					return new WP_Error( 'qdimp_order_item_failed', "[{$spec['ref']}] " . $error->getMessage() );
				}
			}
		} finally {
			$this->toggle_order_emails( $email_hooks, true );
		}

		return "Orders created: {$created}, skipped (existing): {$skipped}.";
	}

	/**
	 * @return string|WP_Error
	 */
	public function generate_product_catalog() {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return new WP_Error( 'qdimp_wc_products_missing', 'WooCommerce products API is unavailable.' );
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return new WP_Error( 'qdimp_upload_dir_missing', 'Uploads directory is not available.' );
		}

		$target_dir = trailingslashit( $upload['basedir'] ) . QDIMP_Tasks_demo_atakanau::CATALOG_DIR_NAME;
		if ( ! wp_mkdir_p( $target_dir ) && ! is_dir( $target_dir ) ) {
			return new WP_Error( 'qdimp_mkdir_failed', "Cannot create directory: {$target_dir}" );
		}

		$csv_path = trailingslashit( $target_dir ) . QDIMP_Tasks_demo_atakanau::CATALOG_FILE_NAME;
		$fh       = @fopen( $csv_path, 'wb' );
		if ( false === $fh ) {
			return new WP_Error( 'qdimp_csv_open_failed', "Cannot write CSV file: {$csv_path}" );
		}

		if ( false === fputcsv( $fh, [ 'SKU', 'Slug', 'Name', 'Category' ], ',', '"', '\\' ) ) {
			fclose( $fh );
			return new WP_Error( 'qdimp_csv_header_failed', 'Could not write the CSV header.' );
		}

		$products = wc_get_products( [
			'limit'      => -1,
			'status'     => 'publish',
			'return'     => 'objects',
			'meta_query' => $this->managed_meta_query(),
		] );

		if ( is_wp_error( $products ) ) {
			fclose( $fh );
			return $products;
		}

		$count = 0;
		foreach ( $products as $product ) {
			if ( ! is_object( $product ) ) {
				continue;
			}
			$sku = $product->get_sku();
			if ( '' === $sku ) {
				continue;
			}
			$terms         = wp_get_post_terms( $product->get_id(), 'product_cat', [ 'fields' => 'names' ] );
			$category_name = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? implode( ', ', $terms ) : '';
			if ( false === fputcsv( $fh, [ $sku, $product->get_slug(), $product->get_name(), $category_name ], ',', '"', '\\' ) ) {
				fclose( $fh );
				return new WP_Error( 'qdimp_csv_row_failed', 'Could not write a product row to the catalog CSV.' );
			}
			$count++;
		}

		if ( ! fclose( $fh ) ) {
			return new WP_Error( 'qdimp_csv_close_failed', 'Could not close the catalog CSV file.' );
		}

		return "Generated {$count} demo product rows at {$csv_path}.";
	}

	/**
	 * @return string|WP_Error
	 */
	public function verify_woocommerce_data() {
		if ( ! function_exists( 'wc_get_products' ) || ! function_exists( 'wc_get_orders' ) || ! taxonomy_exists( 'product_cat' ) ) {
			return new WP_Error( 'qdimp_verify_api_missing', 'Required WooCommerce APIs or product category taxonomy are unavailable.' );
		}

		$products = $this->get_managed_product_ids( 'publish' );
		$orders   = wc_get_orders( [
			'limit'      => -1,
			'return'     => 'ids',
			'meta_query' => $this->managed_meta_query(),
		] );
		$customer_query = new WP_User_Query( [
			'number'     => -1,
			'fields'     => 'ID',
			'meta_query' => $this->managed_meta_query(),
		] );
		$category_terms = get_terms( [
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'slug'       => QDIMP_Tasks_demo_atakanau::CATEGORY_SLUGS,
			'fields'     => 'slugs',
		] );

		if ( is_wp_error( $products ) || is_wp_error( $orders ) || is_wp_error( $category_terms ) ) {
			return new WP_Error( 'qdimp_verify_query_failed', 'Could not retrieve all WooCommerce verification data.' );
		}

		$product_count           = count( $products );
		$customer_count          = count( $customer_query->get_results() );
		$order_count             = count( $orders );
		$category_count          = count( $category_terms );
		$expected_category_count = count( QDIMP_Tasks_demo_atakanau::CATEGORY_SLUGS );

		$ok = (
			$product_count === QDIMP_Tasks_demo_atakanau::EXPECTED_PRODUCTS &&
			$customer_count === QDIMP_Tasks_demo_atakanau::EXPECTED_CUSTOMERS &&
			$order_count === QDIMP_Tasks_demo_atakanau::EXPECTED_ORDERS &&
			$category_count === $expected_category_count
		);

		$summary = sprintf(
			'WooCommerce stage %s. Products: %d/%d, Customers: %d/%d, Orders: %d/%d, Product Categories: %d/%d.',
			$ok ? 'verified' : 'verification failed',
			$product_count,
			QDIMP_Tasks_demo_atakanau::EXPECTED_PRODUCTS,
			$customer_count,
			QDIMP_Tasks_demo_atakanau::EXPECTED_CUSTOMERS,
			$order_count,
			QDIMP_Tasks_demo_atakanau::EXPECTED_ORDERS,
			$category_count,
			$expected_category_count
		);

		return $ok ? $summary : new WP_Error( 'qdimp_verify_failed', $summary );
	}
}