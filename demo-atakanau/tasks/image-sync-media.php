<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_Image_Sync_Media {

	private const PRODUCT_LIMIT = 6;
	private const POST_LIMIT    = 3;
	private const IMAGE_EXT     = 'png';
	private const SOURCE_META   = '_atakanau_sync_source_key';

	private const COLOR_PALETTE = array(
		array( '6622AA', 'FFFF66' ),
		array( 'DD9900', '001122' ),
		array( '005577', 'FFEE00' ),
		array( 'FF88AA', '002222' ),
		array( '11BBAA', '330033' ),
		array( '220055', 'FF8800' ),
		array( '443322', '99FFAA' ),
		array( '22CC77', '330022' ),
		array( '992222', 'EEFF00' ),
	);

	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	/**
	 * Generate and register Image Sync media.
	 *
	 * @return string|WP_Error
	 */
	public function prepare_sync_media() {
		$plan = $this->build_media_plan();

		if ( empty( $plan ) ) {
			return new WP_Error(
				'qdimp_sync_media_empty_plan',
				'No published products or posts found.'
			);
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$created = 0;
		$skipped = 0;

		foreach ( $plan as $item ) {
			$result = $this->prepare_media_item( $item );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			'created' === $result ? $created++ : $skipped++;
		}

		return sprintf(
			'Image Sync media prepared: %d created, %d already existing.',
			$created,
			$skipped
		);
	}

	/**
	 * Build the media plan.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function build_media_plan(): array {
		$plan         = array();
		$product_ids  = $this->get_published_ids( 'product', self::PRODUCT_LIMIT );
		$counts_cycle = array( 1, 2, 3 );

		foreach ( $product_ids as $index => $product_id ) {
			$count = $counts_cycle[ $index % 3 ];

			for ( $seq = 1; $seq <= $count; $seq++ ) {
				$plan[] = array(
					'target_id'  => $product_id,
					'post_type'  => 'product',
					'seq'        => $seq,
					'group_index' => $index,
					'source_key' => sprintf( 'product-%d-%d', $product_id, $seq ),
					'text'       => sprintf( 'P%d-%d', $product_id, $seq ),
				);
			}
		}

		foreach ( $this->get_published_ids( 'post', self::POST_LIMIT ) as $index => $post_id ) {
			$plan[] = array(
				'target_id'   => $post_id,
				'post_type'   => 'post',
				'seq'         => 1,
				'group_index' => $index,
				'source_key'  => sprintf( 'post-%d-1', $post_id ),
				'text'        => sprintf( 'A%d-1', $post_id ),
			);
		}

		return $plan;
	}

	/**
	 * Get published post IDs.
	 *
	 * @return int[]
	 */
	private function get_published_ids( string $post_type, int $limit ): array {
		if ( 'product' === $post_type && function_exists( 'wc_get_products' ) ) {
			$ids = wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => $limit,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'ids',
				)
			);

			if ( is_array( $ids ) ) {
				return array_map( 'intval', $ids );
			}
		}

		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		return array_map( 'intval', $query->posts );
	}

	/**
	 * Prepare one media item.
	 *
	 * @param array<string, mixed> $item
	 * @return string|WP_Error
	 */
	private function prepare_media_item( array $item ) {
		$target_id = (int) $item['target_id'];
		$seq       = (int) $item['seq'];
		$filename  = sprintf( '%d-%d.%s', $target_id, $seq, self::IMAGE_EXT );

		$existing = $this->find_source_attachment( $item['source_key'] );

		if ( is_wp_error( $existing ) ) {
			return $existing;
		}

		if ( $existing instanceof WP_Post ) {
			$existing_file = get_attached_file( $existing->ID );

			return is_string( $existing_file ) && is_file( $existing_file )
				? 'skipped'
				: new WP_Error(
					'qdimp_sync_media_existing_file_missing',
					sprintf( 'Existing media attachment %d has no accessible file.', $existing->ID )
				);
		}

		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['path'] ) ) {
			return new WP_Error(
				'qdimp_sync_media_upload_dir_error',
				'Could not resolve WordPress uploads directory.'
			);
		}

		if ( ! wp_mkdir_p( $uploads['path'] ) ) {
			return new WP_Error(
				'qdimp_sync_media_directory_error',
				'Could not create the WordPress uploads directory.'
			);
		}

		$target_path = trailingslashit( $uploads['path'] ) . $filename;

		if ( file_exists( $target_path ) ) {
			return new WP_Error(
				'qdimp_sync_media_target_exists',
				sprintf( 'Target file "%s" already exists. Refusing to overwrite it.', $filename )
			);
		}

		if ( $this->is_target_file_registered( $filename ) ) {
			return new WP_Error(
				'qdimp_sync_media_target_registered',
				sprintf( 'Another media attachment already uses "%s".', $filename )
			);
		}

		$image_data = $this->download_image(
			$this->build_image_url( $item, $filename )
		);

		if ( is_wp_error( $image_data ) ) {
			return $image_data;
		}

		$upload = wp_upload_bits( $filename, null, $image_data );

		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error(
				'qdimp_sync_media_upload_error',
				sprintf( 'Could not save image "%s": %s', $filename, $upload['error'] )
			);
		}

		if (
			empty( $upload['file'] ) ||
			! is_file( $upload['file'] ) ||
			$filename !== wp_basename( $upload['file'] )
		) {
			if ( ! empty( $upload['file'] ) && is_file( $upload['file'] ) ) {
				wp_delete_file( $upload['file'] );
			}

			return new WP_Error(
				'qdimp_sync_media_upload_invalid',
				sprintf( 'WordPress could not save the image with the expected filename "%s".', $filename )
			);
		}

		$target_path = $upload['file'];

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => pathinfo( $filename, PATHINFO_FILENAME ),
				'post_name'      => sanitize_title( pathinfo( $filename, PATHINFO_FILENAME ) ),
				'post_status'    => 'inherit',
			),
			$target_path,
			0,
			true
		);

		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			wp_delete_file( $target_path );

			return is_wp_error( $attachment_id )
				? $attachment_id
				: new WP_Error(
					'qdimp_sync_media_attachment_insert_error',
					sprintf( 'Could not register "%s" in Media Library.', $filename )
				);
		}

		update_post_meta( $attachment_id, self::SOURCE_META, $item['source_key'] );

		$metadata = wp_generate_attachment_metadata( $attachment_id, $target_path );

		if ( ! is_array( $metadata ) ) {
			wp_delete_attachment( $attachment_id, true );

			return new WP_Error(
				'qdimp_sync_media_metadata_error',
				sprintf( 'Could not generate attachment metadata for "%s".', $filename )
			);
		}

		wp_update_attachment_metadata( $attachment_id, $metadata );

		return 'created';
	}

	/**
	 * Build an Image Faker URL.
	 *
	 * @param array<string, mixed> $item
	 */
	private function build_image_url( array $item, string $filename ): string {
		$index = (int) $item['group_index'];

		if ( 'post' === $item['post_type'] ) {
			$index += self::PRODUCT_LIMIT;
		}

		$colors = self::COLOR_PALETTE[ $index % count( self::COLOR_PALETTE ) ];

		$url = sprintf(
			'https://imagefaker.access.mx.com/400x300/%s/%s/%s',
			$colors[0],
			$colors[1],
			rawurlencode( $filename )
		);

		return add_query_arg(
			array(
				'text'      => $item['text'],
				'font_size' => 120,
				'font'      => 'yanone',
			),
			$url
		);
	}

	/**
	 * Download and validate a PNG image.
	 *
	 * @return string|WP_Error
	 */
	private function download_image( string $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 30,
				'redirection'         => 3,
				'sslverify'           => true,
				'limit_response_size' => 5 * MB_IN_BYTES,
				'headers'             => array( 'Accept' => 'image/png' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'qdimp_sync_media_download_error',
				'Image Faker request failed: ' . $response->get_error_message()
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status ) {
			return new WP_Error(
				'qdimp_sync_media_http_error',
				sprintf( 'Image Faker returned HTTP status %d.', $status )
			);
		}

		$body = wp_remote_retrieve_body( $response );

		if ( ! is_string( $body ) || '' === $body ) {
			return new WP_Error(
				'qdimp_sync_media_empty_response',
				'Image Faker returned an empty response.'
			);
		}

		if ( strlen( $body ) > 5 * MB_IN_BYTES ) {
			return new WP_Error(
				'qdimp_sync_media_image_too_large',
				'Downloaded image exceeds the 5 MB size limit.'
			);
		}

		$image_info = getimagesizefromstring( $body );

		if (
			false === $image_info ||
			'image/png' !== $image_info['mime'] ||
			400 !== (int) $image_info[0] ||
			300 !== (int) $image_info[1]
		) {
			return new WP_Error(
				'qdimp_sync_media_invalid_image',
				'Image Faker did not return a valid 400x300 PNG image.'
			);
		}

		return $body;
	}

	/**
	 * Find an attachment by its source key.
	 *
	 * @return WP_Post|WP_Error|null
	 */
	private function find_source_attachment( string $source_key ) {
		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 2,
				'meta_query'     => array(
					array(
						'key'     => self::SOURCE_META,
						'value'   => $source_key,
						'compare' => '=',
					),
				),
			)
		);

		if ( 1 === count( $attachments ) ) {
			return $attachments[0];
		}

		if ( count( $attachments ) > 1 ) {
			return new WP_Error(
				'qdimp_sync_media_duplicate_source',
				sprintf( 'Multiple attachments found for source key "%s".', $source_key )
			);
		}

		return null;
	}

	/**
	 * Check whether another attachment uses the target filename.
	 */
	private function is_target_file_registered( string $filename ): bool {
		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_wp_attached_file',
						'value'   => $filename,
						'compare' => 'LIKE',
					),
				),
			)
		);

		foreach ( $attachments as $attachment_id ) {
			$attached_file = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );

			if ( $filename === wp_basename( $attached_file ) ) {
				return true;
			}
		}

		return false;
	}
}