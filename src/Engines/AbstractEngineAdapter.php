<?php
/**
 * Clase base compartida para todos los adaptadores de motores de traducción.
 *
 * Centraliza peticiones HTTP seguras (wp_safe_remote_post + lista blanca de hosts),
 * gestión de timeouts, construcción de prompts contextuales para LLMs y parseo JSON.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

use TraduceWP\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class AbstractEngineAdapter
 */
abstract class AbstractEngineAdapter implements TranslationEngineInterface {

	/**
	 * Servicio criptográfico para recuperar la API key bajo demanda.
	 *
	 * @var Crypto
	 */
	protected Crypto $crypto;

	/**
	 * Timeout por defecto de las peticiones HTTP en segundos.
	 *
	 * @var int
	 */
	protected int $timeout;

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto  Instancia de Crypto.
	 * @param int    $timeout Timeout HTTP en segundos.
	 */
	public function __construct( Crypto $crypto, int $timeout = 25 ) {
		$this->crypto  = $crypto;
		$this->timeout = max( 5, $timeout );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_configured(): bool {
		return '' !== $this->crypto->get_api_key( $this->get_id() );
	}

	/**
	 * {@inheritdoc}
	 */
	public function translate( string $text, TranslationContext $context ): string {
		if ( '' === trim( $text ) ) {
			return $text;
		}

		$results = $this->translate_batch( array( $text ), $context );

		return $results[0] ?? $text;
	}

	/**
	 * Devuelve los hosts HTTPS permitidos para este proveedor (prevención de SSRF).
	 *
	 * @return string[]
	 */
	abstract protected function allowed_hosts(): array;

	/**
	 * Ejecuta una petición POST JSON segura y devuelve el cuerpo decodificado.
	 *
	 * @param string                $url     URL HTTPS del endpoint.
	 * @param array<string, string> $headers Cabeceras HTTP.
	 * @param array<string, mixed>  $payload Cuerpo de la petición.
	 * @return array<string, mixed>
	 *
	 * @throws TranslationException Si la URL no está autorizada o la petición falla.
	 */
	protected function post_json( string $url, array $headers, array $payload ): array {
		$this->assert_allowed_url( $url );

		$encoded_body = wp_json_encode( $payload );
		if ( false === $encoded_body ) {
			throw new TranslationException(
				'No se pudo serializar el cuerpo JSON de traducción.',
				$this->get_id()
			);
		}

		$headers['Content-Type'] = 'application/json; charset=utf-8';

		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'            => $this->timeout,
				'redirection'        => 0,
				'sslverify'          => true,
				'reject_unsafe_urls' => true,
				'headers'            => $headers,
				'body'               => $encoded_body,
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new TranslationException(
				sprintf( 'Error de red al conectar con %s: %s', $this->get_label(), $response->get_error_message() ),
				$this->get_id(),
				0
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );
		$data   = json_decode( $body, true );

		if ( $status < 200 || $status >= 300 ) {
			$api_error = $this->extract_error_message( is_array( $data ) ? $data : array(), $status );
			throw new TranslationException( $api_error, $this->get_id(), $status );
		}

		if ( ! is_array( $data ) ) {
			throw new TranslationException(
				sprintf( 'Respuesta JSON inválida desde %s.', $this->get_label() ),
				$this->get_id(),
				$status
			);
		}

		return $data;
	}

	/**
	 * Construye las instrucciones de sistema para motores LLM (OpenAI, Claude, Gemini).
	 *
	 * @param TranslationContext $context Contexto de traducción.
	 * @return string
	 */
	protected function build_llm_system_prompt( TranslationContext $context ): string {
		$tone_map = array(
			'neutral'    => 'natural, clear, and neutral',
			'formal'     => 'formal, polite, and professional',
			'informal'   => 'friendly, conversational, and informal',
			'technical'  => 'precise, domain-accurate, and technical',
			'commercial' => 'persuasive, engaging, and conversion-oriented marketing tone',
		);

		$tone_instruction = $tone_map[ $context->normalized_tone() ];

		$lines = array(
			sprintf(
				'You are a senior native localization specialist translating from "%s" to "%s".',
				$context->source_lang,
				$context->target_lang
			),
			sprintf( 'Use a %s tone of voice.', $tone_instruction ),
			sprintf( 'Content context: %s.', $context->context ),
			'Strict rules:',
			'1. Preserve all HTML tags, placeholders (e.g. %s, %d, {{var}}, [shortcode]), URLs, and numbers untouched.',
			'2. Return ONLY a valid JSON object with the exact structure: {"translations": ["..."]}.',
			'3. The "translations" array MUST have the exact same length and order as the input "items" array.',
			'4. Do not add explanations, markdown fences, or commentary.',
		);

		if ( ! empty( $context->glossary ) ) {
			$lines[] = 'Glossary and exclusion rules (MUST be strictly respected):';
			foreach ( $context->glossary as $entry ) {
				if ( 'do_not_translate' === ( $entry['rule_type'] ?? '' ) ) {
					$lines[] = sprintf( '- NEVER translate "%s"; keep it verbatim.', $entry['source'] );
				} elseif ( '' !== ( $entry['target'] ?? '' ) ) {
					$lines[] = sprintf( '- Always translate "%s" as "%s".', $entry['source'], $entry['target'] );
				}
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Extrae y valida el array de traducciones desde una respuesta JSON de un LLM.
	 *
	 * @param string             $raw_content Contenido textual devuelto por el modelo.
	 * @param array<int, string> $originals   Textos originales para verificar longitud.
	 * @return array<int, string>
	 *
	 * @throws TranslationException Si el JSON no cumple el esquema esperado.
	 */
	protected function parse_llm_batch_json( string $raw_content, array $originals ): array {
		$cleaned = trim( $raw_content );
		$cleaned = (string) preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $cleaned );

		$decoded = json_decode( $cleaned, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['translations'] ) || ! is_array( $decoded['translations'] ) ) {
			throw new TranslationException(
				sprintf( '%s no devolvió el objeto JSON esperado con "translations".', $this->get_label() ),
				$this->get_id()
			);
		}

		$translations = array_values( $decoded['translations'] );
		if ( count( $translations ) !== count( $originals ) ) {
			throw new TranslationException(
				sprintf(
					'%s devolvió %d traducciones cuando se esperaban %d.',
					$this->get_label(),
					count( $translations ),
					count( $originals )
				),
				$this->get_id()
			);
		}

		return array_map( static fn( mixed $item ): string => (string) $item, $translations );
	}

	/**
	 * Comprueba que la URL sea HTTPS y pertenezca a la lista blanca del proveedor.
	 *
	 * @param string $url URL de destino.
	 * @return void
	 *
	 * @throws TranslationException Si la URL viola la política anti-SSRF.
	 */
	private function assert_allowed_url( string $url ): void {
		$parsed = wp_parse_url( $url );
		$scheme = is_array( $parsed ) ? strtolower( (string) ( $parsed['scheme'] ?? '' ) ) : '';
		$host   = is_array( $parsed ) ? strtolower( (string) ( $parsed['host'] ?? '' ) ) : '';

		if ( 'https' !== $scheme || ! in_array( $host, $this->allowed_hosts(), true ) ) {
			throw new TranslationException(
				sprintf( 'URL bloqueada por política anti-SSRF en %s.', $this->get_label() ),
				$this->get_id()
			);
		}
	}

	/**
	 * Extrae un mensaje de error legible sin exponer secretos.
	 *
	 * @param array<string, mixed> $data   Cuerpo JSON decodificado.
	 * @param int                  $status Código HTTP.
	 * @return string
	 */
	private function extract_error_message( array $data, int $status ): string {
		$msg = '';

		if ( isset( $data['error']['message'] ) && is_string( $data['error']['message'] ) ) {
			$msg = $data['error']['message'];
		} elseif ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
			$msg = $data['message'];
		}

		$msg = sanitize_text_field( $msg );

		return '' !== $msg
			? sprintf( '%s (HTTP %d): %s', $this->get_label(), $status, $msg )
			: sprintf( '%s devolvió error HTTP %d.', $this->get_label(), $status );
	}
}
