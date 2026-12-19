<?php
/**
 * Objeto de valor inmutable con el contexto de traducción.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Class TranslationContext
 *
 * Transporta idioma origen/destino, tono de voz, contexto semántico y glosario.
 */
final readonly class TranslationContext {

	/**
	 * Tonos de voz soportados por los motores contextuales.
	 */
	public const ALLOWED_TONES = array(
		'neutral',
		'formal',
		'informal',
		'technical',
		'commercial',
	);

	/**
	 * Constructor.
	 *
	 * @param string                                                                $source_lang Código ISO 639-1 del idioma origen (ej. 'es').
	 * @param string                                                                $target_lang Código ISO 639-1 del idioma destino (ej. 'en').
	 * @param string                                                                $tone        Tono de voz: neutral|formal|informal|technical|commercial.
	 * @param string                                                                $context     Contexto: general|seo_title|seo_desc|alt|wc_product|wc_email.
	 * @param array<int, array{source: string, target: string, rule_type: string}> $glossary    Reglas activas de glosario y exclusión.
	 */
	public function __construct(
		public string $source_lang,
		public string $target_lang,
		public string $tone = 'neutral',
		public string $context = 'general',
		public array $glossary = array(),
	) {}

	/**
	 * Devuelve un tono validado dentro de la lista blanca.
	 *
	 * @return string
	 */
	public function normalized_tone(): string {
		return in_array( $this->tone, self::ALLOWED_TONES, true ) ? $this->tone : 'neutral';
	}
}
