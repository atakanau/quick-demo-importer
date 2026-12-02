<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_Gallery_Lightbox {
	public const PAGE_SLUG    = 'gallery-lightbox-demo';
	public const PAGE_TITLE   = 'Gallery Lightbox Demo';
	private const CSS_CLASS   = 'atakanau_bgtcl_auto_container';
	private const IMAGE_SLUGS = [
		'gallery-technology',
		'gallery-architecture',
		'gallery-nature',
		'gallery-design',
	];

	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	/**
	 * Create or update the Gallery Lightbox Demo page using a Gutenberg Gallery block.
	 *
	 * @return string|WP_Error
	 */
	public function prepare_demo_post() {
		$attachments = [];
		$image_ids   = [];

		foreach ( self::IMAGE_SLUGS as $slug ) {
			$attachment = $this->find_attachment_by_slug( $slug );
			if ( ! $attachment instanceof WP_Post ) {
				return new WP_Error(
					'qdimp_gallery_media_missing',
					sprintf( 'Required media attachment not found for slug "%s".', $slug )
				);
			}

			$attachment_id = (int) $attachment->ID;
			$thumb_url     = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
			if ( ! is_string( $thumb_url ) || '' === $thumb_url ) {
				$thumb_url = wp_get_attachment_url( $attachment_id );
			}

			$full_url = wp_get_attachment_url( $attachment_id );

			if ( ! is_string( $thumb_url ) || '' === $thumb_url || ! is_string( $full_url ) || '' === $full_url ) {
				return new WP_Error(
					'qdimp_gallery_media_url_missing',
					sprintf( 'Could not resolve URLs for media attachment "%s".', $slug )
				);
			}

			$alt = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
			if ( '' === $alt ) {
				$alt = get_the_title( $attachment_id );
			}

			$image_ids[]   = $attachment_id;
			$attachments[] = [
				'id'       => $attachment_id,
				'slug'     => $slug,
				'url'      => $thumb_url,
				'full_url' => $full_url,
				'alt'      => $alt,
			];
		}

		$content = $this->build_gallery_page_content( $attachments, $image_ids );
		$page_id = $this->upsert_demo_page( self::PAGE_SLUG, self::PAGE_TITLE, $content );

		if ( $page_id <= 0 ) {
			return new WP_Error(
				'qdimp_gallery_page_failed',
				'Could not create or update the Gallery Lightbox Demo page.'
			);
		}

		return sprintf(
			'Prepared gallery lightbox demo page (ID=%d, slug=%s) with %d images.',
			$page_id,
			self::PAGE_SLUG,
			count( $attachments )
		);
	}

	/**
	 * Locate a media attachment post by its post_name slug.
	 */
	private function find_attachment_by_slug( string $slug ): ?WP_Post {
		$query = new WP_Query(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'name'           => sanitize_title( $slug ),
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			]
		);

		if ( ! empty( $query->posts ) && $query->posts[0] instanceof WP_Post ) {
			return $query->posts[0];
		}

		return null;
	}

	/**
	 * Build valid Gutenberg block markup with a single-sentence usage instruction and Gallery block.
	 *
	 * @param array<int, array{id:int, slug:string, url:string, full_url:string, alt:string}> $attachments
	 * @param array<int, int> $image_ids
	 */
	private function build_gallery_page_content( array $attachments, array $image_ids ): string {
		$intro = '<!-- wp:paragraph -->' . "\n"
			. '<p>Click any thumbnail image below to open the interactive carousel lightbox.</p>' . "\n"
			. '<!-- /wp:paragraph -->';

		$image_blocks = [];

		foreach ( $attachments as $item ) {
			$img_attrs = wp_json_encode(
				[
					'id'              => $item['id'],
					'sizeSlug'        => 'thumbnail',
					'linkDestination' => 'media',
				],
				JSON_UNESCAPED_SLASHES
			);

			$image_blocks[] = '<!-- wp:image ' . $img_attrs . ' -->' . "\n"
				. '<figure class="wp-block-image size-thumbnail"><a href="' . esc_url( $item['full_url'] ) . '">'
				. '<img src="' . esc_url( $item['url'] ) . '" alt="' . esc_attr( $item['alt'] ) . '" class="wp-image-' . (int) $item['id'] . '"/>'
				. '</a></figure>' . "\n"
				. '<!-- /wp:image -->';
		}

		$gallery_attrs = wp_json_encode(
			[
				'ids'             => $image_ids,
				'linkTo'          => 'media',
				'sizeSlug'        => 'thumbnail',
				'className'       => self::CSS_CLASS,
				'imageCrop'       => true,
				'linkDestination' => 'media',
			],
			JSON_UNESCAPED_SLASHES
		);

		$gallery_block = '<!-- wp:gallery ' . $gallery_attrs . ' -->' . "\n"
			. '<figure class="wp-block-gallery has-nested-images columns-default is-cropped ' . esc_attr( self::CSS_CLASS ) . '">' . "\n"
			. implode( "\n", $image_blocks ) . "\n"
			. '</figure>' . "\n"
			. '<!-- /wp:gallery -->';

		return $intro . "\n\n" . $gallery_block;
	}

	/**
	 * Create or update a published page by slug idempotently.
	 */
	private function upsert_demo_page( string $slug, string $title, string $content ): int {
		$existing = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $existing instanceof WP_Post ) {
			$updated = wp_update_post(
				[
					'ID'           => (int) $existing->ID,
					'post_title'   => $title,
					'post_name'    => $slug,
					'post_content' => $content,
					'post_status'  => 'publish',
				],
				true
			);

			return is_wp_error( $updated ) ? 0 : (int) $existing->ID;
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