<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QDIMP_WXR_Importer {

	/**
	 * Temp file path created for remote content_url downloads.
	 *
	 * @var string|null
	 */
	private static $temp_file = null;

	/**
	 * @param string $demo Demo slug.
	 * @param array  $step Pipeline step args (content_file, content_url, fetch_attachments, rewrite_urls).
	 * @return string|WP_Error
	 */
	public static function import( $demo, $step ) {
		self::$temp_file = null;

		$file = self::resolve_content_file( $demo, $step );
		if ( is_wp_error( $file ) ) {
			self::cleanup_temp_file();
			return $file;
		}

		if ( ! QDIMP_Filesystem::is_file( $file ) ) {
			self::cleanup_temp_file();
			return new WP_Error(
				'file_not_readable',
				__( 'The content file is missing or not readable.', 'quick-demo-importer' )
			);
		}

		$load = self::load_wp_import();
		if ( is_wp_error( $load ) ) {
			self::cleanup_temp_file();
			return $load;
		}

		self::load_import_dependencies();

		$fetch_attachments = array_key_exists( 'fetch_attachments', $step ) ? (bool) $step['fetch_attachments'] : true;
		$rewrite_urls      = array_key_exists( 'rewrite_urls', $step ) ? (bool) $step['rewrite_urls'] : true;

		$importer                    = new WP_Import();
		$importer->fetch_attachments = $fetch_attachments;

		ob_start();

		try {
			set_time_limit( 0 );
			$importer->import(
				$file,
				array(
					'rewrite_urls' => $rewrite_urls,
				)
			);
		} catch ( Throwable $e ) {
			ob_end_clean();
			self::cleanup_temp_file();
			return new WP_Error(
				'import_exception',
				sprintf(
					/* translators: %s: exception message */
					__( 'Import failed: %s', 'quick-demo-importer' ),
					$e->getMessage()
				)
			);
		}

		$output = ob_get_clean();
		self::cleanup_temp_file();

		if ( is_string( $output ) && false !== stripos( $output, 'Sorry, there has been an error' ) ) {
			$plain = wp_strip_all_tags( $output );
			$plain = trim( preg_replace( '/\s+/', ' ', $plain ) );
			return new WP_Error(
				'import_failed',
				$plain ? $plain : __( 'Import failed.', 'quick-demo-importer' )
			);
		}

		return __( 'Content imported successfully.', 'quick-demo-importer' );
	}

	/**
	 * @param string $demo
	 * @param array  $step
	 * @return string|WP_Error Absolute filesystem path.
	 */
	private static function resolve_content_file( $demo, $step ) {
		$content_url = isset( $step['content_url'] ) ? trim( (string) $step['content_url'] ) : '';
		if ( '' !== $content_url ) {
			return self::download_remote_content( $content_url, $demo );
		}

		$content_file = isset( $step['content_file'] ) ? $step['content_file'] : 'content.xml';
		$content_file = ltrim( str_replace( array( '..', "\0", '\\' ), '', (string) $content_file ), '/' );
		if ( '' === $content_file || false !== strpos( $content_file, '..' ) ) {
			return new WP_Error( 'invalid_content_file', __( 'Invalid content file path.', 'quick-demo-importer' ) );
		}

		$demo = sanitize_key( $demo );
		$demo_dir = QDIMP_Demo_Config::get_demo_dir( $demo );
		if ( null === $demo_dir ) {
			return new WP_Error( 'demo_dir_missing', __( 'Demo directory not found.', 'quick-demo-importer' ) );
		}
		$base = wp_normalize_path( trailingslashit( $demo_dir ) );
		$path = wp_normalize_path( $base . $content_file );

		if ( ! str_starts_with( $path, $base ) ) {
			return new WP_Error( 'invalid_content_file', __( 'Invalid content file path.', 'quick-demo-importer' ) );
		}

		if ( ! QDIMP_Filesystem::is_file( $path ) ) {
			return new WP_Error(
				'file_missing',
				sprintf(
					/* translators: %s: file name */
					__( 'Content file not found: %s', 'quick-demo-importer' ),
					$content_file
				)
			);
		}

		return $path;
	}

	/**
	 * @param string $url
	 * @param string $demo
	 * @return string|WP_Error
	 */
	private static function download_remote_content( $url, $demo ) {
		$url = esc_url_raw( $url );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'invalid_content_url', __( 'Invalid content URL.', 'quick-demo-importer' ) );
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( ! in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'invalid_content_url_scheme', __( 'Content URL must use http or https.', 'quick-demo-importer' ) );
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$downloaded = download_url( $url, 300 );
		if ( is_wp_error( $downloaded ) ) {
			return new WP_Error(
				'download_failed',
				sprintf(
					/* translators: %s: error message */
					__( 'Could not download content file: %s', 'quick-demo-importer' ),
					$downloaded->get_error_message()
				)
			);
		}

		$dest_dir = self::get_import_temp_dir();
		if ( is_wp_error( $dest_dir ) ) {
			QDIMP_Filesystem::delete( $downloaded );
			return $dest_dir;
		}

		$filename = self::build_temp_filename( $url, $demo );
		$dest     = trailingslashit( $dest_dir ) . $filename;

		if ( ! QDIMP_Filesystem::move( $downloaded, $dest ) ) {
			QDIMP_Filesystem::delete( $downloaded );
			return new WP_Error(
				'temp_move_failed',
				__( 'Could not store the downloaded content file.', 'quick-demo-importer' )
			);
		}

		self::$temp_file = $dest;
		return $dest;
	}

	/**
	 * @return string|WP_Error Absolute path to uploads temp directory.
	 */
	private static function get_import_temp_dir() {
		$base = QDIMP_Filesystem::get_plugin_uploads_dir();
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$dir = trailingslashit( $base ) . 'tmp';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error(
				'temp_dir_failed',
				__( 'Could not create import temporary directory.', 'quick-demo-importer' )
			);
		}
		QDIMP_Filesystem::ensure_index_php( $dir );
		return $dir;
	}

	/**
	 * @param string $url
	 * @param string $demo
	 * @return string
	 */
	private static function build_temp_filename( $url, $demo ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = $path ? basename( $path ) : 'content.xml';
		$base = sanitize_file_name( $base );
		if ( '' === $base || '.' === $base ) {
			$base = 'content.xml';
		}
		if ( ! preg_match( '/\.(xml|wxr)$/i', $base ) ) {
			$base .= '.xml';
		}
		return sanitize_key( $demo ) . '-' . wp_generate_password( 8, false, false ) . '-' . $base;
	}

	/**
	 * @return void
	 */
	private static function cleanup_temp_file() {
		if ( null === self::$temp_file ) {
			return;
		}
		if ( is_string( self::$temp_file ) ) {
			QDIMP_Filesystem::delete( self::$temp_file );
		}
		self::$temp_file = null;
	}

	/**
	 * @return void
	 */
	private static function load_import_dependencies() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/post.php';
	}

	/**
	 * @return true|WP_Error
	 */
	private static function load_wp_import() {
		if ( class_exists( 'WP_Import' ) ) {
			return true;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( 'wordpress-importer/wordpress-importer.php' ) ) {
			return new WP_Error(
				'importer_inactive',
				__( 'WordPress Importer plugin is not active.', 'quick-demo-importer' )
			);
		}

		if ( ! defined( 'WP_LOAD_IMPORTERS' ) ) {
			define( 'WP_LOAD_IMPORTERS', true );
		}

		if ( ! defined( 'IMPORT_DEBUG' ) ) {
			define( 'IMPORT_DEBUG', false );
		}

		require_once ABSPATH . 'wp-admin/includes/import.php';
		if ( ! class_exists( 'WP_Importer' ) ) {
			$base = ABSPATH . 'wp-admin/includes/class-wp-importer.php';
			if ( QDIMP_Filesystem::exists( $base ) ) {
				require_once $base;
			}
		}

		if ( ! class_exists( 'WP_Importer' ) ) {
			return new WP_Error(
				'base_missing',
				__( 'Core WP_Importer class could not be loaded.', 'quick-demo-importer' )
			);
		}

		$plugin_dir = trailingslashit( WP_PLUGIN_DIR ) . 'wordpress-importer';
		$tried      = array();

		$bootstraps = array(
			$plugin_dir . '/wordpress-importer.php',
			$plugin_dir . '/src/wordpress-importer.php',
		);

		foreach ( $bootstraps as $bootstrap ) {
			$tried[] = $bootstrap;
			if ( ! QDIMP_Filesystem::exists( $bootstrap ) ) {
				continue;
			}
			if ( ! function_exists( 'wordpress_importer_init' ) ) {
				// Native include required for PHP class loading.
				require_once $bootstrap;
			} else {
				self::load_importer_from_directory( dirname( $bootstrap ), $tried );
			}
			if ( class_exists( 'WP_Import' ) ) {
				return true;
			}
		}

		foreach ( array( $plugin_dir, $plugin_dir . '/src' ) as $dir ) {
			self::load_importer_from_directory( $dir, $tried );
			if ( class_exists( 'WP_Import' ) ) {
				return true;
			}
		}

		return new WP_Error(
			'class_missing',
			sprintf(
				/* translators: %s: comma-separated file paths */
				__( 'WP_Import class could not be loaded. Tried: %s', 'quick-demo-importer' ),
				implode( ', ', $tried )
			)
		);
	}

	/**
	 * @param string   $dir
	 * @param string[] $tried
	 * @return void
	 */
	private static function load_importer_from_directory( $dir, &$tried ) {
		$class_file = $dir . '/class-wp-import.php';
		$tried[]    = $class_file;
		if ( ! QDIMP_Filesystem::exists( $class_file ) ) {
			return;
		}

		$compat = $dir . '/compat.php';
		if ( QDIMP_Filesystem::exists( $compat ) ) {
			require_once $compat;
		}

		$toolkit = $dir . '/php-toolkit/load.php';
		if ( QDIMP_Filesystem::exists( $toolkit ) ) {
			require_once $toolkit;
		}

		$parsers = array(
			$dir . '/parsers/class-wxr-parser.php',
			$dir . '/parsers/class-wxr-parser-simplexml.php',
			$dir . '/parsers/class-wxr-parser-xml.php',
			$dir . '/parsers/class-wxr-parser-regex.php',
			$dir . '/parsers/class-wxr-parser-xml-processor.php',
		);
		foreach ( $parsers as $parser ) {
			if ( QDIMP_Filesystem::exists( $parser ) ) {
				require_once $parser;
			}
		}

		require_once $class_file;
	}
}
