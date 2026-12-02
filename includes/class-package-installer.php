<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme, plugin and WordPress Importer installation helpers.
 */
class QDIMP_Package_Installer {
	const IMPORTER_SLUG = 'wordpress-importer';
	const IMPORTER_FILE = 'wordpress-importer/wordpress-importer.php';
	const ZIP_MAX_FILES      = 5000; // Safety limits for custom ZIP packages
	const ZIP_MAX_TOTAL_SIZE = 268435456;

	/**
	 * Installs and optionally activates a theme.
	 *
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
		self::load_upgrader_includes();
		$stylesheet        = $slug;
		$already_installed = ( '' !== $slug && self::is_theme_installed( $slug ) );
		if ( ! $already_installed ) {
			$download = self::resolve_package_download( $zip_url, $slug, 'theme' );
			if ( is_wp_error( $download ) ) {
				return $download;
			}
			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Theme_Upgrader( $skin );
			$result   = $upgrader->install( $download );
			// Theme_Upgrader::install() returns true, WP_Error, null or false.
			if ( ! $result || is_wp_error( $result ) ) {
				return is_wp_error( $result ) ? $result : new WP_Error( 'install_failed', __( 'Theme installation failed.', 'quick-demo-importer' ) );
			}
			$errors = $skin->get_errors();
			if ( $errors->has_errors() ) {
				return $errors;
			}
			// Custom ZIP themes have no slug: the destination folder is the identity.
			if ( is_array( $upgrader->result ) && ! empty( $upgrader->result['destination_name'] )
				&& self::is_theme_installed( (string) $upgrader->result['destination_name'] ) ) {
				$stylesheet = (string) $upgrader->result['destination_name'];
			}
		}
		if ( '' === $stylesheet || ! self::is_theme_installed( $stylesheet ) ) {
			return new WP_Error( 'install_failed', __( 'Theme installation failed.', 'quick-demo-importer' ) );
		}
		return self::finish_theme_install( $stylesheet, $activate, $already_installed );
	}

	/**
	 * Installs and optionally activates a plugin.
	 *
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
		self::load_upgrader_includes();
		$is_custom_zip = ( '' !== trim( $zip_url ) );
		// WordPress.org packages are identified by their slug; an arbitrary slug
		// must never short-circuit the custom ZIP flow.
		if ( ! $is_custom_zip ) {
			$plugin_file = self::get_plugin_file_by_slug( $slug );
			if ( $plugin_file ) {
				return self::finish_plugin_install( $plugin_file, $activate, true );
			}
		}
		$download = self::resolve_package_download( $zip_url, $slug, 'plugin' );
		if ( is_wp_error( $download ) ) {
			return $download;
		}
		$package_file = '';
		if ( $is_custom_zip ) {
			// Single download: the local copy is what the upgrader installs from.
			$package_file = download_url( $download );
			if ( is_wp_error( $package_file ) ) {
				return $package_file;
			}
			$download = $package_file;
		}
		$outcome = self::install_plugin_package( $download, $is_custom_zip, $slug );
		// Single cleanup exit: core never deletes a locally passed package file.
		if ( '' !== $package_file ) {
			wp_delete_file( $package_file );
		}
		if ( is_wp_error( $outcome ) ) {
			return $outcome;
		}
		return self::finish_plugin_install( $outcome['file'], $activate, $outcome['already_installed'] );
	}

	/**
	 * Ensures WordPress Importer is installed and active.
	 *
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
		$installed = self::install_plugin( array( 'slug' => self::IMPORTER_SLUG ) );
		if ( is_wp_error( $installed ) ) {
			return $installed;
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
	 * Activates a plugin and tolerates the "unexpected_output" case, in which
	 * core's activate_plugin() has already activated the plugin but captured
	 * output during activation.
	 *
	 * @param string $plugin_file Plugin file path relative to the plugins directory.
	 * @return true|WP_Error
	 */
	public static function activate_plugin_safe( $plugin_file ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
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
	 * Activates the theme when requested.
	 *
	 * @param string $stylesheet
	 * @param bool   $activate
	 * @param bool   $already_installed
	 * @return string|WP_Error
	 */
	private static function finish_theme_install( $stylesheet, $activate, $already_installed ) {
		if ( ! $activate ) {
			return $already_installed
				? __( 'Theme is already installed (left inactive as requested).', 'quick-demo-importer' )
				: __( 'Theme was installed successfully (not activated).', 'quick-demo-importer' );
		}
		if ( get_stylesheet() === $stylesheet ) {
			return __( 'Theme is already installed and active.', 'quick-demo-importer' );
		}
		switch_theme( $stylesheet );
		if ( get_stylesheet() !== $stylesheet ) {
			return new WP_Error( 'activation_failed', __( 'Theme activation failed.', 'quick-demo-importer' ) );
		}
		return $already_installed
			? __( 'Theme was activated successfully.', 'quick-demo-importer' )
			: __( 'Theme was installed and activated successfully.', 'quick-demo-importer' );
	}

	/**
	 * Activates the plugin when requested.
	 *
	 * @param string $plugin_file
	 * @param bool   $activate
	 * @param bool   $already_installed
	 * @return string|WP_Error
	 */
	private static function finish_plugin_install( $plugin_file, $activate, $already_installed ) {
		if ( is_plugin_active( $plugin_file ) ) {
			return __( 'Plugin is already installed and active.', 'quick-demo-importer' );
		}
		if ( ! $activate ) {
			return $already_installed
				? __( 'Plugin is already installed (left inactive as requested).', 'quick-demo-importer' )
				: __( 'Plugin was installed successfully (not activated).', 'quick-demo-importer' );
		}
		$activated = self::activate_plugin_safe( $plugin_file );
		if ( is_wp_error( $activated ) ) {
			return $activated;
		}
		return $already_installed
			? __( 'Plugin was activated successfully.', 'quick-demo-importer' )
			: __( 'Plugin was installed and activated successfully.', 'quick-demo-importer' );
	}

	/**
	 * Installs a plugin package and detects its main file.
	 *
	 * @param string $download
	 * @param bool   $is_custom_zip
	 * @param string $slug
	 * @return array|WP_Error
	 */
	private static function install_plugin_package( $download, $is_custom_zip, $slug ) {
		$main_plugin = array( 'name' => '', 'textdomain' => '', 'file' => '' );
		if ( $is_custom_zip ) {
			$main_plugin = self::analyze_zip_package( $download );
			if ( is_wp_error( $main_plugin ) ) {
				return $main_plugin;
			}
			// An already installed copy of the same plugin is reused, even when
			// folder or slug differ; conflicting destination folders are refused.
			$installed = self::find_installed_plugin_match( $main_plugin['name'], $main_plugin['textdomain'], $main_plugin['file'] );
			if ( is_wp_error( $installed ) ) {
				return $installed;
			}
			if ( $installed ) {
				return array(
					'file'              => $installed,
					'already_installed' => true,
				);
			}
		}
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $download );
		// Plugin_Upgrader::install() returns true, WP_Error, null or false, and
		// refuses to install into an occupied destination folder (folder_exists).
		if ( ! $result || is_wp_error( $result ) ) {
			return is_wp_error( $result ) ? $result : new WP_Error( 'install_failed', __( 'Plugin installation failed.', 'quick-demo-importer' ) );
		}
		$errors = $skin->get_errors();
		if ( $errors->has_errors() ) {
			return $errors;
		}
		// get_plugins() caches its result per request: refresh before the
		// post-install lookups so they see the freshly installed plugin.
		wp_clean_plugins_cache( false );
		$destination_name = '';
		if ( is_array( $upgrader->result ) && ! empty( $upgrader->result['destination_name'] ) ) {
			$destination_name = (string) $upgrader->result['destination_name'];
		}
		$plugin_file = $is_custom_zip
			? self::resolve_installed_plugin_file( $main_plugin['name'], $main_plugin['textdomain'], $main_plugin['file'], $destination_name )
			: self::get_plugin_file_by_slug( $slug );
		if ( ! $plugin_file && ! $is_custom_zip && '' !== $destination_name ) {
			$plugin_file = self::get_plugin_file_by_slug( $destination_name );
		}
		// Last resort: core's own scan of the destination folder.
		if ( ! $plugin_file ) {
			$plugin_file = $upgrader->plugin_info();
		}
		if ( ! $plugin_file ) {
			return new WP_Error( 'install_failed', __( 'The plugin was installed, but its main file could not be detected.', 'quick-demo-importer' ) );
		}
		return array(
			'file'              => $plugin_file,
			'already_installed' => false,
		);
	}

