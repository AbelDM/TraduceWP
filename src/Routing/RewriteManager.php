<?php
/**
 * Gestor de reglas de reescritura nativas de WordPress y traducción de URLs/slugs.
 *
 * Permite servir subdirectorios (/en/, /fr/), subdominios y dominios independientes
 * de forma nativa en WordPress sin depender de proxies externos.
 *
 * @package TraduceWP\Routing
 */

declare(strict_types=1);

namespace TraduceWP\Routing;

use TraduceWP\Core\Settings;
use TraduceWP\Database\SlugRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class RewriteManager
 */
final class RewriteManager {

	/**
	 * Query var interna para el idioma activo.
	 */
	public const QUERY_VAR = 'twp_lang';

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
	 * Repositorio de slugs traducidos.
	 *
	 * @var SlugRepository
	 */
	private SlugRepository $slug_repository;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings        Configuración.
	 * @param LanguageDetector $detector        Detector de idioma.
	 * @param SlugRepository   $slug_repository Repositorio de slugs.
	 */
	public function __construct(
		Settings $settings,
		LanguageDetector $detector,
		SlugRepository $slug_repository
	) {
		$this->settings        = $settings;
		$this->detector        = $detector;
		$this->slug_repository = $slug_repository;
	}

	/**
	 * Registra los hooks de reescritura, resolución de slugs y normalización de REQUEST_URI.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'init', array( $this, 'register_rewrite_rules' ), 5 );
		add_filter( 'request', array( $this, 'resolve_translated_slug_request' ), 5 );

		// En modo subdirectorio, limpiar el prefijo de idioma antes del enrutamiento interno de WP.
		add_action( 'init', array( $this, 'maybe_flush_rules' ), 99 );
	}

	/**
	 * Añade `twp_lang` y `twp_sitemap` a las query vars públicas de WordPress.
	 *
	 * @param string[] $vars Query vars registradas.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		$vars[] = 'twp_sitemap';

		return $vars;
	}

	/**
	 * Registra las reglas nativas de reescritura para idiomas y sitemaps XML.
	 *
	 * @return void
	 */
	public function register_rewrite_rules(): void {
		$targets = $this->settings->get_target_langs();
		if ( empty( $targets ) ) {
			return;
		}

		$langs_regex = implode( '|', array_map( 'preg_quote', $targets ) );

		// Sitemap XML independiente por idioma: /{lang}/twp-sitemap.xml
		add_rewrite_rule(
			'^(' . $langs_regex . ')/twp-sitemap\.xml$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]&twp_sitemap=1',
			'top'
		);

		if ( 'subdirectory' !== (string) $this->settings->get( 'url_structure', 'subdirectory' ) ) {
			return;
		}

		// Portada de idioma: /en/ -> portada con twp_lang=en
		add_rewrite_rule(
			'^(' . $langs_regex . ')/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]',
			'top'
		);

		// Paginación de portada: /en/page/2/
		add_rewrite_rule(
			'^(' . $langs_regex . ')/page/([0-9]+)/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]&paged=$matches[2]',
			'top'
		);

		// Entradas, páginas y rutas jerárquicas bajo prefijo de idioma: /en/mi-slug/
		add_rewrite_rule(
			'^(' . $langs_regex . ')/(.+?)/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]&pagename=$matches[2]',
			'bottom'
		);
	}

	/**
	 * Resuelve slugs traducidos entrantes a su post/página/término original en WordPress.
	 *
	 * @param array<string, mixed> $query_vars Query vars resueltas por WP::parse_request().
	 * @return array<string, mixed>
	 */
	public function resolve_translated_slug_request( array $query_vars ): array {
		$lang = $this->detector->get_current_lang();
		if ( $lang === $this->settings->get_source_lang() ) {
			return $query_vars;
		}

		$query_vars[ self::QUERY_VAR ] = $lang;

		if ( empty( $this->settings->get( 'translate_slugs', true ) ) ) {
			return $query_vars;
		}

		$slug_candidate = '';
		if ( ! empty( $query_vars['pagename'] ) && is_string( $query_vars['pagename'] ) ) {
			$parts          = explode( '/', trim( $query_vars['pagename'], '/' ) );
			$slug_candidate = (string) end( $parts );
		} elseif ( ! empty( $query_vars['name'] ) && is_string( $query_vars['name'] ) ) {
			$slug_candidate = $query_vars['name'];
		}

		if ( '' === $slug_candidate ) {
			return $query_vars;
		}

		$resolved = $this->slug_repository->resolve_original_by_translated_slug( $slug_candidate, $lang );
		if ( null === $resolved ) {
			// Si no hay slug traducido pero pagename apunta a un post, verificar si existe como post.
			if ( ! empty( $query_vars['pagename'] ) && ! get_page_by_path( (string) $query_vars['pagename'] ) ) {
				$post = get_page_by_path( $slug_candidate, OBJECT, array( 'post', 'product' ) );
				if ( $post instanceof \WP_Post ) {
					unset( $query_vars['pagename'] );
					$query_vars['name']      = $post->post_name;
					$query_vars['post_type'] = $post->post_type;
				}
			}
			return $query_vars;
		}

		if ( 'post' === $resolved['object_type'] ) {
			$post = get_post( $resolved['object_id'] );
			if ( $post instanceof \WP_Post ) {
				unset( $query_vars['pagename'], $query_vars['name'] );
				$query_vars['p']         = $post->ID;
				$query_vars['post_type'] = $post->post_type;
			}
		}

		return $query_vars;
	}

