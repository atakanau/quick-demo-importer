<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin WP_Filesystem wrapper for plugin file operations.
 */
class QDIMP_Filesystem {

	/**
	 * @return bool
	 */
	public static function init() {
		global $wp_filesystem;

		if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
			return true;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$result = WP_Filesystem();
		return false !== $result && $wp_filesystem instanceof WP_Filesystem_Base;
	}

	/**
	 * @return WP_Filesystem_Base|null
	 */
	public static function fs() {
		if ( ! self::init() ) {
			return null;
		}
		global $wp_filesystem;
		return $wp_filesystem;
	}

	/**
	 * Plugin root under uploads: .../uploads/quick-demo-importer/
	 *
	 * @return string|WP_Error Absolute path without trailing slash.
	 */
	public static function get_plugin_uploads_dir() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'uploads_unavailable', $uploads['error'] );
		}

		$dir = trailingslashit( $uploads['basedir'] ) . 'quick-demo-importer';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error(
				'uploads_dir_failed',
				__( 'Could not create plugin uploads directory.', 'quick-demo-importer' )
			);
		}

		self::ensure_index_php( $dir );
		return $dir;
	}

	/**
	 * @param string $dir Absolute directory path.
	 * @return void
	 */
	public static function ensure_index_php( $dir ) {
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! self::exists( $index ) ) {
			self::put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function exists( $path ) {
		$fs = self::fs();
		return $fs ? (bool) $fs->exists( $path ) : false;
	}

	/**
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function is_file( $path ) {
		$fs = self::fs();
		return $fs ? (bool) $fs->is_file( $path ) : false;
	}

	/**
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function is_dir( $path ) {
		$fs = self::fs();
		return $fs ? (bool) $fs->is_dir( $path ) : false;
	}

	/**
	 * @param string $path Absolute path.
	 * @return string|false
	 */
	public static function get_contents( $path ) {
		$fs = self::fs();
		if ( ! $fs || ! $fs->is_file( $path ) ) {
			return false;
		}
		$contents = $fs->get_contents( $path );
		return is_string( $contents ) ? $contents : false;
	}

	/**
	 * @param string $path Absolute path.
	 * @param string $contents File contents.
	 * @return bool
	 */
	public static function put_contents( $path, $contents ) {
		$fs = self::fs();
		if ( ! $fs ) {
			return false;
		}
		return (bool) $fs->put_contents( $path, $contents, FS_CHMOD_FILE );
	}

	/**
	 * @param string $source Absolute source path.
	 * @param string $dest Absolute destination path.
	 * @return bool
	 */
	public static function move( $source, $dest ) {
		$fs = self::fs();
		if ( ! $fs ) {
			return false;
		}
		if ( $fs->move( $source, $dest, true ) ) {
			return true;
		}
		if ( $fs->copy( $source, $dest, true, FS_CHMOD_FILE ) ) {
			$fs->delete( $source );
			return true;
		}
		return false;
	}

	/**
	 * @param string $path Absolute path.
	 * @param bool   $recursive Delete directories recursively.
	 * @return bool
	 */
	public static function delete( $path, $recursive = false ) {
		$fs = self::fs();
		if ( ! $fs ) {
			return false;
		}
		if ( ! $fs->exists( $path ) ) {
			return true;
		}
		return (bool) $fs->delete( $path, $recursive );
	}

	/**
	 * @param string $path Absolute directory path.
	 * @return string[]
	 */
	public static function list_dirs( $path ) {
		$fs = self::fs();
		if ( ! $fs || ! $fs->is_dir( $path ) ) {
			return array();
		}
		$list = $fs->dirlist( $path, false );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$dirs = array();
		foreach ( $list as $name => $meta ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			$type = is_array( $meta ) && isset( $meta['type'] ) ? $meta['type'] : '';
			if ( 'd' === $type ) {
				$dirs[] = $name;
			}
		}
		return $dirs;
	}
}
