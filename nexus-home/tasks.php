<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QDIMP_Tasks_nexus_home {

	/**
	 * Build the primary navigation menu from real post/term objects and assign it.
	 *
	 * @return string|WP_Error
	 */
	public function setup_primary_menu() {
		$menu_name = 'menu-1';
		$menu      = wp_get_nav_menu_object( $menu_name );

		if ( ! $menu ) {
			$menu_id = wp_create_nav_menu( $menu_name );
			if ( is_wp_error( $menu_id ) ) {
				return $menu_id;
			}
			$menu = wp_get_nav_menu_object( (int) $menu_id );
		}

		if ( ! $menu || empty( $menu->term_id ) ) {
			return new WP_Error( 'menu_create_failed', __( 'Could not create or load menu-1.', 'quick-demo-importer' ) );
		}

		$mid = (int) $menu->term_id;

		// Rebuild items for a deterministic, idempotent result.
		$existing = wp_get_nav_menu_items( $mid );
		if ( $existing ) {
			foreach ( $existing as $item ) {
				if ( ! empty( $item->ID ) ) {
					wp_delete_post( (int) $item->ID, true );
				}
			}
		}

		$pages = array();
		foreach ( array( 'homepage', 'shop', 'about-us', 'faq', 'solutions', 'contact-us', 'blog' ) as $slug ) {
			$pages[ $slug ] = get_page_by_path( $slug, OBJECT, 'page' );
		}

		// Homepage
		if ( ! empty( $pages['homepage']->ID ) ) {
			$this->add_item( $mid, 'Homepage', 'post_type', 'page', (int) $pages['homepage']->ID );
		}

		// Shop + product categories
		if ( ! empty( $pages['shop']->ID ) ) {
			$shop_item = $this->add_item( $mid, 'Shop', 'post_type', 'page', (int) $pages['shop']->ID );
			if ( $shop_item ) {
				$categories = array(
					'lighting-controls' => 'Lighting Controls',
					'power-systems'     => 'Power Systems',
					'smart-devices'     => 'Smart Devices',
				);
				foreach ( $categories as $slug => $title ) {
					$term = get_term_by( 'slug', $slug, 'product_cat' );
					if ( ! $term || is_wp_error( $term ) || empty( $term->term_id ) ) {
						continue;
					}
					$cat_item = $this->add_item(
						$mid,
						$title,
						'taxonomy',
						'product_cat',
						(int) $term->term_id,
						$shop_item
					);
					if ( 'smart-devices' === $slug && $cat_item ) {
						foreach ( array( 'hubs' => 'Hubs', 'sensors' => 'Sensors' ) as $child_slug => $child_title ) {
							$child = get_term_by( 'slug', $child_slug, 'product_cat' );
							if ( ! $child || is_wp_error( $child ) || empty( $child->term_id ) ) {
								continue;
							}
							$this->add_item(
								$mid,
								$child_title,
								'taxonomy',
								'product_cat',
								(int) $child->term_id,
								$cat_item
							);
						}
					}
				}
			}
		}

		// About Us + children
		if ( ! empty( $pages['about-us']->ID ) ) {
			$about_item = $this->add_item( $mid, 'About Us', 'post_type', 'page', (int) $pages['about-us']->ID );
			if ( $about_item ) {
				if ( ! empty( $pages['faq']->ID ) ) {
					$this->add_item( $mid, 'FAQ', 'post_type', 'page', (int) $pages['faq']->ID, $about_item );
				}
				if ( ! empty( $pages['solutions']->ID ) ) {
					$this->add_item( $mid, 'Solutions', 'post_type', 'page', (int) $pages['solutions']->ID, $about_item );
				}
			}
		}

		// Contact Us
		if ( ! empty( $pages['contact-us']->ID ) ) {
			$this->add_item( $mid, 'Contact Us', 'post_type', 'page', (int) $pages['contact-us']->ID );
		}

		// Blog + posts under dropstart structure
		if ( ! empty( $pages['blog']->ID ) ) {
			$blog_item = $this->add_item( $mid, 'Blog', 'post_type', 'page', (int) $pages['blog']->ID, 0, 'dropstart' );
			if ( $blog_item ) {
				$left = $this->add_item( $mid, 'Left (.dropstart)', 'custom', 'custom', 0, $blog_item, 'dropstart', '#' );
				if ( $left ) {
					$posts = array(
						'typography-and-bootstrap-layout-showcase' => array(
							'Typography and Bootstrap Layout Showcase (.text-nowrap)',
							'text-nowrap',
						),
						'universal-smart-home-connectivity'        => array( 'Universal Smart Home Connectivity', '' ),
						'securing-the-smart-home-edge'             => array( 'Securing the Smart Home Edge', '' ),
						'the-iot-guide-to-energy-efficiency'       => array( 'The IoT Guide to Energy Efficiency', '' ),
						'hello-world'                              => array( 'Hello world!', '' ),
					);
					foreach ( $posts as $slug => $data ) {
						$post = get_page_by_path( $slug, OBJECT, 'post' );
						if ( $post && ! empty( $post->ID ) ) {
							$this->add_item(
								$mid,
								$data[0],
								'post_type',
								'post',
								(int) $post->ID,
								$left,
								$data[1]
							);
						}
					}
				}
			}
		}

		$assigned = $this->assign_primary_location( $mid );
		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}

		return __( 'Primary menu rebuilt and assigned successfully.', 'quick-demo-importer' );
	}

	/**
	 * @param int    $menu_id
	 * @param string $title
	 * @param string $type
	 * @param string $object
	 * @param int    $object_id
	 * @param int    $parent
	 * @param string $classes
	 * @param string $url
	 * @return int
	 */
	private function add_item( $menu_id, $title, $type, $object, $object_id = 0, $parent = 0, $classes = '', $url = '' ) {
		$args = array(
			'menu-item-title'     => $title,
			'menu-item-type'      => $type,
			'menu-item-object'    => $object,
			'menu-item-object-id' => (int) $object_id,
			'menu-item-parent-id' => (int) $parent,
			'menu-item-status'    => 'publish',
			'menu-item-classes'   => $classes,
		);
		if ( '' !== $url ) {
			$args['menu-item-url'] = $url;
		}
		$item_id = wp_update_nav_menu_item( (int) $menu_id, 0, $args );
		return is_wp_error( $item_id ) ? 0 : (int) $item_id;
	}

	/**
	 * @param int $menu_id
	 * @return true|WP_Error
	 */
	private function assign_primary_location( $menu_id ) {
		$registered = get_registered_nav_menus();
		if ( empty( $registered ) ) {
			return new WP_Error(
				'no_menu_locations',
				__( 'The active theme has no registered menu locations.', 'quick-demo-importer' )
			);
		}

		$target = null;
		foreach ( $registered as $location => $label ) {
			if ( 'primary' === strtolower( (string) $location ) || 'primary' === strtolower( (string) $label ) ) {
				$target = $location;
				break;
			}
		}

		if ( null === $target ) {
			return new WP_Error(
				'primary_location_missing',
				__( 'Theme does not register a primary menu location.', 'quick-demo-importer' )
			);
		}

		$nav = get_theme_mod( 'nav_menu_locations' );
		if ( ! is_array( $nav ) ) {
			$nav = array();
		}
		$nav[ $target ] = (int) $menu_id;
		set_theme_mod( 'nav_menu_locations', $nav );

		return true;
	}
}
