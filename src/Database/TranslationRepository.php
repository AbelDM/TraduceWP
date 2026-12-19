<?php
/**
 * Repositorio SQL seguro para la tabla wp_twp_translations (Caché Nivel 2 y Live Edit).
 *
 * @package TraduceWP\Database
 */

declare(strict_types=1);

namespace TraduceWP\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class TranslationRepository
 */
final class TranslationRepository {

	/**
	 * Calcula el hash SHA-256 normalizado de una cadena origen y su contexto.
	 *
	 * @param string $source_text Texto origen.
	 * @param string $context     Contexto semántico.
	 * @return string Hash hexadecimal de 64 caracteres.
	 */
	public static function hash_source( string $source_text, string $context = 'general' ): string {
		return hash( 'sha256', trim( $source_text ) . '|' . sanitize_key( $context ) );
	}

	/**
	 * Obtiene múltiples traducciones en una sola consulta SQL preparada.
	 *
	 * @param string[] $hashes      Lista de hashes SHA-256.
	 * @param string   $source_lang Idioma origen.
	 * @param string   $target_lang Idioma destino.
	 * @param string   $context     Contexto semántico.
	 * @return array<string, array{id: int, translated_text: string, is_locked: bool, engine: string}>
	 */
	public function get_many_by_hashes( array $hashes, string $source_lang, string $target_lang, string $context = 'general' ): array {
		global $wpdb;

		$hashes = array_values( array_unique( array_filter( $hashes ) ) );
		if ( empty( $hashes ) ) {
			return array();
		}

		$table        = Schema::table( 'translations' );
		$placeholders = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );

		$params = array_merge(
			array( $source_lang, $target_lang, sanitize_key( $context ) ),
			$hashes
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, source_hash, translated_text, is_locked, engine
				 FROM {$table}
				 WHERE source_lang = %s
				   AND target_lang = %s
				   AND context = %s
				   AND source_hash IN ({$placeholders})",
				...$params
			),
			ARRAY_A
		);

		$map = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$map[ (string) $row['source_hash'] ] = array(
					'id'              => (int) $row['id'],
					'translated_text' => (string) $row['translated_text'],
					'is_locked'       => (bool) $row['is_locked'],
					'engine'          => (string) $row['engine'],
				);
			}
		}

		return $map;
	}

	/**
	 * Guarda o actualiza una traducción automática respetando registros bloqueados (is_locked = 1).
	 *
	 * @param string $source_text     Texto origen.
	 * @param string $translated_text Texto traducido.
	 * @param string $source_lang     Idioma origen.
	 * @param string $target_lang     Idioma destino.
	 * @param string $engine          Identificador del motor.
	 * @param string $context         Contexto semántico.
	 * @return bool
	 */
	public function upsert_auto(
		string $source_text,
		string $translated_text,
		string $source_lang,
		string $target_lang,
		string $engine,
		string $context = 'general'
	): bool {
		global $wpdb;

		$table = Schema::table( 'translations' );
		$ctx   = sanitize_key( $context );
		$hash  = self::hash_source( $source_text, $ctx );
		$now   = current_time( 'mysql', true );

		// Si ya existe y está bloqueada (is_locked = 1), el motor NO la sobrescribe.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table}
					(source_hash, source_lang, target_lang, context, source_text, translated_text, engine, status, is_locked, hit_count, last_accessed_at, created_at, updated_at)
				 VALUES
					(%s, %s, %s, %s, %s, %s, %s, 1, 0, 1, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE
					translated_text = IF(is_locked = 1, translated_text, VALUES(translated_text)),
					engine = IF(is_locked = 1, engine, VALUES(engine)),
					hit_count = hit_count + 1,
					last_accessed_at = VALUES(last_accessed_at),
					updated_at = IF(is_locked = 1, updated_at, VALUES(updated_at))",
				$hash,
				$source_lang,
				$target_lang,
				$ctx,
				$source_text,
				$translated_text,
				sanitize_key( $engine ),
				$now,
				$now,
				$now
			)
		);

		return false !== $result;
	}

	/**
	 * Guarda una edición manual desde Live Edit y opcionalmente la bloquea (lock).
	 *
	 * @param string $source_hash     Hash SHA-256 de la cadena original.
	 * @param string $source_text     Texto original.
	 * @param string $translated_text Traducción corregida manualmente.
	 * @param string $source_lang     Idioma origen.
	 * @param string $target_lang     Idioma destino.
	 * @param string $context         Contexto semántico.
	 * @param bool   $lock            True para bloquear contra sobrescrituras automáticas.
	 * @return bool
	 */
	public function save_manual_override(
		string $source_hash,
		string $source_text,
		string $translated_text,
		string $source_lang,
		string $target_lang,
		string $context = 'general',
		bool $lock = true
	): bool {
		global $wpdb;

		$table  = Schema::table( 'translations' );
		$ctx    = sanitize_key( $context );
		$now    = current_time( 'mysql', true );
		$locked = $lock ? 1 : 0;
		$status = $lock ? 3 : 2;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table}
					(source_hash, source_lang, target_lang, context, source_text, translated_text, engine, status, is_locked, hit_count, last_accessed_at, created_at, updated_at)
				 VALUES
					(%s, %s, %s, %s, %s, %s, 'manual', %d, %d, 1, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE
					translated_text = VALUES(translated_text),
					engine = 'manual',
					status = VALUES(status),
					is_locked = VALUES(is_locked),
					updated_at = VALUES(updated_at)",
				$source_hash,
				$source_lang,
				$target_lang,
				$ctx,
				$source_text,
				$translated_text,
				$status,
				$locked,
				$now,
				$now,
				$now
			)
		);

		return false !== $result;
	}

	/**
	 * Devuelve estadísticas agregadas de la caché Nivel 2 para el dashboard.
	 *
	 * @return array{total: int, locked: int, by_lang: array<string, int>}
	 */
	public function get_stats(): array {
		global $wpdb;

		$table = Schema::table( 'translations' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$summary = $wpdb->get_row(
			"SELECT COUNT(*) AS total, COALESCE(SUM(is_locked), 0) AS locked FROM {$table}",
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lang_rows = $wpdb->get_results(
			"SELECT target_lang, COUNT(*) AS cnt FROM {$table} GROUP BY target_lang",
			ARRAY_A
		);

		$by_lang = array();
		if ( is_array( $lang_rows ) ) {
			foreach ( $lang_rows as $row ) {
				$by_lang[ (string) $row['target_lang'] ] = (int) $row['cnt'];
			}
		}

		return array(
			'total'   => (int) ( $summary['total'] ?? 0 ),
			'locked'  => (int) ( $summary['locked'] ?? 0 ),
			'by_lang' => $by_lang,
		);
	}
}
