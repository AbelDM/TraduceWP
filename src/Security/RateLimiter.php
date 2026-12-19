<?php
/**
 * Control de tasa de peticiones (Rate Limiting) por IP para endpoints públicos.
 *
 * Previene el abuso de cuotas de API de traducción utilizando Object Cache
 * (Redis/Memcached) con respaldo automático en Transients de WordPress.
 *
 * @package TraduceWP\Security
 */

declare(strict_types=1);

namespace TraduceWP\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class RateLimiter
 *
 * Implementa una ventana fija de control de peticiones por IP y acción.
 */
final class RateLimiter {

	/**
	 * Grupo de Object Cache para contadores de rate limit.
	 */
	private const CACHE_GROUP = 'twp_rate_limit';

	/**
	 * Verifica e incrementa el contador para el cliente actual.
	 *
	 * @param string $action         Identificador del endpoint o acción (ej. 'public_translate').
	 * @param int    $limit          Máximo de peticiones permitidas por ventana.
	 * @param int    $window_seconds Duración de la ventana en segundos (por defecto 60).
	 * @return array{allowed: bool, limit: int, remaining: int, retry_after: int}
	 */
	public function check( string $action, int $limit = 60, int $window_seconds = 60 ): array {
		$limit          = max( 1, $limit );
		$window_seconds = max( 1, $window_seconds );
		$ip             = $this->get_client_ip();
		$bucket_key     = 'twp_rl_' . hash( 'sha256', $action . '|' . $ip );
		$now            = time();

		$state = $this->get_state( $bucket_key );

		if ( null === $state || $now >= $state['reset_at'] ) {
			$state = array(
				'count'    => 1,
				'reset_at' => $now + $window_seconds,
			);
			$this->save_state( $bucket_key, $state, $window_seconds );

			return array(
				'allowed'     => true,
				'limit'       => $limit,
				'remaining'   => max( 0, $limit - 1 ),
				'retry_after' => 0,
			);
		}

		$state['count']++;
		$ttl = max( 1, $state['reset_at'] - $now );
		$this->save_state( $bucket_key, $state, $ttl );

		$allowed   = $state['count'] <= $limit;
		$remaining = max( 0, $limit - $state['count'] );

		return array(
			'allowed'     => $allowed,
			'limit'       => $limit,
			'remaining'   => $remaining,
			'retry_after' => $allowed ? 0 : $ttl,
		);
	}

	/**
	 * Devuelve la IP del cliente validada de forma segura.
	 *
	 * Por defecto confía únicamente en `REMOTE_ADDR` para evitar spoofing de
	 * cabeceras `X-Forwarded-For`, salvo que el sitio filtre explícitamente
	 * `twp_trusted_proxy_headers`.
	 *
	 * @return string
	 */
	public function get_client_ip(): string {
		$trusted_headers = apply_filters( 'twp_trusted_proxy_headers', array() );

		if ( is_array( $trusted_headers ) ) {
			foreach ( $trusted_headers as $header ) {
				if ( ! is_string( $header ) || empty( $_SERVER[ $header ] ) ) {
					continue;
				}

				$raw       = sanitize_text_field( wp_unslash( (string) $_SERVER[ $header ] ) );
				$candidate = trim( explode( ',', $raw )[0] );

				if ( false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					return $candidate;
				}
			}
		}

		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) )
			: '127.0.0.1';

		return false !== filter_var( $remote_addr, FILTER_VALIDATE_IP ) ? $remote_addr : '127.0.0.1';
	}

	/**
	 * Lee el estado actual desde Object Cache o Transient.
	 *
	 * @param string $key Clave del bucket.
	 * @return array{count: int, reset_at: int}|null
	 */
	private function get_state( string $key ): ?array {
		$value = wp_using_ext_object_cache()
			? wp_cache_get( $key, self::CACHE_GROUP )
			: get_transient( $key );

		if ( is_array( $value ) && isset( $value['count'], $value['reset_at'] ) ) {
			return array(
				'count'    => (int) $value['count'],
				'reset_at' => (int) $value['reset_at'],
			);
		}

		return null;
	}

	/**
	 * Persiste el estado actual en Object Cache o Transient.
	 *
	 * @param string                         $key   Clave del bucket.
	 * @param array{count: int, reset_at: int} $state Estado del contador.
	 * @param int                            $ttl   Tiempo de vida en segundos.
	 * @return void
	 */
	private function save_state( string $key, array $state, int $ttl ): void {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $key, $state, self::CACHE_GROUP, $ttl );
			return;
		}

		set_transient( $key, $state, $ttl );
	}
}
