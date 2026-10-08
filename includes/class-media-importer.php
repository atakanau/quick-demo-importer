<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import files from a demo profile images directory into the Media Library.
 */
class QDIMP_Media_Importer {

	/**
	 * @param string $demo
	 * @param array  $step Pipeline step (directory optional, default "images").
	 * @return string|WP_Error
	 */
	public static function import( $demo, $step ) {
		try {
			return self::import_inner( $demo, $step );
		} catch ( Throwable $e ) {
			return new WP_Error(
				'media_exception',
				sprintf(
					/* translators: %s: exception message */
					__( 'Media import failed: %s', 'quick-demo-importer' ),
					$e->getMessage()
				)
			);
		}
	}

	/**
	 * @param string $demo
	 * @param array  $step
	 * @return string|WP_Error
	 */
	private static function import_inner( $demo, $step ) {
		$demo_dir = QDIMP_Demo_Config::get_demo_dir( $demo );
		if ( null === $demo_dir ) {
			return new WP_Error( 'demo_dir_missing', __( 'Demo directory not found.', 'quick-demo-importer' ) );
		}

		$subdir = isset( $step['directory'] ) ? (string) $step['directory'] : 'images';
		$subdir = trim( str_replace( array( '..', "\0", '\\' ), '', $subdir ), '/' );
		if ( '' === $subdir ) {
			$subdir = 'images';
		}

		$base = wp_normalize_path( trailingslashit( $demo_dir ) );
		$dir  = wp_normalize_path( $base . $subdir );

		if ( ! str_starts_with( $dir, $base ) || ! QDIMP_Filesystem::is_dir( $dir ) ) {
			return new WP_Error(
				'images_dir_missing',
				sprintf(
					/* translators: %s: relative directory name */
					__( 'Media directory not found in demo profile: %s', 'quick-demo-importer' ),
					$subdir
				)
			);
		}

		$files = self::list_image_files( $dir );
		if ( empty( $files ) ) {
			return __( 'No image files found to import.', 'quick-demo-importer' );
		}

		self::load_dependencies();

		$imported = 0;
		$skipped  = 0;

		foreach ( $files as $absolute ) {
			$result = self::import_file( $absolute );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( 'skipped' === $result ) {
				$skipped++;
			} else {
				$imported++;
			}
		}

		return sprintf(
			/* translators: 1: imported count, 2: skipped count */
			__( 'Media import finished: %1$d imported, %2$d already present.', 'quick-demo-importer' ),
			$imported,
			$skipped
		);
	}

	/**
	 * @param string $dir Absolute directory.
	 * @return string[] Absolute file paths.
	 */
	private static function list_image_files( $dir ) {
		$fs = QDIMP_Filesystem::fs();
		if ( ! $fs ) {
			return array();
		}

		$list = $fs->dirlist( $dir, false );
		if ( ! is_array( $list ) ) {
			return array();
		}

		$allowed = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'ico' );
		$files   = array();

		foreach ( $list as $name => $meta ) {
			if ( is_array( $meta ) && isset( $meta['type'] ) && 'd' === $meta['type'] ) {
				continue;
			}
			$ext = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $allowed, true ) ) {
				continue;
			}
			$path = trailingslashit( $dir ) . $name;
			if ( QDIMP_Filesystem::is_file( $path ) ) {
				$files[] = $path;
			}
		}

		sort( $files );
		return $files;
	}

	/**
	 * @param string $absolute Absolute path to image.
	 * @return string|WP_Error "imported", "skipped", or error.
	 */
	private static function import_file( $absolute ) {
		$filename = basename( $absolute );
		$slug     = sanitize_title( pathinfo( $filename, PATHINFO_FILENAME ) );

		if ( '' !== $slug && self::find_attachment_by_slug( $slug ) ) {
			return 'skipped';
		}

		$contents = QDIMP_Filesystem::get_contents( $absolute );
		if ( false === $contents || '' === $contents ) {
			return new WP_Error(
				'media_read_failed',
				sprintf(
					/* translators: %s: file name */
					__( 'Could not read media file: %s', 'quick-demo-importer' ),
					$filename
				)
			);
		}

		$ft   = wp_check_filetype( $filename, null );
		$type = ! empty( $ft['type'] ) ? $ft['type'] : '';
		if ( '' === $type ) {
			$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
			$map = array(
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'png'  => 'image/png',
				'gif'  => 'image/gif',
				'webp' => 'image/webp',
				'ico'  => 'image/x-icon',
			);
			$type = isset( $map[ $ext ] ) ? $map[ $ext ] : '';
		}
		if ( '' === $type ) {
			return new WP_Error(
				'media_type_unsupported',
				sprintf(
					/* translators: %s: file name */
					__( 'Unsupported or disallowed media type: %s', 'quick-demo-importer' ),
					$filename
				)
			);
		}

		$upload_dir = wp_upload_dir( null, false );
		$path_dir   = ! empty( $upload_dir['path'] ) ? $upload_dir['path'] : '';
		$unique     = $path_dir ? wp_unique_filename( $path_dir, $filename ) : $filename;
		$upload     = wp_upload_bits( $unique, null, $contents );
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error(
				'media_upload_failed',
				sprintf(
					/* translators: 1: file name, 2: error message */
					__( 'Failed to store %1$s: %2$s', 'quick-demo-importer' ),
					$filename,
					$upload['error']
				)
			);
		}

		$attachment = array(
			'post_mime_type' => $type,
			'post_title'     => $slug ? $slug : sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_name'      => $slug,
		);

		$attach_id = wp_insert_attachment( $attachment, $upload['file'] );
		if ( is_wp_error( $attach_id ) ) {
			return $attach_id;
		}
		if ( ! $attach_id ) {
			return new WP_Error(
				'media_insert_failed',
				sprintf(
					/* translators: %s: file name */
					__( 'Could not create attachment for: %s', 'quick-demo-importer' ),
					$filename
				)
			);
		}

		try {
			$meta = wp_generate_attachment_metadata( (int) $attach_id, $upload['file'] );
			if ( is_array( $meta ) && ! empty( $meta ) ) {
				wp_update_attachment_metadata( (int) $attach_id, $meta );
			}
		} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Attachment row exists; metadata is best-effort.
		}

		return 'imported';
	}

	/**
	 * @param string $slug
	 * @return WP_Post|null
	 */
	private static function find_attachment_by_slug( $slug ) {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}
		$posts = get_posts(
			array(
				'post_type'      => 'attachment',
				'name'           => $slug,
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
			)
		);
		return ! empty( $posts[0] ) ? $posts[0] : null;
	}

	/**
	 * @return void
	 */
	private static function load_dependencies() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
}
