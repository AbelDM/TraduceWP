<?php
/**
 * Adaptador para DeepL Pro / DeepL API Free.
 *
 * Detecta automáticamente el endpoint según el sufijo `:fx` de la API key,
 * soporta formalidad nativa, preservación de etiquetas HTML y lotes de hasta 50 textos.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Class DeepLAdapter
 */
final class DeepLAdapter extends AbstractEngineAdapter {

	/**
	 * Máximo de cadenas por petición recomendado por DeepL API.
	 */
	private const MAX_BATCH_SIZE = 50;

	/**
	 * {@inheritdoc}
	 */
	public function get_id(): string {
		return 'deepl';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label(): string {
		return 'DeepL Pro';
	}

	/**
	 * {@inheritdoc}
	 */
	public function supports_glossary(): bool {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function supports_tone(): bool {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	protected function allowed_hosts(): array {
		return array(
			'api.deepl.com',
			'api-free.deepl.com',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function translate_batch( array $texts, TranslationContext $context ): array {
		if ( empty( $texts ) ) {
			return array();
		}

		$api_key = $this->crypto->get_api_key( $this->get_id() );
		if ( '' === $api_key ) {
			throw new TranslationException( 'DeepL API Key no configurada.', $this->get_id() );
		}

		$is_free  = str_ends_with( $api_key, ':fx' );
		$endpoint = $is_free
			? 'https://api-free.deepl.com/v2/translate'
			: 'https://api.deepl.com/v2/translate';

		$indexed_texts = array_values( $texts );
		$chunks        = array_chunk( $indexed_texts, self::MAX_BATCH_SIZE );
		$translated    = array();

		foreach ( $chunks as $chunk ) {
			$payload = array(
				'text'               => $chunk,
				'source_lang'        => $this->normalize_source_lang( $context->source_lang ),
				'target_lang'        => $this->normalize_target_lang( $context->target_lang ),
				'tag_handling'       => 'html',
				'preserve_formatting' => true,
			);

			$formality = $this->map_tone_to_formality( $context->normalized_tone() );
			if ( null !== $formality ) {
				$payload['formality'] = $formality;
			}

			$response = $this->post_json(
				$endpoint,
				array(
					'Authorization' => 'DeepL-Auth-Key ' . $api_key,
				),
				$payload
			);

			if ( empty( $response['translations'] ) || ! is_array( $response['translations'] ) ) {
				throw new TranslationException( 'DeepL devolvió una respuesta vacía.', $this->get_id() );
			}

			foreach ( $response['translations'] as $item ) {
				$translated[] = isset( $item['text'] ) ? (string) $item['text'] : '';
			}
		}

		return $this->apply_post_glossary( $translated, $context );
	}

	/**
	 * Normaliza el código de idioma origen al formato de DeepL.
	 *
	 * @param string $lang Código ISO 639-1.
	 * @return string
	 */
	private function normalize_source_lang( string $lang ): string {
		return strtoupper( substr( sanitize_key( $lang ), 0, 2 ) );
	}

	/**
	 * Normaliza el código de idioma destino al formato de DeepL (EN-US, PT-PT, etc.).
	 *
	 * @param string $lang Código de idioma destino.
	 * @return string
	 */
	private function normalize_target_lang( string $lang ): string {
		$code = strtoupper( str_replace( '_', '-', $lang ) );

		return match ( $code ) {
			'EN' => 'EN-US',
			'PT' => 'PT-PT',
			default => $code,
		};
	}

	/**
	 * Mapea el tono de voz de TraduceWP a la directiva `formality` de DeepL.
	 *
	 * @param string $tone Tono normalizado.
	 * @return string|null
	 */
	private function map_tone_to_formality( string $tone ): ?string {
		return match ( $tone ) {
			'formal', 'technical' => 'prefer_more',
			'informal'            => 'prefer_less',
			default               => null,
		};
	}

	/**
	 * Refuerza reglas de glosario de reemplazo directo tras la traducción neuronal.
	 *
	 * @param array<int, string> $items   Cadenas traducidas.
	 * @param TranslationContext $context Contexto con glosario.
	 * @return array<int, string>
	 */
	private function apply_post_glossary( array $items, TranslationContext $context ): array {
		if ( empty( $context->glossary ) ) {
			return $items;
		}

		foreach ( $items as $idx => $text ) {
			foreach ( $context->glossary as $rule ) {
				if ( 'replace' === ( $rule['rule_type'] ?? '' ) && '' !== ( $rule['source'] ?? '' ) && '' !== ( $rule['target'] ?? '' ) ) {
					$pattern       = '/\b' . preg_quote( $rule['source'], '/' ) . '\b/iu';
					$items[ $idx ] = (string) preg_replace( $pattern, $rule['target'], $text );
					$text          = $items[ $idx ];
				}
			}
		}

		return $items;
	}
}
