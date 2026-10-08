<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sample demo tasks for Demo Two.
 *
 * Shows how a pipeline run_task step can read site state and update imported content.
 */
class QDIMP_Tasks_demo_two {

	/**
	 * Append a short annotation to the sample post using live site data.
	 * Idempotent: skips if the marker is already present.
	 *
	 * @return string|WP_Error
	 */
	public function annotate_sample_post() {
		$post = get_page_by_path( 'getting-started-with-demo-two-pipeline', OBJECT, 'post' );
		if ( ! $post || empty( $post->ID ) ) {
			return new WP_Error(
				'sample_post_missing',
				__( 'Sample post not found. Run import_content first.', 'quick-demo-importer' )
			);
		}

		$marker = '<!-- qdimp-demo-two-annotation -->';
		$content = (string) $post->post_content;
		if ( str_contains( $content, $marker ) ) {
			return __( 'Sample post annotation already present.', 'quick-demo-importer' );
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$wp_version = get_bloginfo( 'version' );
		$home_url   = home_url( '/' );
		$stamp      = wp_date( 'Y-m-d H:i' );

		$block = $marker . "\n"
			. "<!-- wp:paragraph -->\n"
			. '<p><em>'
			. sprintf(
				/* translators: 1: site name, 2: WordPress version, 3: home URL, 4: datetime */
				__( 'Pipeline note: imported on %4$s for “%1$s” (WordPress %2$s) at %3$s.', 'quick-demo-importer' ),
				$site_name,
				$wp_version,
				$home_url,
				$stamp
			)
			. '</em></p>' . "\n"
			. "<!-- /wp:paragraph -->\n";

		$updated = wp_update_post(
			array(
				'ID'           => (int) $post->ID,
				'post_content' => $content . "\n" . $block,
			),
			true
		);

		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		return __( 'Sample post annotated with site data.', 'quick-demo-importer' );
	}
}
