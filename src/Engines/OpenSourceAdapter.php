<?php
/**
 * Adaptador Open Source de ultra baja latencia y 100% de cobertura (v1.4.0).
 *
 * Usa el delimitador simbólico `§§§` (que ningún idioma formatea como número
 * con comas/puntos ni traduce en ningún alfabeto) + división binaria automática
 * + peticiones paralelas (`WpOrg\Requests\Requests::request_multiple`).
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Class OpenSourceAdapter
 */
final class OpenSourceAdapter extends AbstractEngineAdapter {

	/**
	 * Delimitador simbólico universal que ningún motor formatea ni traduce.
	 */
	private const TOKEN_DELIMITER = "\n§§§\n";

	/**
	 * Máximo de caracteres por lote.
	 */
	private const MAX_CHARS_PER_BATCH = 2200;

	/**
	 * Máximo de cadenas por lote.
	 */
	private const MAX_ITEMS_PER_BATCH = 20;

	/**
	 * URL opcional de una instancia propia de LibreTranslate.
	 *
	 * @var string
	 */
	private string $libretranslate_url;

	/**
	 * Constructor.
	 *
	 * @param string $libretranslate_url URL opcional de LibreTranslate propio.
	 * @param int    $timeout            Timeout HTTP en segundos.
	 */
	public function __construct( string $libretranslate_url = '', int $timeout = 8 ) {
		parent::__construct( $timeout );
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
		return 'Open Source Turbo';
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_configured(): bool {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function supports_glossary(): bool {
		return false;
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
			'translate.googleapis.com',
			'lingva.ml',
			'api.mymemory.translated.net',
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

		$source = $this->normalize_lang_code( $context->source_lang );
		$target = $this->normalize_lang_code( $context->target_lang );

		if ( $source === $target ) {
			return array_values( $texts );
		}

		$normalized = array();
		foreach ( array_values( $texts ) as $item ) {
			$normalized[] = (string) preg_replace( '/\s+/u', ' ', trim( (string) $item ) );
		}

		$batches = $this->chunk_items( $normalized );

		if ( '' === $this->libretranslate_url && count( $batches ) > 1 && class_exists( '\WpOrg\Requests\Requests' ) ) {
			return $this->translate_batches_parallel( $batches, $source, $target );
		}

		$results = array();
		foreach ( $batches as $batch ) {
			$translated = $this->translate_chunk_resilient( $batch, $source, $target );
			foreach ( $translated as $line ) {
				$results[] = $line;
			}
		}

		return $results;
	}

	/**
	 * Normaliza códigos de idioma.
	 *
	 * @param string $lang Código de idioma.
	 * @return string
	 */
	private function normalize_lang_code( string $lang ): string {
		$clean = strtolower( substr( sanitize_key( $lang ), 0, 2 ) );

		return match ( $clean ) {
			'zh' => 'zh-CN',
			default => '' !== $clean ? $clean : 'auto',
		};
	}

	/**
	 * Despacha múltiples lotes simultáneamente en paralelo.
	 *
	 * @param array<int, string[]> $batches Lotes de textos.
	 * @param string               $source  Idioma origen.
	 * @param string               $target  Idioma destino.
	 * @return string[]
	 */
	private function translate_batches_parallel( array $batches, string $source, string $target ): array {
		$requests = array();
		$base_url = add_query_arg(
			array(
				'client' => 'gtx',
				'sl'     => $source,
				'tl'     => $target,
				'dt'     => 't',
				'ie'     => 'UTF-8',
				'oe'     => 'UTF-8',
			),
			'https://translate.googleapis.com/translate_a/single'
		);

		foreach ( $batches as $idx => $batch ) {
			$requests[ $idx ] = array(
				'url'     => $base_url,
				'type'    => 'POST',
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
					'User-Agent'   => 'Mozilla/5.0 (compatible; TraduceWP/1.4)',
				),
				'data'    => array(
					'q' => implode( self::TOKEN_DELIMITER, $batch ),
				),
			);
		}

		$responses = \WpOrg\Requests\Requests::request_multiple(
			$requests,
			array(
				'timeout'          => $this->timeout,
				'follow_redirects' => false,
			)
		);

		$results = array();
		foreach ( $batches as $idx => $batch ) {
			$resp   = $responses[ $idx ] ?? null;
			$parsed = null;

			if ( $resp instanceof \WpOrg\Requests\Response && 200 === (int) $resp->status_code ) {
				$parsed = $this->parse_gtx_body( (string) $resp->body, count( $batch ) );
			}

			if ( null === $parsed ) {
				$parsed = $this->translate_chunk_resilient( $batch, $source, $target );
			}

			foreach ( $parsed as $item ) {
				$results[] = $item;
			}
		}

		return $results;
	}

	/**
	 * Traduce un bloque con división binaria automática ante cualquier desalineación.
	 *
	 * @param string[] $items  Cadenas del bloque.
	 * @param string   $source Idioma origen.
	 * @param string   $target Idioma destino.
	 * @return string[]
	 */
	private function translate_chunk_resilient( array $items, string $source, string $target ): array {
		$count = count( $items );
		if ( 0 === $count ) {
			return array();
		}

		$joined = implode( self::TOKEN_DELIMITER, $items );

		if ( '' !== $this->libretranslate_url ) {
			$lt = $this->try_libretranslate( $joined, $count, $source, $target );
			if ( null !== $lt ) {
				return $lt;
			}
		}

		$gtx = $this->try_gtx_request( $joined, $count, $source, $target );
		if ( null !== $gtx ) {
			return $gtx;
		}

		if ( $count > 1 ) {
			$mid   = (int) ceil( $count / 2 );
			$left  = $this->translate_chunk_resilient( array_slice( $items, 0, $mid ), $source, $target );
			$right = $this->translate_chunk_resilient( array_slice( $items, $mid ), $source, $target );

			return array_merge( $left, $right );
		}

		$fallback = $this->try_single_fallbacks( $items[0], $source, $target );

		return array( $fallback ?? $items[0] );
	}

	/**
	 * Ejecuta una petición POST a `gtx`.
	 *
	 * @param string $joined         Texto unido con `§§§`.
	 * @param int    $expected_count Cantidad esperada.
	 * @param string $source         Idioma origen.
	 * @param string $target         Idioma destino.
	 * @return string[]|null
	 */
	private function try_gtx_request( string $joined, int $expected_count, string $source, string $target ): ?array {
		$url = add_query_arg(
			array(
				'client' => 'gtx',
				'sl'     => $source,
				'tl'     => $target,
				'dt'     => 't',
				'ie'     => 'UTF-8',
				'oe'     => 'UTF-8',
			),
			'https://translate.googleapis.com/translate_a/single'
		);

		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'            => $this->timeout,
				'redirection'        => 0,
				'sslverify'          => true,
				'reject_unsafe_urls' => true,
				'headers'            => array(
					'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
					'User-Agent'   => 'Mozilla/5.0 (compatible; TraduceWP/1.4)',
				),
				'body'               => array(
					'q' => $joined,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		return $this->parse_gtx_body( (string) wp_remote_retrieve_body( $response ), $expected_count );
	}

	/**
	 * Parsea el JSON de `gtx` y separa usando `§§§` tolerando espacios.
	 *
	 * @param string $body           Cuerpo JSON crudo.
	 * @param int    $expected_count Cantidad esperada.
	 * @return string[]|null
	 */
	private function parse_gtx_body( string $body, int $expected_count ): ?array {
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || empty( $data[0] ) || ! is_array( $data[0] ) ) {
			return null;
		}

		$full_text = '';
		foreach ( $data[0] as $segment ) {
			if ( is_array( $segment ) && isset( $segment[0] ) && is_string( $segment[0] ) ) {
				$full_text .= $segment[0];
			}
		}

		$full_text = trim( $full_text );
		if ( '' === $full_text ) {
			return null;
		}

		if ( 1 === $expected_count ) {
			return array( $full_text );
		}

		$parts = preg_split( '/\s*§\s*§\s*§\s*/u', $full_text );
		if ( ! is_array( $parts ) || count( $parts ) !== $expected_count ) {
			return null;
		}

		return array_map( static fn( string $s ): string => trim( $s ), $parts );
	}

	/**
	 * Intenta traducir en una instancia propia de LibreTranslate.
	 *
	 * @param string $joined         Texto unido.
	 * @param int    $expected_count Cantidad esperada.
	 * @param string $source         Idioma origen.
	 * @param string $target         Idioma destino.
	 * @return string[]|null
	 */
	private function try_libretranslate( string $joined, int $expected_count, string $source, string $target ): ?array {
		try {
			$res = $this->post_json(
				$this->libretranslate_url,
				array( 'Accept' => 'application/json' ),
				array(
					'q'      => $joined,
					'source' => substr( $source, 0, 2 ),
					'target' => substr( $target, 0, 2 ),
					'format' => 'text',
				)
			);

			if ( isset( $res['translatedText'] ) && is_string( $res['translatedText'] ) ) {
				$parts = 1 === $expected_count
					? array( trim( $res['translatedText'] ) )
					: preg_split( '/\s*§\s*§\s*§\s*/u', trim( $res['translatedText'] ) );

				if ( is_array( $parts ) && count( $parts ) === $expected_count ) {
					return array_map( static fn( string $s ): string => trim( $s ), $parts );
				}
			}
		} catch ( TranslationException $e ) {
			return null;
		}

		return null;
	}

	/**
	 * Respaldos individuales (Lingva y MyMemory) si una cadena falló en `gtx`.
	 *
	 * @param string $text   Texto origen.
	 * @param string $source Idioma origen.
	 * @param string $target Idioma destino.
	 * @return string|null
	 */
	private function try_single_fallbacks( string $text, string $source, string $target ): ?string {
		$lingva_url = sprintf(
			'https://lingva.ml/api/v1/%s/%s/%s',
			rawurlencode( substr( $source, 0, 2 ) ),
			rawurlencode( substr( $target, 0, 2 ) ),
			rawurlencode( $text )
		);

		$res = wp_safe_remote_get(
			$lingva_url,
			array(
				'timeout'            => 5,
				'redirection'        => 1,
				'sslverify'          => true,
				'reject_unsafe_urls' => true,
			)
		);

		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $data ) && ! empty( $data['translation'] ) && is_string( $data['translation'] ) ) {
				return html_entity_decode( trim( $data['translation'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}

		if ( strlen( $text ) <= 450 ) {
			$mm_url = add_query_arg(
				array(
					'q'        => $text,
					'langpair' => substr( $source, 0, 2 ) . '|' . substr( $target, 0, 2 ),
				),
				'https://api.mymemory.translated.net/get'
			);

			$mm_res = wp_safe_remote_get(
				$mm_url,
				array(
					'timeout'            => 5,
					'redirection'        => 1,
					'sslverify'          => true,
					'reject_unsafe_urls' => true,
				)
			);

			if ( ! is_wp_error( $mm_res ) && 200 === (int) wp_remote_retrieve_response_code( $mm_res ) ) {
				$mm_data = json_decode( (string) wp_remote_retrieve_body( $mm_res ), true );
				if ( is_array( $mm_data ) && ! empty( $mm_data['responseData']['translatedText'] ) ) {
					$candidate = html_entity_decode( (string) $mm_data['responseData']['translatedText'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( '' !== trim( $candidate ) && ! str_contains( $candidate, 'MYMEMORY WARNING' ) ) {
						return trim( $candidate );
					}
				}
			}
		}

		return null;
	}

	/**
	 * Divide las cadenas en lotes compactos.
	 *
	 * @param string[] $items Cadenas normalizadas.
	 * @return array<int, string[]>
	 */
	private function chunk_items( array $items ): array {
		$batches = array();
		$current = array();
		$length  = 0;

		foreach ( $items as $item ) {
			$item_len = strlen( $item ) + 8;
			if (
				! empty( $current )
				&& ( ( $length + $item_len ) > self::MAX_CHARS_PER_BATCH || count( $current ) >= self::MAX_ITEMS_PER_BATCH )
			) {
				$batches[] = $current;
				$current   = array();
				$length    = 0;
			}
			$current[] = $item;
			$length   += $item_len;
		}

		if ( ! empty( $current ) ) {
			$batches[] = $current;
		}

		return $batches;
	}
}
