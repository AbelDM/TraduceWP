<?php
/**
 * Adaptador contextual para OpenAI (GPT).
 *
 * Utiliza salida JSON estructurada (`response_format: json_object`) para traducir
 * lotes completos manteniendo tono de voz, glosario y etiquetas HTML intactas.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

use TraduceWP\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class OpenAIAdapter
 */
final class OpenAIAdapter extends AbstractEngineAdapter {

	/**
	 * Endpoint oficial de OpenAI Chat Completions.
	 */
	private const ENDPOINT = 'https://api.openai.com/v1/chat/completions';

	/**
	 * Límite de elementos por lote para evitar truncamiento de tokens.
	 */
	private const MAX_BATCH_SIZE = 30;

	/**
	 * Modelo de OpenAI configurado.
	 *
	 * @var string
	 */
	private string $model;

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto  Instancia de Crypto.
	 * @param string $model   Nombre del modelo (por defecto gpt-4o-mini).
	 * @param int    $timeout Timeout en segundos.
	 */
	public function __construct( Crypto $crypto, string $model = 'gpt-4o-mini', int $timeout = 40 ) {
		parent::__construct( $crypto, $timeout );
		$this->model = '' !== trim( $model ) ? sanitize_text_field( $model ) : 'gpt-4o-mini';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_id(): string {
		return 'openai';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label(): string {
		return 'OpenAI (GPT)';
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
			'api.openai.com',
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
			throw new TranslationException( 'OpenAI API Key no configurada.', $this->get_id() );
		}

		$system_prompt = $this->build_llm_system_prompt( $context );
		$chunks        = array_chunk( array_values( $texts ), self::MAX_BATCH_SIZE );
		$results       = array();

		foreach ( $chunks as $chunk ) {
			$user_payload = wp_json_encode( array( 'items' => $chunk ), JSON_UNESCAPED_UNICODE );

			$response = $this->post_json(
				self::ENDPOINT,
				array(
					'Authorization' => 'Bearer ' . $api_key,
				),
				array(
					'model'           => $this->model,
					'temperature'     => 0.2,
					'response_format' => array( 'type' => 'json_object' ),
					'messages'        => array(
						array(
							'role'    => 'system',
							'content' => $system_prompt,
						),
						array(
							'role'    => 'user',
							'content' => (string) $user_payload,
						),
					),
				)
			);

			$raw_content = (string) ( $response['choices'][0]['message']['content'] ?? '' );
			$batch_out   = $this->parse_llm_batch_json( $raw_content, $chunk );

			foreach ( $batch_out as $item ) {
				$results[] = $item;
			}
		}

		return $results;
	}
}
