<?php
/**
 * Renderizador del conmutador de idiomas (Shortcode [traducewp_switcher] y banner de sugerencia).
 *
 * Incluye banderas SVG ultraligeras embebidas (0 peticiones HTTP extra) y marcado
 * accesible ARIA con clase `.notranslate` para evitar autotraducción del propio selector.
 *
 * @package TraduceWP\Frontend
 */

declare(strict_types=1);

namespace TraduceWP\Frontend;

use TraduceWP\Core\Settings;
use TraduceWP\Routing\LanguageDetector;
use TraduceWP\Routing\RewriteManager;

defined( 'ABSPATH' ) || exit;

/**
 * Class SwitcherRenderer
 */
final class SwitcherRenderer {

	/**
	 * Catálogo de nombres nativos de idiomas frecuentes.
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
	 * Gestor de URLs.
	 *
	 * @var RewriteManager
	 */
	private RewriteManager $rewrite_manager;

	/**
	 * Indica si el conmutador se renderizó en la página actual (para carga condicional).
	 *
	 * @var bool
	 */
	private bool $rendered = false;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings        Configuración.
	 * @param LanguageDetector $detector        Detector de idioma.
	 * @param RewriteManager   $rewrite_manager Gestor de URLs.
	 */
	public function __construct(
		Settings $settings,
		LanguageDetector $detector,
		RewriteManager $rewrite_manager
	) {
		$this->settings        = $settings;
		$this->detector        = $detector;
		$this->rewrite_manager = $rewrite_manager;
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
	 * Indica si algún componente del conmutador se ha usado en esta petición.
	 *
	 * @return bool
	 */
	public function was_rendered(): bool {
		return $this->rendered;
	}

	/**
	 * Callback del shortcode `[traducewp_switcher]`.
	 *
	 * @param array<string, mixed>|string $atts Atributos del shortcode.
	 * @return string HTML del conmutador.
	 */
	public function render_shortcode( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'style'      => 'dropdown', // dropdown | inline | floating.
				'show_flags' => '1',
				'show_names' => '1',
			),
			is_array( $atts ) ? $atts : array(),
			'traducewp_switcher'
		);

		$all_langs = $this->settings->get_all_langs();
		if ( count( $all_langs ) < 2 ) {
			return '';
		}

		$this->rendered = true;
		$style          = in_array( $atts['style'], array( 'dropdown', 'inline', 'floating' ), true ) ? (string) $atts['style'] : 'dropdown';
		$show_flags     = filter_var( $atts['show_flags'], FILTER_VALIDATE_BOOLEAN );
		$show_names     = filter_var( $atts['show_names'], FILTER_VALIDATE_BOOLEAN );
		$current_lang   = $this->detector->get_current_lang();
		$current_url    = $this->rewrite_manager->get_current_url();

		ob_start();
		?>
		<nav class="twp-switcher twp-switcher--<?php echo esc_attr( $style ); ?> notranslate" translate="no" aria-label="<?php esc_attr_e( 'Selector de idioma', 'traducewp' ); ?>">
			<?php if ( 'inline' === $style ) : ?>
				<ul class="twp-switcher__list">
					<?php foreach ( $all_langs as $lang ) : ?>
						<?php
						$url       = $this->rewrite_manager->localize_url( $current_url, $lang );
						$is_active = $lang === $current_lang;
						?>
						<li class="twp-switcher__item <?php echo $is_active ? 'is-active' : ''; ?>">
							<a href="<?php echo esc_url( $url ); ?>" hreflang="<?php echo esc_attr( $lang ); ?>" lang="<?php echo esc_attr( $lang ); ?>" <?php echo $is_active ? 'aria-current="true"' : ''; ?>>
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
						<?php echo $this->get_svg_flag( $current_lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
					<?php if ( $show_names ) : ?>
						<span class="twp-switcher__label"><?php echo esc_html( $this->get_lang_label( $current_lang ) ); ?></span>
					<?php endif; ?>
					<span class="twp-switcher__caret" aria-hidden="true">▾</span>
				</button>
				<ul class="twp-switcher__menu" role="listbox" hidden>
					<?php foreach ( $all_langs as $lang ) : ?>
						<?php
						$url       = $this->rewrite_manager->localize_url( $current_url, $lang );
						$is_active = $lang === $current_lang;
						?>
						<li role="option" aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>">
							<a href="<?php echo esc_url( $url ); ?>" hreflang="<?php echo esc_attr( $lang ); ?>" lang="<?php echo esc_attr( $lang ); ?>" class="<?php echo $is_active ? 'is-active' : ''; ?>">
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
	 * Renderiza un banner no intrusivo si el navegador del visitante prefiere otro idioma disponible.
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

		$this->rendered = true;
		$target_url     = $this->rewrite_manager->localize_url( $this->rewrite_manager->get_current_url(), $browser_lang );
		$target_label   = $this->get_lang_label( $browser_lang );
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
				<a class="twp-banner__cta" href="<?php echo esc_url( $target_url ); ?>">
					<?php echo esc_html( $target_label ); ?>
				</a>
				<button type="button" class="twp-banner__close" aria-label="<?php esc_attr_e( 'Cerrar', 'traducewp' ); ?>">&times;</button>
			</div>
		</div>
		<?php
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
	 * Devuelve un icono SVG inline ultraligero (< 300 bytes) para la bandera del idioma.
	 *
	 * @param string $lang Código ISO 639-1.
	 * @return string SVG seguro inline.
	 */
	public function get_svg_flag( string $lang ): string {
		$code = strtolower( substr( $lang, 0, 2 ) );

		$flags = array(
			'es' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#AA151B"/><rect y="3.5" width="20" height="7" fill="#F1BF00"/></svg>',
			'en' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#012169"/><path d="M0 0L20 14M20 0L0 14" stroke="#FFF" stroke-width="2.4"/><path d="M0 0L20 14M20 0L0 14" stroke="#C8102E" stroke-width="1.2"/><path d="M10 0V14M0 7H20" stroke="#FFF" stroke-width="4"/><path d="M10 0V14M0 7H20" stroke="#C8102E" stroke-width="2.2"/></svg>',
			'fr' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><rect width="6.7" height="14" rx="2" fill="#002395"/><rect x="13.3" width="6.7" height="14" fill="#ED2939"/></svg>',
			'de' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="4.7" fill="#000"/><rect y="4.7" width="20" height="4.7" fill="#DD0000"/><rect y="9.3" width="20" height="4.7" fill="#FFCE00"/></svg>',
			'it' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FFF"/><rect width="6.7" height="14" fill="#009246"/><rect x="13.3" width="6.7" height="14" fill="#CE2B37"/></svg>',
			'pt' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#FF0000"/><rect width="8" height="14" fill="#006600"/><circle cx="8" cy="7" r="2.6" fill="#FFCC00"/></svg>',
			'nl' => '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="4.7" fill="#AE1C28"/><rect y="4.7" width="20" height="4.7" fill="#FFF"/><rect y="9.3" width="20" height="4.7" fill="#21468B"/></svg>',
		);

		return $flags[ $code ]
			?? '<svg class="twp-flag" width="20" height="14" viewBox="0 0 20 14" aria-hidden="true"><rect width="20" height="14" rx="2" fill="#2563EB"/><circle cx="10" cy="7" r="4" fill="none" stroke="#FFF" stroke-width="1.3"/></svg>';
	}
}
