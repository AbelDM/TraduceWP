<?php
/**
 * Adaptador para Google Cloud Translation v3 (con respaldo automático a v2).
 *
 * Si se configura un `google_project_id` junto a un token OAuth2/Bearer utiliza
 * el endpoint v3 (`projects/{project}/locations/global:translateText`); si se
 * suministra una API Key estándar de Google Cloud utiliza el endpoint oficial v2.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Class GoogleTranslateAdapter
 */
final class GoogleTranslateAdapter extends AbstractEngineAdapter {

	/**
	 * Límite seguro de elementos por lote.
	 */
	private const MAX_BATCH_SIZE = 100;

	/**
	 * {@inheritdoc}
	 */
	public function get_id(): string {
		return 'google';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label(): string {
		return 'Google Cloud Translation';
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
		return false;
	}

	/**
	 * {@inheritdoc}
	 */
	protected function allowed_hosts(): array {
		return array(
			'translation.googleapis.com',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function translate_batch( array $texts, TranslationContext $context ): array {
		if ( empty( $texts ) ) {
			return array();
		}

		$credential = $this->crypto->get_api_key( $this->get_id() );
		if ( '' === $credential ) {
			throw new TranslationException( 'Credencial de Google Cloud Translation no configurada.', $this->get_id() );
		}

		$project_id = $this->crypto->get_api_key( 'google_project_id' );
		$chunks     = array_chunk( array_values( $texts ), self::MAX_BATCH_SIZE );
		$results    = array();

		foreach ( $chunks as $chunk ) {
			if ( '' !== $project_id && ! str_starts_with( $credential, 'AIza' ) ) {
				$batch_out = $this->call_v3( $chunk, $context, $project_id, $credential );
			} else {
				$batch_out = $this->call_v2( $chunk, $context, $credential );
			}

			foreach ( $batch_out as $translated_text ) {
				$results[] = $translated_text;
			}
		}

		return $results;
	}

	/**
	 * Llama a Google Cloud Translation v3 (`translateText`).
	 *
	 * @param array<int, string> $chunk      Lote de textos.
	 * @param TranslationContext $context    Contexto de traducción.
	 * @param string             $project_id ID del proyecto de Google Cloud.
	 * @param string             $token      Token Bearer OAuth2.
	 * @return array<int, string>
	 */
	private function call_v3( array $chunk, TranslationContext $context, string $project_id, string $token ): array {
		$safe_project = rawurlencode( $project_id );
		$endpoint     = sprintf(
			'https://translation.googleapis.com/v3/projects/%s/locations/global:translateText',
			$safe_project
		);

		$response = $this->post_json(
			$endpoint,
			array(
				'Authorization' => 'Bearer ' . $token,
			),
			array(
				'contents'           => $chunk,
				'mimeType'           => 'text/html',
				'sourceLanguageCode' => strtolower( $context->source_lang ),
				'targetLanguageCode' => strtolower( $context->target_lang ),
			)
		);

		if ( empty( $response['translations'] ) || ! is_array( $response['translations'] ) ) {
			throw new TranslationException( 'Google Cloud Translation v3 devolvió una respuesta vacía.', $this->get_id() );
		}

		return array_map(
			static fn( array $row ): string => (string) ( $row['translatedText'] ?? '' ),
			$response['translations']
		);
	}

	/**
	 * Llama a Google Cloud Translation v2 usando API Key en cabecera segura.
	 *
	 * @param array<int, string> $chunk   Lote de textos.
	 * @param TranslationContext $context Contexto de traducción.
	 * @param string             $api_key API Key de Google Cloud.
	 * @return array<int, string>
	 */
	private function call_v2( array $chunk, TranslationContext $context, string $api_key ): array {
		$endpoint = 'https://translation.googleapis.com/language/translate/v2';

		$response = $this->post_json(
			$endpoint,
			array(
				'X-Goog-Api-Key' => $api_key,
			),
			array(
				'q'      => $chunk,
				'source' => strtolower( $context->source_lang ),
				'target' => strtolower( $context->target_lang ),
				'format' => 'html',
			)
		);

		$rows = $response['data']['translations'] ?? null;
		if ( ! is_array( $rows ) ) {
			throw new TranslationException( 'Google Cloud Translation v2 devolvió una respuesta inválida.', $this->get_id() );
		}

		return array_map(
			static fn( array $row ): string => html_entity_decode( (string) ( $row['translatedText'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			$rows
		);
	}
}
