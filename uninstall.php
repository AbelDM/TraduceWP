<?php
/**
 * Rutina de desinstalación limpia de TraduceWP.
 *
 * Solo elimina tablas y opciones si el administrador activó explícitamente
 * la opción `delete_data_on_uninstall`.
 *
 * @package TraduceWP
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Database/Schema.php';

/**
 * Ejecuta la limpieza en un sitio individual.
 *
 * @return void
 */
function twp_uninstall_single_site(): void {
	$settings = get_option( 'twp_settings', array() );
	$should_delete = is_array( $settings ) && ! empty( $settings['delete_data_on_uninstall'] );

	if ( ! $should_delete ) {
		return;
	}

	\TraduceWP\Database\Schema::drop_all();

	$options_to_delete = array(
		'twp_settings',
		'twp_encrypted_api_keys',
		'twp_db_version',
		'twp_flush_rewrite_rules',
	);

	foreach ( $options_to_delete as $option_name ) {
		delete_option( $option_name );
	}

	delete_transient( 'twp_update_manifest_cache' );
	wp_clear_scheduled_hook( 'twp_purge_expired_html_cache' );
}

if ( is_multisite() ) {
	$twp_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $twp_site_ids as $twp_site_id ) {
		switch_to_blog( (int) $twp_site_id );
		twp_uninstall_single_site();
		restore_current_blog();
	}
} else {
	twp_uninstall_single_site();
}
