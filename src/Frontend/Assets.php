<?php
/**
 * Carga condicional de activos ligeros en el frontend e inyección de estilos del botón.
 *
 * @package TraduceWP\Frontend
 */

declare(strict_types=1);

namespace TraduceWP\Frontend;

use TraduceWP\Core\Settings;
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
	 * Constructor.
	 *
	 * @param Settings         $settings Configuración.
	 * @param LanguageDetector $detector Detector de idioma.
	 */
	public function __construct(
		Settings $settings,
		LanguageDetector $detector
	) {
		$this->settings = $settings;
		$this->detector = $detector;
	}

	/**
	 * Registra los hooks de carga condicional en el frontend.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ), 20 );
	}

	/**
	 * Encola los estilos, variables CSS personalizadas del botón y script Vanilla JS.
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

		$btn = $this->settings->get( 'button_style', array() );
		$btn = is_array( $btn ) ? $btn : array();

		$font_family = (string) ( $btn['font_family'] ?? 'inherit' );
		$font_css    = 'inherit' === $font_family || 'system-ui' === $font_family || 'monospace' === $font_family
			? $font_family
			: sprintf( '"%s", system-ui, sans-serif', esc_attr( $font_family ) );

		$inline_css = sprintf(
			':root{--twp-btn-bg:%s;--twp-btn-bg-hover:%s;--twp-btn-color:%s;--twp-btn-icon:%s;--twp-btn-border:%s;--twp-btn-py:%dpx;--twp-btn-px:%dpx;--twp-btn-radius:%dpx;--twp-btn-font:%s;--twp-btn-size:%dpx;--twp-btn-weight:%s;--twp-btn-transform:%s;--twp-flag-w:%dpx;--twp-flags-bg:%s;--twp-flags-gap:%dpx;}',
			esc_attr( (string) ( $btn['bg_color'] ?? '#ffffff' ) ),
			esc_attr( (string) ( $btn['bg_hover_color'] ?? '#f8fafc' ) ),
			esc_attr( (string) ( $btn['text_color'] ?? '#111827' ) ),
			esc_attr( (string) ( $btn['icon_color'] ?? '#4b5563' ) ),
			esc_attr( (string) ( $btn['border_color'] ?? '#d1d5db' ) ),
			(int) ( $btn['padding_y'] ?? 8 ),
			(int) ( $btn['padding_x'] ?? 14 ),
			(int) ( $btn['border_radius'] ?? 8 ),
			$font_css,
			(int) ( $btn['font_size'] ?? 14 ),
			esc_attr( (string) ( $btn['font_weight'] ?? '500' ) ),
			esc_attr( (string) ( $btn['text_transform'] ?? 'none' ) ),
			(int) ( $btn['flag_size'] ?? 24 ),
			esc_attr( (string) ( $btn['flags_row_bg_color'] ?? '#ffffff' ) ),
			(int) ( $btn['flags_row_gap'] ?? 8 )
		);

		wp_add_inline_style( 'twp-switcher', $inline_css );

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
				'customLabel'   => (string) ( $btn['custom_label'] ?? '' ),
				'batchEndpoint' => esc_url_raw( rest_url( 'traducewp/v1/translate-batch' ) ),
			)
		);
	}
}
