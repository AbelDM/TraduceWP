<?php
/**
 * Gestor del esquema de base de datos de TraduceWP.
 *
 * Crea y actualiza las tablas personalizadas mediante dbDelta con índices
 * optimizados para búsquedas en milisegundos, soporte Multisite y limpieza.
 *
 * @package TraduceWP\Database
 */

declare(strict_types=1);

namespace TraduceWP\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class Schema
 *
 * Administra la creación, migración y eliminación de las tablas `twp_*`.
 */
final class Schema {

	/**
	 * Nombre de la opción que almacena la versión actual del esquema.
	 */
	public const OPTION_DB_VERSION = 'twp_db_version';

	/**
	 * Devuelve el mapa completo de nombres de tabla con el prefijo de WordPress actual.
	 *
	 * @return array<string, string>
	 */
	public static function get_tables(): array {
		global $wpdb;

		return array(
			'translations' => $wpdb->prefix . 'twp_translations',
			'slugs'        => $wpdb->prefix . 'twp_slugs',
			'glossary'     => $wpdb->prefix . 'twp_glossary',
			'media'        => $wpdb->prefix . 'twp_media_translations',
			'html_cache'   => $wpdb->prefix . 'twp_html_cache',
		);
	}

	/**
	 * Devuelve el nombre completo de una tabla específica.
	 *
	 * @param string $key Clave de tabla: translations, slugs, glossary, media, html_cache.
	 * @return string
	 *
	 * @throws \InvalidArgumentException Si la clave de tabla no existe.
	 */
	public static function table( string $key ): string {
		$tables = self::get_tables();

		if ( ! isset( $tables[ $key ] ) ) {
			throw new \InvalidArgumentException(
				sprintf( 'Tabla de TraduceWP desconocida: %s', esc_html( $key ) )
			);
		}

		return $tables[ $key ];
	}

	/**
	 * Ejecuta la instalación o actualización del esquema si la versión almacenada difiere.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$installed_version = (string) get_option( self::OPTION_DB_VERSION, '0.0.0' );

		if ( version_compare( $installed_version, TWP_DB_VERSION, '<' ) ) {
			self::install();

			// Al actualizar a 1.4.0+, limpiar caché automática previa para regenerar traducciones completas.
			if ( version_compare( $installed_version, '1.4.0', '<' ) ) {
				global $wpdb;
				$trans_table = self::table( 'translations' );
				$html_table  = self::table( 'html_cache' );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( "DELETE FROM {$trans_table} WHERE is_locked = 0" );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( "TRUNCATE TABLE {$html_table}" );
			}
		}
	}

	/**
	 * Crea o actualiza todas las tablas personalizadas usando dbDelta().
	 *
	 * @return array<string, string> Resultado devuelto por dbDelta().
	 */
	public static function install(): array {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$tables          = self::get_tables();

		$sql = self::build_schema_sql( $tables, $charset_collate );

		$results = dbDelta( $sql );

		update_option( self::OPTION_DB_VERSION, TWP_DB_VERSION, true );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Elimina todas las tablas personalizadas del sitio actual.
	 *
	 * Solo debe invocarse desde uninstall.php cuando el usuario autoriza el borrado completo.
	 *
	 * @return void
	 */
	public static function drop_all(): void {
		global $wpdb;

		foreach ( self::get_tables() as $table_name ) {
			// Los nombres de tabla provienen de una lista blanca interna + $wpdb->prefix.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "DROP TABLE IF EXISTS `{$table_name}`" );
		}

		delete_option( self::OPTION_DB_VERSION );
	}

	/**
	 * Construye las sentencias SQL compatibles con las reglas estrictas de dbDelta().
	 *
	 * Reglas aplicadas para dbDelta():
	 * - Cada campo en su propia línea.
	 * - Exactamente dos espacios después de PRIMARY KEY.
	 * - Uso de KEY en lugar de INDEX.
	 * - Sin comillas invertidas en nombres de columna ni comas finales.
	 *
	 * @param array<string, string> $tables          Mapa de tablas con prefijo.
	 * @param string                $charset_collate Charset y collation de WordPress.
	 * @return string
	 */
	private static function build_schema_sql( array $tables, string $charset_collate ): string {
		$translations = $tables['translations'];
		$slugs        = $tables['slugs'];
		$glossary     = $tables['glossary'];
		$media        = $tables['media'];
		$html_cache   = $tables['html_cache'];

		$queries = array();

		// Nivel 2 de caché: traducciones persistentes, bloqueos Live Edit y métricas de uso.
		$queries[] = "CREATE TABLE {$translations} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_hash CHAR(64) NOT NULL,
			source_lang VARCHAR(10) NOT NULL,
			target_lang VARCHAR(10) NOT NULL,
			context VARCHAR(64) NOT NULL DEFAULT 'general',
			source_text LONGTEXT NOT NULL,
			translated_text LONGTEXT NOT NULL,
			engine VARCHAR(32) NOT NULL DEFAULT 'manual',
			status TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
			is_locked TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			hit_count BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			last_accessed_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY idx_hash_lang_ctx (source_hash, source_lang, target_lang, context),
			KEY idx_target_lang_status (target_lang, status),
			KEY idx_is_locked (is_locked),
			KEY idx_last_accessed (last_accessed_at)
		) {$charset_collate};";

		// Slugs traducidos para posts, páginas, productos WooCommerce y taxonomías.
		$queries[] = "CREATE TABLE {$slugs} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			object_id BIGINT(20) UNSIGNED NOT NULL,
			object_type VARCHAR(32) NOT NULL DEFAULT 'post',
			source_lang VARCHAR(10) NOT NULL,
			target_lang VARCHAR(10) NOT NULL,
			original_slug VARCHAR(200) NOT NULL,
			translated_slug VARCHAR(200) NOT NULL,
			is_locked TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY idx_obj_lang (object_id, object_type, target_lang),
			UNIQUE KEY idx_lang_trans_slug (target_lang, translated_slug(191)),
			KEY idx_orig_slug (original_slug(191))
		) {$charset_collate};";

