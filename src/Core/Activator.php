<?php
/**
 * Rutina de activación de TraduceWP.
 *
 * @package TraduceWP\Core
 */

declare(strict_types=1);

namespace TraduceWP\Core;

use TraduceWP\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 *
 * Ejecuta la instalación inicial del esquema, opciones por defecto y tareas cron.
 */
final class Activator {

	/**
	 * Hook de WP-Cron para la purga periódica de fragmentos HTML expirados.
	 */
	public const CRON_CLEANUP_HOOK = 'twp_purge_expired_html_cache';

	/**
	 * Activa el plugin en sitio único o en toda la red Multisite.
	 *
	 * @param bool $network_wide True si se activa para toda la red Multisite.
	 * @return void
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_single_site();
				restore_current_blog();
			}

			return;
		}

		self::activate_single_site();
	}

	/**
	 * Inicializa tablas, configuración base, cron y marca el refresco de reglas rewrite.
	 *
	 * @return void
	 */
	private static function activate_single_site(): void {
		Schema::install();
		self::seed_default_options();
		self::schedule_cron_jobs();

		// Marcar para que RewriteManager ejecute flush_rewrite_rules() tras registrar las reglas.
		update_option( 'twp_flush_rewrite_rules', '1', false );
	}

	/**
	 * Inserta opciones iniciales seguras sin sobrescribir configuraciones existentes.
	 *
	 * @return void
	 */
	private static function seed_default_options(): void {
		$default_locale = substr( (string) get_locale(), 0, 2 );
		$source_lang    = preg_match( '/^[a-z]{2}$/', $default_locale ) ? $default_locale : 'es';

		$defaults = array(
			'source_lang'              => $source_lang,
			'target_langs'             => array( 'en', 'fr', 'pt' ),
			'translation_mode'         => 'instant',
			'flag_variants'            => array(
				'es' => 'pe',
				'en' => 'us',
				'pt' => 'br',
				'fr' => 'fr',
				'de' => 'de',
			),
			'url_structure'            => 'subdirectory', // subdirectory | subdomain | domain.
			'domain_map'               => array(),
			'default_engine'           => 'opensource',
			'libretranslate_url'       => '',
			'tone'                     => 'neutral', // formal | informal | technical | commercial | neutral.
			'browser_detect'           => true,
			'browser_detect_mode'      => 'banner', // banner | redirect | off.
			'excluded_selectors'       => array( '.notranslate', 'code', 'pre', 'script', 'style' ),
			'excluded_paths'           => array( '/wp-admin/', '/wp-login.php', '/wp-json/' ),
			'translate_slugs'          => true,
			'translate_seo_meta'       => true,
			'translate_woocommerce'    => true,
			'enable_html_cache'        => true,
			'html_cache_ttl'           => 86400, // 24 horas.
			'rate_limit_rpm'           => 120,
			'delete_data_on_uninstall' => false,
		);

		if ( false === get_option( 'twp_settings', false ) ) {
			add_option( 'twp_settings', $defaults, '', true );
		}
	}

	/**
	 * Programa la tarea cron diaria para limpiar el caché HTML de Nivel 3 expirado.
	 *
	 * @return void
	 */
	private static function schedule_cron_jobs(): void {
		if ( ! wp_next_scheduled( self::CRON_CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_CLEANUP_HOOK );
		}
	}
}
