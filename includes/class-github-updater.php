<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-hosted updates via a fixed GitHub branch that only stores update.json.
 *
 * Expected metadata URL:
 * https://raw.githubusercontent.com/{user}/{repo}/{meta_branch}/update.json
 *
 * download_url in JSON must point to a ZIP whose root folder is the plugin slug
 * (quick-demo-importer/), e.g. a GitHub Release asset — not a source zipball.
 */
class QDIMP_GitHub_Updater {

	const CACHE_KEY     = 'qdimp_update_remote';
	const CACHE_TTL     = 43200; // 12 hours.
	const PLUGIN_SLUG   = 'quick-demo-importer';

	/** @var string */
	private $plugin_file;

	/** @var string */
	private $basename;

	/** @var string */
	private $username;

	/** @var string */
	private $repository;

	/** @var string */
	private $meta_branch;

	/** @var string */
	private $json_url;

	/** @var bool */
	private $was_active;

	/**
	 * @param string $plugin_file Absolute path to main plugin file.
	 * @param string $username    GitHub user or org.
	 * @param string $repository  GitHub repository name.
	 * @param string $meta_branch Branch that only hosts update.json (default releases-meta).
	 */
	public function __construct( $plugin_file, $username, $repository, $meta_branch = 'releases-meta' ) {
		$this->plugin_file = $plugin_file;
		$this->basename    = plugin_basename( $plugin_file );
		$this->username    = sanitize_user( (string) $username, true );
		if ( '' === $this->username ) {
			$this->username = sanitize_text_field( (string) $username );
		}
		$this->repository  = sanitize_title( (string) $repository );
		$this->meta_branch = sanitize_title( (string) $meta_branch );
		if ( '' === $this->meta_branch ) {
			$this->meta_branch = 'releases-meta';
		}

		$this->json_url = sprintf(
			'https://raw.githubusercontent.com/%s/%s/%s/update.json',
			rawurlencode( $this->username ),
			rawurlencode( $this->repository ),
			rawurlencode( $this->meta_branch )
		);

		$this->was_active = is_plugin_active( $this->basename );

		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugins_api' ), 10, 3 );
		add_filter( 'upgrader_post_install', array( $this, 'after_install' ), 10, 3 );
	}

	/**
	 * @param object|mixed $transient
	 * @return object|mixed
	 */
	public function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		if ( empty( $transient->checked ) || ! is_array( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->get_remote();
		if ( ! $remote ) {
			return $transient;
		}

		$remote_version = isset( $remote['version'] ) ? (string) $remote['version'] : '';
		$package        = isset( $remote['download_url'] ) ? esc_url_raw( (string) $remote['download_url'] ) : '';

		if ( '' === $remote_version || '' === $package ) {
			return $transient;
		}

		if ( ! version_compare( QDIMP_VERSION, $remote_version, '<' ) ) {
			return $transient;
		}

		$item = (object) array(
			'id'            => 'github.com/' . $this->username . '/' . $this->repository,
			'slug'          => self::PLUGIN_SLUG,
			'plugin'        => $this->basename,
			'new_version'   => $remote_version,
			'url'           => isset( $remote['homepage'] ) ? esc_url_raw( (string) $remote['homepage'] ) : $package,
			'package'       => $package,
			'tested'        => isset( $remote['tested'] ) ? (string) $remote['tested'] : '',
			'requires'      => isset( $remote['requires'] ) ? (string) $remote['requires'] : '',
			'requires_php'  => isset( $remote['requires_php'] ) ? (string) $remote['requires_php'] : '',
			'icons'         => isset( $remote['icons'] ) && is_array( $remote['icons'] ) ? $remote['icons'] : array(),
			'banners'       => isset( $remote['banners'] ) && is_array( $remote['banners'] ) ? $remote['banners'] : array(),
		);

		$transient->response[ $this->basename ] = $item;

		return $transient;
	}

	/**
	 * @param mixed  $result
	 * @param string $action
	 * @param object $args
	 * @return mixed
	 */
	public function plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}
		if ( ! is_object( $args ) || empty( $args->slug ) || self::PLUGIN_SLUG !== $args->slug ) {
			return $result;
		}

		$remote = $this->get_remote();
		if ( ! $remote ) {
			return $result;
		}

		$sections = array();
		if ( ! empty( $remote['sections'] ) && is_array( $remote['sections'] ) ) {
			foreach ( $remote['sections'] as $key => $html ) {
				$sections[ sanitize_key( $key ) ] = wp_kses_post( (string) $html );
			}
		}

		$info = (object) array(
			'name'          => ! empty( $remote['name'] ) ? (string) $remote['name'] : 'Quick Demo Importer',
			'slug'          => self::PLUGIN_SLUG,
			'version'       => isset( $remote['version'] ) ? (string) $remote['version'] : '',
			'author'        => ! empty( $remote['author'] ) ? (string) $remote['author'] : '',
			'homepage'      => isset( $remote['homepage'] ) ? esc_url_raw( (string) $remote['homepage'] ) : '',
			'requires'      => isset( $remote['requires'] ) ? (string) $remote['requires'] : '',
			'tested'        => isset( $remote['tested'] ) ? (string) $remote['tested'] : '',
			'requires_php'  => isset( $remote['requires_php'] ) ? (string) $remote['requires_php'] : '',
			'download_link' => isset( $remote['download_url'] ) ? esc_url_raw( (string) $remote['download_url'] ) : '',
			'sections'      => $sections,
			'banners'       => isset( $remote['banners'] ) && is_array( $remote['banners'] ) ? $remote['banners'] : array(),
		);

		return $info;
	}

	/**
	 * Re-activate only. Do not rename destinations — ship a ZIP with root folder
	 * matching the plugin slug (quick-demo-importer/).
	 *
	 * @param mixed $response
	 * @param array $hook_extra
	 * @param array $result
	 * @return mixed
	 */
	public function after_install( $response, $hook_extra, $result ) {
		if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->basename ) {
			return $response;
		}

		if ( $this->was_active ) {
			activate_plugin( $this->basename );
		}

		// Fresh metadata on next check.
		delete_site_transient( self::CACHE_KEY );

		return $response;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function get_remote() {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && isset( $cached['_ok'] ) ) {
			return ! empty( $cached['_ok'] ) && isset( $cached['data'] ) && is_array( $cached['data'] )
				? $cached['data']
				: null;
		}

		$response = wp_remote_get(
			$this->json_url,
			array(
				'timeout' => 12,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_site_transient(
				self::CACHE_KEY,
				array( '_ok' => 0 ),
				HOUR_IN_SECONDS
			);
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || empty( $data['version'] ) || empty( $data['download_url'] ) ) {
			set_site_transient(
				self::CACHE_KEY,
				array( '_ok' => 0 ),
				HOUR_IN_SECONDS
			);
			return null;
		}

		$download = esc_url_raw( (string) $data['download_url'] );
		if ( '' === $download || 0 !== strpos( $download, 'https://' ) ) {
			set_site_transient(
				self::CACHE_KEY,
				array( '_ok' => 0 ),
				HOUR_IN_SECONDS
			);
			return null;
		}
		$data['download_url'] = $download;

		set_site_transient(
			self::CACHE_KEY,
			array(
				'_ok'  => 1,
				'data' => $data,
			),
			self::CACHE_TTL
		);

		return $data;
	}
}
