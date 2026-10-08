<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generic apply_setup step: reading settings, menus, icon/logo, theme mods, options.
 * Demo-specific logic belongs in profile tasks.php.
 */
class QDIMP_Setup {

	/**
	 * @param string $demo
	 * @param array  $step Pipeline apply_setup step args.
	 * @return string|WP_Error
	 */
	public static function apply( $demo, $step ) {
		$setup = $step;
		unset( $setup['step'] );
		$done = array();

		$result = self::apply_reading_settings( $setup );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$done = array_merge( $done, $result );

		$result = self::apply_menus( $setup );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$done = array_merge( $done, $result );

		$result = self::apply_site_icon( $setup );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result ) {
			$done[] = $result;
		}

		$result = self::apply_custom_logo( $setup );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result ) {
			$done[] = $result;
		}

		$result = self::apply_theme_mods( $setup );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$done = array_merge( $done, $result );

		$result = self::apply_options( $setup );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$done = array_merge( $done, $result );

		$structure = isset( $setup['options']['permalink_structure'] )
			? (string) $setup['options']['permalink_structure']
			: null;
		self::refresh_rewrite_rules( $structure );
		if ( ! in_array( 'permalinks configured', $done, true ) ) {
			$done[] = 'rewrite rules flushed';
		}

		if ( empty( $done ) ) {
			return __( 'Demo settings applied successfully (nothing to configure).', 'quick-demo-importer' );
		}

		return sprintf(
			/* translators: %s: comma-separated list of applied actions */
			__( 'Demo settings applied successfully: %s.', 'quick-demo-importer' ),
			implode( ', ', $done )
		);
	}

	/**
	 * @param array $setup
	 * @return string[]|WP_Error
	 */
	private static function apply_reading_settings( $setup ) {
		$done = array();

		$show = isset( $setup['show_on_front'] ) ? sanitize_key( $setup['show_on_front'] ) : '';
		if ( 'page' === $show ) {
			update_option( 'show_on_front', 'page' );
			$done[] = 'front page mode';
		} elseif ( 'posts' === $show ) {
			update_option( 'show_on_front', 'posts' );
			$done[] = 'posts front mode';
		}

		if ( ! empty( $setup['page_on_front'] ) ) {
			$page = self::find_page( $setup['page_on_front'] );
			if ( ! $page ) {
				return new WP_Error(
					'home_page_missing',
					sprintf(
						/* translators: %s: page slug or title */
						__( 'Home page not found: %s', 'quick-demo-importer' ),
						sanitize_text_field( $setup['page_on_front'] )
					)
				);
			}
			update_option( 'page_on_front', (int) $page->ID );
			$done[] = 'home page configured';
		}

		if ( ! empty( $setup['page_for_posts'] ) ) {
			$page = self::find_page( $setup['page_for_posts'] );
			if ( ! $page ) {
				return new WP_Error(
					'blog_page_missing',
					sprintf(
						/* translators: %s: page slug or title */
						__( 'Blog page not found: %s', 'quick-demo-importer' ),
						sanitize_text_field( $setup['page_for_posts'] )
					)
				);
			}
			update_option( 'page_for_posts', (int) $page->ID );
			$done[] = 'blog page configured';
		}

		return $done;
	}

	/**
	 * @param array $setup
	 * @return string[]|WP_Error
	 */
	private static function apply_menus( $setup ) {
		$done  = array();
		$menus = isset( $setup['menus'] ) && is_array( $setup['menus'] ) ? $setup['menus'] : array();
		if ( empty( $menus ) ) {
			return $done;
		}

		$registered = get_registered_nav_menus();
		if ( empty( $registered ) ) {
			return new WP_Error(
				'no_menu_locations',
				__( 'The active theme has no registered menu locations.', 'quick-demo-importer' )
			);
		}

		$locations = get_theme_mod( 'nav_menu_locations' );
		if ( ! is_array( $locations ) ) {
			$locations = array();
		}

		foreach ( $menus as $location => $menu_name ) {
			$location  = sanitize_key( $location );
			$menu_name = sanitize_text_field( $menu_name );
			$resolved  = self::resolve_menu_location( $location, $registered );
			if ( null === $resolved ) {
				return new WP_Error(
					'menu_location_missing',
					sprintf(
						/* translators: %s: menu location slug */
						__( 'Menu location not registered by the theme: %s', 'quick-demo-importer' ),
						$location
					)
				);
			}

			$menu = wp_get_nav_menu_object( $menu_name );
			if ( ! $menu || empty( $menu->term_id ) ) {
				return new WP_Error(
					'menu_missing',
					sprintf(
						/* translators: %s: menu name */
						__( 'Menu not found: %s', 'quick-demo-importer' ),
						$menu_name
					)
				);
			}

			$locations[ $resolved ] = (int) $menu->term_id;
			$done[]                 = sprintf( '%s menu assigned', $resolved );
		}

		set_theme_mod( 'nav_menu_locations', $locations );
		return $done;
	}

	/**
	 * @param string               $wanted
	 * @param array<string,string> $registered
	 * @return string|null
	 */
	private static function resolve_menu_location( $wanted, $registered ) {
		if ( isset( $registered[ $wanted ] ) ) {
			return $wanted;
		}
		foreach ( $registered as $slug => $label ) {
			if ( strtolower( (string) $slug ) === strtolower( $wanted ) ) {
				return $slug;
			}
			if ( strtolower( (string) $label ) === strtolower( $wanted ) ) {
				return $slug;
			}
		}
		return null;
	}

	/**
	 * @param array $setup
	 * @return string|WP_Error|null
	 */
	private static function apply_site_icon( $setup ) {
		if ( empty( $setup['site_icon'] ) ) {
			return null;
		}
		$attachment = self::find_attachment( $setup['site_icon'] );
		if ( ! $attachment ) {
			return new WP_Error(
				'site_icon_missing',
				sprintf(
					/* translators: %s: attachment slug */
					__( 'Site icon attachment not found: %s', 'quick-demo-importer' ),
					sanitize_title( $setup['site_icon'] )
				)
			);
		}
		update_option( 'site_icon', (int) $attachment->ID );
		return 'site icon configured';
	}

	/**
	 * @param array $setup
	 * @return string|WP_Error|null
	 */
	private static function apply_custom_logo( $setup ) {
		if ( empty( $setup['custom_logo'] ) ) {
			return null;
		}
		$attachment = self::find_attachment( $setup['custom_logo'] );
		if ( ! $attachment ) {
			return new WP_Error(
				'custom_logo_missing',
				sprintf(
					/* translators: %s: attachment slug */
					__( 'Custom logo attachment not found: %s', 'quick-demo-importer' ),
					sanitize_title( $setup['custom_logo'] )
				)
			);
		}
		set_theme_mod( 'custom_logo', (int) $attachment->ID );
		return 'custom logo configured';
	}

	/**
	 * @param array $setup
	 * @return string[]|WP_Error
	 */
	private static function apply_theme_mods( $setup ) {
		$done = array();
		$mods = isset( $setup['theme_mods'] ) && is_array( $setup['theme_mods'] ) ? $setup['theme_mods'] : array();

		foreach ( $mods as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_string( $value ) ) {
				$value = preg_match( '#^https?://#i', $value ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
			} elseif ( ! is_int( $value ) && ! is_float( $value ) && ! is_bool( $value ) ) {
				continue;
			}
			set_theme_mod( $key, $value );
		}
		if ( ! empty( $mods ) ) {
			$done[] = 'theme mods applied';
		}

		$attachments = isset( $setup['theme_mods_attachments'] ) && is_array( $setup['theme_mods_attachments'] )
			? $setup['theme_mods_attachments']
			: array();

		foreach ( $attachments as $key => $slug ) {
			$key  = sanitize_key( $key );
			$slug = sanitize_title( $slug );
			if ( '' === $key || '' === $slug ) {
				continue;
			}
			$attachment = self::find_attachment( $slug );
			if ( ! $attachment ) {
				return new WP_Error(
					'theme_mod_attachment_missing',
					sprintf(
						/* translators: 1: theme mod key, 2: attachment slug */
						__( 'Attachment for theme mod "%1$s" not found: %2$s', 'quick-demo-importer' ),
						$key,
						$slug
					)
				);
			}
			$url = wp_get_attachment_url( (int) $attachment->ID );
			if ( ! $url ) {
				return new WP_Error(
					'theme_mod_attachment_url',
					sprintf(
						/* translators: %s: attachment slug */
						__( 'Could not resolve URL for attachment: %s', 'quick-demo-importer' ),
						$slug
					)
				);
			}
			set_theme_mod( $key, esc_url_raw( $url ) );
		}
		if ( ! empty( $attachments ) ) {
			$done[] = 'theme mod images applied';
		}

		return $done;
	}

	/**
	 * @param array $setup
	 * @return string[]|WP_Error
	 */
	private static function apply_options( $setup ) {
		$done    = array();
		$options = isset( $setup['options'] ) && is_array( $setup['options'] ) ? $setup['options'] : array();

		foreach ( $options as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' === $key ) {
				continue;
			}

			if ( 'permalink_structure' === $key ) {
				self::refresh_rewrite_rules( is_string( $value ) ? $value : '' );
				$done[] = 'permalinks configured';
				continue;
			}

			if ( is_string( $value ) ) {
				$value = preg_match( '#^https?://#i', $value ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
			} elseif ( is_int( $value ) ) {
				$value = (int) $value;
			} elseif ( is_float( $value ) ) {
				$value = (float) $value;
			} elseif ( ! is_bool( $value ) ) {
				continue;
			}

			update_option( $key, $value );
		}

		if ( ! empty( $options ) && ! in_array( 'permalinks configured', $done, true ) ) {
			$done[] = 'options applied';
		} elseif ( ! empty( $options ) && in_array( 'permalinks configured', $done, true ) && count( $options ) > 1 ) {
			$done[] = 'options applied';
		}

		return $done;
	}

	/**
	 * @param string|null $structure
	 * @return void
	 */
	private static function refresh_rewrite_rules( $structure = null ) {
		global $wp_rewrite;
		if ( ! $wp_rewrite instanceof WP_Rewrite ) {
			return;
		}
		if ( null !== $structure ) {
			$wp_rewrite->set_permalink_structure( $structure );
		}
		update_option( 'rewrite_rules', '' );
		$wp_rewrite->init();
		$wp_rewrite->flush_rules( true );
	}

	/**
	 * @param string $ref
	 * @return WP_Post|null
	 */
	private static function find_page( $ref ) {
		$ref = is_string( $ref ) ? trim( $ref ) : '';
		if ( '' === $ref ) {
			return null;
		}
		$page = get_page_by_path( sanitize_title( $ref ), OBJECT, 'page' );
		if ( $page && ! empty( $page->ID ) ) {
			return $page;
		}
		$found = get_posts(
			array(
				'post_type'      => 'page',
				'title'          => $ref,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
			)
		);
		return ! empty( $found[0] ) ? $found[0] : null;
	}

	/**
	 * @param string $slug
	 * @return WP_Post|null
	 */
	private static function find_attachment( $slug ) {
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
}
