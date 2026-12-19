<?php
/**
 * Repositorio SQL seguro para slugs traducidos (wp_twp_slugs).
 *
 * @package TraduceWP\Database
 */

declare(strict_types=1);

namespace TraduceWP\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class SlugRepository
 */
final class SlugRepository {

	/**
	 * Busca el slug traducido de un objeto (post, página, producto, término).
	 *
	 * @param int    $object_id   ID del objeto WordPress.
	 * @param string $object_type Tipo: post|term|archive|custom.
	 * @param string $target_lang Idioma destino.
	 * @return string|null
	 */
	public function get_translated_slug( int $object_id, string $object_type, string $target_lang ): ?string {
		global $wpdb;

		$table = Schema::table( 'slugs' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$slug = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT translated_slug
				 FROM {$table}
				 WHERE object_id = %d AND object_type = %s AND target_lang = %s
				 LIMIT 1",
				$object_id,
				sanitize_key( $object_type ),
				sanitize_key( $target_lang )
			)
		);

		return is_string( $slug ) && '' !== $slug ? $slug : null;
	}

	/**
	 * Resuelve el slug original a partir de un slug traducido entrante.
	 *
	 * @param string $translated_slug Slug recibido en la URL.
	 * @param string $target_lang     Idioma activo de la petición.
	 * @return array{object_id: int, object_type: string, original_slug: string}|null
	 */
	public function resolve_original_by_translated_slug( string $translated_slug, string $target_lang ): ?array {
		global $wpdb;

		$table = Schema::table( 'slugs' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT object_id, object_type, original_slug
				 FROM {$table}
				 WHERE target_lang = %s AND translated_slug = %s
				 LIMIT 1",
				sanitize_key( $target_lang ),
				sanitize_title( $translated_slug )
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		return array(
			'object_id'     => (int) $row['object_id'],
			'object_type'   => (string) $row['object_type'],
			'original_slug' => (string) $row['original_slug'],
		);
	}

	/**
	 * Guarda o actualiza un slug traducido respetando registros bloqueados.
	 *
	 * @param int    $object_id       ID del objeto.
	 * @param string $object_type     Tipo de objeto.
	 * @param string $source_lang     Idioma origen.
	 * @param string $target_lang     Idioma destino.
	 * @param string $original_slug   Slug original.
	 * @param string $translated_slug Slug traducido.
	 * @param bool   $lock            Bloquear edición manual.
	 * @return bool
	 */
	public function save_slug(
		int $object_id,
		string $object_type,
		string $source_lang,
		string $target_lang,
		string $original_slug,
		string $translated_slug,
		bool $lock = false
	): bool {
		global $wpdb;

		$table      = Schema::table( 'slugs' );
		$clean_orig = sanitize_title( $original_slug );
		$clean_dest = sanitize_title( $translated_slug );

		if ( '' === $clean_orig || '' === $clean_dest ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$res = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table}
					(object_id, object_type, source_lang, target_lang, original_slug, translated_slug, is_locked)
				 VALUES
					(%d, %s, %s, %s, %s, %s, %d)
				 ON DUPLICATE KEY UPDATE
					translated_slug = IF(is_locked = 1 AND %d = 0, translated_slug, VALUES(translated_slug)),
					is_locked = IF(%d = 1, 1, is_locked)",
				$object_id,
				sanitize_key( $object_type ),
				sanitize_key( $source_lang ),
				sanitize_key( $target_lang ),
				$clean_orig,
				$clean_dest,
				$lock ? 1 : 0,
				$lock ? 1 : 0,
				$lock ? 1 : 0
			)
		);

		return false !== $res;
	}
}
