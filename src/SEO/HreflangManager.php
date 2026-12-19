<?php
/**
 * Gestor de SEO Internacional: etiquetas hreflang, x-default, compatibilidad con
 * Yoast/Rank Math/SEOPress y generación de Sitemaps XML independientes por idioma.
 *
 * @package TraduceWP\SEO
 */

declare(strict_types=1);

namespace TraduceWP\SEO;

use TraduceWP\Core\Settings;
use TraduceWP\Routing\LanguageDetector;
use TraduceWP\Routing\RewriteManager;

defined( 'ABSPATH' ) || exit;

/**
 * Class HreflangManager
 */
final class HreflangManager {

	/**
	 * Configuración del plugin.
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
	 * Gestor de reescritura de URLs.
	 *
	 * @var RewriteManager
	 */
	private RewriteManager $rewrite_manager;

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
	 * Registra hooks de SEO internacional, atributos lang, canonicals y Sitemaps XML.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'render_hreflang_tags' ), 2 );
		add_filter( 'language_attributes', array( $this, 'filter_language_attributes' ), 20 );

		// Compatibilidad de URLs canónicas con Yoast SEO, Rank Math, SEOPress y WP Core.
		add_filter( 'get_canonical_url', array( $this, 'localize_canonical_url' ), 20 );
		add_filter( 'wpseo_canonical', array( $this, 'localize_canonical_url' ), 20 );
		add_filter( 'rank_math/frontend/canonical', array( $this, 'localize_canonical_url' ), 20 );
		add_filter( 'seopress_titles_canonical', array( $this, 'localize_canonical_url' ), 20 );

		// Sitemaps XML independientes por idioma: /{lang}/twp-sitemap.xml
		add_action( 'template_redirect', array( $this, 'maybe_render_language_sitemap' ), 1 );
	}

	/**
	 * Imprime las etiquetas <link rel="alternate" hreflang="..." /> y x-default en <head>.
	 *
	 * @return void
	 */
	public function render_hreflang_tags(): void {
		if ( is_404() || is_search() || is_preview() ) {
			return;
		}

		$all_langs   = $this->settings->get_all_langs();
		$source_lang = $this->settings->get_source_lang();

		if ( count( $all_langs ) < 2 ) {
			return;
		}

		$current_url = $this->rewrite_manager->get_current_url();

		echo "\n<!-- TraduceWP International SEO (hreflang) -->\n";

		foreach ( $all_langs as $lang ) {
			$localized_url = $this->rewrite_manager->localize_url( $current_url, $lang );
			printf(
				'<link rel="alternate" hreflang="%s" href="%s" />' . "\n",
				esc_attr( $lang ),
				esc_url( $localized_url )
			);
		}

		$x_default_url = $this->rewrite_manager->localize_url( $current_url, $source_lang );
		printf(
			'<link rel="alternate" hreflang="x-default" href="%s" />' . "\n",
			esc_url( $x_default_url )
		);
	}

	/**
	 * Actualiza el atributo `lang="..."` de la etiqueta <html> al idioma activo.
	 *
	 * @param string $output Atributos originales de WordPress.
	 * @return string
	 */
	public function filter_language_attributes( string $output ): string {
		$current_lang = $this->detector->get_current_lang();

		if ( preg_match( '/lang="[^"]*"/', $output ) ) {
			return (string) preg_replace(
				'/lang="[^"]*"/',
				'lang="' . esc_attr( $current_lang ) . '"',
				$output
			);
		}

		return trim( $output . ' lang="' . esc_attr( $current_lang ) . '"' );
	}

	/**
	 * Asegura que la etiqueta rel="canonical" apunte a la versión del idioma activo.
	 *
	 * @param string $canonical URL canónica original.
	 * @return string
	 */
	public function localize_canonical_url( string $canonical ): string {
		if ( '' === $canonical || ! $this->detector->is_translated_request() ) {
			return $canonical;
		}

		return $this->rewrite_manager->localize_url( $canonical, $this->detector->get_current_lang() );
	}

	/**
	 * Sirve un Sitemap XML independiente con enlaces xhtml:link hreflang para el idioma solicitado.
	 *
	 * @return void
	 */
	public function maybe_render_language_sitemap(): void {
		if ( '1' !== (string) get_query_var( 'twp_sitemap', '' ) ) {
			return;
		}

		$lang = $this->detector->get_current_lang();
		if ( ! in_array( $lang, $this->settings->get_all_langs(), true ) ) {
			return;
		}

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		$posts = get_posts(
			array(
				'post_type'              => array_values( $post_types ),
				'post_status'            => 'publish',
				'posts_per_page'         => 1000,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

		$all_langs = $this->settings->get_all_langs();

		foreach ( $posts as $post ) {
			$permalink = get_permalink( $post );
			if ( ! is_string( $permalink ) ) {
				continue;
			}

			$loc     = $this->rewrite_manager->localize_url( $permalink, $lang );
			$lastmod = get_post_modified_time( 'c', true, $post );

			echo "  <url>\n";
			echo '    <loc>' . esc_url( $loc ) . "</loc>\n";
			if ( is_string( $lastmod ) ) {
				echo '    <lastmod>' . esc_html( $lastmod ) . "</lastmod>\n";
			}

			foreach ( $all_langs as $alt_lang ) {
				$alt_url = $this->rewrite_manager->localize_url( $permalink, $alt_lang );
				echo '    <xhtml:link rel="alternate" hreflang="' . esc_attr( $alt_lang ) . '" href="' . esc_url( $alt_url ) . '" />' . "\n";
			}

			echo "  </url>\n";
		}

		echo "</urlset>\n";
		exit;
	}
}
