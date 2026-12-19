<?php
/**
 * Sistema de actualizaciones automáticas nativo desde GitHub (wp-plugins-updates).
 *
 * Integra el plugin con el actualizador nativo de WordPress leyendo un manifiesto JSON
 * alojado en https://github.com/AbelDM/wp-plugins-updates sin librerías de terceros.
 *
 * @package TraduceWP\Updater
 */

declare(strict_types=1);

namespace TraduceWP\Updater;

defined( 'ABSPATH' ) || exit;

/**
 * Class UpdateChecker
 *
 * Verifica nuevas versiones de TraduceWP y provee el modal de detalles del plugin.
 */
final class UpdateChecker {

	/**
	 * Clave del transient para cachear la respuesta del manifiesto remoto.
	 */
	private const CACHE_KEY = 'twp_update_manifest_cache';

	/**
	 * Duración de la caché del manifiesto en segundos (6 horas).
	 */
	private const CACHE_TTL = 21600;

	/**
	 * Hosts permitidos para descargar manifiestos y paquetes ZIP (prevención de SSRF).
	 *
	 * @var string[]
	 */
	private const ALLOWED_HOSTS = array(
		'raw.githubusercontent.com',
		'github.com',
		'objects.githubusercontent.com',
		'codeload.github.com',
	);

	/**
	 * Basename del plugin (traducewp/traducewp.php).
	 *
	 * @var string
	 */
	private string $plugin_basename;

	/**
	 * Slug del plugin (traducewp).
	 *
	 * @var string
	 */
	private string $plugin_slug;

	/**
	 * Versión instalada actualmente.
	 *
	 * @var string
	 */
	private string $current_version;

	/**
	 * URL HTTPS del manifiesto JSON en wp-plugins-updates.
	 *
	 * @var string
	 */
	private string $manifest_url;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_basename Basename del plugin.
	 * @param string $current_version Versión actual instalada.
	 * @param string $manifest_url    URL del manifiesto JSON remoto.
	 */
	public function __construct(
		string $plugin_basename,
		string $current_version,
		string $manifest_url
	) {
		$this->plugin_basename = $plugin_basename;
		$this->plugin_slug     = dirname( $plugin_basename );
		$this->current_version = $current_version;
		$this->manifest_url    = $manifest_url;
	}

	/**
	 * Registra los hooks de actualización de WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( $this, 'purge_cache_after_upgrade' ), 10, 2 );
	}

	/**
	 * Inyecta la información de nueva versión en el transient de actualizaciones de WordPress.
	 *
	 * @param mixed $transient Objeto transient `update_plugins`.
	 * @return mixed
	 */
	public function check_for_update( mixed $transient ): mixed {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->fetch_manifest();
		if ( null === $remote ) {
			return $transient;
		}

		$remote_version = sanitize_text_field( (string) ( $remote['version'] ?? '' ) );
		$download_url   = esc_url_raw( (string) ( $remote['download_url'] ?? '' ) );

		if ( '' === $remote_version || ! $this->is_allowed_url( $download_url ) ) {
			return $transient;
		}

		$requires_wp  = sanitize_text_field( (string) ( $remote['requires'] ?? TWP_MIN_WP_VERSION ) );
		$requires_php = sanitize_text_field( (string) ( $remote['requires_php'] ?? TWP_MIN_PHP_VERSION ) );
		$tested_wp    = sanitize_text_field( (string) ( $remote['tested'] ?? '' ) );

		global $wp_version;
		$compatible = version_compare( (string) $wp_version, $requires_wp, '>=' )
			&& version_compare( PHP_VERSION, $requires_php, '>=' );

		$update_obj = (object) array(
			'id'            => $this->plugin_basename,
			'slug'          => $this->plugin_slug,
			'plugin'        => $this->plugin_basename,
			'new_version'   => $remote_version,
			'url'           => esc_url_raw( (string) ( $remote['homepage'] ?? 'https://github.com/AbelDM/TraduceWP' ) ),
			'package'       => $download_url,
			'tested'        => $tested_wp,
			'requires_php'  => $requires_php,
			'requires'      => $requires_wp,
			'compatibility' => new \stdClass(),
		);

		if ( $compatible && version_compare( $this->current_version, $remote_version, '<' ) ) {
			$transient->response[ $this->plugin_basename ] = $update_obj;
			unset( $transient->no_update[ $this->plugin_basename ] );
		} else {
			$transient->no_update[ $this->plugin_basename ] = $update_obj;
		}

		return $transient;
	}

