<?php
/**
 * Adaptador contextual para Google Gemini API.
 *
 * Envía la clave mediante cabecera `x-goog-api-key` (nunca en query string para
 * evitar fugas en logs de servidor/proxy) y exige respuesta `application/json`.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

use TraduceWP\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class GeminiAdapter
 */
final class GeminiAdapter extends AbstractEngineAdapter {

	/**
	 * Límite de elementos por lote.
	 */
	private const MAX_BATCH_SIZE = 35;

	/**
	 * Modelo Gemini configurado.
	 *
	 * @var string
	 */
	private string $model;

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto  Instancia de Crypto.
	 * @param string $model   Modelo Gemini (por defecto gemini-2.5-flash).
	 * @param int    $timeout Timeout en segundos.
	 */
	public function __construct( Crypto $crypto, string $model = 'gemini-2.5-flash', int $timeout = 35 ) {
		parent::__construct( $crypto, $timeout );
		$this->model = '' !== trim( $model ) ? sanitize_text_field( $model ) : 'gemini-2.5-flash';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_id(): string {
		return 'gemini';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label(): string {
		return 'Google Gemini';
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
			'generativelanguage.googleapis.com',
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
			throw new TranslationException( 'Google Gemini API Key no configurada.', $this->get_id() );
		}

		$endpoint      = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
			rawurlencode( $this->model )
		);
		$system_prompt = $this->build_llm_system_prompt( $context );
		$chunks        = array_chunk( array_values( $texts ), self::MAX_BATCH_SIZE );
		$results       = array();

		foreach ( $chunks as $chunk ) {
			$user_payload = wp_json_encode( array( 'items' => $chunk ), JSON_UNESCAPED_UNICODE );

			$response = $this->post_json(
				$endpoint,
				array(
					'x-goog-api-key' => $api_key,
				),
				array(
					'systemInstruction' => array(
						'parts' => array(
							array( 'text' => $system_prompt ),
						),
					),
					'contents'          => array(
						array(
							'role'  => 'user',
							'parts' => array(
								array( 'text' => (string) $user_payload ),
							),
						),
					),
					'generationConfig'  => array(
						'temperature'      => 0.2,
						'responseMimeType' => 'application/json',
					),
				)
			);

			$raw_content = (string) ( $response['candidates'][0]['content']['parts'][0]['text'] ?? '' );
			$batch_out   = $this->parse_llm_batch_json( $raw_content, $chunk );

			foreach ( $batch_out as $item ) {
				$results[] = $item;
			}
		}

		return $results;
	}
}