	/**
	 * Inspects a ZIP package and detects its main plugin file.
	 *
	 * @param string $package_file
	 * @return array|WP_Error
	 */
	private static function analyze_zip_package( $package_file ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array( 'name' => '', 'textdomain' => '', 'file' => '' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $package_file, ZipArchive::CHECKCONS ) ) {
			return new WP_Error( 'invalid_zip_package', __( 'The downloaded package is not a valid ZIP archive.', 'quick-demo-importer' ) );
		}
		$candidates = array();
		$file_count = 0;
		$total_size = 0;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$stat = $zip->statIndex( $i );
			if ( ! is_array( $stat ) || ! isset( $stat['name'] ) ) {
				continue;
			}
			$raw_name = (string) $stat['name'];
			// NUL bytes would truncate paths on extraction.
			if ( false !== strpos( $raw_name, "\0" ) ) {
				return self::unsafe_zip_entry_error( $zip, $raw_name );
			}
			$name = str_replace( '\\', '/', $raw_name );
			// Skip macOS metadata noise, mirroring unzip_file().
			if ( '' === $name || '__MACOSX/' === substr( $name, 0, 9 ) || '.DS_Store' === basename( $name ) ) {
				continue;
			}
			// ZIP Slip checks run on ALL remaining entries (directory entries
			// included) before anything else is skipped.
			if ( '/' === $name[0] || preg_match( '/^[a-zA-Z]:/', $name ) || in_array( '..', explode( '/', $name ), true ) ) {
				return self::unsafe_zip_entry_error( $zip, $raw_name );
			}
			// Directory entries carry no content.
			if ( '/' === substr( $name, -1 ) ) {
				continue;
			}
			// Symbolic link entries must never end up in a plugin package.
			if ( self::zip_entry_is_symlink( $zip, $i ) ) {
				$zip->close();
				return new WP_Error(
					'unsafe_zip_symlink',
					sprintf(
						/* translators: %s: File path inside the ZIP archive. */
						__( 'The ZIP package contains a symbolic link entry: %s', 'quick-demo-importer' ),
						$raw_name
					)
				);
			}
			$file_count++;
			if ( $file_count > self::ZIP_MAX_FILES ) {
				$zip->close();
				return new WP_Error( 'zip_file_limit_exceeded', __( 'The ZIP package contains too many files.', 'quick-demo-importer' ) );
			}
			$total_size += isset( $stat['size'] ) ? (int) $stat['size'] : 0;
			if ( $total_size > self::ZIP_MAX_TOTAL_SIZE ) {
				$zip->close();
				return new WP_Error( 'zip_size_limit_exceeded', __( 'The ZIP package exceeds the maximum allowed uncompressed size.', 'quick-demo-importer' ) );
			}
			// Detect main file candidates from the archive contents directly.
			if ( substr_count( $name, '/' ) <= 1 && 0 === strcasecmp( 'php', pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
				$headers = self::parse_zip_plugin_headers( (string) $zip->getFromIndex( $i ) );
				if ( '' !== $headers['name'] ) {
					$folder = ( false === strpos( $name, '/' ) ) ? '' : substr( $name, 0, strpos( $name, '/' ) );
					$candidates[] = array(
						'file'       => $name,
						'folder'     => $folder,
						'name'       => $headers['name'],
						'textdomain' => $headers['textdomain'],
						// Root level wins; within a folder, the WordPress convention
						// folder-name.php is preferred.
						'priority'   => ( '' === $folder ) ? 0 : ( ( 0 === strcasecmp( $folder . '.php', basename( $name ) ) ) ? 1 : 2 ),
					);
				}
			}
		}
		$zip->close();
		if ( empty( $candidates ) ) {
			return new WP_Error( 'invalid_plugin_package', __( 'The ZIP package does not contain a valid plugin main file.', 'quick-demo-importer' ) );
		}
		$has_root = false;
		$folders  = array();
		foreach ( $candidates as $candidate ) {
			if ( '' === $candidate['folder'] ) {
				$has_root = true;
			} else {
				$folders[ $candidate['folder'] ] = true;
			}
		}
		if ( ! $has_root && count( $folders ) > 1 ) {
			return new WP_Error( 'ambiguous_plugin_package', __( 'The ZIP package contains more than one plugin folder; refusing to install it.', 'quick-demo-importer' ) );
		}
		usort(
			$candidates,
			static function ( $a, $b ) {
				if ( $a['priority'] !== $b['priority'] ) {
					return $a['priority'] <=> $b['priority'];
				}
				return strcmp( $a['file'], $b['file'] );
			}
		);
		return array(
			'name'       => $candidates[0]['name'],
			'textdomain' => $candidates[0]['textdomain'],
			'file'       => $candidates[0]['file'],
		);
	}

	/**
	 * Returns an error for an unsafe ZIP entry.
	 *
	 * @param ZipArchive $zip
	 * @param string     $raw_name
	 * @return WP_Error
	 */
	private static function unsafe_zip_entry_error( $zip, $raw_name ) {
		$zip->close();
		return new WP_Error(
			'unsafe_zip_entry',
			sprintf(
				/* translators: %s: File path inside the ZIP archive. */
				__( 'The ZIP package contains an unsafe file path: %s', 'quick-demo-importer' ),
				$raw_name
			)
		);
	}

	/**
	 * Checks whether a ZIP entry is a symbolic link.
	 *
	 * @param ZipArchive $zip
	 * @param int        $index
	 * @return bool
	 */
	private static function zip_entry_is_symlink( $zip, $index ) {
		$opsys = 0;
		$attr  = 0;
		if ( ! $zip->getExternalAttributesIndex( $index, $opsys, $attr ) ) {
			return false;
		}
		return ( ZipArchive::OPSYS_UNIX === $opsys && 0xA000 === ( ( $attr >> 16 ) & 0xF000 ) );
	}

	/**
	 * Reads plugin headers from PHP source.
	 *
	 * @param string $source
	 * @return array
	 */
	private static function parse_zip_plugin_headers( $source ) {
		$headers = array(
			'name'       => '',
			'textdomain' => '',
		);
		// get_file_data() also only inspects the first 8 KB of a file.
		$source = substr( (string) $source, 0, 8 * KB_IN_BYTES );
		foreach ( array( 'name' => 'Plugin Name', 'textdomain' => 'Text Domain' ) as $key => $marker ) {
			if ( preg_match( '/^(?:[ \t]*(?:\*(?!\/))?[ \t]*)*' . preg_quote( $marker, '/' ) . ':(.*)$/mi', $source, $match ) && $match[1] ) {
				$headers[ $key ] = trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
			}
		}
		return $headers;
	}

	/**
	 * Finds an already installed plugin matching the ZIP package.
	 *
	 * @param string $plugin_name
	 * @param string $plugin_textdomain
	 * @param string $zip_main_file
	 * @return string|false|WP_Error
	 */
	private static function find_installed_plugin_match( $plugin_name, $plugin_textdomain, $zip_main_file ) {
		$plugins = get_plugins();
		// 1. Exact match: same main file path and same plugin identity.
		if ( isset( $plugins[ $zip_main_file ] ) && self::plugin_headers_match( $plugin_name, $plugin_textdomain, $plugins[ $zip_main_file ] ) ) {
			return $zip_main_file;
		}
		$folder = ( false === strpos( $zip_main_file, '/' ) ) ? '' : substr( $zip_main_file, 0, strrpos( $zip_main_file, '/' ) );
		// 2. The destination folder already holds an installed plugin.
		if ( '' !== $folder ) {
			$folder_match = '';
			foreach ( $plugins as $file => $data ) {
				if ( 0 === strpos( $file, $folder . '/' ) ) {
					$folder_match = $file;
					break;
				}
			}
			if ( $folder_match ) {
				if ( self::plugin_headers_match( $plugin_name, $plugin_textdomain, $plugins[ $folder_match ] ) ) {
					return $folder_match;
				}
				return new WP_Error(
					'plugin_folder_conflict',
					sprintf(
						/* translators: 1: Destination folder name, 2: Installed plugin name. */
						__( 'The destination folder "%1$s" is already used by the installed plugin "%2$s".', 'quick-demo-importer' ),
						$folder,
						trim( (string) $plugins[ $folder_match ]['Name'] )
					)
				);
			}
		}
		// 3. Same plugin installed under a different folder or slug?
		$matches = array();
		foreach ( $plugins as $file => $data ) {
			if ( self::plugin_headers_match( $plugin_name, $plugin_textdomain, $data ) ) {
				$matches[] = $file;
			}
		}
		if ( 1 === count( $matches ) ) {
			return $matches[0];
		}
		if ( count( $matches ) > 1 ) {
			return new WP_Error(
				'ambiguous_plugin_match',
				sprintf(
					/* translators: 1: Plugin name, 2: Comma separated list of plugin files. */
					__( 'Multiple installed plugins match the package name "%1$s" (%2$s); refusing to install a duplicate.', 'quick-demo-importer' ),
					$plugin_name,
					implode( ', ', $matches )
				)
			);
		}
		return false;
	}

	/**
	 * Compares plugin identity using its headers.
	 *
	 * @param string $zip_name
	 * @param string $zip_textdomain
	 * @param array  $installed_data
	 * @return bool
	 */
	private static function plugin_headers_match( $zip_name, $zip_textdomain, $installed_data ) {
		$installed_name = isset( $installed_data['Name'] ) ? trim( (string) $installed_data['Name'] ) : '';
		if ( '' === $zip_name || '' === $installed_name ) {
			return false;
		}
		if ( 0 !== strcasecmp( $zip_name, $installed_name ) ) {
			return false;
		}
		$installed_textdomain = isset( $installed_data['TextDomain'] ) ? trim( (string) $installed_data['TextDomain'] ) : '';
		if ( '' !== $zip_textdomain && '' !== $installed_textdomain && 0 !== strcasecmp( $zip_textdomain, $installed_textdomain ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Finds the installed main plugin file after installation.
	 *
	 * @param string $plugin_name
	 * @param string $plugin_textdomain
	 * @param string $zip_main_file
	 * @param string $destination_name
	 * @return string|false
	 */
	private static function resolve_installed_plugin_file( $plugin_name, $plugin_textdomain, $zip_main_file, $destination_name ) {
		if ( '' !== $destination_name ) {
			// Folder scan keys are relative to that folder (get_plugins() contract).
			$destination_plugins = get_plugins( '/' . $destination_name );
			// Structural identity: the ZIP relative main file under the destination folder.
			if ( isset( $destination_plugins[ $zip_main_file ] ) ) {
				return $destination_name . '/' . $zip_main_file;
			}
			// Header identity, root level files first.
			foreach ( $destination_plugins as $file => $data ) {
				if ( false === strpos( $file, '/' ) && self::plugin_headers_match( $plugin_name, $plugin_textdomain, $data ) ) {
					return $destination_name . '/' . $file;
				}
			}
			foreach ( $destination_plugins as $file => $data ) {
				if ( self::plugin_headers_match( $plugin_name, $plugin_textdomain, $data ) ) {
					return $destination_name . '/' . $file;
				}
			}
		}
		// Last structured fallback: a unique name match across all installed plugins.
		$matches = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( self::plugin_headers_match( $plugin_name, $plugin_textdomain, $data ) ) {
				$matches[] = $file;
			}
		}
		return ( 1 === count( $matches ) ) ? $matches[0] : false;
	}

	/**
	 * Resolves the package download URL.
	 *
	 * @param string $zip_url
	 * @param string $slug
	 * @param string $type
	 * @return string|WP_Error
	 */
	private static function resolve_package_download( $zip_url, $slug, $type ) {
		$zip_url = trim( $zip_url );
		if ( '' !== $zip_url ) {
			return self::validate_package_url( $zip_url );
		}
		if ( 'theme' === $type ) {
			$api   = themes_api( 'theme_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
			$label = __( 'theme', 'quick-demo-importer' );
		} else {
			$api   = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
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
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'invalid_package_url', __( 'Invalid package URL.', 'quick-demo-importer' ) );
		}
		return $url;
	}

	/**
	 * @return bool
	 */
	private static function is_importer_installed() {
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
		return wp_get_theme( $slug )->exists();
	}

	/**
	 * Finds an installed plugin by slug.
	 *
	 * @param string $slug
	 * @return string|false
	 */
	private static function get_plugin_file_by_slug( $slug ) {
		$slug = (string) $slug;
		if ( '' === $slug ) {
			return false;
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( 0 === strpos( $file, $slug . '/' ) || $file === $slug . '.php' ) {
				return $file;
			}
		}
		return false;
	}

	/**
	 * Loads the required WordPress upgrader files.
	 */
	private static function load_upgrader_includes() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
		WP_Filesystem();
	}
}