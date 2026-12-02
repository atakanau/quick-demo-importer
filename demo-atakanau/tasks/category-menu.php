<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QDIMP_Task_Category_Menu {
	private QDIMP_Tasks_demo_atakanau $owner;

	public function __construct( QDIMP_Tasks_demo_atakanau $owner ) {
		$this->owner = $owner;
	}

	/**
	 * Ensure multi-level post categories exist and prepare the two-column demo page.
	 *
	 * @return string|WP_Error
	 */
	public function prepare_demo_page() {
		if ( ! taxonomy_exists( 'category' ) ) {
			return new WP_Error(
				'qdimp_category_taxonomy_missing',
				'Post category taxonomy is unavailable.'
			);
		}

		$cat_count = $this->ensure_hierarchical_post_categories();

		$slug      = QDIMP_Tasks_demo_atakanau::CATEGORY_MENU_PAGE_SLUG;
		$blog_sc   = QDIMP_Tasks_demo_atakanau::BLOG_CATEGORY_SHORTCODE;
		$prod_sc   = QDIMP_Tasks_demo_atakanau::PROD_CATEGORY_SHORTCODE;
		$page_refs = QDIMP_Tasks_demo_atakanau::DEMO_PAGE_REFS;

		$content = implode(
			"\n",
			[
				'<div style="display:flex;gap:24px;flex-wrap:wrap;align-items:flex-start;">',
				'<div style="flex:1 1 320px;">',
				'<h3>Blog Categories</h3>',
				$blog_sc,
				'</div>',
				'<div style="flex:1 1 320px;">',
				'<h3>Product Categories</h3>',
				$prod_sc,
				'</div>',
				'</div>',
			]
		);

		$page_title = $page_refs[ $slug ] ?? 'Hierarchical Demo';
		$page_id    = $this->upsert_demo_page( $slug, $page_title, $content );
		if ( $page_id <= 0 ) {
			return new WP_Error(
				'qdimp_category_menu_page_failed',
				'Could not create or update hierarchical category menu demo page.'
			);
		}

		return sprintf(
			'Prepared hierarchical category menu demo page (ID=%d) and %d post categories.',
			$page_id,
			$cat_count
		);
	}

	/**
	 * Ensure multi-level post categories (5-level, 3-level, 2-level) exist with exact hierarchy.
	 */
	private function ensure_hierarchical_post_categories(): int {
		$trees = [
			[
				'name'     => 'Technology',
				'slug'     => 'demo-technology',
				'children' => [
					[
						'name'     => 'Computers',
						'slug'     => 'demo-computers',
						'children' => [
							[
								'name'     => 'Hardware',
								'slug'     => 'demo-hardware',
								'children' => [
									[
										'name'     => 'Processors',
										'slug'     => 'demo-processors',
										'children' => [
											[
												'name'     => 'Mobile Processors',
												'slug'     => 'demo-mobile-processors',
												'children' => [],
											],
										],
									],
								],
							],
						],
					],
				],
			],
			[
				'name'     => 'Software',
				'slug'     => 'demo-software',
				'children' => [
					[
						'name'     => 'Web',
						'slug'     => 'demo-web',
						'children' => [
							[
								'name'     => 'WordPress',
								'slug'     => 'demo-wordpress',
								'children' => [],
							],
						],
					],
				],
			],
			[
				'name'     => 'Reviews',
				'slug'     => 'demo-reviews',
				'children' => [
					[
						'name'     => 'Hardware Reviews',
						'slug'     => 'demo-hardware-reviews',
						'children' => [],
					],
				],
			],
		];

		$ensured = 0;

		$walk = static function ( array $nodes, int $parent_id ) use ( &$walk, &$ensured ): void {
			foreach ( $nodes as $node ) {
				$term = get_term_by( 'slug', $node['slug'], 'category' );
				if ( $term instanceof WP_Term ) {
					$term_id = (int) $term->term_id;
					if ( (int) $term->parent !== $parent_id ) {
						wp_update_term( $term_id, 'category', [ 'parent' => $parent_id ] );
					}
				} else {
					$inserted = wp_insert_term(
						$node['name'],
						'category',
						[
							'slug'   => $node['slug'],
							'parent' => $parent_id,
						]
					);
					if ( is_wp_error( $inserted ) || empty( $inserted['term_id'] ) ) {
						continue;
					}
					$term_id = (int) $inserted['term_id'];
				}

				$ensured++;

				if ( ! empty( $node['children'] ) ) {
					$walk( $node['children'], $term_id );
				}
			}
		};

		$walk( $trees, 0 );

		return $ensured;
	}

	/**
	 * Create or update a published WordPress page by slug idempotently.
	 */
	private function upsert_demo_page( string $slug, string $title, string $content ): int {
		$existing = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $existing instanceof WP_Post ) {
			wp_update_post(
				[
					'ID'           => (int) $existing->ID,
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => 'publish',
				]
			);
			return (int) $existing->ID;
		}

		$created = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $content,
				'post_status'  => 'publish',
			],
			true
		);

		return is_wp_error( $created ) ? 0 : (int) $created;
	}
}