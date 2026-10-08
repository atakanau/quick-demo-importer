<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme, plugin and WordPress Importer install/activate helpers.
 */
class QDIMP_Package_Installer {

	const IMPORTER_SLUG = 'wordpress-importer';
	const IMPORTER_FILE = 'wordpress-importer/wordpress-importer.php';

	/**
	 * @param array $theme
	 * @return string|WP_Error
	 */
	public static function install_theme( $theme ) {
		$slug     = isset( $theme['slug'] ) ? sanitize_key( $theme['slug'] ) : '';
		$zip_url  = isset( $theme['zip_url'] ) ? (string) $theme['zip_url'] : '';
		$activate = ! array_key_exists( 'activate', $theme ) || (bool) $theme['activate'];

		if ( '' === $slug && '' === $zip_url ) {
			return new WP_Error( 'invalid_theme', __( 'Theme slug or zip URL is required.', 'quick-demo-importer' ) );
		}

		if ( ! current_user_can( 'install_themes' ) ) {
			return new WP_Error( 'insufficient_capability', __( 'You do not have permission to install themes.', 'quick-demo-importer' ) );
		}
		if ( $activate && ! current_user_can( 'switch_themes' ) ) {
			return new WP_Error( 'insufficient_capability', __( 'You do not have permission to activate themes.', 'quick-demo-importer' ) );
		}

		self::load_theme_upgrader();

		$stylesheet = $slug;
		if ( '' !== $stylesheet && self::is_theme_installed( $stylesheet ) ) {
			if ( ! $activate ) {
				return __( 'Theme is already installed (left inactive as requested).', 'quick-demo-importer' );
			}
			if ( get_stylesheet() === $stylesheet ) {
				return __( 'Theme is already installed and active.', 'quick-demo-importer' );
			}
			switch_theme( $stylesheet );
			if ( get_stylesheet() !== $stylesheet ) {
				return new WP_Error( 'activation_failed', __( 'Theme activation failed.', 'quick-demo-importer' ) );
			}
			return __( 'Theme was activated successfully.', 'quick-demo-importer' );
		}

		$download = self::resolve_package_download( $zip_url, $slug, 'theme' );
		if ( is_wp_error( $download ) ) {
			return $download;
		}

		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Theme_Upgrader( $skin );
		$result   = $upgrader->install( $download );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$errors = $skin->get_errors();
		if ( is_wp_error( $errors ) && $errors->has_errors() ) {
			return $errors;
		}

		if ( '' === $stylesheet || ! self::is_theme_installed( $stylesheet ) ) {
			if ( is_string( $result ) && '' !== $result ) {
				$stylesheet = $result;
			} else {
				return new WP_Error( 'install_failed', __( 'Theme installation failed.', 'quick-demo-importer' ) );
			}
		}

		if ( ! $activate ) {
			return __( 'Theme was installed successfully (not activated).', 'quick-demo-importer' );
		}

		switch_theme( $stylesheet );
		if ( get_stylesheet() !== $stylesheet ) {
			return new WP_Error( 'activation_failed', __( 'Theme activation failed.', 'quick-demo-importer' ) );
		}

		return __( 'Theme was installed and activated successfully.', 'quick-demo-importer' );
	}

	/**
	 * @param array $plugin
	 * @return string|WP_Error
	 */
	public static function install_plugin( $plugin ) {
		$slug     = isset( $plugin['slug'] ) ? sanitize_key( $plugin['slug'] ) : '';
		$zip_url  = isset( $plugin['zip_url'] ) ? (string) $plugin['zip_url'] : '';
		$activate = ! array_key_exists( 'activate', $plugin ) || (bool) $plugin['activate'];

		if ( '' === $slug && '' === $zip_url ) {
			return new WP_Error( 'invalid_plugin', __( 'Plugin slug or zip URL is required.', 'quick-demo-importer' ) );
		}

		if ( ! current_user_can( 'install_plugins' ) ) {
			return new WP_Error( 'insufficient_capability', __( 'You do not have permission to install plugins.', 'quick-demo-importer' ) );
		}
		if ( $activate && ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'insufficient_capability', __( 'You do not have permission to activate plugins.', 'quick-demo-importer' ) );
		}

		self::load_plugin_upgrader();

		$plugin_file = self::get_plugin_file_by_slug( $slug );
		if ( $plugin_file ) {
			if ( is_plugin_active( $plugin_file ) ) {
				return __( 'Plugin is already installed and active.', 'quick-demo-importer' );
			}
			if ( ! $activate ) {
				return __( 'Plugin is already installed (left inactive as requested).', 'quick-demo-importer' );
			}
			$activated = self::activate_plugin_safe( $plugin_file );
			if ( is_wp_error( $activated ) ) {
				return $activated;
			}
			return __( 'Plugin was activated successfully.', 'quick-demo-importer' );
		}