	/**
	 * Proporciona los datos para el modal "Ver detalles de la versión" en Plugins.
	 *
	 * @param false|object|array<string, mixed> $result Resultado previo del filtro.
	 * @param string                            $action Acción solicitada a plugins_api.
	 * @param object                            $args   Argumentos de la petición.
	 * @return false|object|array<string, mixed>
	 */
	public function plugin_info( mixed $result, string $action, object $args ): mixed {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! isset( $args->slug ) || $args->slug !== $this->plugin_slug ) {
			return $result;
		}

		$remote = $this->fetch_manifest();
		if ( null === $remote ) {
			return $result;
		}

		$download_url = esc_url_raw( (string) ( $remote['download_url'] ?? '' ) );
		if ( ! $this->is_allowed_url( $download_url ) ) {
			return $result;
		}

		$sections = array();
		if ( isset( $remote['sections'] ) && is_array( $remote['sections'] ) ) {
			foreach ( $remote['sections'] as $key => $content ) {
				$sections[ sanitize_key( (string) $key ) ] = wp_kses_post( (string) $content );
			}
		}

		$info                = new \stdClass();
		$info->name          = sanitize_text_field( (string) ( $remote['name'] ?? 'TraduceWP' ) );
		$info->slug          = $this->plugin_slug;
		$info->version       = sanitize_text_field( (string) ( $remote['version'] ?? $this->current_version ) );
		$info->author        = wp_kses_post( (string) ( $remote['author'] ?? '<a href="https://github.com/AbelDM">AbelDM</a>' ) );
		$info->homepage      = esc_url_raw( (string) ( $remote['homepage'] ?? 'https://github.com/AbelDM/TraduceWP' ) );
		$info->requires      = sanitize_text_field( (string) ( $remote['requires'] ?? TWP_MIN_WP_VERSION ) );
		$info->tested        = sanitize_text_field( (string) ( $remote['tested'] ?? '' ) );
		$info->requires_php  = sanitize_text_field( (string) ( $remote['requires_php'] ?? TWP_MIN_PHP_VERSION ) );
		$info->last_updated  = sanitize_text_field( (string) ( $remote['last_updated'] ?? '' ) );
		$info->download_link = $download_url;
		$info->sections      = $sections;

		return $info;
	}

	/**
	 * Limpia la caché del manifiesto tras completar una actualización del plugin.
	 *
	 * @param \WP_Upgrader         $upgrader Instancia del actualizador.
	 * @param array<string, mixed> $options  Opciones de la actualización completada.
	 * @return void
	 */
	public function purge_cache_after_upgrade( \WP_Upgrader $upgrader, array $options ): void {
		if ( 'update' !== ( $options['action'] ?? '' ) || 'plugin' !== ( $options['type'] ?? '' ) ) {
			return;
		}

		$plugins = $options['plugins'] ?? array();
		if ( is_array( $plugins ) && in_array( $this->plugin_basename, $plugins, true ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}

	/**
	 * Obtiene y cachea el manifiesto JSON remoto con validación estricta HTTPS.
	 *
	 * @return array<string, mixed>|null
	 */
	private function fetch_manifest(): ?array {
		if ( ! $this->is_allowed_url( $this->manifest_url ) ) {
			return null;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_safe_remote_get(
			$this->manifest_url,
			array(
				'timeout'             => 10,
				'redirection'         => 2,
				'sslverify'           => true,
				'reject_unsafe_urls'  => true,
				'headers'             => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status_code ) {
			return null;
		}

		$body = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) || empty( $data['version'] ) ) {
			return null;
		}

		set_transient( self::CACHE_KEY, $data, self::CACHE_TTL );

		return $data;
	}

	/**
	 * Verifica que la URL use HTTPS y pertenezca a un host de GitHub permitido.
	 *
	 * @param string $url URL a validar.
	 * @return bool
	 */
	private function is_allowed_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}

		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) ) {
			return false;
		}

		$scheme = strtolower( (string) ( $parsed['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parsed['host'] ?? '' ) );

		return 'https' === $scheme && in_array( $host, self::ALLOWED_HOSTS, true );
	}
}
