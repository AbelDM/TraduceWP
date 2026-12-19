<?php
/**
 * Repositorio SQL seguro para el glosario y reglas de exclusión (wp_twp_glossary).
 *
 * @package TraduceWP\Database
 */

declare(strict_types=1);

namespace TraduceWP\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class GlossaryRepository
 */
final class GlossaryRepository {

	/**
	 * Obtiene las reglas activas aplicables a un par de idiomas.
	 *
	 * @param string $source_lang Idioma origen.
	 * @param string $target_lang Idioma destino.
	 * @return array<int, array{id: int, source: string, target: string, rule_type: string, case_sensitive: bool}>
	 */
	public function get_active_rules( string $source_lang, string $target_lang ): array {
		global $wpdb;

		$table = Schema::table( 'glossary' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, source_term, target_term, rule_type, case_sensitive
				 FROM {$table}
				 WHERE is_active = 1
				   AND (source_lang = %s OR source_lang = '*')
				   AND (target_lang = %s OR target_lang = '*')
				 ORDER BY CHAR_LENGTH(source_term) DESC",
				$source_lang,
				$target_lang
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map(
			static fn( array $row ): array => array(
				'id'             => (int) $row['id'],
				'source'         => (string) $row['source_term'],
				'target'         => (string) $row['target_term'],
				'rule_type'      => (string) $row['rule_type'],
				'case_sensitive' => (bool) $row['case_sensitive'],
			),
			$rows
		);
	}

	/**
	 * Lista todas las reglas del glosario para el panel de administración.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_all(): array {
		global $wpdb;

		$table = Schema::table( 'glossary' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			"SELECT id, source_term, target_term, source_lang, target_lang, rule_type, case_sensitive, is_active
			 FROM {$table}
			 ORDER BY id DESC",
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Inserta una nueva regla de glosario o exclusión.
	 *
	 * @param array<string, mixed> $data Datos de la regla.
	 * @return int ID insertado o 0 si falla.
	 */
	public function create( array $data ): int {
		global $wpdb;

		$table     = Schema::table( 'glossary' );
		$rule_type = in_array( (string) ( $data['rule_type'] ?? '' ), array( 'replace', 'do_not_translate' ), true )
			? (string) $data['rule_type']
			: 'replace';

		$source_term = sanitize_text_field( (string) ( $data['source_term'] ?? '' ) );
		if ( '' === $source_term ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			array(
				'source_term'    => $source_term,
				'target_term'    => 'do_not_translate' === $rule_type ? '' : sanitize_text_field( (string) ( $data['target_term'] ?? '' ) ),
				'source_lang'    => sanitize_text_field( (string) ( $data['source_lang'] ?? '*' ) ),
				'target_lang'    => sanitize_text_field( (string) ( $data['target_lang'] ?? '*' ) ),
				'rule_type'      => $rule_type,
				'case_sensitive' => ! empty( $data['case_sensitive'] ) ? 1 : 0,
				'is_active'      => 1,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d' )
		);

		return false !== $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Elimina una regla del glosario por ID.
	 *
	 * @param int $id Identificador de la regla.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		global $wpdb;

		$table = Schema::table( 'glossary' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );

		return false !== $deleted && $deleted > 0;
	}
}
