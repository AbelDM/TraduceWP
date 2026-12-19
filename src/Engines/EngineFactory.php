<?php
/**
 * Fábrica y selector dinámico de motores de traducción (Patrón Strategy/Factory).
 *
 * Permite asignar motores distintos según el contexto (ej. DeepL para cuerpo,
 * OpenAI/Gemini para SEO o WooCommerce) con respaldo automático al primer motor disponible.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

use TraduceWP\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class EngineFactory
 */
final class EngineFactory {

	/**
	 * Instancia de cifrado de credenciales.
	 *
	 * @var Crypto
	 */
	private Crypto $crypto;

	/**
	 * Registro cacheado de adaptadores instanciados.
	 *
	 * @var array<string, TranslationEngineInterface>
	 */
	private array $instances = array();

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto Servicio Crypto.
	 */
	public function __construct( Crypto $crypto ) {
		$this->crypto = $crypto;
	}

	/**
	 * Devuelve todos los adaptadores registrados.
	 *
	 * @return array<string, TranslationEngineInterface>
	 */
	public function all(): array {
		$settings = get_option( 'twp_settings', array() );
		$models   = is_array( $settings ) && isset( $settings['engine_models'] ) && is_array( $settings['engine_models'] )
			? $settings['engine_models']
			: array();

		if ( empty( $this->instances ) ) {
			$lt_url = is_array( $settings ) && ! empty( $settings['libretranslate_url'] )
				? (string) $settings['libretranslate_url']
				: '';

			$this->instances = array(
				'opensource' => new OpenSourceAdapter( $this->crypto, $lt_url ),
				'deepl'      => new DeepLAdapter( $this->crypto ),
				'google'     => new GoogleTranslateAdapter( $this->crypto ),
				'openai'     => new OpenAIAdapter( $this->crypto, (string) ( $models['openai'] ?? 'gpt-4o-mini' ) ),
				'anthropic'  => new AnthropicAdapter( $this->crypto, (string) ( $models['anthropic'] ?? 'claude-3-5-haiku-latest' ) ),
				'gemini'     => new GeminiAdapter( $this->crypto, (string) ( $models['gemini'] ?? 'gemini-2.5-flash' ) ),
			);
		}

		return $this->instances;
	}

	/**
	 * Obtiene un motor específico por su identificador.
	 *
	 * @param string $engine_id Identificador del motor.
	 * @return TranslationEngineInterface|null
	 */
	public function get( string $engine_id ): ?TranslationEngineInterface {
		$all = $this->all();
		$key = sanitize_key( $engine_id );

		return $all[ $key ] ?? null;
	}

	/**
	 * Resuelve el mejor motor configurado para un contexto determinado.
	 *
	 * Orden de prioridad:
	 * 1. Motor asignado explícitamente al contexto en `twp_settings['context_engines']`.
	 * 2. Motor por defecto en `twp_settings['default_engine']`.
	 * 3. Primer motor configurado disponible (fallback resiliente).
	 *
	 * @param string $context Contexto de traducción (ej. 'general', 'seo_title', 'wc_product').
	 * @return TranslationEngineInterface
	 *
	 * @throws TranslationException Si ningún motor tiene credenciales configuradas.
	 */
	public function resolve_for_context( string $context = 'general' ): TranslationEngineInterface {
		$settings        = get_option( 'twp_settings', array() );
		$settings        = is_array( $settings ) ? $settings : array();
		$context_engines = isset( $settings['context_engines'] ) && is_array( $settings['context_engines'] )
			? $settings['context_engines']
			: array();

		$candidates = array();

		if ( ! empty( $context_engines[ $context ] ) && is_string( $context_engines[ $context ] ) ) {
			$candidates[] = $context_engines[ $context ];
		}

		if ( ! empty( $settings['default_engine'] ) && is_string( $settings['default_engine'] ) ) {
			$candidates[] = $settings['default_engine'];
		}

		$all = $this->all();
		foreach ( array_keys( $all ) as $fallback_id ) {
			$candidates[] = $fallback_id;
		}

		foreach ( array_unique( $candidates ) as $engine_id ) {
			$engine = $this->get( $engine_id );
			if ( null !== $engine && $engine->is_configured() ) {
				return $engine;
			}
		}

		throw new TranslationException(
			'No hay ningún motor de traducción configurado con credenciales válidas.',
			'factory'
		);
	}
}
