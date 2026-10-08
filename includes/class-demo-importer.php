<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QDIMP_Demo_Importer {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function init() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		QDIMP_Admin::init();
		add_action( 'wp_ajax_qdimp_ensure_importer', array( $this, 'ajax_ensure_importer' ) );
		add_action( 'wp_ajax_qdimp_get_steps', array( $this, 'ajax_get_steps' ) );
		add_action( 'wp_ajax_qdimp_run_step', array( $this, 'ajax_run_step' ) );
	}

	/**
	 * @return bool
	 */
	public function is_importer_ready() {
		return QDIMP_Package_Installer::is_importer_active();
	}

	public function ajax_ensure_importer() {
		if ( ! $this->verify_ajax() ) {
			return;
		}
		$this->send_result( QDIMP_Package_Installer::ensure_wordpress_importer() );
	}

	public function ajax_get_steps() {
		if ( ! $this->verify_ajax() ) {
			return;
		}
		if ( ! $this->is_importer_ready() ) {
			wp_send_json_error( array( 'message' => __( 'WordPress Importer is not ready.', 'quick-demo-importer' ) ), 400 );
		}
		$demo = isset( $_POST['demo'] ) ? sanitize_key( wp_unslash( $_POST['demo'] ) ) : '';
		if ( ! QDIMP_Demo_Config::demo_exists( $demo ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid demo profile.', 'quick-demo-importer' ) ), 400 );
		}
		wp_send_json_success(
			array(
				'demo'  => $demo,
				'steps' => $this->build_steps( $demo ),
			)
		);
	}

	public function ajax_run_step() {
		if ( ! $this->verify_ajax() ) {
			return;
		}
		if ( ! $this->is_importer_ready() ) {
			wp_send_json_error( array( 'message' => __( 'WordPress Importer is not ready.', 'quick-demo-importer' ) ), 400 );
		}
		$demo = isset( $_POST['demo'] ) ? sanitize_key( wp_unslash( $_POST['demo'] ) ) : '';
		$step = isset( $_POST['step'] ) ? sanitize_text_field( wp_unslash( $_POST['step'] ) ) : '';
		if ( ! QDIMP_Demo_Config::demo_exists( $demo ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid demo profile.', 'quick-demo-importer' ) ), 400 );
		}
		$steps = $this->build_steps( $demo );
		if ( ! isset( $steps[ $step ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid step.', 'quick-demo-importer' ) ), 400 );
		}
		$this->send_result( $this->run_step( $demo, $step ), $step );
	}

	/**
	 * @return bool
	 */
	private function verify_ajax() {
		check_ajax_referer( 'qdimp_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'quick-demo-importer' ) ),
				403
			);
			return false;
		}
		return true;
	}

	/**
	 * @param string|WP_Error $result
	 * @param string          $step
	 * @return void
	 */
	private function send_result( $result, $step = '' ) {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}
		$data = array( 'message' => $result );
		if ( '' !== $step ) {
			$data['step'] = $step;
		}
		wp_send_json_success( $data );
	}

	/**
	 * Build UI steps from pipeline. Keys are pipeline indexes as strings.
	 *
	 * @param string $demo
	 * @return array<string, array{label: string, description: string}>
	 */
	public function build_steps( $demo ) {
		$config = QDIMP_Demo_Config::load_config( $demo );
		if ( null === $config ) {
			return array();
		}
		$steps = array();
		foreach ( $config['pipeline'] as $index => $item ) {
			$meta = $this->step_meta( $item );
			$steps[ (string) $index ] = $meta;
		}
		return $steps;
	}

	/**
	 * @param array $item
	 * @return array{label: string, description: string}
	 */
	private function step_meta( $item ) {
		$type = $item['step'];
		switch ( $type ) {
			case 'install_theme':
				$name = ! empty( $item['slug'] ) ? $item['slug'] : __( 'custom theme', 'quick-demo-importer' );
				return array(
					'label'       => __( 'Install theme', 'quick-demo-importer' ),
					'description' => sprintf(
						/* translators: %s: theme slug */
						__( 'Install and activate theme: %s', 'quick-demo-importer' ),
						$name
					),
				);
			case 'install_plugin':
				$name = ! empty( $item['slug'] ) ? $item['slug'] : __( 'plugin', 'quick-demo-importer' );
				return array(
					'label'       => sprintf(
						/* translators: %s: plugin slug */
						__( 'Install plugin: %s', 'quick-demo-importer' ),
						$name
					),
					'description' => sprintf(
						/* translators: %s: plugin slug */
						__( 'Install and activate required plugin: %s', 'quick-demo-importer' ),
						$name
					),
				);
			case 'import_content':
				return array(
					'label'       => __( 'Import content', 'quick-demo-importer' ),
					'description' => __( 'Import WXR/XML content and media for the selected demo.', 'quick-demo-importer' ),
				);
			case 'import_media':
				return array(
					'label'       => __( 'Import media', 'quick-demo-importer' ),
					'description' => __( 'Import image files from the demo profile images directory into the Media Library.', 'quick-demo-importer' ),
				);
			case 'apply_setup':
				return array(
					'label'       => __( 'Apply demo settings', 'quick-demo-importer' ),
					'description' => __( 'Configure front page, menus, theme mods and site options.', 'quick-demo-importer' ),
				);
			case 'run_task':
				$name = ! empty( $item['name'] ) ? $item['name'] : __( 'task', 'quick-demo-importer' );
				return array(
					'label'       => sprintf(
						/* translators: %s: task method name */
						__( 'Run task: %s', 'quick-demo-importer' ),
						$name
					),
					'description' => sprintf(
						/* translators: %s: task method name */
						__( 'Execute demo-specific task: %s', 'quick-demo-importer' ),
						$name
					),
				);
			default:
				return array(
					'label'       => $type,
					'description' => '',
				);
		}
	}

	/**
	 * @param string $demo
	 * @param string $step_key Pipeline index as string.
	 * @return string|WP_Error
	 */
	private function run_step( $demo, $step_key ) {
		$config = QDIMP_Demo_Config::load_config( $demo );
		if ( null === $config ) {
			return new WP_Error( 'invalid_demo', __( 'Invalid demo profile.', 'quick-demo-importer' ) );
		}
		if ( ! ctype_digit( $step_key ) || ! isset( $config['pipeline'][ (int) $step_key ] ) ) {
			return new WP_Error( 'invalid_step', __( 'Invalid step.', 'quick-demo-importer' ) );
		}
		$item = $config['pipeline'][ (int) $step_key ];
		$type = $item['step'];

		switch ( $type ) {
			case 'install_theme':
				return QDIMP_Package_Installer::install_theme( $item );
			case 'install_plugin':
				return QDIMP_Package_Installer::install_plugin( $item );
			case 'import_content':
				return QDIMP_WXR_Importer::import( $demo, $item );
			case 'import_media':
				return QDIMP_Media_Importer::import( $demo, $item );
			case 'apply_setup':
				return QDIMP_Setup::apply( $demo, $item );
			case 'run_task':
				return $this->run_task_step( $demo, $item );
			default:
				return new WP_Error( 'unknown_step', __( 'Unknown step type.', 'quick-demo-importer' ) );
		}
	}

	/**
	 * @param string $demo
	 * @param array  $item
	 * @return string|WP_Error
	 */
	private function run_task_step( $demo, $item ) {
		$method = isset( $item['name'] ) ? sanitize_key( $item['name'] ) : '';
		if ( '' === $method ) {
			return new WP_Error( 'invalid_task', __( 'Task name is required.', 'quick-demo-importer' ) );
		}
		$demo_dir = QDIMP_Demo_Config::get_demo_dir( $demo );
		if ( null === $demo_dir ) {
			return new WP_Error( 'tasks_file_missing', __( 'Demo tasks.php file not found.', 'quick-demo-importer' ) );
		}
		$file = trailingslashit( $demo_dir ) . 'tasks.php';
		if ( ! QDIMP_Filesystem::is_file( $file ) ) {
			return new WP_Error( 'tasks_file_missing', __( 'Demo tasks.php file not found.', 'quick-demo-importer' ) );
		}
		$before = get_declared_classes();
		require_once $file;
		$class = $this->resolve_tasks_class( $demo, $item, $method, $before );
		if ( is_wp_error( $class ) ) {
			return $class;
		}
		$instance = new $class();
		if ( ! is_callable( array( $instance, $method ) ) ) {
			return new WP_Error(
				'task_method_missing',
				sprintf(
					/* translators: %s: method name */
					__( 'Task method not found: %s', 'quick-demo-importer' ),
					$method
				)
			);
		}
		$result = $instance->$method();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( is_string( $result ) && '' !== $result ) {
			return $result;
		}
		return sprintf(
			/* translators: %s: task method name */
			__( 'Task completed: %s', 'quick-demo-importer' ),
			$method
		);
	}

	/**
	 * @param string   $demo
	 * @param array    $item
	 * @param string   $method
	 * @param string[] $before_classes
	 * @return string|WP_Error
	 */
	private function resolve_tasks_class( $demo, $item, $method, $before_classes ) {
		$candidates = array();
		if ( ! empty( $item['tasks_class'] ) && is_string( $item['tasks_class'] ) ) {
			$configured = preg_replace( '/[^A-Za-z0-9_]/', '', $item['tasks_class'] );
			if ( str_starts_with( $configured, 'QDIMP_Tasks_' ) ) {
				$candidates[] = $configured;
			}
		}
		$candidates[] = 'QDIMP_Tasks_' . str_replace( '-', '_', sanitize_key( $demo ) );
		foreach ( $candidates as $class ) {
			if ( class_exists( $class ) && method_exists( $class, $method ) ) {
				return $class;
			}
		}
		foreach ( array_diff( get_declared_classes(), $before_classes ) as $class ) {
			if ( str_starts_with( $class, 'QDIMP_Tasks_' ) && method_exists( $class, $method ) ) {
				return $class;
			}
		}
		foreach ( get_declared_classes() as $class ) {
			if ( str_starts_with( $class, 'QDIMP_Tasks_' ) && method_exists( $class, $method ) ) {
				return $class;
			}
		}
		return new WP_Error(
			'tasks_class_missing',
			sprintf(
				/* translators: %s: task method name */
				__( 'No suitable QDIMP_Tasks_* class with method "%s" was found for this demo.', 'quick-demo-importer' ),
				$method
			)
		);
	}
}
