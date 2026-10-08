<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QDIMP_Admin {

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * @return void
	 */
	public static function register_menu() {
		add_management_page(
			__( 'Demo Importer', 'quick-demo-importer' ),
			__( 'Demo Importer', 'quick-demo-importer' ),
			'manage_options',
			'quick-demo-importer',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * @param string $hook
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'tools_page_quick-demo-importer' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'qdimp-admin-main',
			QDIMP_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			QDIMP_VERSION
		);

		wp_enqueue_script(
			'qdimp-admin-main',
			QDIMP_PLUGIN_URL . 'assets/js/admin-main.js',
			array( 'jquery' ),
			QDIMP_VERSION,
			true
		);
		wp_enqueue_script(
			'qdimp-admin-profiles',
			QDIMP_PLUGIN_URL . 'assets/js/admin-profiles.js',
			array( 'jquery', 'qdimp-admin-main' ),
			QDIMP_VERSION,
			true
		);

		wp_localize_script(
			'qdimp-admin-main',
			'qdimpAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'qdimp_admin' ),
				'i18n'    => array(
					'running'           => __( 'Running…', 'quick-demo-importer' ),
					'success'           => __( 'Done', 'quick-demo-importer' ),
					'error'             => __( 'Error', 'quick-demo-importer' ),
					'start'             => __( 'Start Import', 'quick-demo-importer' ),
					'installImporter'   => __( 'Install & Activate', 'quick-demo-importer' ),
					'selectDemo'        => __( 'Select this demo', 'quick-demo-importer' ),
					'backToDemos'       => __( 'Back to demos', 'quick-demo-importer' ),
					'completed'         => __( 'All steps completed.', 'quick-demo-importer' ),
					'importerReady'     => __( 'WordPress Importer is ready.', 'quick-demo-importer' ),
					'noSteps'           => __( 'No steps available for this demo.', 'quick-demo-importer' ),
					'importProfile'     => __( 'Import profile', 'quick-demo-importer' ),
					'profileImported'   => __( 'Profile imported.', 'quick-demo-importer' ),
					'profileEmpty'      => __( 'Paste or choose a profile JSON first.', 'quick-demo-importer' ),
					'deleteProfile'     => __( 'Delete', 'quick-demo-importer' ),
					'confirmDelete'     => __( 'Delete this custom profile? This cannot be undone.', 'quick-demo-importer' ),
				),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$importer = QDIMP_Demo_Importer::init();
		$ready    = $importer->is_importer_ready();
		$demos    = QDIMP_Demo_Config::get_demos();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php if ( ! $ready ) : ?>
				<div id="qdimp-prerequisite" class="qdimp-panel card">
					<h2><?php esc_html_e( 'Required: WordPress Importer', 'quick-demo-importer' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'The official WordPress Importer plugin is required before any demo can be imported. It is not installed or not active.', 'quick-demo-importer' ); ?>
					</p>
					<p class="qdimp-actions">
						<button type="button" class="button button-primary" id="qdimp-ensure-importer">
							<?php esc_html_e( 'Install & Activate', 'quick-demo-importer' ); ?>
						</button>
					</p>
					<p class="qdimp-status-message" id="qdimp-importer-message" hidden></p>
				</div>
			<?php else : ?>
				<div id="qdimp-demo-selection" class="qdimp-panel">
					<p class="description">
						<?php esc_html_e( 'Select a demo profile to import. Configuration is loaded from each demo’s config.json.', 'quick-demo-importer' ); ?>
					</p>
					<?php if ( empty( $demos ) ) : ?>
						<div class="notice notice-warning inline">
							<p><?php esc_html_e( 'No demo profiles found. Bundle demos under demos/ or import a custom profile JSON below.', 'quick-demo-importer' ); ?></p>
						</div>
					<?php else : ?>
						<div class="qdimp-demo-list">
							<?php foreach ( $demos as $slug => $demo ) : ?>
								<div class="qdimp-demo-card card" data-demo="<?php echo esc_attr( $slug ); ?>">
									<h2 class="qdimp-demo-name">
										<?php echo esc_html( $demo['name'] ); ?>
										<?php if ( ! empty( $demo['source'] ) && 'custom' === $demo['source'] ) : ?>
											<span class="qdimp-badge"><?php esc_html_e( 'Custom', 'quick-demo-importer' ); ?></span>
										<?php endif; ?>
									</h2>
									<p class="description"><?php echo esc_html( $demo['description'] ); ?></p>
									<p class="qdimp-actions">
										<button type="button" class="button button-primary qdimp-select-demo">
											<?php esc_html_e( 'Select this demo', 'quick-demo-importer' ); ?>
										</button>
										<?php if ( ! empty( $demo['source'] ) && 'custom' === $demo['source'] ) : ?>
											<button type="button" class="button button-link-delete qdimp-delete-profile" data-demo="<?php echo esc_attr( $slug ); ?>">
												<?php esc_html_e( 'Delete', 'quick-demo-importer' ); ?>
											</button>
										<?php endif; ?>
									</p>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<div id="qdimp-custom-profile" class="qdimp-panel card">
					<h2><?php esc_html_e( 'Import custom profile', 'quick-demo-importer' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Paste a pipeline config.json or choose a local .json file (read in the browser — not uploaded as multipart). Stored under uploads as a custom profile. run_task steps are stripped for security.', 'quick-demo-importer' ); ?>
					</p>
					<p>
						<label for="qdimp-profile-json" class="screen-reader-text"><?php esc_html_e( 'Profile JSON', 'quick-demo-importer' ); ?></label>
						<textarea id="qdimp-profile-json" class="large-text code" rows="8" placeholder="{ &quot;name&quot;: &quot;...&quot;, &quot;pipeline&quot;: [ ... ] }"></textarea>
					</p>
					<p class="qdimp-actions">
						<input type="file" id="qdimp-profile-file" accept=".json,application/json" />
						<button type="button" class="button button-secondary" id="qdimp-import-profile">
							<?php esc_html_e( 'Import profile', 'quick-demo-importer' ); ?>
						</button>
					</p>
					<p class="qdimp-status-message" id="qdimp-profile-message" hidden></p>
				</div>

				<div id="qdimp-import-panel" class="qdimp-panel" hidden>
					<p>
						<button type="button" class="button" id="qdimp-back-to-demos">
							<?php esc_html_e( 'Back to demos', 'quick-demo-importer' ); ?>
						</button>
					</p>
					<h2 id="qdimp-selected-demo-title"></h2>
					<div class="qdimp-steps card">
						<ol class="qdimp-steps-list" id="qdimp-steps-list"></ol>
						<p class="qdimp-actions">
							<button type="button" class="button button-primary" id="qdimp-start-import" disabled>
								<?php esc_html_e( 'Start Import', 'quick-demo-importer' ); ?>
							</button>
						</p>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
