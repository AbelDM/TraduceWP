<?php
/**
 * Gestor de caché inteligente de 3 niveles de TraduceWP.
 *
 * Nivel 1: Memoria local de la petición + Object Cache (Redis/Memcached) / Transients.
 * Nivel 2: Tabla MySQL optimizada `wp_twp_translations` con índices por SHA-256.
 * Nivel 3: Fragmentos HTML pre-generados en `wp_twp_html_cache` para reducir llamadas a APIs hasta un 90%.
 *
 * @package TraduceWP\Cache
 */

declare(strict_types=1);

namespace TraduceWP\Cache;

use TraduceWP\Database\Schema;
use TraduceWP\Database\TranslationRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class CacheManager
 */
final class CacheManager {

	/**
	 * Grupo de Object Cache para traducciones individuales (Nivel 1).
	 */
	private const OBJECT_CACHE_GROUP = 'twp_translations';

	/**
	 * Tiempo de vida de Nivel 1 en Object Cache (12 horas).
	 */
	private const L1_TTL = 43200;

	/**
	 * Caché en RAM para evitar lecturas repetidas dentro de la misma petición PHP.
	 *
	 * @var array<string, string>
	 */
	private array $memory_cache = array();

	/**
	 * Repositorio de Nivel 2 (MySQL).
	 *
	 * @var TranslationRepository
	 */
	private TranslationRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param TranslationRepository $repository Repositorio de traducciones.
	 */
	public function __construct( TranslationRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Resuelve un lote de textos consultando Nivel 1 -> Nivel 2 en orden óptimo.
	 *
	 * @param array<int, string> $texts       Textos origen indexados.
	 * @param string             $source_lang Idioma origen.
	 * @param string             $target_lang Idioma destino.
	 * @param string             $context     Contexto semántico.
	 * @return array{hits: array<int, string>, misses: array<int, string>}
	 */
	public function resolve_batch( array $texts, string $source_lang, string $target_lang, string $context = 'general' ): array {
		$hits           = array();
		$pending_hashes = array();
		$hash_to_keys   = array();

		// Nivel 1: Memoria local + Object Cache (Redis/Memcached).
		foreach ( $texts as $idx => $text ) {
			$hash    = TranslationRepository::hash_source( $text, $context );
			$l1_key  = $this->build_l1_key( $hash, $source_lang, $target_lang, $context );

			if ( isset( $this->memory_cache[ $l1_key ] ) ) {
				$hits[ $idx ] = $this->memory_cache[ $l1_key ];
				continue;
			}

			$found = false;
			$val   = wp_cache_get( $l1_key, self::OBJECT_CACHE_GROUP, false, $found );
			if ( $found && is_string( $val ) ) {
				$this->memory_cache[ $l1_key ] = $val;
				$hits[ $idx ]                  = $val;
				continue;
			}

			$pending_hashes[ $hash ] = true;
			$hash_to_keys[ $hash ][] = $idx;
		}

		// Nivel 2: Una sola consulta SQL preparada para todos los misses de Nivel 1.
		$misses = array();
		if ( ! empty( $pending_hashes ) ) {
			$db_rows = $this->repository->get_many_by_hashes(
				array_keys( $pending_hashes ),
				$source_lang,
				$target_lang,
				$context
			);

			foreach ( $hash_to_keys as $hash => $indices ) {
				if ( isset( $db_rows[ $hash ] ) ) {
					$translated = $db_rows[ $hash ]['translated_text'];
					$l1_key     = $this->build_l1_key( $hash, $source_lang, $target_lang, $context );

					$this->memory_cache[ $l1_key ] = $translated;
					wp_cache_set( $l1_key, $translated, self::OBJECT_CACHE_GROUP, self::L1_TTL );

					foreach ( $indices as $idx ) {
						$hits[ $idx ] = $translated;
					}
				} else {
					foreach ( $indices as $idx ) {
						$misses[ $idx ] = $texts[ $idx ];
					}
				}
			}
		}

		return array(
			'hits'   => $hits,
			'misses' => $misses,
		);
	}

	/**
	 * Almacena un lote recién traducido en Nivel 1 y Nivel 2.
	 *
	 * @param array<int, string> $originals    Textos originales indexados.
	 * @param array<int, string> $translations Textos traducidos correspondientes.
	 * @param string             $source_lang  Idioma origen.
	 * @param string             $target_lang  Idioma destino.
	 * @param string             $engine       Identificador del motor.
	 * @param string             $context      Contexto semántico.
	 * @return void
	 */
	public function store_batch(
		array $originals,
		array $translations,
		string $source_lang,
		string $target_lang,
		string $engine,
		string $context = 'general'
	): void {
		foreach ( $originals as $idx => $source_text ) {
			if ( ! isset( $translations[ $idx ] ) ) {
				continue;
			}

			$translated = $translations[ $idx ];
			$this->repository->upsert_auto( $source_text, $translated, $source_lang, $target_lang, $engine, $context );

			$hash   = TranslationRepository::hash_source( $source_text, $context );
			$l1_key = $this->build_l1_key( $hash, $source_lang, $target_lang, $context );

			$this->memory_cache[ $l1_key ] = $translated;
			wp_cache_set( $l1_key, $translated, self::OBJECT_CACHE_GROUP, self::L1_TTL );
		}
	}

	/**
	 * Nivel 3: Recupera un fragmento HTML completo pre-generado y vigente.
	 *
	 * @param string $fragment_hash SHA-256 del HTML original.
	 * @param string $target_lang   Idioma destino.
	 * @return string|null
	 */
	public function get_html_fragment( string $fragment_hash, string $target_lang ): ?string {
		global $wpdb;

		$table = Schema::table( 'html_cache' );
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$html = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT html_fragment
				 FROM {$table}
				 WHERE fragment_hash = %s
				   AND target_lang = %s
				   AND expires_at > %s
				 LIMIT 1",
				$fragment_hash,
				sanitize_key( $target_lang ),
				$now
			)
		);