	/**
	 * Genera la URL localizada de cualquier URL interna del sitio para un idioma dado.
	 *
	 * @param string $url         URL interna original o actual.
	 * @param string $target_lang Idioma deseado.
	 * @return string URL absoluta localizada.
	 */
	public function localize_url( string $url, string $target_lang ): string {
		$source_lang = $this->settings->get_source_lang();
		$structure   = (string) $this->settings->get( 'url_structure', 'subdirectory' );
		$target_lang = strtolower( sanitize_key( $target_lang ) );

		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) ) {
			return $url;
		}

		$home_parsed = wp_parse_url( home_url( '/' ) );
		$scheme      = (string) ( $home_parsed['scheme'] ?? 'https' );
		$base_host   = (string) ( $home_parsed['host'] ?? '' );
		$base_path   = rtrim( (string) ( $home_parsed['path'] ?? '' ), '/' );

		$path  = (string) ( $parsed['path'] ?? '/' );
		$query = isset( $parsed['query'] ) ? '?' . $parsed['query'] : '';
		$frag  = isset( $parsed['fragment'] ) ? '#' . $parsed['fragment'] : '';

		// Eliminar prefijo de idioma previo si existe en el path.
		$all_targets = $this->settings->get_target_langs();
		$rel_path    = $path;
		if ( '' !== $base_path && str_starts_with( $rel_path, $base_path ) ) {
			$rel_path = substr( $rel_path, strlen( $base_path ) );
		}

		$segments = explode( '/', ltrim( $rel_path, '/' ) );
		if ( isset( $segments[0] ) && in_array( strtolower( $segments[0] ), $all_targets, true ) ) {
			array_shift( $segments );
		}
		$clean_rel = '/' . implode( '/', $segments );

		// Reemplazar slug traducido si el objeto actual corresponde a un post.
		if ( $target_lang !== $source_lang && ! empty( $this->settings->get( 'translate_slugs', true ) ) ) {
			$post_id = url_to_postid( $scheme . '://' . $base_host . $base_path . $clean_rel );
			if ( $post_id > 0 ) {
				$translated_slug = $this->slug_repository->get_translated_slug( $post_id, 'post', $target_lang );
				$orig_post       = get_post( $post_id );
				if ( null !== $translated_slug && $orig_post instanceof \WP_Post ) {
					$clean_rel = (string) preg_replace(
						'#/' . preg_quote( $orig_post->post_name, '#' ) . '(/?)$#',
						'/' . $translated_slug . '$1',
						$clean_rel
					);
				}
			}
		}

		if ( 'domain' === $structure ) {
			$domain_map = $this->settings->get( 'domain_map', array() );
			$host       = ( $target_lang !== $source_lang && is_array( $domain_map ) && ! empty( $domain_map[ $target_lang ] ) )
				? (string) $domain_map[ $target_lang ]
				: $base_host;

			return esc_url_raw( $scheme . '://' . $host . $base_path . $clean_rel . $query . $frag );
		}

		if ( 'subdomain' === $structure ) {
			$root_host = (string) preg_replace( '/^www\./i', '', $base_host );
			$host      = $target_lang !== $source_lang ? $target_lang . '.' . $root_host : $base_host;

			return esc_url_raw( $scheme . '://' . $host . $base_path . $clean_rel . $query . $frag );
		}

		// Modo por defecto: subdirectorio (/en/...).
		$prefix = $target_lang !== $source_lang ? '/' . $target_lang : '';

		return esc_url_raw( $scheme . '://' . $base_host . $base_path . $prefix . $clean_rel . $query . $frag );
	}

	/**
	 * Devuelve la URL actual completa de la petición.
	 *
	 * @return string
	 */
	public function get_current_url(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '/';

		$home_parsed = wp_parse_url( home_url( '/' ) );
		$scheme      = is_ssl() ? 'https' : (string) ( $home_parsed['scheme'] ?? 'http' );
		$host        = isset( $_SERVER['HTTP_HOST'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) )
			: (string) ( $home_parsed['host'] ?? '' );

		return esc_url_raw( $scheme . '://' . $host . $request_uri );
	}

	/**
	 * Ejecuta flush_rewrite_rules() una única vez cuando está marcado tras activar o guardar idiomas.
	 *
	 * @return void
	 */
	public function maybe_flush_rules(): void {
		if ( '1' === get_option( 'twp_flush_rewrite_rules', '0' ) ) {
			flush_rewrite_rules( false );
			delete_option( 'twp_flush_rewrite_rules' );
		}
	}
}
