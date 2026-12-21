<?php
/**
 * Renderizador del conmutador de idiomas (Shortcode [traducewp_switcher] y banner de sugerencia).
 *
 * Incluye banderas SVG ultraligeras embebidas (Perú por defecto para Español),
 * personalización visual desde `button_style` y traducción instantánea sin recarga ni slugs.
 *
 * @package TraduceWP\Frontend
 */

declare(strict_types=1);

namespace TraduceWP\Frontend;

use TraduceWP\Core\Settings;
use TraduceWP\Routing\LanguageDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Class SwitcherRenderer
 */
final class SwitcherRenderer {

	/**
	 * Catálogo de nombres nativos de idiomas.
	 *
	 * @var array<string, string>
	 */
	public const LANGUAGE_NAMES = array(
		'es' => 'Español',
		'en' => 'English',
		'fr' => 'Français',
		'de' => 'Deutsch',
		'it' => 'Italiano',
		'pt' => 'Português',
		'nl' => 'Nederlands',
		'pl' => 'Polski',
		'ru' => 'Русский',
		'ja' => '日本語',
		'zh' => '中文',
		'ko' => '한국어',
		'ar' => 'العربية',
	);

	/**
	 * Variantes de bandera disponibles por idioma.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const FLAG_VARIANT_OPTIONS = array(
		'es' => array(
			'pe' => 'Perú (por defecto)',
			'es' => 'España',
			'mx' => 'México',
			'ar' => 'Argentina',
			'co' => 'Colombia',
			'cl' => 'Chile',
		),
		'en' => array(
			'us' => 'Estados Unidos (USA)',
			'gb' => 'Gran Bretaña (UK)',
			'ca' => 'Canadá',
			'au' => 'Australia',
		),
		'pt' => array(
			'br' => 'Brasil',
			'pt' => 'Portugal',
		),
		'fr' => array(
			'fr' => 'Francia',
			'ca' => 'Canadá',
		),
		'de' => array(
			'de' => 'Alemania',
			'ch' => 'Suiza',
			'at' => 'Austria',
		),
	);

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
	 * Registra el shortcode `[traducewp_switcher]` y el banner opcional de idioma del navegador.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'traducewp_switcher', array( $this, 'render_shortcode' ) );
		add_action( 'wp_footer', array( $this, 'maybe_render_browser_banner' ), 20 );
	}

	/**
	 * Callback del shortcode `[traducewp_switcher]`.
	 *
	 * @param array<string, mixed>|string $atts Atributos opcionales del shortcode.
	 * @return string HTML del conmutador.
	 */
	public function render_shortcode( array|string $atts = array() ): string {
		$btn_style = $this->settings->get( 'button_style', array() );
		$btn_style = is_array( $btn_style ) ? $btn_style : array();

		$default_mode = (string) ( $btn_style['display_mode'] ?? 'dropdown' );
		$atts         = shortcode_atts(
			array(
				'style'      => $default_mode, // dropdown | flags_row | inline | floating.
				'show_flags' => ! empty( $btn_style['show_flags'] ) ? '1' : '0',
				'show_names' => ! empty( $btn_style['show_names'] ) ? '1' : '0',
			),
			is_array( $atts ) ? $atts : array(),
			'traducewp_switcher'
		);

		$all_langs = $this->settings->get_all_langs();
		if ( count( $all_langs ) < 2 ) {
			return '';
		}

		$style        = in_array( $atts['style'], array( 'dropdown', 'flags_row', 'inline', 'floating' ), true ) ? (string) $atts['style'] : 'dropdown';
		$has_row_bg   = ! empty( $btn_style['flags_row_bg_enabled'] );
		$color_style  = sanitize_key( (string) ( $btn_style['color_style'] ?? 'default' ) );
		if ( ! in_array( $color_style, array( 'default', 'link2', 'link3', 'dark' ), true ) ) {
			$color_style = 'default';
		}
		$show_flags   = filter_var( $atts['show_flags'], FILTER_VALIDATE_BOOLEAN );
		$show_names   = filter_var( $atts['show_names'], FILTER_VALIDATE_BOOLEAN );
		$current_lang = $this->detector->get_current_lang();
		$custom_tpl   = (string) ( $btn_style['custom_label'] ?? '' );

		$trigger_label = $this->format_button_label( $current_lang, $custom_tpl );

		ob_start();
		?>
		<nav class="twp-switcher twp-switcher--<?php echo esc_attr( $style ); ?> twp-switcher--color-<?php echo esc_attr( $color_style ); ?> notranslate" translate="no" aria-label="<?php esc_attr_e( 'Selector de idioma', 'traducewp' ); ?>">
			<?php if ( 'flags_row' === $style ) : ?>
				<ul class="twp-switcher__flags-row <?php echo $has_row_bg ? 'twp-switcher__flags-row--has-bg' : ''; ?>">
					<?php foreach ( $all_langs as $lang ) : ?>
						<?php
						$is_active = $lang === $current_lang;
						$label     = $this->get_lang_label( $lang );
						?>
						<li class="twp-switcher__flag-item <?php echo $is_active ? 'is-active' : ''; ?>">
							<a href="<?php echo esc_url( '#twp-' . $lang ); ?>" data-twp-lang="<?php echo esc_attr( $lang ); ?>" hreflang="<?php echo esc_attr( $lang ); ?>" lang="<?php echo esc_attr( $lang ); ?>" title="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" <?php echo $is_active ? 'aria-current="true"' : ''; ?>>
								<?php echo $this->get_svg_flag( $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php elseif ( 'inline' === $style ) : ?>
				<ul class="twp-switcher__list">
					<?php foreach ( $all_langs as $lang ) : ?>
						<?php $is_active = $lang === $current_lang; ?>
						<li class="twp-switcher__item <?php echo $is_active ? 'is-active' : ''; ?>">
							<a href="<?php echo esc_url( '#twp-' . $lang ); ?>" data-twp-lang="<?php echo esc_attr( $lang ); ?>" hreflang="<?php echo esc_attr( $lang ); ?>" lang="<?php echo esc_attr( $lang ); ?>" <?php echo $is_active ? 'aria-current="true"' : ''; ?>>
								<?php if ( $show_flags ) : ?>
									<?php echo $this->get_svg_flag( $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php endif; ?>
								<?php if ( $show_names ) : ?>
									<span class="twp-switcher__label"><?php echo esc_html( $this->get_lang_label( $lang ) ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<button type="button" class="twp-switcher__trigger" aria-expanded="false" aria-haspopup="listbox">
					<?php if ( $show_flags ) : ?>
						<span class="twp-switcher__flag-slot"><?php echo $this->get_svg_flag( $current_lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php endif; ?>
					<?php if ( $show_names ) : ?>
						<span class="twp-switcher__label"><?php echo esc_html( $trigger_label ); ?></span>
					<?php endif; ?>
					<span class="twp-switcher__caret" aria-hidden="true">
						<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</span>
				</button>
				<ul class="twp-switcher__menu twp-switcher__menu--color-<?php echo esc_attr( $color_style ); ?> notranslate" translate="no" role="listbox" hidden>
					<?php foreach ( $all_langs as $lang ) : ?>
						<?php $is_active = $lang === $current_lang; ?>
						<li role="option" aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>">
							<a href="<?php echo esc_url( '#twp-' . $lang ); ?>" data-twp-lang="<?php echo esc_attr( $lang ); ?>" hreflang="<?php echo esc_attr( $lang ); ?>" lang="<?php echo esc_attr( $lang ); ?>" class="<?php echo $is_active ? 'is-active' : ''; ?>">
								<?php if ( $show_flags ) : ?>
									<?php echo $this->get_svg_flag( $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php endif; ?>
								<span class="twp-switcher__label"><?php echo esc_html( $this->get_lang_label( $lang ) ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</nav>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza un banner no intrusivo si el navegador prefiere otro idioma disponible.
	 *
	 * @return void
	 */
	public function maybe_render_browser_banner(): void {
		if ( is_admin() || empty( $this->settings->get( 'browser_detect', true ) ) ) {
			return;
		}

		if ( 'banner' !== (string) $this->settings->get( 'browser_detect_mode', 'banner' ) ) {
			return;
		}

		$browser_lang = $this->detector->detect_browser_lang();
		$current_lang = $this->detector->get_current_lang();

		if ( null === $browser_lang || $browser_lang === $current_lang ) {
			return;
		}

		$target_label = $this->get_lang_label( $browser_lang );
		?>
		<div class="twp-banner notranslate" translate="no" data-twp-banner="<?php echo esc_attr( $browser_lang ); ?>" role="region" aria-label="<?php esc_attr_e( 'Sugerencia de idioma', 'traducewp' ); ?>" hidden>
			<div class="twp-banner__content">
				<?php echo $this->get_svg_flag( $browser_lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span>
					<?php
					printf(
						/* translators: %s: Native language name. */
						esc_html__( 'Este sitio está disponible en %s.', 'traducewp' ),
						esc_html( $target_label )
					);
					?>
				</span>
				<a class="twp-banner__cta" data-twp-lang="<?php echo esc_attr( $browser_lang ); ?>" href="<?php echo esc_url( '#twp-' . $browser_lang ); ?>">
					<?php echo esc_html( $target_label ); ?>
				</a>
				<button type="button" class="twp-banner__close" aria-label="<?php esc_attr_e( 'Cerrar', 'traducewp' ); ?>">&times;</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Formatea el texto visible del botón aplicando la plantilla personalizada opcional.
	 *
	 * @param string $lang     Código de idioma activo.
	 * @param string $template Plantilla opcional (ej. "Idioma", "{lang}", "{code}").
	 * @return string
	 */
	public function format_button_label( string $lang, string $template = '' ): string {
		$native = $this->get_lang_label( $lang );
		if ( '' === trim( $template ) ) {
			return $native;
		}

		return str_ireplace(
			array( '{lang}', '{code}' ),
			array( $native, strtoupper( $lang ) ),
			$template
		);
	}

	/**
	 * Devuelve el nombre nativo de un idioma.
	 *
	 * @param string $lang Código ISO 639-1.
	 * @return string
	 */
	public function get_lang_label( string $lang ): string {
		$code = strtolower( $lang );

		return self::LANGUAGE_NAMES[ $code ] ?? strtoupper( $code );
	}

	/**
	 * Resuelve el código de país configurado para un idioma (Español -> Perú por defecto).
	 *
	 * @param string $lang Código de idioma ISO 639-1.
	 * @return string
	 */
	public function resolve_flag_country( string $lang ): string {
		$code     = strtolower( substr( $lang, 0, 2 ) );
		$variants = $this->settings->get( 'flag_variants', array() );

		if ( is_array( $variants ) && ! empty( $variants[ $code ] ) && is_string( $variants[ $code ] ) ) {
			return strtolower( $variants[ $code ] );
		}

		$defaults = array(
			'es' => 'pe',
			'en' => 'us',
			'pt' => 'br',
			'fr' => 'fr',
			'de' => 'de',
			'it' => 'it',
			'nl' => 'nl',
			'pl' => 'pl',
			'ru' => 'ru',
			'ja' => 'jp',
			'zh' => 'cn',
			'ko' => 'kr',
			'ar' => 'sa',
		);

		return $defaults[ $code ] ?? $code;
	}

	/**
	 * Devuelve el icono SVG inline para la bandera del idioma.
	 *
	 * @param string $lang Código de idioma ISO 639-1.
	 * @return string
	 */
	public function get_svg_flag( string $lang ): string {
		return self::get_country_svg( $this->resolve_flag_country( $lang ) );
	}

	/**
	 * Devuelve el SVG inline de una bandera específica por código de país.
	 *
	 * @param string $country Código de país.
	 * @return string
	 */
	public static function get_country_svg( string $country ): string {
		$code = strtolower( $country );

		$flags = array(
			'pe' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><rect width="6.7" height="14" fill="#D91023"/><rect x="13.3" width="6.7" height="14" fill="#D91023"/></svg>',
			'es' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#AA151B"/><rect y="3.5" width="20" height="7" fill="#F1BF00"/></svg>',
			'mx' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><rect width="6.7" height="14" fill="#006847"/><rect x="13.3" width="6.7" height="14" fill="#CE1126"/><circle cx="10" cy="7" r="1.7" fill="#8B5A2B"/></svg>',
			'ar' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#74ACDF"/><rect y="4.7" width="20" height="4.6" fill="#FFF"/><circle cx="10" cy="7" r="1.6" fill="#F6B40E"/></svg>',
			'co' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="7" fill="#FCD116"/><rect y="7" width="20" height="3.5" fill="#003893"/><rect y="10.5" width="20" height="3.5" fill="#CE1126"/></svg>',
			'cl' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="7" fill="#FFF"/><rect y="7" width="20" height="7" fill="#D52B1E"/><rect width="7" height="7" fill="#0039A6"/><circle cx="3.5" cy="3.5" r="1.4" fill="#FFF"/></svg>',
			'us' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><path d="M0 1h20M0 3.2h20M0 5.4h20M0 7.6h20M0 9.8h20M0 12h20" stroke="#B22234" stroke-width="1.2"/><rect width="9" height="7.5" fill="#3C3B6E"/><circle cx="2.2" cy="2" r="0.6" fill="#FFF"/><circle cx="4.5" cy="2" r="0.6" fill="#FFF"/><circle cx="6.8" cy="2" r="0.6" fill="#FFF"/><circle cx="3.3" cy="3.8" r="0.6" fill="#FFF"/><circle cx="5.7" cy="3.8" r="0.6" fill="#FFF"/><circle cx="2.2" cy="5.5" r="0.6" fill="#FFF"/><circle cx="4.5" cy="5.5" r="0.6" fill="#FFF"/><circle cx="6.8" cy="5.5" r="0.6" fill="#FFF"/></svg>',
			'gb' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#012169"/><path d="M0 0L20 14M20 0L0 14" stroke="#FFF" stroke-width="2.4"/><path d="M0 0L20 14M20 0L0 14" stroke="#C8102E" stroke-width="1.2"/><path d="M10 0V14M0 7H20" stroke="#FFF" stroke-width="4"/><path d="M10 0V14M0 7H20" stroke="#C8102E" stroke-width="2.2"/></svg>',
			'ca' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><rect width="5" height="14" fill="#FF0000"/><rect x="15" width="5" height="14" fill="#FF0000"/><polygon points="10,3 11.4,6 13.5,5.5 12,8 13,9.5 10.6,9 10.6,11.5 9.4,11.5 9.4,9 7,9.5 8,8 6.5,5.5 8.6,6" fill="#FF0000"/></svg>',
			'au' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#00008B"/><rect width="9" height="7" fill="#012169"/><path d="M0 0L9 7M9 0L0 7" stroke="#FFF" stroke-width="1.2"/><path d="M4.5 0V7M0 3.5H9" stroke="#FFF" stroke-width="2"/><path d="M4.5 0V7M0 3.5H9" stroke="#C8102E" stroke-width="1"/><circle cx="15" cy="4" r="1" fill="#FFF"/><circle cx="17" cy="7" r="0.9" fill="#FFF"/><circle cx="14.5" cy="10" r="1.1" fill="#FFF"/><circle cx="5" cy="10.5" r="1.4" fill="#FFF"/></svg>',
			'br' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#009C3B"/><polygon points="10,2 18,7 10,12 2,7" fill="#FFDF00"/><circle cx="10" cy="7" r="2.7" fill="#002776"/></svg>',
			'pt' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FF0000"/><rect width="8" height="14" fill="#006600"/><circle cx="8" cy="7" r="2.6" fill="#FFCC00"/></svg>',
			'fr' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><rect width="6.7" height="14" fill="#002395"/><rect x="13.3" width="6.7" height="14" fill="#ED2939"/></svg>',
			'de' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="4.7" fill="#000"/><rect y="4.7" width="20" height="4.7" fill="#DD0000"/><rect y="9.3" width="20" height="4.7" fill="#FFCE00"/></svg>',
			'ch' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FF0000"/><rect x="8.5" y="3" width="3" height="8" fill="#FFF"/><rect x="6" y="5.5" width="8" height="3" fill="#FFF"/></svg>',
			'at' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="4.7" fill="#ED2939"/><rect y="4.7" width="20" height="4.6" fill="#FFF"/><rect y="9.3" width="20" height="4.7" fill="#ED2939"/></svg>',
			'it' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><rect width="6.7" height="14" fill="#009246"/><rect x="13.3" width="6.7" height="14" fill="#CE2B37"/></svg>',
			'nl' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="4.7" fill="#AE1C28"/><rect y="4.7" width="20" height="4.7" fill="#FFF"/><rect y="9.3" width="20" height="4.7" fill="#21468B"/></svg>',
			'pl' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="7" fill="#FFF"/><rect y="7" width="20" height="7" fill="#DC143C"/></svg>',
			'ru' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="4.7" fill="#FFF"/><rect y="4.7" width="20" height="4.7" fill="#0039A6"/><rect y="9.3" width="20" height="4.7" fill="#D52B1E"/></svg>',
			'jp' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><circle cx="10" cy="7" r="3.6" fill="#BC002D"/></svg>',
			'cn' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#DE2910"/><circle cx="5" cy="4.5" r="2" fill="#FFDE00"/></svg>',
			'kr' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><circle cx="10" cy="7" r="3.2" fill="#CD2E3A"/><path d="M6.8 7a3.2 3.2 0 0 0 6.4 0z" fill="#0047A0"/></svg>',
			'sa' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#006C35"/><rect x="4" y="6" width="12" height="2" rx="1" fill="#FFF"/></svg>',
		);

		return $flags[ $code ]
			?? '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#2563EB"/><circle cx="10" cy="7" r="4" fill="none" stroke="#FFF" stroke-width="1.3"/></svg>';
	}
}
