<?php
/**
 * Repositorio SQL seguro para reemplazo de medios/imágenes por idioma.
 *
 * @package TraduceWP\Database
 */

declare(strict_types=1);

namespace TraduceWP\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class MediaRepository
 */
final class MediaRepository {

	/**
	 * Devuelve el mapa de URLs de medios reemplazados para un idioma destino.
	 *
	 * @param string $target_lang Idioma destino.
	 * @return array<string, array{url: string, alt: string}> Mapa [url_original => [url, alt]].
	 */
	public function get_url_replacements( string $target_lang ): array {
		global $wpdb;

		$table = Schema::table( 'media' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT original_attachment_id, translated_attachment_id, translated_alt
				 FROM {$table}
				 WHERE target_lang = %s",
				sanitize_key( $target_lang )
			),
			ARRAY_A
		);

		$map = array();
		if ( ! is_array( $rows ) ) {
			return $map;
		}

		foreach ( $rows as $row ) {
			$orig_url  = wp_get_attachment_url( (int) $row['original_attachment_id'] );
			$trans_url = wp_get_attachment_url( (int) $row['translated_attachment_id'] );

			if ( is_string( $orig_url ) && is_string( $trans_url ) ) {
				$map[ $orig_url ] = array(
					'url' => $trans_url,
					'alt' => (string) ( $row['translated_alt'] ?? '' ),
				);
			}
		}

		return $map;
	}
}
