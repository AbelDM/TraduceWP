<?php
/**
 * Página de administración moderna en React / WordPress Components.
 *
 * Incluye ícono personalizado SVG en el menú lateral y cabecera de TraduceWP.
 *
 * @package TraduceWP\Admin
 */

declare(strict_types=1);

namespace TraduceWP\Admin;

use TraduceWP\Core\Settings;
use TraduceWP\Frontend\SwitcherRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Class AdminPage
 */
final class AdminPage {

	/**
	 * Slug de la página en WP Admin.
	 */
	public const MENU_SLUG = 'traducewp';

	/**
	 * Configuración.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Instancia de Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registra el menú de administración y la carga condicional de scripts React.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . TWP_PLUGIN_BASENAME, array( $this, 'add_settings_link' ) );
	}

	/**
	 * Añade el menú principal de TraduceWP con ícono SVG personalizado.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$menu_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><circle cx="10" cy="11" r="7" stroke="#a7aaad" stroke-width="1.8"/><ellipse cx="10" cy="11" rx="3.2" ry="7" stroke="#a7aaad" stroke-width="1.4"/><line x1="3" y1="11" x2="17" y2="11" stroke="#a7aaad" stroke-width="1.4"/><rect x="13" y="12" width="9" height="9" rx="2.5" fill="#a7aaad"/><text x="17.5" y="18.6" text-anchor="middle" font-size="6.5" font-weight="700" fill="#1d2327">A</text></svg>';
		$icon_uri = 'data:image/svg+xml;base64,' . base64_encode( $menu_svg );

		add_menu_page(
			__( 'TraduceWP', 'traducewp' ),
			__( 'TraduceWP', 'traducewp' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			$icon_uri,
			65
		);
	}

	/**
	 * Añade un enlace directo a Ajustes en la lista de plugins.
	 *
	 * @param string[] $links Enlaces actuales.
	 * @return string[]
	 */
	public function add_settings_link( array $links ): array {
		$settings_url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $settings_url ),
				esc_html__( 'Ajustes', 'traducewp' )
			)
		);

		return $links;
	}

	/**
	 * Renderiza el contenedor raíz donde se monta la aplicación React.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para acceder a esta página.', 'traducewp' ) );
		}

		echo '<div class="wrap"><div id="traducewp-admin-root"></div></div>';
	}

	/**
	 * Encola los activos de administración únicamente en la página de TraduceWP.
	 *
	 * @param string $hook_suffix Sufijo del hook de la pantalla actual.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style(
			'twp-admin',
			TWP_PLUGIN_URL . 'assets/admin/styles/admin.css',
			array( 'wp-components' ),
			TWP_VERSION
		);

		$built_js    = TWP_PLUGIN_DIR . 'build/index.js';
		$built_asset = TWP_PLUGIN_DIR . 'build/index.asset.php';

		if ( is_readable( $built_js ) && is_readable( $built_asset ) ) {
			$asset_meta = require $built_asset;
			wp_enqueue_script(
				'twp-admin-app',
				TWP_PLUGIN_URL . 'build/index.js',
				is_array( $asset_meta['dependencies'] ?? null ) ? $asset_meta['dependencies'] : array( 'wp-element', 'wp-components', 'wp-api-fetch' ),
				(string) ( $asset_meta['version'] ?? TWP_VERSION ),
				true
			);
		} else {
			wp_enqueue_script(
				'twp-admin-app',
				TWP_PLUGIN_URL . 'assets/admin/admin-app.js',
				array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
				TWP_VERSION,
				true
			);
		}

		wp_localize_script(
			'twp-admin-app',
			'twpAdminData',
			array(
				'version'     => TWP_VERSION,
				'iconUrl'     => esc_url_raw( TWP_PLUGIN_URL . 'assets/images/plugin-icon.svg' ),
				'restRoot'    => esc_url_raw( rest_url( 'traducewp/v1' ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'languages'   => SwitcherRenderer::LANGUAGE_NAMES,
				'flagOptions' => SwitcherRenderer::FLAG_VARIANT_OPTIONS,
				'homeUrl'     => esc_url_raw( home_url( '/' ) ),
				'settings'    => $this->settings->all(),
			)
		);
	}
}
