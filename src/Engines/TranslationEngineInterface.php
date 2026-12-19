<?php
/**
 * Interfaz Strategy/Adapter para motores de traducción.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Interface TranslationEngineInterface
 *
 * Define el contrato que deben implementar todos los adaptadores de traducción.
 */
interface TranslationEngineInterface {

	/**
	 * Identificador único del motor (ej. 'deepl', 'google', 'openai', 'anthropic', 'gemini').
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Nombre legible para mostrar en el panel de administración.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Indica si el motor cuenta con credenciales válidas configuradas.
	 *
	 * @return bool
	 */
	public function is_configured(): bool;

	/**
	 * Traduce una sola cadena respetando el contexto proporcionado.
	 *
	 * @param string             $text    Texto origen.
	 * @param TranslationContext $context Contexto de traducción (idiomas, tono, glosario).
	 * @return string Texto traducido.
	 *
	 * @throws TranslationException Si la API falla o el motor no está configurado.
	 */
	public function translate( string $text, TranslationContext $context ): string;

	/**
	 * Traduce un lote de cadenas manteniendo exactamente el mismo orden e índices.
	 *
	 * @param array<int, string> $texts   Lista indexada de textos origen.
	 * @param TranslationContext $context Contexto de traducción.
	 * @return array<int, string> Lista indexada de textos traducidos.
	 *
	 * @throws TranslationException Si la API falla o el lote devuelto es inconsistente.
	 */
	public function translate_batch( array $texts, TranslationContext $context ): array;

	/**
	 * Indica si el motor soporta glosarios personalizados de forma nativa o por prompt.
	 *
	 * @return bool
	 */
	public function supports_glossary(): bool;

	/**
	 * Indica si el motor soporta control de tono de voz.
	 *
	 * @return bool
	 */
	public function supports_tone(): bool;
}
