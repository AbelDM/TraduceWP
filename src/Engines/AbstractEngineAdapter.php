<?php
/**
 * Clase base compartida para adaptadores de traducción de TraduceWP.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Class AbstractEngineAdapter
 */
abstract class AbstractEngineAdapter implements TranslationEngineInterface {

	/**
	 * Timeout por defecto de las peticiones HTTP en segundos.
	 *
	 * @var int
	 */
	protected int $timeout;

	/**
	 * Constructor.
	 *
	 * @param int $timeout Timeout HTTP en segundos.
	 */
	public function __construct( int $timeout = 8 ) {
		$this->timeout = max( 3, $timeout );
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
			throw new TranslationException( 'No se pudo serializar el cuerpo JSON.', $this->get_id() );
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
			throw new TranslationException( $response->get_error_message(), $this->get_id(), 0 );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $status < 200 || $status >= 300 || ! is_array( $data ) ) {
			throw new TranslationException( sprintf( 'Error HTTP %d.', $status ), $this->get_id(), $status );
		}

		return $data;
	}

	/**
	 * Comprueba que la URL sea HTTPS y pertenezca a la lista blanca del proveedor.
	 *
	 * @param string $url URL de destino.
	 * @return void
	 *
	 * @throws TranslationException Si la URL viola la política anti-SSRF.
	 */
	protected function assert_allowed_url( string $url ): void {
		$parsed = wp_parse_url( $url );
		$scheme = is_array( $parsed ) ? strtolower( (string) ( $parsed['scheme'] ?? '' ) ) : '';
		$host   = is_array( $parsed ) ? strtolower( (string) ( $parsed['host'] ?? '' ) ) : '';

		if ( 'https' !== $scheme || ! in_array( $host, $this->allowed_hosts(), true ) ) {
			throw new TranslationException( 'URL bloqueada por política anti-SSRF.', $this->get_id() );
		}
	}
}
