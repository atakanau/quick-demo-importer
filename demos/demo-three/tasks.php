<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Demo Three–specific tasks (keep generic apply_setup lean).
 */
class QDIMP_Tasks_demo_three {

	/**
	 * Remove default Hello World post and Sample Page when present.
	 *
	 * @return string|WP_Error
	 */
	public function cleanup_default_content() {
		$removed = 0;
		foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
			$post = get_page_by_path( $slug, OBJECT, $type );
			if ( $post && ! empty( $post->ID ) && wp_delete_post( (int) $post->ID, true ) ) {
				$removed++;
			}
		}
		if ( 0 === $removed ) {
			return __( 'No default content to remove.', 'quick-demo-importer' );
		}
		return sprintf(
			/* translators: %d: number of items removed */
			__( 'Removed %d default content item(s).', 'quick-demo-importer' ),
			$removed
		);
	}

	/**
	 * Sticky the sample post and store a simple option marker.
	 *
	 * @return string|WP_Error
	 */
	public function pin_welcome_note() {
		$post = get_page_by_path( 'pipeline-checklist', OBJECT, 'post' );
		if ( ! $post || empty( $post->ID ) ) {
			return new WP_Error(
				'sample_post_missing',
				__( 'Sample post not found. Run import_content first.', 'quick-demo-importer' )
			);
		}

		$post_id = (int) $post->ID;
		stick_post( $post_id );
		update_option( 'qdimp_demo_three_pinned_post', $post_id, false );

		return sprintf(
			/* translators: %d: post ID */
			__( 'Pinned sample post (ID %d) and saved demo marker option.', 'quick-demo-importer' ),
			$post_id
		);
	}
}
