<?php
/**
 * Fábrica del motor de traducción Open Source de TraduceWP.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Class EngineFactory
 */
final class EngineFactory {

	/**
	 * Instancia cacheada del motor Open Source.
	 *
	 * @var TranslationEngineInterface|null
	 */
	private ?TranslationEngineInterface $engine = null;

	/**
	 * Devuelve el motor Open Source configurado (sin necesidad de API Keys de pago).
	 *
	 * @param string $context Contexto de traducción opcional.
	 * @return TranslationEngineInterface
	 */
	public function resolve_for_context( string $context = 'general' ): TranslationEngineInterface {
		if ( null !== $this->engine ) {
			return $this->engine;
		}

		$settings = get_option( 'twp_settings', array() );
		$lt_url   = is_array( $settings ) && ! empty( $settings['libretranslate_url'] )
			? (string) $settings['libretranslate_url']
			: '';

		$this->engine = new OpenSourceAdapter( $lt_url );

		return $this->engine;
	}
}
