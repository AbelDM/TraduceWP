<?php
/**
 * Adaptador contextual para Anthropic (Claude).
 *
 * Utiliza la API oficial de Messages con instrucciones de sistema para tono de voz,
 * glosario y preservación estricta de marcado HTML y placeholders.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

use TraduceWP\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class AnthropicAdapter
 */
final class AnthropicAdapter extends AbstractEngineAdapter {

	/**
	 * Endpoint oficial de Anthropic Messages API.
	 */
	private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * Versión de API de Anthropic.
	 */
	private const API_VERSION = '2023-06-01';

	/**
	 * Límite de elementos por lote.
	 */
	private const MAX_BATCH_SIZE = 30;

	/**
	 * Modelo Claude configurado.
	 *
	 * @var string
	 */
	private string $model;

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto  Instancia de Crypto.
	 * @param string $model   Modelo Claude (por defecto claude-3-5-haiku-latest).
	 * @param int    $timeout Timeout en segundos.
	 */
	public function __construct( Crypto $crypto, string $model = 'claude-3-5-haiku-latest', int $timeout = 40 ) {
		parent::__construct( $crypto, $timeout );
		$this->model = '' !== trim( $model ) ? sanitize_text_field( $model ) : 'claude-3-5-haiku-latest';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_id(): string {
		return 'anthropic';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label(): string {
		return 'Anthropic (Claude)';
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
			'api.anthropic.com',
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
			throw new TranslationException( 'Anthropic API Key no configurada.', $this->get_id() );
		}

		$system_prompt = $this->build_llm_system_prompt( $context );
		$chunks        = array_chunk( array_values( $texts ), self::MAX_BATCH_SIZE );
		$results       = array();

		foreach ( $chunks as $chunk ) {
			$user_payload = wp_json_encode( array( 'items' => $chunk ), JSON_UNESCAPED_UNICODE );

			$response = $this->post_json(
				self::ENDPOINT,
				array(
					'x-api-key'         => $api_key,
					'anthropic-version' => self::API_VERSION,
				),
				array(
					'model'       => $this->model,
					'max_tokens'  => 4096,
					'temperature' => 0.2,
					'system'      => $system_prompt,
					'messages'    => array(
						array(
							'role'    => 'user',
							'content' => (string) $user_payload,
						),
					),
				)
			);

			$raw_content = '';
			if ( isset( $response['content'] ) && is_array( $response['content'] ) ) {
				foreach ( $response['content'] as $block ) {
					if ( 'text' === ( $block['type'] ?? '' ) && isset( $block['text'] ) ) {
						$raw_content .= (string) $block['text'];
					}
				}
			}

			$batch_out = $this->parse_llm_batch_json( $raw_content, $chunk );

			foreach ( $batch_out as $item ) {
				$results[] = $item;
			}
		}

		return $results;
	}
}
