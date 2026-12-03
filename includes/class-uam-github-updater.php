<?php
/**
 * GitHub Releases updater for UA MediaManager.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'UAM_GitHub_Updater' ) ) {
	final class UAM_GitHub_Updater {
		const REPOSITORY = 'portallcomua/UA-Media-Manager';
		const API_URL    = 'https://api.github.com/repos/portallcomua/UA-Media-Manager/releases/latest';
		const CACHE_KEY  = 'uam_github_latest_release';
		const CACHE_TTL  = 21600;

		private $plugin_file;
		private $plugin_slug = 'ua-mediamanager';

		public function __construct() {
			$this->plugin_file = plugin_basename( dirname( __DIR__ ) . '/UA_MediaManager.php' );
			add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
			add_filter( 'plugins_api', array( $this, 'plugin_information' ), 20, 3 );
		}

		private function latest_release( $force = false ) {
			if ( ! $force ) {
				$cached = get_site_transient( self::CACHE_KEY );
				if ( is_object( $cached ) && ! empty( $cached->tag_name ) ) {
					return $cached;
				}
			}

			$response = wp_remote_get(
				self::API_URL,
				array(
					'timeout' => 12,
					'headers' => array(
						'Accept'     => 'application/vnd.github+json',
						'User-Agent' => 'UA-MediaManager-WordPress-Updater',
						'X-GitHub-Api-Version' => '2022-11-28',
					),
				)
			);

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				return false;
			}

			$data = json_decode( wp_remote_retrieve_body( $response ) );
			if ( ! is_object( $data ) || empty( $data->tag_name ) || ! empty( $data->draft ) || ! empty( $data->prerelease ) ) {
				return false;
			}

			$asset_url = '';
			if ( ! empty( $data->assets ) && is_array( $data->assets ) ) {
				foreach ( $data->assets as $asset ) {
					if ( ! empty( $asset->name ) && 'ua-mediamanager.zip' === $asset->name && ! empty( $asset->browser_download_url ) ) {
						$asset_url = esc_url_raw( $asset->browser_download_url );
						break;
					}
				}
			}

			if ( ! $asset_url ) {
				return false;
			}

			$data->version = ltrim( (string) $data->tag_name, 'vV' );
			$data->package = $asset_url;
			set_site_transient( self::CACHE_KEY, $data, self::CACHE_TTL );
			return $data;
		}

		public function inject_update( $transient ) {
			if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
				return $transient;
			}

			$release = $this->latest_release();
			if ( ! $release || ! version_compare( $release->version, '1.2.2', '>' ) ) {
				return $transient;
			}

			$current = isset( $transient->checked[ $this->plugin_file ] ) ? $transient->checked[ $this->plugin_file ] : '';
			if ( ! $current || ! version_compare( $release->version, $current, '>' ) ) {
				return $transient;
			}

			if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
				$transient->response = array();
			}

			$transient->response[ $this->plugin_file ] = (object) array(
				'id'          => 0,
				'slug'        => $this->plugin_slug,
				'plugin'      => $this->plugin_file,
				'new_version' => $release->version,
				'url'         => 'https://github.com/' . self::REPOSITORY,
				'package'     => $release->package,
			);

			return $transient;
		}

		public function plugin_information( $result, $action, $args ) {
			if ( 'plugin_information' !== $action || empty( $args->slug ) || $this->plugin_slug !== $args->slug ) {
				return $result;
			}

			$release = $this->latest_release();
			if ( ! $release ) {
				return $result;
			}

			return (object) array(
				'name'          => 'UA MediaManager',
				'slug'          => $this->plugin_slug,
				'version'       => $release->version,
				'author'        => '<a href="https://github.com/portallcomua">UAServer</a>',
				'homepage'      => 'https://github.com/' . self::REPOSITORY,
				'download_link' => $release->package,
				'sections'      => array(
					'description' => 'Керування медіатекою WordPress, папками, пошуком дублікатів та безпечною оптимізацією.',
					'changelog'   => ! empty( $release->body ) ? wp_kses_post( $release->body ) : 'Оновлення UA MediaManager.',
				),
				'last_updated'  => ! empty( $release->published_at ) ? $release->published_at : '',
				'ಡೆಯ' => '',
			);
		}
	}

	new UAM_GitHub_Updater();
}
