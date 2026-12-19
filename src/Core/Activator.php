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
	 * Inicializa tablas, configuración base y cron.
	 *
	 * @return void
	 */
	private static function activate_single_site(): void {
		Schema::install();
		self::seed_default_options();
		self::schedule_cron_jobs();
	}

	/**
	 * Inserta opciones iniciales seguras sin sobrescribir configuraciones existentes.
	 *
	 * @return void
	 */
	private static function seed_default_options(): void {
		$default_locale = substr( (string) get_locale(), 0, 2 );
		$source_lang    = preg_match( '/^[a-z]{2}$/', $default_locale ) ? $default_locale : 'es';

		$defaults                = Settings::defaults();
		$defaults['source_lang'] = $source_lang;

		if ( false === get_option( Settings::OPTION_NAME, false ) ) {
			add_option( Settings::OPTION_NAME, $defaults, '', true );
		}
	}

	/**
	 * Programa la tarea cron diaria para limpiar la caché expirada.
	 *
	 * @return void
	 */
	private static function schedule_cron_jobs(): void {
		if ( ! wp_next_scheduled( self::CRON_CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_CLEANUP_HOOK );
		}
	}
}