		// Glosario personalizado y reglas de exclusión (marcas, SKUs, términos forzados).
		$queries[] = "CREATE TABLE {$glossary} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_term VARCHAR(255) NOT NULL,
			target_term VARCHAR(255) NOT NULL DEFAULT '',
			source_lang VARCHAR(10) NOT NULL DEFAULT '*',
			target_lang VARCHAR(10) NOT NULL DEFAULT '*',
			rule_type VARCHAR(20) NOT NULL DEFAULT 'replace',
			case_sensitive TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			is_active TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_langs_active (source_lang, target_lang, is_active),
			KEY idx_rule_type (rule_type)
		) {$charset_collate};";

		// Reemplazo de medios/imágenes y textos alternativos (alt) por idioma.
		$queries[] = "CREATE TABLE {$media} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			original_attachment_id BIGINT(20) UNSIGNED NOT NULL,
			target_lang VARCHAR(10) NOT NULL,
			translated_attachment_id BIGINT(20) UNSIGNED NOT NULL,
			translated_alt TEXT NULL,
			translated_title VARCHAR(255) NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY idx_attachment_lang (original_attachment_id, target_lang)
		) {$charset_collate};";

		// Nivel 3 de caché: fragmentos HTML pre-generados para evitar llamadas redundantes a APIs.
		$queries[] = "CREATE TABLE {$html_cache} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			fragment_hash CHAR(64) NOT NULL,
			url_hash CHAR(64) NOT NULL,
			target_lang VARCHAR(10) NOT NULL,
			html_fragment LONGTEXT NOT NULL,
			expires_at DATETIME NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY idx_frag_lang (fragment_hash, target_lang),
			KEY idx_url_lang (url_hash, target_lang),
			KEY idx_expires_at (expires_at)
		) {$charset_collate};";

		return implode( "\n", $queries );
	}
}
