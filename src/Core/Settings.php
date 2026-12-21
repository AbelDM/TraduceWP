<?php
/**
 * Acceso tipado y sanitizado a la configuración de TraduceWP.
 *
 * @package TraduceWP\Core
 */

declare(strict_types=1);

namespace TraduceWP\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 */
final class Settings {

	/**
	 * Nombre de la opción principal en wp_options.
	 */
	public const OPTION_NAME = 'twp_settings';

	/**
	 * Caché en memoria durante la petición actual.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Devuelve toda la configuración combinada con valores por defecto seguros.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$stored   = get_option( self::OPTION_NAME, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::defaults();

		$merged                 = wp_parse_args( $stored, $defaults );
		$merged['button_style'] = wp_parse_args(
			is_array( $merged['button_style'] ?? null ) ? $merged['button_style'] : array(),
			$defaults['button_style']
		);
		$merged['flag_variants'] = wp_parse_args(
			is_array( $merged['flag_variants'] ?? null ) ? $merged['flag_variants'] : array(),
			$defaults['flag_variants']
		);

		$this->cache = $merged;

		return $this->cache;
	}

	/**
	 * Obtiene un valor de configuración específico.
	 *
	 * @param string $key     Clave de configuración.
	 * @param mixed  $default Valor de respaldo.
	 * @return mixed
	 */
	public function get( string $key, mixed $default = null ): mixed {
		$all = $this->all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Guarda configuración sanitizada y limpia la caché en memoria.
	 *
	 * @param array<string, mixed> $new_values Valores nuevos o parciales.
	 * @return bool
	 */
	public function update( array $new_values ): bool {
		$merged      = array_merge( $this->all(), $new_values );
		$sanitized   = self::sanitize( $merged );
		$updated     = update_option( self::OPTION_NAME, $sanitized, true );
		$this->cache = $sanitized;

		return $updated;
	}

	/**
	 * Devuelve el idioma origen configurado (ej. 'es').
	 *
	 * @return string
	 */
	public function get_source_lang(): string {
		return (string) $this->get( 'source_lang', 'es' );
	}

	/**
	 * Devuelve la lista de idiomas destino activos (sin duplicados ni idioma origen).
	 *
	 * @return string[]
	 */
	public function get_target_langs(): array {
		$source  = $this->get_source_lang();
		$targets = $this->get( 'target_langs', array() );

		if ( ! is_array( $targets ) ) {
			return array();
		}

		$clean = array();
		foreach ( $targets as $lang ) {
			$code = strtolower( sanitize_key( (string) $lang ) );
			if ( '' !== $code && $code !== $source && ! in_array( $code, $clean, true ) ) {
				$clean[] = $code;
			}
		}

		return $clean;
	}

	/**
	 * Devuelve todos los idiomas soportados (origen + destinos).
	 *
	 * @return string[]
	 */
	public function get_all_langs(): array {
		return array_values( array_unique( array_merge( array( $this->get_source_lang() ), $this->get_target_langs() ) ) );
	}

	/**
	 * Valores por defecto del plugin (100% Open Source, sin API Keys ni URLs /en/).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'source_lang'              => 'es',
			'target_langs'             => array( 'en', 'fr', 'pt' ),
			'flag_variants'            => array(
				'es' => 'pe', // Perú por defecto; configurable a es, mx, ar, co, cl.
				'en' => 'us', // USA por defecto; configurable a gb, ca, au.
				'pt' => 'br', // Brasil por defecto; configurable a pt.
				'fr' => 'fr', // Francia por defecto; configurable a ca.
				'de' => 'de', // Alemania por defecto; configurable a ch, at.
			),
			'button_style'             => array(
				'display_mode'         => 'dropdown', // dropdown | flags_row.
				'color_style'          => 'default', // default | link2 | link3 | dark.
				'bg_color'             => '#ffffff',
				'bg_hover_color'       => '#f8fafc',
				'text_color'           => '#111827',
				'icon_color'           => '#4b5563',
				'border_color'         => '#d1d5db',
				'padding_y'            => 8,
				'padding_x'            => 14,
				'border_radius'        => 8,
				'flag_size'            => 24,
				'flags_row_bg_enabled' => false,
				'flags_row_bg_color'   => '#ffffff',
				'flags_row_gap'        => 8,
				'font_family'          => 'inherit',
				'font_size'            => 14,
				'font_weight'          => '500',
				'text_transform'       => 'none',
				'custom_label'         => '',
				'show_flags'           => true,
				'show_names'           => true,
			),
			'libretranslate_url'       => '',
			'browser_detect'           => true,
			'browser_detect_mode'      => 'banner',
			'excluded_selectors'       => array( '.notranslate', 'code', 'pre', 'script', 'style' ),
			'translate_woocommerce'    => true,
			'enable_html_cache'        => true,
			'html_cache_ttl'           => 86400,
			'rate_limit_rpm'           => 180,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Sanitiza rigurosamente la configuración antes de persistirla.
	 *
	 * @param array<string, mixed> $input Datos sin sanitizar.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$defaults = self::defaults();

		$allowed_detect        = array( 'banner', 'off' );
		$allowed_display_modes = array( 'dropdown', 'flags_row' );
		$allowed_color_styles  = array( 'default', 'link2', 'link3', 'dark' );
		$allowed_fonts        = array( 'inherit', 'system-ui', 'Inter', 'Roboto', 'Open Sans', 'Poppins', 'Montserrat', 'Georgia', 'monospace' );
		$allowed_weights    = array( '300', '400', '500', '600', '700', '800' );
		$allowed_transforms = array( 'none', 'uppercase', 'capitalize', 'lowercase' );

		$source_lang = strtolower( substr( sanitize_key( (string) ( $input['source_lang'] ?? $defaults['source_lang'] ) ), 0, 5 ) );
		if ( '' === $source_lang ) {
			$source_lang = 'es';
		}

		$target_langs = array();
		if ( isset( $input['target_langs'] ) && is_array( $input['target_langs'] ) ) {
			foreach ( $input['target_langs'] as $lang ) {
				$code = strtolower( substr( sanitize_key( (string) $lang ), 0, 5 ) );
				if ( '' !== $code && $code !== $source_lang && ! in_array( $code, $target_langs, true ) ) {
					$target_langs[] = $code;
				}
			}
		}

		$flag_variants = $defaults['flag_variants'];
		if ( isset( $input['flag_variants'] ) && is_array( $input['flag_variants'] ) ) {
			foreach ( $input['flag_variants'] as $lang_code => $country_code ) {
				$clean_lang    = strtolower( substr( sanitize_key( (string) $lang_code ), 0, 5 ) );
				$clean_country = strtolower( substr( sanitize_key( (string) $country_code ), 0, 5 ) );
				if ( '' !== $clean_lang && '' !== $clean_country ) {
					$flag_variants[ $clean_lang ] = $clean_country;
				}
			}
		}

		$raw_btn = isset( $input['button_style'] ) && is_array( $input['button_style'] )
			? $input['button_style']
			: array();
		$def_btn = $defaults['button_style'];

		$display_mode   = sanitize_key( (string) ( $raw_btn['display_mode'] ?? $def_btn['display_mode'] ) );
		$color_style    = sanitize_key( (string) ( $raw_btn['color_style'] ?? $def_btn['color_style'] ) );
		$font_family    = sanitize_text_field( (string) ( $raw_btn['font_family'] ?? $def_btn['font_family'] ) );
		$font_weight    = sanitize_text_field( (string) ( $raw_btn['font_weight'] ?? $def_btn['font_weight'] ) );
		$text_transform = sanitize_key( (string) ( $raw_btn['text_transform'] ?? $def_btn['text_transform'] ) );

		$button_style = array(
			'display_mode'         => in_array( $display_mode, $allowed_display_modes, true ) ? $display_mode : 'dropdown',
			'color_style'          => in_array( $color_style, $allowed_color_styles, true ) ? $color_style : 'default',
			'bg_color'             => self::sanitize_hex( (string) ( $raw_btn['bg_color'] ?? '' ), $def_btn['bg_color'] ),
			'bg_hover_color'       => self::sanitize_hex( (string) ( $raw_btn['bg_hover_color'] ?? '' ), $def_btn['bg_hover_color'] ),
			'text_color'           => self::sanitize_hex( (string) ( $raw_btn['text_color'] ?? '' ), $def_btn['text_color'] ),
			'icon_color'           => self::sanitize_hex( (string) ( $raw_btn['icon_color'] ?? '' ), $def_btn['icon_color'] ),
			'border_color'         => self::sanitize_hex( (string) ( $raw_btn['border_color'] ?? '' ), $def_btn['border_color'] ),
			'padding_y'            => max( 2, min( 30, (int) ( $raw_btn['padding_y'] ?? $def_btn['padding_y'] ) ) ),
			'padding_x'            => max( 4, min( 48, (int) ( $raw_btn['padding_x'] ?? $def_btn['padding_x'] ) ) ),
			'border_radius'        => max( 0, min( 50, (int) ( $raw_btn['border_radius'] ?? $def_btn['border_radius'] ) ) ),
			'flag_size'            => max( 14, min( 56, (int) ( $raw_btn['flag_size'] ?? $def_btn['flag_size'] ) ) ),
			'flags_row_bg_enabled' => ! empty( $raw_btn['flags_row_bg_enabled'] ),
			'flags_row_bg_color'   => self::sanitize_hex( (string) ( $raw_btn['flags_row_bg_color'] ?? '' ), $def_btn['flags_row_bg_color'] ),
			'flags_row_gap'        => max( 2, min( 32, (int) ( $raw_btn['flags_row_gap'] ?? $def_btn['flags_row_gap'] ) ) ),
			'font_family'          => in_array( $font_family, $allowed_fonts, true ) ? $font_family : 'inherit',
			'font_size'      => max( 10, min( 28, (int) ( $raw_btn['font_size'] ?? $def_btn['font_size'] ) ) ),
			'font_weight'    => in_array( $font_weight, $allowed_weights, true ) ? $font_weight : '500',
			'text_transform' => in_array( $text_transform, $allowed_transforms, true ) ? $text_transform : 'none',
			'custom_label'   => sanitize_text_field( (string) ( $raw_btn['custom_label'] ?? '' ) ),
			'show_flags'     => array_key_exists( 'show_flags', $raw_btn ) ? ! empty( $raw_btn['show_flags'] ) : true,
			'show_names'     => array_key_exists( 'show_names', $raw_btn ) ? ! empty( $raw_btn['show_names'] ) : true,
		);

		$excluded_selectors = array();
		if ( isset( $input['excluded_selectors'] ) && is_array( $input['excluded_selectors'] ) ) {
			foreach ( $input['excluded_selectors'] as $sel ) {
				$clean = trim( sanitize_text_field( (string) $sel ) );
				if ( '' !== $clean ) {
					$excluded_selectors[] = $clean;
				}
			}
		}

		$detect_mode = sanitize_key( (string) ( $input['browser_detect_mode'] ?? $defaults['browser_detect_mode'] ) );

		return array(
			'source_lang'              => $source_lang,
			'target_langs'             => $target_langs,
			'flag_variants'            => $flag_variants,
			'button_style'             => $button_style,
			'libretranslate_url'       => esc_url_raw( trim( (string) ( $input['libretranslate_url'] ?? '' ) ) ),
			'browser_detect'           => ! empty( $input['browser_detect'] ),
			'browser_detect_mode'      => in_array( $detect_mode, $allowed_detect, true ) ? $detect_mode : 'banner',
			'excluded_selectors'       => ! empty( $excluded_selectors ) ? array_values( array_unique( $excluded_selectors ) ) : $defaults['excluded_selectors'],
			'translate_woocommerce'    => ! empty( $input['translate_woocommerce'] ),
			'enable_html_cache'        => ! empty( $input['enable_html_cache'] ),
			'html_cache_ttl'           => max( 300, min( 2592000, (int) ( $input['html_cache_ttl'] ?? 86400 ) ) ),
			'rate_limit_rpm'           => max( 20, min( 1000, (int) ( $input['rate_limit_rpm'] ?? 180 ) ) ),
			'delete_data_on_uninstall' => ! empty( $input['delete_data_on_uninstall'] ),
		);
	}

	/**
	 * Sanitiza un color hexadecimal (#RGB o #RRGGBB).
	 *
	 * @param string $color   Color de entrada.
	 * @param string $default Color por defecto seguro.
	 * @return string
	 */
	private static function sanitize_hex( string $color, string $default ): string {
		$sanitized = sanitize_hex_color( trim( $color ) );

		return is_string( $sanitized ) && '' !== $sanitized ? $sanitized : $default;
	}
}
