<?php
/**
 * Adaptador Open Source sin necesidad de API Key (LibreTranslate + MyMemory/Lingva).
 *
 * Permite traducción automática inmediata usando recursos open source:
 * 1. Instancia LibreTranslate configurable (propia o comunitaria).
 * 2. Respaldo automático con MyMemory Open Translation API (gratuita y abierta).
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

use TraduceWP\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class OpenSourceAdapter
 */
final class OpenSourceAdapter extends AbstractEngineAdapter {

	/**
	 * Separador seguro para agrupar múltiples cadenas en una sola petición open source.
	 */
	private const BATCH_SEPARATOR = "\n[[TWP_SEP]]\n";

	/**
	 * Máximo de caracteres por lote en peticiones públicas open source.
	 */
	private const MAX_CHARS_PER_CHUNK = 1800;

	/**
	 * URL opcional de una instancia LibreTranslate configurada por el usuario.
	 *
	 * @var string
	 */
	private string $libretranslate_url;

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto             Servicio Crypto (para API key opcional de LibreTranslate).
	 * @param string $libretranslate_url Endpoint opcional de LibreTranslate (ej. https://libretranslate.com/translate).
	 * @param int    $timeout            Timeout HTTP en segundos.
	 */
	public function __construct( Crypto $crypto, string $libretranslate_url = '', int $timeout = 20 ) {
		parent::__construct( $crypto, $timeout );
		$this->libretranslate_url = trim( $libretranslate_url );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_id(): string {
		return 'opensource';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label(): string {
		return 'Open Source Automático (LibreTranslate / MyMemory)';
	}

	/**
	 * Siempre está disponible sin requerir credenciales de pago.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return true;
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
		$hosts = array(
			'libretranslate.com',
			'translate.argosopentech.com',
			'translate.terraprint.co',
			'api.mymemory.translated.net',
			'lingva.ml',
		);

		if ( '' !== $this->libretranslate_url ) {
			$custom_host = (string) wp_parse_url( $this->libretranslate_url, PHP_URL_HOST );
			if ( '' !== $custom_host ) {
				$hosts[] = strtolower( $custom_host );
			}
		}

		return array_values( array_unique( $hosts ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function translate_batch( array $texts, TranslationContext $context ): array {
		if ( empty( $texts ) ) {
			return array();
		}

		$indexed = array_values( $texts );
		$results = array();

		// Agrupar cadenas en bloques compactos para minimizar peticiones HTTP.
		$groups       = array();
		$current      = array();
		$current_len  = 0;

		foreach ( $indexed as $text ) {
			$len = strlen( $text );
			if ( ! empty( $current ) && ( $current_len + $len + 16 ) > self::MAX_CHARS_PER_CHUNK ) {
				$groups[]    = $current;
				$current     = array();
				$current_len = 0;
			}
			$current[]    = $text;
			$current_len += $len + 16;
		}
		if ( ! empty( $current ) ) {
			$groups[] = $current;
		}

		foreach ( $groups as $group ) {
			$translated_group = $this->translate_group( $group, $context );
			foreach ( $translated_group as $item ) {
				$results[] = $item;
			}
		}

		return $results;
	}

	/**
	 * Traduce un grupo intentando primero LibreTranslate (si está configurado o accesible)
	 * y cayendo automáticamente a MyMemory Open API / Lingva sin fallar.
	 *
	 * @param array<int, string> $group   Grupo de cadenas.
	 * @param TranslationContext $context Contexto de traducción.
	 * @return array<int, string>
	 */
	private function translate_group( array $group, TranslationContext $context ): array {
		$source = strtolower( substr( sanitize_key( $context->source_lang ), 0, 2 ) );
		$target = strtolower( substr( sanitize_key( $context->target_lang ), 0, 2 ) );

		if ( $source === $target ) {
			return $group;
		}

		// 1. Intentar LibreTranslate si el usuario configuró su instancia (o pública).
		$lt_endpoints = array();
		if ( '' !== $this->libretranslate_url ) {
			$lt_endpoints[] = $this->libretranslate_url;
		}
		$lt_endpoints[] = 'https://translate.terraprint.co/translate';

		$joined = implode( self::BATCH_SEPARATOR, $group );

		foreach ( $lt_endpoints as $endpoint ) {
			try {
				$payload = array(
					'q'      => $joined,
					'source' => $source,
					'target' => $target,
					'format' => 'text',
				);

				$optional_key = $this->crypto->get_api_key( 'libretranslate' );
				if ( '' !== $optional_key ) {
					$payload['api_key'] = $optional_key;
				}

				$response = $this->post_json( $endpoint, array( 'Accept' => 'application/json' ), $payload );

				if ( isset( $response['translatedText'] ) && is_string( $response['translatedText'] ) ) {
					$split = $this->split_translated_group( $response['translatedText'], count( $group ) );
					if ( null !== $split ) {
						return $split;
					}
				}
			} catch ( TranslationException $e ) {
				// Continuar al siguiente proveedor open source disponible.
				continue;
			}
		}

		// 2. Respaldo Open Source por cadena: MyMemory Open API -> Lingva Open Source.
		$out = array();
		foreach ( $group as $text ) {
			$out[] = $this->translate_single_fallback( $text, $source, $target );
		}

		return $out;
	}

	/**
	 * Traduce una cadena individual usando MyMemory Open API o Lingva como respaldo.
	 *
	 * @param string $text   Texto origen.
	 * @param string $source Idioma origen ISO-2.
	 * @param string $target Idioma destino ISO-2.
	 * @return string
	 */
	private function translate_single_fallback( string $text, string $source, string $target ): string {
		// Respaldo A: MyMemory Open Translation API (sin clave, hasta 500 caracteres por petición).
		if ( strlen( $text ) <= 480 ) {
			$url = add_query_arg(
				array(
					'q'        => $text,
					'langpair' => $source . '|' . $target,
				),
				'https://api.mymemory.translated.net/get'
			);

			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'            => 12,
					'redirection'        => 1,
					'sslverify'          => true,
					'reject_unsafe_urls' => true,
				)
			);

			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
				if ( is_array( $data ) && ! empty( $data['responseData']['translatedText'] ) && is_string( $data['responseData']['translatedText'] ) ) {
					$candidate = html_entity_decode( $data['responseData']['translatedText'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( '' !== trim( $candidate ) && ! str_contains( $candidate, 'MYMEMORY WARNING' ) ) {
						return $candidate;
					}
				}
			}
		}

		// Respaldo B: Lingva (frontend open-source para traducción).
		$lingva_url = sprintf(
			'https://lingva.ml/api/v1/%s/%s/%s',
			rawurlencode( $source ),
			rawurlencode( $target ),
			rawurlencode( $text )
		);

		$lingva_res = wp_safe_remote_get(
			$lingva_url,
			array(
				'timeout'            => 12,
				'redirection'        => 1,
				'sslverify'          => true,
				'reject_unsafe_urls' => true,
			)
		);

		if ( ! is_wp_error( $lingva_res ) && 200 === (int) wp_remote_retrieve_response_code( $lingva_res ) ) {
			$data = json_decode( (string) wp_remote_retrieve_body( $lingva_res ), true );
			if ( is_array( $data ) && ! empty( $data['translation'] ) && is_string( $data['translation'] ) ) {
				return html_entity_decode( $data['translation'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}

		return $text;
	}

	/**
	 * Divide una respuesta agrupada verificando que coincida exactamente el número de elementos.
	 *
	 * @param string $joined         Texto traducido con separadores.
	 * @param int    $expected_count Cantidad esperada de cadenas.
	 * @return array<int, string>|null
	 */
	private function split_translated_group( string $joined, int $expected_count ): ?array {
		if ( 1 === $expected_count ) {
			return array( trim( $joined ) );
		}

		$parts = preg_split( '/\s*\[\[\s*TWP_SEP\s*\]\]\s*/i', $joined );
		if ( ! is_array( $parts ) || count( $parts ) !== $expected_count ) {
			return null;
		}

		return array_map( static fn( string $s ): string => trim( $s ), $parts );
	}
}
