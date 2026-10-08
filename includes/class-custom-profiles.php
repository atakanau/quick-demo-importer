<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX and helpers for importing/deleting custom demo profiles.
 */
class QDIMP_Custom_Profiles {

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_qdimp_import_profile', array( __CLASS__, 'ajax_import' ) );
		add_action( 'wp_ajax_qdimp_delete_profile', array( __CLASS__, 'ajax_delete' ) );
	}

	/**
	 * @return void
	 */
	public static function ajax_import() {
		check_ajax_referer( 'qdimp_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'quick-demo-importer' ) ),
				403
			);
		}

		$raw = isset( $_POST['profile_json'] ) ? wp_unslash( $_POST['profile_json'] ) : '';
		if ( ! is_string( $raw ) ) {
			$raw = '';
		}
		if ( strlen( $raw ) > 524288 ) {
			wp_send_json_error(
				array( 'message' => __( 'Profile JSON is too large (max 512 KB).', 'quick-demo-importer' ) ),
				400
			);
		}

		$result = self::import_profile( $raw );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %s: profile name */
					__( 'Custom profile “%s” imported. Reloading…', 'quick-demo-importer' ),
					$result['name']
				),
				'slug'    => $result['slug'],
				'name'    => $result['name'],
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_delete() {
		check_ajax_referer( 'qdimp_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'quick-demo-importer' ) ),
				403
			);
		}

		$slug = isset( $_POST['demo'] ) ? sanitize_key( wp_unslash( $_POST['demo'] ) ) : '';
		if ( '' === $slug ) {
			wp_send_json_error( array( 'message' => __( 'Invalid profile.', 'quick-demo-importer' ) ), 400 );
		}

		$result = self::delete_profile( $slug );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Custom profile deleted.', 'quick-demo-importer' ),
				'slug'    => $slug,
			)
		);
	}

	/**
	 * Store a custom profile from JSON text under uploads.
	 *
	 * @param string $raw_json
	 * @return array{slug: string, name: string}|WP_Error
	 */
	public static function import_profile( $raw_json ) {
		$parsed = QDIMP_Demo_Config::parse_config_json( $raw_json );
		if ( null === $parsed ) {
			return new WP_Error(
				'invalid_profile_json',
				__( 'Invalid profile JSON. A name and a non-empty pipeline with known steps are required.', 'quick-demo-importer' )
			);
		}

		// Do not persist arbitrary run_task from untrusted JSON without bundled tasks.php.
		$pipeline = array();
		foreach ( $parsed['pipeline'] as $item ) {
			if ( 'run_task' === $item['step'] ) {
				continue;
			}
			$pipeline[] = $item;
		}
		if ( empty( $pipeline ) ) {
			return new WP_Error(
				'empty_pipeline',
				__( 'Profile pipeline has no runnable steps after validation.', 'quick-demo-importer' )
			);
		}
		$parsed['pipeline'] = $pipeline;

		$base_slug = sanitize_key( $parsed['name'] );
		if ( '' === $base_slug ) {
			$base_slug = 'profile';
		}
		$slug = $base_slug;
		$n    = 0;
		while ( null !== QDIMP_Demo_Config::get_demo_dir( $slug ) && $n < 50 ) {
			$n++;
			$slug = $base_slug . '-' . $n;
		}
		if ( null !== QDIMP_Demo_Config::get_demo_dir( $slug ) ) {
			$slug = $base_slug . '-' . strtolower( wp_generate_password( 6, false, false ) );
		}

		$custom = QDIMP_Demo_Config::get_custom_dir();
		if ( is_wp_error( $custom ) ) {
			return $custom;
		}

		$dir = trailingslashit( $custom ) . $slug;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error(
				'profile_dir_failed',
				__( 'Could not create profile directory.', 'quick-demo-importer' )
			);
		}

		$json = wp_json_encode( $parsed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || '' === $json ) {
			return new WP_Error( 'encode_failed', __( 'Could not encode profile JSON.', 'quick-demo-importer' ) );
		}

		$path = trailingslashit( $dir ) . 'config.json';
		if ( ! QDIMP_Filesystem::put_contents( $path, $json ) ) {
			return new WP_Error(
				'write_failed',
				__( 'Could not write profile config.json.', 'quick-demo-importer' )
			);
		}

		return array(
			'slug' => $slug,
			'name' => $parsed['name'],
		);
	}

	/**
	 * Delete a custom profile directory only (never bundled demos).
	 *
	 * @param string $slug
	 * @return true|WP_Error
	 */
	public static function delete_profile( $slug ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			return new WP_Error( 'invalid_slug', __( 'Invalid profile.', 'quick-demo-importer' ) );
		}

		$custom = QDIMP_Demo_Config::get_custom_dir();
		if ( is_wp_error( $custom ) ) {
			return $custom;
		}

		$dir = trailingslashit( $custom ) . $slug;

		// Refuse if not under custom profiles dir.
		if ( ! QDIMP_Filesystem::is_dir( $dir ) ) {
			return new WP_Error(
				'not_custom',
				__( 'Only custom profiles can be deleted.', 'quick-demo-importer' )
			);
		}

		$norm_dir    = wp_normalize_path( $dir );
		$norm_custom = wp_normalize_path( trailingslashit( $custom ) );
		if ( ! str_starts_with( $norm_dir, $norm_custom ) ) {
			return new WP_Error( 'invalid_path', __( 'Invalid profile path.', 'quick-demo-importer' ) );
		}

		if ( ! QDIMP_Filesystem::delete( $dir, true ) ) {
			return new WP_Error(
				'delete_failed',
				__( 'Could not delete the custom profile directory.', 'quick-demo-importer' )
			);
		}

		return true;
	}
}
