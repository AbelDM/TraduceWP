<?php
/**
 * Detector de idioma activo (cookie/cabecera) y de preferencias del navegador (Accept-Language).
 *
 * No utiliza slugs ni URLs SEO (/en/); la selección de idioma funciona de forma instantánea.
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
	 * Devuelve el código de idioma activo para la petición actual.
	 *
	 * @return string
	 */
	public function get_current_lang(): string {
		if ( null !== $this->current_lang ) {
			return $this->current_lang;
		}

		$source    = $this->settings->get_source_lang();
		$supported = $this->settings->get_all_langs();

		if ( ! empty( $_COOKIE['twp_lang'] ) ) {
			$cookie_lang = strtolower( sanitize_key( wp_unslash( (string) $_COOKIE['twp_lang'] ) ) );
			if ( in_array( $cookie_lang, $supported, true ) ) {
				$this->current_lang = $cookie_lang;
				return $this->current_lang;
			}
		}

		$this->current_lang = $source;

		return $this->current_lang;
	}

	/**
	 * Indica si la petición actual usa un idioma distinto al idioma origen.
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
}
