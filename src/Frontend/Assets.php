<?php
/**
 * Carga condicional de activos ligeros en el frontend (Vanilla JS, sin jQuery, < 15 KB).
 *
 * También añade un acceso rápido al modo Live Edit en la barra de administración de WordPress.
 *
 * @package TraduceWP\Frontend
 */

declare(strict_types=1);

namespace TraduceWP\Frontend;

use TraduceWP\Core\Settings;
use TraduceWP\Processing\OutputBuffer;
use TraduceWP\Routing\LanguageDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Class Assets
 */
final class Assets {

	/**
	 * Configuración.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Detector de idioma.
	 *
	 * @var LanguageDetector
	 */
	private LanguageDetector $detector;

	/**
	 * Buffer de salida (para consultar estado Live Edit).
	 *
	 * @var OutputBuffer
	 */
	private OutputBuffer $output_buffer;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings      Configuración.
	 * @param LanguageDetector $detector      Detector de idioma.
	 * @param OutputBuffer     $output_buffer Buffer de salida.
	 */
	public function __construct(
		Settings $settings,
		LanguageDetector $detector,
		OutputBuffer $output_buffer
	) {
		$this->settings      = $settings;
		$this->detector      = $detector;
		$this->output_buffer = $output_buffer;
	}

	/**
	 * Registra los hooks de carga condicional y barra de administración.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ), 20 );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_live_edit_toggle' ), 95 );
	}

	/**
	 * Encola los estilos y scripts ligeros en el frontend solo si hay idiomas destino activos.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets(): void {
		if ( empty( $this->settings->get_target_langs() ) ) {
			return;
		}

		wp_enqueue_style(
			'twp-switcher',
			TWP_PLUGIN_URL . 'assets/frontend/css/switcher.css',
			array(),
			TWP_VERSION
		);

		wp_enqueue_script(
			'twp-switcher',
			TWP_PLUGIN_URL . 'assets/frontend/js/switcher.js',
			array(),
			TWP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'twp-switcher',
			'twpFrontend',
			array(
				'currentLang'   => $this->detector->get_current_lang(),
				'sourceLang'    => $this->settings->get_source_lang(),
				'targetLangs'   => $this->settings->get_target_langs(),
				'mode'          => (string) $this->settings->get( 'translation_mode', 'instant' ),
				'batchEndpoint' => esc_url_raw( rest_url( 'traducewp/v1/translate-batch' ) ),
			)
		);

		// Cargar el Editor Visual en Tiempo Real ÚNICAMENTE para administradores en modo Live Edit.
		if ( $this->output_buffer->is_live_edit_active() && $this->detector->is_translated_request() ) {
			wp_enqueue_style(
				'twp-live-edit',
				TWP_PLUGIN_URL . 'assets/frontend/css/live-edit.css',
				array(),
				TWP_VERSION
			);

			wp_enqueue_script(
				'twp-live-edit',
				TWP_PLUGIN_URL . 'assets/frontend/js/live-edit.js',
				array(),
				TWP_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);

			wp_localize_script(
				'twp-live-edit',
				'twpLiveEdit',
				array(
					'restUrl'     => esc_url_raw( rest_url( 'traducewp/v1/live-edit/save' ) ),
					'nonce'       => wp_create_nonce( 'wp_rest' ),
					'targetLang'  => $this->detector->get_current_lang(),
					'i18n'        => array(
						'title'       => __( 'Editar traducción (TraduceWP)', 'traducewp' ),
						'original'    => __( 'Texto original', 'traducewp' ),
						'translation' => __( 'Traducción', 'traducewp' ),
						'lock'        => __( 'Bloquear traducción (no sobrescribir automáticamente)', 'traducewp' ),
						'save'        => __( 'Guardar', 'traducewp' ),
						'cancel'      => __( 'Cancelar', 'traducewp' ),
						'saving'      => __( 'Guardando...', 'traducewp' ),
						'saved'       => __( 'Traducción guardada y bloqueada.', 'traducewp' ),
						'error'       => __( 'Error al guardar la traducción.', 'traducewp' ),
					),
				)
			);
		}
	}

	/**
	 * Agrega un botón en la barra superior de WordPress para activar/desactivar Live Edit.
	 *
	 * @param \WP_Admin_Bar $admin_bar Instancia de la barra de administración.
	 * @return void
	 */
	public function add_admin_bar_live_edit_toggle( \WP_Admin_Bar $admin_bar ): void {
		if ( is_admin() || ! current_user_can( 'manage_options' ) || ! $this->detector->is_translated_request() ) {
			return;
		}

		$active = $this->output_buffer->is_live_edit_active();
		$url    = $active ? remove_query_arg( 'twp_live_edit' ) : add_query_arg( 'twp_live_edit', '1' );

		$admin_bar->add_node(
			array(
				'id'    => 'twp-live-edit-toggle',
				'title' => $active
					? esc_html__( 'Salir de TraduceWP Live Edit', 'traducewp' )
					: esc_html__( 'TraduceWP Live Edit', 'traducewp' ),
				'href'  => esc_url( $url ),
			)
		);
	}
}
