<?php
/**
 * Controlador REST público protegido con Rate Limiting por IP.
 *
 * Permite traducir fragmentos dinámicos en el frontend (ej. actualizaciones AJAX
 * de WooCommerce, bloques interactivos) limitando estrictamente el abuso de cuota.
 *
 * @package TraduceWP\Rest
 */

declare(strict_types=1);

namespace TraduceWP\Rest;

use TraduceWP\Core\Settings;
use TraduceWP\Processing\HtmlProcessor;
use TraduceWP\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * Class PublicTranslationController
 */
final class PublicTranslationController {

	/**
	 * Tamaño máximo permitido de fragmento HTML en bytes (32 KB).
	 */
	private const MAX_FRAGMENT_BYTES = 32768;

	/**
	 * Configuración.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Limitador de tasa por IP.
	 *
	 * @var RateLimiter
	 */
	private RateLimiter $rate_limiter;

	/**
	 * Procesador HTML.
	 *
	 * @var HtmlProcessor
	 */
	private HtmlProcessor $processor;

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings     Configuración.
	 * @param RateLimiter   $rate_limiter Limitador de tasa.
	 * @param HtmlProcessor $processor    Procesador HTML.
	 */
	public function __construct(
		Settings $settings,
		RateLimiter $rate_limiter,
		HtmlProcessor $processor
	) {
		$this->settings     = $settings;
		$this->rate_limiter = $rate_limiter;
		$this->processor    = $processor;
	}

	/**
	 * Registra los endpoints públicos de traducción (fragmento HTML y lote instantáneo).
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			SettingsController::NAMESPACE,
			'/translate-fragment',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'translate_fragment' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'html'        => array(
						'required' => true,
						'type'     => 'string',
					),
					'target_lang' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			SettingsController::NAMESPACE,
			'/translate-batch',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'translate_batch' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'texts'       => array(
						'required' => true,
						'type'     => 'array',
					),
					'target_lang' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Traduce un lote de cadenas en tiempo real para cambio de idioma sin recargar página ni slug.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return \WP_REST_Response
	 */
	public function translate_batch( \WP_REST_Request $request ): \WP_REST_Response {
		$rpm   = (int) $this->settings->get( 'rate_limit_rpm', 120 );
		$limit = $this->rate_limiter->check( 'public_translate_batch', $rpm, 60 );

		if ( ! $limit['allowed'] ) {
			$response = new \WP_REST_Response(
				array( 'message' => __( 'Límite de peticiones excedido. Intenta de nuevo más tarde.', 'traducewp' ) ),
				429
			);
			$response->header( 'X-RateLimit-Limit', (string) $limit['limit'] );
			$response->header( 'X-RateLimit-Remaining', '0' );
			$response->header( 'Retry-After', (string) $limit['retry_after'] );

			return $response;
		}

		$target_lang = strtolower( sanitize_key( (string) $request->get_param( 'target_lang' ) ) );
		if ( ! in_array( $target_lang, $this->settings->get_all_langs(), true ) ) {
			return new \WP_REST_Response(
				array( 'message' => __( 'Idioma destino no soportado.', 'traducewp' ) ),
				422
			);
		}

		$raw_texts = $request->get_param( 'texts' );
		if ( ! is_array( $raw_texts ) || empty( $raw_texts ) ) {
			return new \WP_REST_Response( array( 'translations' => array() ), 200 );
		}

		// Limitar a 200 cadenas y normalizar espacios para coincidencia exacta con el frontend.
		$clean_texts = array();
		foreach ( array_slice( $raw_texts, 0, 200 ) as $item ) {
			if ( is_string( $item ) ) {
				$normalized = (string) preg_replace( '/\s+/u', ' ', trim( $item ) );
				if ( '' !== $normalized && strlen( $normalized ) <= 2500 ) {
					$clean_texts[] = $normalized;
				}
			}
		}

		$translations = $this->processor->translate_strings( $clean_texts, $target_lang, 'general' );

		$response = new \WP_REST_Response(
			array(
				'lang'         => $target_lang,
				'translations' => $translations,
			),
			200
		);
		$response->header( 'X-RateLimit-Limit', (string) $limit['limit'] );
		$response->header( 'X-RateLimit-Remaining', (string) $limit['remaining'] );

		return $response;
	}

	/**
	 * Traduce un fragmento HTML aplicando rate limiting y sanitización estricta.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return \WP_REST_Response
	 */
	public function translate_fragment( \WP_REST_Request $request ): \WP_REST_Response {
		$rpm   = (int) $this->settings->get( 'rate_limit_rpm', 60 );
		$limit = $this->rate_limiter->check( 'public_translate', $rpm, 60 );

		if ( ! $limit['allowed'] ) {
			$response = new \WP_REST_Response(
				array( 'message' => __( 'Límite de peticiones excedido. Intenta de nuevo más tarde.', 'traducewp' ) ),
				429
			);
			$response->header( 'X-RateLimit-Limit', (string) $limit['limit'] );
			$response->header( 'X-RateLimit-Remaining', '0' );
			$response->header( 'Retry-After', (string) $limit['retry_after'] );

			return $response;
		}

		$target_lang = strtolower( sanitize_key( (string) $request->get_param( 'target_lang' ) ) );
		if ( ! in_array( $target_lang, $this->settings->get_target_langs(), true ) ) {
			return new \WP_REST_Response(
				array( 'message' => __( 'Idioma destino no soportado.', 'traducewp' ) ),
				422
			);
		}

		$raw_html = (string) $request->get_param( 'html' );
		if ( strlen( $raw_html ) > self::MAX_FRAGMENT_BYTES ) {
			return new \WP_REST_Response(
				array( 'message' => __( 'El fragmento excede el tamaño máximo permitido.', 'traducewp' ) ),
				413
			);
		}

		$safe_html  = wp_kses_post( $raw_html );
		$translated = $this->processor->process( $safe_html, $target_lang, home_url( '/ajax-fragment' ), false );

		$response = new \WP_REST_Response(
			array(
				'html' => $translated,
				'lang' => $target_lang,
			),
			200
		);
		$response->header( 'X-RateLimit-Limit', (string) $limit['limit'] );
		$response->header( 'X-RateLimit-Remaining', (string) $limit['remaining'] );

		return $response;
	}
}
