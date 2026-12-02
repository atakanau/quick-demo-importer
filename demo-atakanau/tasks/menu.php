<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_Menu {
	private const MENU_NAME = 'Atakan Au Primary Menu';
	private const GALLERY_PAGE_SLUG = 'gallery-lightbox-demo';
	private const GALLERY_PAGE_TITLE = 'Gallery Lightbox Demo';

	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	public function configure_primary_menu() {
		$demos_page = get_page_by_path( QDIMP_Tasks_demo_atakanau::CATEGORY_MENU_PAGE_SLUG, OBJECT, 'page' );
		if ( ! $demos_page instanceof WP_Post ) {
			return new WP_Error( 'qdimp_demos_page_missing', 'Hierarchical demo page is missing.' );
		}

		$menu = wp_get_nav_menu_object( self::MENU_NAME );
		$menu_id = $menu instanceof WP_Term ? (int) $menu->term_id : wp_create_nav_menu( self::MENU_NAME );

		if ( is_wp_error( $menu_id ) ) {
			return $menu_id;
		}
		if ( ! $menu_id ) {
			return new WP_Error( 'qdimp_menu_creation_failed', 'Could not create the primary menu.' );
		}

		$menu_id = (int) $menu_id;
		$this->assign_menu_location( $menu_id );
		$items = wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) );
		$items = is_array( $items ) ? $items : array();

		$blog_id = $this->save_item( $menu_id, $items, 'custom', 'custom', 0, 0, array(
			'menu-item-title' => 'Blog',
			'menu-item-url' => $this->resolve_blog_url(),
			'menu-item-type' => 'custom',
			'menu-item-parent-id' => 0,
			'menu-item-status' => 'publish',
		) );
		if ( is_wp_error( $blog_id ) ) {
			return $blog_id;
		}

		$post_categories_id = $this->save_category_item( $menu_id, $items, $blog_id, 'Post Categories', '[autocategorymenu hide_empty="0" level=99]' );
		if ( is_wp_error( $post_categories_id ) ) {
			return $post_categories_id;
		}

		$shop_page_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$shop_url = $this->resolve_shop_url();
		$shop_is_page = $shop_page_id > 0 && 'publish' === get_post_status( $shop_page_id );

		$shop_id = $this->save_item(
			$menu_id,
			$items,
			$shop_is_page ? 'post_type' : 'custom',
			$shop_is_page ? 'page' : 'custom',
			$shop_is_page ? $shop_page_id : 0,
			0,
			array(
				'menu-item-title' => 'Shop',
				'menu-item-object' => $shop_is_page ? 'page' : 'custom',
				'menu-item-object-id' => $shop_is_page ? $shop_page_id : 0,
				'menu-item-url' => $shop_url,
				'menu-item-type' => $shop_is_page ? 'post_type' : 'custom',
				'menu-item-parent-id' => 0,
				'menu-item-status' => 'publish',
			)
		);
		if ( is_wp_error( $shop_id ) ) {
			return $shop_id;
		}

		$product_categories_id = $this->save_category_item( $menu_id, $items, $shop_id, 'Woo Categories', '[autocategorymenu taxonomy="product_cat" hide_empty="0" level=99]' );
		if ( is_wp_error( $product_categories_id ) ) {
			return $product_categories_id;
		}

		$demos_id = $this->save_item( $menu_id, $items, 'post_type', 'page', (int) $demos_page->ID, 0, array(
			'menu-item-title' => 'Demos',
			'menu-item-object' => 'page',
			'menu-item-object-id' => (int) $demos_page->ID,
			'menu-item-type' => 'post_type',
			'menu-item-parent-id' => 0,
			'menu-item-status' => 'publish',
		) );
		if ( is_wp_error( $demos_id ) ) {
			return $demos_id;
		}

		$count = $this->sync_demo_page_items( $menu_id, $demos_id, $items );
		if ( is_wp_error( $count ) ) {
			return $count;
		}

		return sprintf( 'Configured primary menu (ID=%d): Blog > Post Categories, Shop > Woo Categories and %d demo pages.', $menu_id, $count );
	}

	private function save_category_item( int $menu_id, array $items, int $parent_id, string $title, string $shortcode ) {
		$id = $this->save_item( $menu_id, $items, 'aau_ahcm', 'aau_ahcm', 1, $parent_id, array(
			'menu-item-title' => $title,
			'menu-item-description' => $shortcode,
			'menu-item-object' => 'aau_ahcm',
			'menu-item-object-id' => 1,
			'menu-item-parent-id' => $parent_id,
			'menu-item-type' => 'aau_ahcm',
			'menu-item-status' => 'publish',
		) );

		if ( ! is_wp_error( $id ) ) {
			update_post_meta( $id, '_menu_item_type', 'aau_ahcm' );
			update_post_meta( $id, '_menu_item_object', 'aau_ahcm' );
			update_post_meta( $id, '_menu_item_object_id', 1 );
			update_post_meta( $id, '_menu_item_menu_item_parent', $parent_id );
		}

		return $id;
	}

	private function save_item( int $menu_id, array $items, string $type, string $object, int $object_id, int $parent_id, array $args ) {
		$existing_id = 0;

		foreach ( $items as $item ) {
			if (
				(string) $item->type === $type &&
				(string) $item->object === $object &&
				(int) $item->object_id === $object_id &&
				(int) $item->menu_item_parent === $parent_id
			) {
				$existing_id = (int) $item->ID;
				break;
			}
		}

		$id = wp_update_nav_menu_item( $menu_id, $existing_id, $args );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return (int) $id > 0 ? (int) $id : new WP_Error(
			'qdimp_menu_item_save_failed',
			sprintf( 'Could not save menu item: %s.', $args['menu-item-title'] ?? 'Unknown' )
		);
	}

	private function sync_demo_page_items( int $menu_id, int $demos_id, array $items ) {
		$targets = QDIMP_Tasks_demo_atakanau::DEMO_PAGE_REFS;
		$targets[ self::GALLERY_PAGE_SLUG ] = $targets[ self::GALLERY_PAGE_SLUG ] ?? self::GALLERY_PAGE_TITLE;
		$count = 0;

		foreach ( $targets as $slug => $fallback_title ) {
			$page = get_page_by_path( $slug, OBJECT, 'page' );
			if ( ! $page instanceof WP_Post ) {
				continue;
			}

			$title = get_the_title( $page->ID ) ?: $fallback_title;
			$id = $this->save_item( $menu_id, $items, 'post_type', 'page', (int) $page->ID, $demos_id, array(
				'menu-item-title' => $title,
				'menu-item-object' => 'page',
				'menu-item-object-id' => (int) $page->ID,
				'menu-item-parent-id' => $demos_id,
				'menu-item-type' => 'post_type',
				'menu-item-status' => 'publish',
			) );

			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$count++;
		}

		return $count;
	}

	private function assign_menu_location( int $menu_id ): void {
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		$locations = is_array( $locations ) ? $locations : array();
		$registered = get_registered_nav_menus();
		$location = isset( $registered['primary'] ) ? 'primary' : (string) array_key_first( $registered ?: array( 'primary' => 'Primary' ) );
		$locations[ $location ] = $menu_id;
		set_theme_mod( 'nav_menu_locations', $locations );
	}

	private function resolve_blog_url(): string {
		$page_id = (int) get_option( 'page_for_posts', 0 );
		$url = $page_id ? get_permalink( $page_id ) : '';
		return is_string( $url ) && '' !== $url ? $url : home_url( '/' );
	}

	private function resolve_shop_url(): string {
		$url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
		return is_string( $url ) && '' !== $url ? $url : home_url( '/shop/' );
	}
}