		$download = self::resolve_package_download( $zip_url, $slug, 'plugin' );
		if ( is_wp_error( $download ) ) {
			return $download;
		}

		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $download );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$errors = $skin->get_errors();
		if ( is_wp_error( $errors ) && $errors->has_errors() ) {
			return $errors;
		}

		$plugin_file = self::get_plugin_file_by_slug( $slug );
		if ( ! $plugin_file && is_string( $result ) && '' !== $result ) {
			$plugin_file = $result;
		}
		if ( ! $plugin_file ) {
			return new WP_Error( 'install_failed', __( 'Plugin installation failed.', 'quick-demo-importer' ) );
		}

		if ( ! $activate ) {
			return __( 'Plugin was installed successfully (not activated).', 'quick-demo-importer' );
		}

		$activated = self::activate_plugin_safe( $plugin_file );
		if ( is_wp_error( $activated ) ) {
			return $activated;
		}

		return __( 'Plugin was installed and activated successfully.', 'quick-demo-importer' );
	}

	/**
	 * @return string|WP_Error
	 */
	public static function ensure_wordpress_importer() {
		if ( self::is_importer_active() ) {
			return __( 'WordPress Importer is already installed and active.', 'quick-demo-importer' );
		}

		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'insufficient_capability', __( 'You do not have permission to install or activate plugins.', 'quick-demo-importer' ) );
		}

		if ( self::is_importer_installed() ) {
			$activated = self::activate_plugin_safe( self::IMPORTER_FILE );
			if ( is_wp_error( $activated ) ) {
				return $activated;
			}
			return __( 'WordPress Importer was activated successfully.', 'quick-demo-importer' );
		}

		$install = self::install_plugin(
			array(
				'slug'    => self::IMPORTER_SLUG,
				'zip_url' => '',
			)
		);
		if ( is_wp_error( $install ) ) {
			return $install;
		}

		return __( 'WordPress Importer was installed and activated successfully.', 'quick-demo-importer' );
	}

	/**
	 * @return bool
	 */
	public static function is_importer_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( self::IMPORTER_FILE );
	}

	/**
	 * @param string $plugin_file
	 * @return true|WP_Error
	 */
	public static function activate_plugin_safe( $plugin_file ) {
		$result = activate_plugin( $plugin_file, '', false, false );
		if ( is_wp_error( $result ) ) {
			if ( 'unexpected_output' === $result->get_error_code() && is_plugin_active( $plugin_file ) ) {
				return true;
			}
			return $result;
		}
		if ( ! is_plugin_active( $plugin_file ) ) {
			return new WP_Error( 'activation_failed', __( 'Plugin activation failed.', 'quick-demo-importer' ) );
		}
		return true;
	}

	/**
	 * @param string $zip_url
	 * @param string $slug
	 * @param string $type theme|plugin
	 * @return string|WP_Error Download URL.
	 */
	private static function resolve_package_download( $zip_url, $slug, $type ) {
		$zip_url = trim( $zip_url );
		if ( '' !== $zip_url ) {
			return self::validate_package_url( $zip_url );
		}

		if ( 'theme' === $type ) {
			if ( ! function_exists( 'themes_api' ) ) {
				require_once ABSPATH . 'wp-admin/includes/theme.php';
			}
			$api = themes_api(
				'theme_information',
				array(
					'slug'   => $slug,
					'fields' => array( 'sections' => false ),
				)
			);
			$label = __( 'theme', 'quick-demo-importer' );
		} else {
			if ( ! function_exists( 'plugins_api' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			}
			$api = plugins_api(
				'plugin_information',
				array(
					'slug'   => $slug,
					'fields' => array( 'sections' => false ),
				)
			);
			$label = __( 'plugin', 'quick-demo-importer' );
		}

		if ( is_wp_error( $api ) ) {
			return new WP_Error(
				'api_error',
				sprintf(
					/* translators: 1: package type, 2: error message */
					__( 'Could not retrieve %1$s information: %2$s', 'quick-demo-importer' ),
					$label,
					$api->get_error_message()
				)
			);
		}
		if ( empty( $api->download_link ) ) {
			return new WP_Error(
				'no_download_link',
				sprintf(
					/* translators: %s: package type */
					__( '%s download link not found.', 'quick-demo-importer' ),
					ucfirst( $label )
				)
			);
		}
		return $api->download_link;
	}

	/**
	 * @param string $url
	 * @return string|WP_Error
	 */
	private static function validate_package_url( $url ) {
		$url = esc_url_raw( $url );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'invalid_package_url', __( 'Invalid package URL.', 'quick-demo-importer' ) );
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( ! in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'invalid_package_url_scheme', __( 'Package URL must use http or https.', 'quick-demo-importer' ) );
		}
		return $url;
	}

	/**
	 * @return bool
	 */
	private static function is_importer_installed() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = get_plugins();
		return isset( $plugins[ self::IMPORTER_FILE ] );
	}

	/**
	 * @param string $slug
	 * @return bool
	 */
	private static function is_theme_installed( $slug ) {
		if ( '' === $slug ) {
			return false;
		}
		$themes = wp_get_themes();
		return isset( $themes[ $slug ] );
	}

	/**
	 * @param string $slug
	 * @return string|false
	 */
	private static function get_plugin_file_by_slug( $slug ) {
		if ( '' === $slug ) {
			return false;
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( str_starts_with( $file, $slug . '/' ) || $file === $slug . '.php' ) {
				return $file;
			}
		}
		return false;
	}

	/**
	 * @return void
	 */
	private static function load_theme_upgrader() {
		if ( ! class_exists( 'Theme_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'themes_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
		}
	}

	/**
	 * @return void
	 */
	private static function load_plugin_upgrader() {
		if ( ! class_exists( 'Plugin_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}
}
