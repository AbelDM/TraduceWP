<?php
/**
 * Detector de idioma activo y de preferencias del navegador (Accept-Language).
 *
 * Soporta detección nativa para subdirectorios (/en/), subdominios (en.dominio.com)
 * y dominios independientes configurados en `twp_settings`.
 *
 * @package TraduceWP\Routing
 */

declare(strict_types=1);

namespace TraduceWP\Routing;

use TraduceWP\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class LanguageDetector
 */
final class LanguageDetector {

	/**
	 * Configuración del plugin.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Idioma resuelto para la petición actual.
	 *
	 * @var string|null
	 */
	private ?string $current_lang = null;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Instancia de Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Devuelve el código de idioma activo para la petición HTTP actual.
	 *
	 * @return string
	 */
	public function get_current_lang(): string {
		if ( null !== $this->current_lang ) {
			return $this->current_lang;
		}

		$source    = $this->settings->get_source_lang();
		$targets   = $this->settings->get_target_langs();
		$structure = (string) $this->settings->get( 'url_structure', 'subdirectory' );

		if ( empty( $targets ) ) {
			$this->current_lang = $source;
			return $this->current_lang;
		}

		$detected = match ( $structure ) {
			'subdomain' => $this->detect_from_subdomain( $targets ),
			'domain'    => $this->detect_from_domain_map( $targets ),
			default     => $this->detect_from_subdirectory( $targets ),
		};

		$this->current_lang = $detected ?? $source;

		return $this->current_lang;
	}

	/**
	 * Indica si la petición actual se sirve en un idioma traducido (distinto al origen).
	 *
	 * @return bool
	 */
	public function is_translated_request(): bool {
		return $this->get_current_lang() !== $this->settings->get_source_lang();
	}

	/**
	 * Detecta el idioma preferido del visitante a partir de la cabecera Accept-Language.
	 *
	 * @return string|null Código de idioma soportado o null si no coincide.
	 */
	public function detect_browser_lang(): ?string {
		if ( empty( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
			return null;
		}

		$header    = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) );
		$supported = $this->settings->get_all_langs();
		$weighted  = array();

		foreach ( explode( ',', $header ) as $part ) {
			$segments = explode( ';', trim( $part ) );
			$raw_lang = strtolower( trim( $segments[0] ?? '' ) );
			$code     = substr( $raw_lang, 0, 2 );
			$quality  = 1.0;

			if ( isset( $segments[1] ) && preg_match( '/q=([0-9.]+)/', $segments[1], $m ) ) {
				$quality = (float) $m[1];
			}

			if ( '' !== $code && in_array( $code, $supported, true ) ) {
				$weighted[ $code ] = max( $weighted[ $code ] ?? 0.0, $quality );
			}
		}

		if ( empty( $weighted ) ) {
			return null;
		}

		arsort( $weighted );

		return (string) array_key_first( $weighted );
	}

	/**
	 * Detecta el idioma desde el primer segmento del path (/en/..., /fr/...).
	 *
	 * @param string[] $targets Idiomas destino válidos.
	 * @return string|null
	 */
	private function detect_from_subdirectory( array $targets ): ?string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '/';

		$path      = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );

		if ( '' !== $home_path && '/' !== $home_path && str_starts_with( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}

		$segments = explode( '/', trim( $path, '/' ) );
		$first    = strtolower( $segments[0] ?? '' );

		return in_array( $first, $targets, true ) ? $first : null;
	}

	/**
	 * Detecta el idioma desde el subdominio (ej. en.midominio.com).
	 *
	 * @param string[] $targets Idiomas destino válidos.
	 * @return string|null
	 */
	private function detect_from_subdomain( array $targets ): ?string {
		$host = isset( $_SERVER['HTTP_HOST'] )
			? strtolower( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) ) )
			: '';
		$host = explode( ':', $host )[0];

		$parts = explode( '.', $host );
		$sub   = $parts[0] ?? '';

		return in_array( $sub, $targets, true ) ? $sub : null;
	}

	/**
	 * Detecta el idioma desde el mapa de dominios independientes (`domain_map`).
	 *
	 * @param string[] $targets Idiomas destino válidos.
	 * @return string|null
	 */
	private function detect_from_domain_map( array $targets ): ?string {
		$host = isset( $_SERVER['HTTP_HOST'] )
			? strtolower( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) ) )
			: '';
		$host = explode( ':', $host )[0];

		$domain_map = $this->settings->get( 'domain_map', array() );
		if ( ! is_array( $domain_map ) ) {
			return null;
		}

		foreach ( $domain_map as $lang => $mapped_host ) {
			if ( in_array( $lang, $targets, true ) && strtolower( (string) $mapped_host ) === $host ) {
				return (string) $lang;
			}
		}

		return null;
	}
}
