<?php
/**
 * Plugin Name:       TraduceWP
 * Plugin URI:        https://github.com/AbelDM/TraduceWP
 * Description:       Traducción neuronal y contextual con LLMs (DeepL, Google, OpenAI, Claude, Gemini), caché de 3 niveles, SEO internacional nativo y editor visual en tiempo real.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            AbelDM
 * Author URI:        https://github.com/AbelDM
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       traducewp
 * Domain Path:       /languages
 * Update URI:        https://github.com/AbelDM/wp-plugins-updates
 *
 * @package TraduceWP
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Constantes globales del plugin.
 */
define( 'TWP_VERSION', '1.0.0' );
define( 'TWP_DB_VERSION', '1.0.0' );
define( 'TWP_PLUGIN_FILE', __FILE__ );
define( 'TWP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TWP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TWP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'TWP_MIN_PHP_VERSION', '8.2' );
define( 'TWP_MIN_WP_VERSION', '6.5' );
define( 'TWP_UPDATE_MANIFEST_URL', 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/plugins/traducewp.json' );

/**
 * Verificación temprana de requisitos mínimos antes de cargar clases PHP 8.2+.
 *
 * @return bool True si el entorno cumple los requisitos mínimos.
 */
function twp_check_requirements(): bool {
	global $wp_version;

	$php_ok = version_compare( PHP_VERSION, TWP_MIN_PHP_VERSION, '>=' );
	$wp_ok  = version_compare( (string) $wp_version, TWP_MIN_WP_VERSION, '>=' );

	if ( $php_ok && $wp_ok ) {
		return true;
	}

	add_action(
		'admin_notices',
		static function () use ( $php_ok, $wp_ok ): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			$messages = array();

			if ( ! $php_ok ) {
				$messages[] = sprintf(
					/* translators: 1: Required PHP version, 2: Current PHP version. */
					esc_html__( 'TraduceWP requiere PHP %1$s o superior. Versión actual detectada: %2$s.', 'traducewp' ),
					esc_html( TWP_MIN_PHP_VERSION ),
					esc_html( PHP_VERSION )
				);
			}

			if ( ! $wp_ok ) {
				global $wp_version;
				$messages[] = sprintf(
					/* translators: 1: Required WordPress version, 2: Current WordPress version. */
					esc_html__( 'TraduceWP requiere WordPress %1$s o superior. Versión actual detectada: %2$s.', 'traducewp' ),
					esc_html( TWP_MIN_WP_VERSION ),
					esc_html( (string) $wp_version )
				);
			}

			printf(
				'<div class="notice notice-error"><p><strong>%s</strong></p><ul><li>%s</li></ul></div>',
				esc_html__( 'TraduceWP no puede inicializarse:', 'traducewp' ),
				implode( '</li><li>', $messages )
			);
		}
	);

	return false;
}

if ( ! twp_check_requirements() ) {
	return;
}

/**
 * Carga del autoloader PSR-4 (Composer con respaldo nativo SPL para instalaciones ZIP sin vendor/).
 */
$twp_composer_autoload = TWP_PLUGIN_DIR . 'vendor/autoload.php';

if ( is_readable( $twp_composer_autoload ) ) {
	require_once $twp_composer_autoload;
} else {
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix   = 'TraduceWP\\';
			$base_dir = TWP_PLUGIN_DIR . 'src/';

			$len = strlen( $prefix );
			if ( 0 !== strncmp( $prefix, $class_name, $len ) ) {
				return;
			}

			$relative_class = substr( $class_name, $len );
			$file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

/**
 * Hooks del ciclo de vida del plugin (activación y desactivación).
 */
register_activation_hook(
	TWP_PLUGIN_FILE,
	static function ( bool $network_wide = false ): void {
		\TraduceWP\Core\Activator::activate( $network_wide );
	}
);

register_deactivation_hook(
	TWP_PLUGIN_FILE,
	static function ( bool $network_wide = false ): void {
		\TraduceWP\Core\Deactivator::deactivate( $network_wide );
	}
);

/**
 * Inicialización del núcleo del plugin y del sistema de actualizaciones automáticas.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain(
			'traducewp',
			false,
			dirname( TWP_PLUGIN_BASENAME ) . '/languages'
		);

		// Verificar actualizaciones de esquema de base de datos en caliente.
		\TraduceWP\Database\Schema::maybe_upgrade();

		// Registrar sistema de actualizaciones automáticas desde wp-plugins-updates.
		if ( class_exists( \TraduceWP\Updater\UpdateChecker::class ) ) {
			( new \TraduceWP\Updater\UpdateChecker(
				TWP_PLUGIN_BASENAME,
				TWP_VERSION,
				TWP_UPDATE_MANIFEST_URL
			) )->register();
		}

		// Inicializar el contenedor principal cuando la clase Plugin esté disponible.
		if ( class_exists( \TraduceWP\Core\Plugin::class ) ) {
			\TraduceWP\Core\Plugin::get_instance()->boot();
		}
	},
	5
);