		return is_string( $html ) && '' !== $html ? $html : null;
	}

	/**
	 * Nivel 3: Guarda un fragmento HTML traducido con expiración controlada.
	 *
	 * @param string $fragment_hash SHA-256 del HTML original.
	 * @param string $url           URL actual para invalidación dirigida.
	 * @param string $target_lang   Idioma destino.
	 * @param string $html          HTML traducido final.
	 * @param int    $ttl_seconds   Duración en segundos.
	 * @return bool
	 */
	public function set_html_fragment(
		string $fragment_hash,
		string $url,
		string $target_lang,
		string $html,
		int $ttl_seconds = 86400
	): bool {
		global $wpdb;

		$table      = Schema::table( 'html_cache' );
		$url_hash   = hash( 'sha256', $url );
		$expires_at = gmdate( 'Y-m-d H:i:s', time() + max( 300, $ttl_seconds ) );
		$now        = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$res = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table}
					(fragment_hash, url_hash, target_lang, html_fragment, expires_at, created_at)
				 VALUES
					(%s, %s, %s, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE
					html_fragment = VALUES(html_fragment),
					expires_at = VALUES(expires_at)",
				$fragment_hash,
				$url_hash,
				sanitize_key( $target_lang ),
				$html,
				$expires_at,
				$now
			)
		);

		return false !== $res;
	}

	/**
	 * Purga los fragmentos HTML expirados (invocado por WP-Cron diariamente).
	 *
	 * @return int Número de filas eliminadas.
	 */
	public function purge_expired_html(): int {
		global $wpdb;

		$table = Schema::table( 'html_cache' );
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table} WHERE expires_at <= %s", $now )
		);

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Vacía toda la caché HTML de Nivel 3, memoria local y (opcionalmente) traducciones no bloqueadas en Nivel 2.
	 *
	 * @param string|null $target_lang       Opcional: purgar solo un idioma.
	 * @param bool        $include_level2    True para purgar también traducciones automáticas en MySQL.
	 * @return void
	 */
	public function flush_html_cache( ?string $target_lang = null, bool $include_level2 = false ): void {
		global $wpdb;

		$table              = Schema::table( 'html_cache' );
		$trans_table        = Schema::table( 'translations' );
		$this->memory_cache = array();

		if ( null !== $target_lang && '' !== $target_lang ) {
			$clean_lang = sanitize_key( $target_lang );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $table, array( 'target_lang' => $clean_lang ), array( '%s' ) );

			if ( $include_level2 ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare( "DELETE FROM {$trans_table} WHERE target_lang = %s AND is_locked = 0", $clean_lang )
				);
			}
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "TRUNCATE TABLE {$table}" );

		if ( $include_level2 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( "DELETE FROM {$trans_table} WHERE is_locked = 0" );
		}
	}

	/**
	 * Construye una clave única y segura para Nivel 1 (RAM + Object Cache).
	 *
	 * @param string $hash        Hash SHA-256.
	 * @param string $source_lang Idioma origen.
	 * @param string $target_lang Idioma destino.
	 * @param string $context     Contexto.
	 * @return string
	 */
	private function build_l1_key( string $hash, string $source_lang, string $target_lang, string $context ): string {
		return sprintf( '%s:%s:%s:%s', $source_lang, $target_lang, sanitize_key( $context ), $hash );
	}
}
