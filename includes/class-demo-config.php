<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QDIMP_Demo_Config {

	/**
	 * @return string[]
	 */
	public static function allowed_steps() {
		return array(
			'install_theme',
			'install_plugin',
			'import_content',
			'import_media',
			'apply_setup',
			'run_task',
		);
	}

	/**
	 * @return string Absolute path to bundled demos directory (no trailing slash).
	 */
	public static function get_bundled_dir() {
		return trailingslashit( QDIMP_PLUGIN_DIR ) . 'demos';
	}

	/**
	 * @return string|WP_Error Absolute path to custom profiles directory.
	 */
	public static function get_custom_dir() {
		$base = QDIMP_Filesystem::get_plugin_uploads_dir();
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$dir = trailingslashit( $base ) . 'profiles';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error(
				'profiles_dir_failed',
				__( 'Could not create custom profiles directory.', 'quick-demo-importer' )
			);
		}
		QDIMP_Filesystem::ensure_index_php( $dir );
		return $dir;
	}

	/**
	 * Resolve absolute directory for a demo slug (custom profiles first, then bundled).
	 *
	 * @param string $slug
	 * @return string|null
	 */
	public static function get_demo_dir( $slug ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			return null;
		}

		$custom = self::get_custom_dir();
		if ( ! is_wp_error( $custom ) ) {
			$path = trailingslashit( $custom ) . $slug;
			if ( QDIMP_Filesystem::is_dir( $path ) && QDIMP_Filesystem::is_file( trailingslashit( $path ) . 'config.json' ) ) {
				return $path;
			}
		}

		$path = trailingslashit( self::get_bundled_dir() ) . $slug;
		if ( QDIMP_Filesystem::is_dir( $path ) && QDIMP_Filesystem::is_file( trailingslashit( $path ) . 'config.json' ) ) {
			return $path;
		}

		return null;
	}

	/**
	 * @return array<string, array{name: string, description: string, source: string}>
	 */
	public static function get_demos() {
		$demos = array();

		foreach ( QDIMP_Filesystem::list_dirs( self::get_bundled_dir() ) as $entry ) {
			$config = self::load_config( $entry );
			if ( null === $config ) {
				continue;
			}
			$demos[ $entry ] = array(
				'name'        => $config['name'],
				'description' => $config['description'],
				'source'      => 'bundled',
			);
		}

		$custom = self::get_custom_dir();
		if ( ! is_wp_error( $custom ) ) {
			foreach ( QDIMP_Filesystem::list_dirs( $custom ) as $entry ) {
				$config = self::load_config( $entry );
				if ( null === $config ) {
					continue;
				}
				// Custom overrides same slug only if we skipped bundled above; use unique slugs on import.
				$demos[ $entry ] = array(
					'name'        => $config['name'],
					'description' => $config['description'],
					'source'      => 'custom',
				);
			}
		}

		return $demos;
	}

	/**
	 * @param string $slug
	 * @return array{name: string, description: string, pipeline: array<int, array>}|null
	 */
	public static function load_config( $slug ) {
		$dir = self::get_demo_dir( $slug );
		if ( null === $dir ) {
			return null;
		}

		$raw = QDIMP_Filesystem::get_contents( trailingslashit( $dir ) . 'config.json' );
		if ( false === $raw ) {
			return null;
		}

		return self::parse_config_json( $raw );
	}

	/**
	 * Validate and normalize config JSON string.
	 *
	 * @param string $raw
	 * @return array{name: string, description: string, pipeline: array<int, array>}|null
	 */
	public static function parse_config_json( $raw ) {
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return null;
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		if ( empty( $data['name'] ) || ! is_string( $data['name'] ) ) {
			return null;
		}
		if ( empty( $data['pipeline'] ) || ! is_array( $data['pipeline'] ) ) {
			return null;
		}

		$pipeline = array();
		foreach ( $data['pipeline'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['step'] ) || ! is_string( $item['step'] ) ) {
				continue;
			}
			$type = sanitize_key( $item['step'] );
			if ( ! in_array( $type, self::allowed_steps(), true ) ) {
				continue;
			}
			$item['step'] = $type;
			$pipeline[]   = $item;
		}
		if ( empty( $pipeline ) ) {
			return null;
		}

		return array(
			'name'        => sanitize_text_field( $data['name'] ),
			'description' => isset( $data['description'] ) && is_string( $data['description'] )
				? sanitize_text_field( $data['description'] )
				: '',
			'pipeline'    => $pipeline,
		);
	}


	/**
	 * @param string $slug
	 * @return bool
	 */
	public static function demo_exists( $slug ) {
		return null !== self::load_config( $slug );
	}
}
