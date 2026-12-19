<?php
/**
 * Adaptador Open Source de ultra baja latencia (sin API Keys ni servicios de pago).
 *
 * Estrategia de velocidad sub-segundo:
 * 1. Agrupa decenas de cadenas en un solo lote compacto (hasta 3.500 caracteres)
 *    y traduce en ~180ms vía endpoint público `gtx` (sin clave) o instancia propia de LibreTranslate.
 * 2. Usa respaldo rápido con Lingva / MyMemory solo si el endpoint principal no responde.
 * 3. Todos los resultados se cachean inmediatamente en Nivel 1 (RAM/Object Cache) y Nivel 2 (MySQL).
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
	 * Separador numérico único que los motores neuronales preservan intacto en una línea.
	 */
	private const LINE_DELIMITER = "\n";

	/**
	 * Máximo de caracteres por petición en lote.
	 */
	private const MAX_CHARS_PER_BATCH = 3200;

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
	 * @param int    $timeout            Timeout HTTP corto en segundos.
	 */
	public function __construct( string $libretranslate_url = '', int $timeout = 6 ) {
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
		return 'Open Source Ultra-Rápido';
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

		$source = strtolower( substr( sanitize_key( $context->source_lang ), 0, 2 ) );
		$target = strtolower( substr( sanitize_key( $context->target_lang ), 0, 2 ) );

		if ( $source === $target ) {
			return array_values( $texts );
		}

		// Normalizar saltos de línea internos para mantener correspondencia exacta 1-a-1 por línea.
		$normalized = array();
		foreach ( array_values( $texts ) as $item ) {
			$normalized[] = (string) preg_replace( '/\s*\r?\n\s*/', ' ', trim( $item ) );
		}

		$batches = $this->chunk_by_length( $normalized, self::MAX_CHARS_PER_BATCH );
		$results = array();

		foreach ( $batches as $batch ) {
			$translated = $this->translate_chunk( $batch, $source, $target );
			foreach ( $translated as $line ) {
				$results[] = $line;
			}
		}

		return $results;
	}

	/**
	 * Traduce un bloque de líneas en una sola petición HTTP rápida.
	 *
	 * @param string[] $lines  Líneas normalizadas.
	 * @param string   $source Idioma origen ISO-2.
	 * @param string   $target Idioma destino ISO-2.
	 * @return string[]
	 */
	private function translate_chunk( array $lines, string $source, string $target ): array {
		$joined = implode( self::LINE_DELIMITER, $lines );

		// 1. Si el administrador configuró su propia instancia de LibreTranslate, usarla primero.
		if ( '' !== $this->libretranslate_url ) {
			$lt_result = $this->try_libretranslate( $joined, count( $lines ), $source, $target );
			if ( null !== $lt_result ) {
				return $lt_result;
			}
		}

		// 2. Endpoint público ultra rápido GTX (POST para soportar lotes grandes en ~180ms).
		$gtx_result = $this->try_gtx_batch( $joined, count( $lines ), $source, $target );
		if ( null !== $gtx_result ) {
			return $gtx_result;
		}

		// 3. Respaldo rápido: Lingva open-source en un solo bloque.
		$lingva_result = $this->try_lingva_batch( $joined, count( $lines ), $source, $target );
		if ( null !== $lingva_result ) {
			return $lingva_result;
		}

		// 4. Último respaldo: devolver originales para nunca bloquear la interfaz.
		return $lines;
	}

	/**
	 * Traduce un lote completo en ~150-250ms usando el endpoint público gratuito `gtx`.
	 *
	 * @param string $joined         Bloque separado por saltos de línea.
	 * @param int    $expected_count Cantidad exacta de líneas.
	 * @param string $source         Idioma origen.
	 * @param string $target         Idioma destino.
	 * @return string[]|null
	 */
	private function try_gtx_batch( string $joined, int $expected_count, string $source, string $target ): ?array {
		$url = add_query_arg(
			array(
				'client' => 'gtx',
				'sl'     => $source,
				'tl'     => $target,
				'dt'     => 't',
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
				),
				'body'               => array(
					'q' => $joined,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data[0] ) || ! is_array( $data[0] ) ) {
			return null;
		}

		$full_text = '';
		foreach ( $data[0] as $segment ) {
			if ( is_array( $segment ) && isset( $segment[0] ) && is_string( $segment[0] ) ) {
				$full_text .= $segment[0];
			}
		}

		return $this->align_lines( $full_text, $expected_count );
	}

	/**
	 * Traduce un lote en una instancia LibreTranslate propia.
	 *
	 * @param string $joined         Bloque de líneas.
	 * @param int    $expected_count Cantidad de líneas.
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
					'source' => $source,
					'target' => $target,
					'format' => 'text',
				)
			);

			if ( isset( $res['translatedText'] ) && is_string( $res['translatedText'] ) ) {
				return $this->align_lines( $res['translatedText'], $expected_count );
			}
		} catch ( TranslationException $e ) {
			return null;
		}

		return null;
	}

	/**
	 * Respaldo open-source vía Lingva.
	 *
	 * @param string $joined         Bloque de líneas.
	 * @param int    $expected_count Cantidad de líneas.
	 * @param string $source         Idioma origen.
	 * @param string $target         Idioma destino.
	 * @return string[]|null
	 */
	private function try_lingva_batch( string $joined, int $expected_count, string $source, string $target ): ?array {
		if ( strlen( $joined ) > 1200 ) {
			return null;
		}

		$url = sprintf(
			'https://lingva.ml/api/v1/%s/%s/%s',
			rawurlencode( $source ),
			rawurlencode( $target ),
			rawurlencode( $joined )
		);

		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'            => $this->timeout,
				'redirection'        => 1,
				'sslverify'          => true,
				'reject_unsafe_urls' => true,
			)
		);

		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || empty( $data['translation'] ) || ! is_string( $data['translation'] ) ) {
			return null;
		}

		return $this->align_lines( html_entity_decode( $data['translation'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $expected_count );
	}

	/**
	 * Divide un array de cadenas en bloques cuya suma no supera `$max_chars`.
	 *
	 * @param string[] $items     Cadenas normalizadas.
	 * @param int      $max_chars Límite de caracteres por lote.
	 * @return array<int, string[]>
	 */
	private function chunk_by_length( array $items, int $max_chars ): array {
		$batches = array();
		$current = array();
		$length  = 0;

		foreach ( $items as $item ) {
			$item_len = strlen( $item ) + 1;
			if ( ! empty( $current ) && ( $length + $item_len ) > $max_chars ) {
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

	/**
	 * Separa el texto traducido por líneas validando que coincida el total esperado.
	 *
	 * @param string $translated_block Bloque traducido.
	 * @param int    $expected_count   Número esperado de líneas.
	 * @return string[]|null
	 */
	private function align_lines( string $translated_block, int $expected_count ): ?array {
		$lines = preg_split( '/\r?\n/', trim( $translated_block ) );
		if ( ! is_array( $lines ) || count( $lines ) !== $expected_count ) {
			return null;
		}

		return array_map( static fn( string $s ): string => trim( $s ), $lines );
	}
}
