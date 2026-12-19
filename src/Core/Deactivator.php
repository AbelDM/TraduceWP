<?php
/**
 * Rutina de desactivación de TraduceWP.
 *
 * @package TraduceWP\Core
 */

declare(strict_types=1);

namespace TraduceWP\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Deactivator
 *
 * Limpia tareas programadas y reglas de reescritura sin destruir datos del usuario.
 */
final class Deactivator {

	/**
	 * Desactiva el plugin en sitio único o en toda la red Multisite.
	 *
	 * @param bool $network_wide True si se desactiva en toda la red Multisite.
	 * @return void
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_single_site();
				restore_current_blog();
			}

			return;
		}

		self::deactivate_single_site();
	}

	/**
	 * Limpia cron jobs, transients temporales y reglas de reescritura en un sitio.
	 *
	 * @return void
	 */
	private static function deactivate_single_site(): void {
		wp_clear_scheduled_hook( Activator::CRON_CLEANUP_HOOK );
		delete_transient( 'twp_update_manifest_cache' );
		delete_option( 'twp_flush_rewrite_rules' );
		flush_rewrite_rules( false );
	}
}
