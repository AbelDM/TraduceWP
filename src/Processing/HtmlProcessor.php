<?php
/**
 * Procesador seguro de HTML basado en WP_HTML_Tag_Processor (WordPress 6.5+).
 *
 * Traduce textos visibles, atributos SEO/accesibilidad (`alt`, `title`, `placeholder`,
 * `aria-label`, `meta[name=description]`, `og:*`, `twitter:*`), reescribe enlaces internos,
 * sustituye imágenes por idioma y protege `<script>`, `<style>`, `application/ld+json` y `.notranslate`.
 *
 * @package TraduceWP\Processing
 */

declare(strict_types=1);

namespace TraduceWP\Processing;

use TraduceWP\Cache\CacheManager;
use TraduceWP\Core\Settings;
use TraduceWP\Database\GlossaryRepository;
use TraduceWP\Database\MediaRepository;
use TraduceWP\Database\TranslationRepository;
use TraduceWP\Engines\EngineFactory;
use TraduceWP\Engines\TranslationContext;
use TraduceWP\Engines\TranslationException;
use TraduceWP\Routing\RewriteManager;

defined( 'ABSPATH' ) || exit;

/**
 * Class HtmlProcessor
 */
final class HtmlProcessor {

	/**
	 * Etiquetas cuyo contenido interno nunca debe traducirse.
	 *
	 * @var string[]
	 */
	private const SKIP_CONTENT_TAGS = array(
		'SCRIPT',
		'STYLE',
		'NOSCRIPT',
		'CODE',
		'PRE',
		'TEXTAREA',
		'SVG',
		'MATH',
		'TEMPLATE',
	);

	/**
	 * Atributos HTML traducibles con su contexto semántico.
	 *
	 * @var array<string, string>
	 */
	private const TRANSLATABLE_ATTRS = array(
		'alt'         => 'alt',
		'title'       => 'general',
		'placeholder' => 'general',
		'aria-label'  => 'general',
	);

	/**
	 * Configuración.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Gestor de caché de 3 niveles.
	 *
	 * @var CacheManager
	 */
	private CacheManager $cache;

	/**
	 * Fábrica de motores de traducción.
	 *
	 * @var EngineFactory
	 */
	private EngineFactory $engine_factory;

	/**
	 * Repositorio de glosario.
	 *
	 * @var GlossaryRepository
	 */
	private GlossaryRepository $glossary_repository;

	/**
	 * Filtro de glosario.
	 *
	 * @var GlossaryFilter
	 */
	private GlossaryFilter $glossary_filter;

	/**
	 * Repositorio de medios por idioma.
	 *
	 * @var MediaRepository
	 */
	private MediaRepository $media_repository;

	/**
	 * Gestor de reescritura de URLs.
	 *
	 * @var RewriteManager
	 */
	private RewriteManager $rewrite_manager;

	/**
	 * Constructor.
	 *
	 * @param Settings           $settings            Configuración.
	 * @param CacheManager       $cache               Caché de 3 niveles.
	 * @param EngineFactory      $engine_factory      Fábrica de motores.
	 * @param GlossaryRepository $glossary_repository Repositorio de glosario.
	 * @param GlossaryFilter     $glossary_filter     Filtro de glosario.
	 * @param MediaRepository    $media_repository    Repositorio de medios.
	 * @param RewriteManager     $rewrite_manager     Gestor de URLs.
	 */
	public function __construct(
		Settings $settings,
		CacheManager $cache,
		EngineFactory $engine_factory,
		GlossaryRepository $glossary_repository,
		GlossaryFilter $glossary_filter,
		MediaRepository $media_repository,
		RewriteManager $rewrite_manager
	) {
		$this->settings            = $settings;
		$this->cache               = $cache;
		$this->engine_factory      = $engine_factory;
		$this->glossary_repository = $glossary_repository;
		$this->glossary_filter     = $glossary_filter;
		$this->media_repository    = $media_repository;
		$this->rewrite_manager     = $rewrite_manager;
	}

	/**
	 * Procesa un documento HTML completo al idioma destino usando caché de 3 niveles.
	 *
	 * @param string $html        HTML original renderizado por WordPress.
	 * @param string $target_lang Idioma destino.
	 * @param string $current_url URL actual (para Nivel 3 y reescritura).
	 * @param bool   $live_edit   True si el administrador está en modo edición visual.
	 * @return string HTML traducido.
	 */
	public function process( string $html, string $target_lang, string $current_url, bool $live_edit = false ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$source_lang       = $this->settings->get_source_lang();
		$use_html_cache    = ! $live_edit && ! empty( $this->settings->get( 'enable_html_cache', true ) );
		$fragment_hash     = hash( 'sha256', $html );

		// Nivel 3: devolver HTML pre-generado inmediatamente si está vigente.
		if ( $use_html_cache ) {
			$cached_html = $this->cache->get_html_fragment( $fragment_hash, $target_lang );
			if ( null !== $cached_html ) {
				return $cached_html;
			}
		}

		// Paso 1: Reescribir atributos, enlaces internos, metadatos SEO e imágenes con WP_HTML_Tag_Processor.
		$html = $this->process_tags_and_attributes( $html, $source_lang, $target_lang );

		// Paso 2: Traducir nodos de texto visibles respetando etiquetas protegidas y .notranslate.
		$html = $this->process_text_nodes( $html, $source_lang, $target_lang, $live_edit );

		// Guardar resultado final en Nivel 3.
		if ( $use_html_cache ) {
			$ttl = (int) $this->settings->get( 'html_cache_ttl', 86400 );
			$this->cache->set_html_fragment( $fragment_hash, $current_url, $target_lang, $html, $ttl );
		}

		return $html;
	}

	/**
	 * Recorre todas las etiquetas con WP_HTML_Tag_Processor para traducir atributos,
	 * reescribir enlaces internos y sustituir medios localizados sin romper el DOM.
	 *
	 * @param string $html        HTML de entrada.
	 * @param string $source_lang Idioma origen.
	 * @param string $target_lang Idioma destino.
	 * @return string
	 */
	private function process_tags_and_attributes( string $html, string $source_lang, string $target_lang ): string {
		$processor   = new \WP_HTML_Tag_Processor( $html );
		$media_map   = $this->media_repository->get_url_replacements( $target_lang );
		$home_host   = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$attr_queue  = array();
		$seo_enabled = ! empty( $this->settings->get( 'translate_seo_meta', true ) );

		// Primera pasada de recolección para traducir atributos en un solo lote (batch).
		while ( $processor->next_tag() ) {
			if ( $this->has_excluded_class( $processor ) ) {
				continue;
			}

			$tag = (string) $processor->get_tag();

			if ( $seo_enabled && 'META' === $tag && $this->is_translatable_meta_tag( $processor ) ) {
				$content = $processor->get_attribute( 'content' );
				if ( is_string( $content ) && '' !== trim( $content ) ) {
					$attr_queue['seo_desc'][ $content ] = $content;
				}
				continue;
			}

			foreach ( self::TRANSLATABLE_ATTRS as $attr_name => $ctx ) {
				$value = $processor->get_attribute( $attr_name );
				if ( is_string( $value ) && '' !== trim( $value ) ) {
					$attr_queue[ $ctx ][ $value ] = $value;
				}
			}
		}

		// Traducir cada contexto de atributos en lote (Nivel 1 -> Nivel 2 -> Motor).
		$translated_maps = array();
		foreach ( $attr_queue as $ctx => $unique_strings ) {
			$translated_maps[ $ctx ] = $this->translate_unique_map( $unique_strings, $source_lang, $target_lang, $ctx );
		}

		// Segunda pasada de aplicación segura mediante WP_HTML_Tag_Processor.
		$writer = new \WP_HTML_Tag_Processor( $html );
		while ( $writer->next_tag() ) {
			if ( $this->has_excluded_class( $writer ) ) {
				continue;
			}

			$tag = (string) $writer->get_tag();

			// Reescribir enlaces internos <a href="..."> y formularios <form action="...">.
			if ( 'A' === $tag ) {
				$href = $writer->get_attribute( 'href' );
				if ( is_string( $href ) && $this->is_internal_localizable_url( $href, $home_host ) ) {
					$writer->set_attribute( 'href', $this->rewrite_manager->localize_url( $href, $target_lang ) );
				}
			} elseif ( 'FORM' === $tag ) {
				$action = $writer->get_attribute( 'action' );
				if ( is_string( $action ) && $this->is_internal_localizable_url( $action, $home_host ) ) {
					$writer->set_attribute( 'action', $this->rewrite_manager->localize_url( $action, $target_lang ) );
				}
			} elseif ( 'IMG' === $tag && ! empty( $media_map ) ) {
				$src = $writer->get_attribute( 'src' );
				if ( is_string( $src ) && isset( $media_map[ $src ] ) ) {
					$writer->set_attribute( 'src', esc_url_raw( $media_map[ $src ]['url'] ) );
					$writer->remove_attribute( 'srcset' );
					if ( '' !== $media_map[ $src ]['alt'] ) {
						$writer->set_attribute( 'alt', $media_map[ $src ]['alt'] );
					}
				}
			} elseif ( $seo_enabled && 'META' === $tag && $this->is_translatable_meta_tag( $writer ) ) {
				$content = $writer->get_attribute( 'content' );
				if ( is_string( $content ) && isset( $translated_maps['seo_desc'][ $content ] ) ) {
					$writer->set_attribute( 'content', $translated_maps['seo_desc'][ $content ] );
				}
				continue;
			}

			foreach ( self::TRANSLATABLE_ATTRS as $attr_name => $ctx ) {
				$value = $writer->get_attribute( $attr_name );
				if ( is_string( $value ) && isset( $translated_maps[ $ctx ][ $value ] ) ) {
					$writer->set_attribute( $attr_name, $translated_maps[ $ctx ][ $value ] );
				}
			}
		}

		return $writer->get_updated_html();
	}

	/**
	 * Extrae y traduce nodos de texto visibles saltando bloques protegidos y `.notranslate`.
	 *
	 * @param string $html        HTML con atributos ya procesados.
	 * @param string $source_lang Idioma origen.
	 * @param string $target_lang Idioma destino.
	 * @param bool   $live_edit   Activar marcas de edición visual para administradores.
	 * @return string
	 */
	private function process_text_nodes( string $html, string $source_lang, string $target_lang, bool $live_edit ): string {
		// Tokenizar por etiquetas HTML y comentarios sin alterar su contenido literal.
		$tokens = preg_split( '/(<!--.*?-->|<[^>]+>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $tokens ) ) {
			return $html;
		}

		$skip_depth        = 0;
		$notranslate_depth = 0;
		$in_title_tag      = false;
		$text_slots        = array();
		$unique_by_ctx     = array();

		foreach ( $tokens as $idx => $token ) {
			if ( '' === $token ) {
				continue;
			}

			if ( str_starts_with( $token, '<!--' ) ) {
				continue;
			}

			if ( str_starts_with( $token, '<' ) ) {
				$is_closing = str_starts_with( $token, '</' );
				$is_self    = str_ends_with( $token, '/>' );

				if ( preg_match( '/^<\/?\s*([a-zA-Z0-9:-]+)/', $token, $m ) ) {
					$tag = strtoupper( $m[1] );

					if ( 'TITLE' === $tag ) {
						$in_title_tag = ! $is_closing;
					}

					if ( in_array( $tag, self::SKIP_CONTENT_TAGS, true ) ) {
						if ( $is_closing ) {
							$skip_depth = max( 0, $skip_depth - 1 );
						} elseif ( ! $is_self ) {
							$skip_depth++;
						}
					}

					if ( ! $is_closing && ! $is_self && $this->tag_has_notranslate( $token ) ) {
						$notranslate_depth++;
					} elseif ( $is_closing && $notranslate_depth > 0 ) {
						$notranslate_depth = max( 0, $notranslate_depth - 1 );
					}
				}
				continue;
			}

			if ( $skip_depth > 0 || $notranslate_depth > 0 ) {
				continue;
			}

			$trimmed = trim( $token );
			if ( '' === $trimmed || ! $this->is_translatable_text( $trimmed ) ) {
				continue;
			}

			$ctx                         = $in_title_tag ? 'seo_title' : 'general';
			$text_slots[ $idx ]          = array(
				'raw'     => $token,
				'trimmed' => $trimmed,
				'ctx'     => $ctx,
			);
			$unique_by_ctx[ $ctx ][ $trimmed ] = $trimmed;
		}

		if ( empty( $text_slots ) ) {
			return $html;
		}

		$translated_by_ctx = array();
		foreach ( $unique_by_ctx as $ctx => $unique_strings ) {
			$translated_by_ctx[ $ctx ] = $this->translate_unique_map( $unique_strings, $source_lang, $target_lang, $ctx );
		}

		foreach ( $text_slots as $idx => $slot ) {
			$ctx        = $slot['ctx'];
			$trimmed    = $slot['trimmed'];
			$translated = $translated_by_ctx[ $ctx ][ $trimmed ] ?? $trimmed;

			if ( $live_edit && 'seo_title' !== $ctx ) {
				$hash       = TranslationRepository::hash_source( $trimmed, $ctx );
				$wrapped    = sprintf(
					'<twp-edit class="twp-editable" data-twp-hash="%s" data-twp-ctx="%s" data-twp-orig="%s">%s</twp-edit>',
					esc_attr( $hash ),
					esc_attr( $ctx ),
					esc_attr( $trimmed ),
					esc_html( $translated )
				);
				$tokens[ $idx ] = str_replace( $trimmed, $wrapped, $slot['raw'] );
			} else {
				$tokens[ $idx ] = str_replace( $trimmed, $translated, $slot['raw'] );
			}
		}

		return implode( '', $tokens );
	}

	/**
	 * Traduce directamente una lista de cadenas usando caché de 3 niveles, glosario y motor activo.
	 *
	 * Utilizado por el endpoint REST `/translate-batch` para traducción instantánea sin recargar página.
	 *
	 * @param string[] $strings     Lista de cadenas originales.
	 * @param string   $target_lang Idioma destino.
	 * @param string   $context     Contexto semántico.
	 * @return array<string, string> Mapa [texto_original => texto_traducido].
	 */
	public function translate_strings( array $strings, string $target_lang, string $context = 'general' ): array {
		$source_lang = $this->settings->get_source_lang();
		$unique_map  = array();

		foreach ( $strings as $str ) {
			$trimmed = trim( (string) $str );
			if ( '' !== $trimmed && $this->is_translatable_text( $trimmed ) ) {
				$unique_map[ $trimmed ] = $trimmed;
			}
		}

		if ( empty( $unique_map ) || $target_lang === $source_lang ) {
			return $unique_map;
		}

		return $this->translate_unique_map( $unique_map, $source_lang, $target_lang, $context );
	}

	/**
	 * Traduce un mapa de cadenas únicas pasando por Caché Nivel 1 -> Nivel 2 -> Motor + Glosario.
	 *
	 * @param array<string, string> $unique_map  Mapa [texto => texto].
	 * @param string                $source_lang Idioma origen.
	 * @param string                $target_lang Idioma destino.
	 * @param string                $context     Contexto semántico.
	 * @return array<string, string> Mapa [texto_original => texto_traducido].
	 */
	private function translate_unique_map(
		array $unique_map,
		string $source_lang,
		string $target_lang,
		string $context
	): array {
		$originals = array_values( $unique_map );
		$resolved  = $this->cache->resolve_batch( $originals, $source_lang, $target_lang, $context );
		$hits      = $resolved['hits'];
		$misses    = $resolved['misses'];

		if ( ! empty( $misses ) ) {
			try {
				$engine         = $this->engine_factory->resolve_for_context( $context );
				$glossary_rules = $this->glossary_repository->get_active_rules( $source_lang, $target_lang );
				$miss_keys      = array_keys( $misses );
				$miss_values    = array_values( $misses );

				$masked = $this->glossary_filter->mask( $miss_values, $glossary_rules );

				$ctx_obj = new TranslationContext(
					source_lang: $source_lang,
					target_lang: $target_lang,
					tone: (string) $this->settings->get( 'tone', 'neutral' ),
					context: $context,
					glossary: $glossary_rules
				);

				$api_results = $engine->translate_batch( $masked['texts'], $ctx_obj );
				$restored    = $this->glossary_filter->unmask_and_apply( $api_results, $masked['tokens'], $glossary_rules );

				$new_originals    = array();
				$new_translations = array();

				foreach ( $miss_keys as $pos => $orig_idx ) {
					$translated_val               = $restored[ $pos ] ?? $miss_values[ $pos ];
					$hits[ $orig_idx ]            = $translated_val;
					$new_originals[ $orig_idx ]   = $miss_values[ $pos ];
					$new_translations[ $orig_idx ] = $translated_val;
				}

				$this->cache->store_batch(
					$new_originals,
					$new_translations,
					$source_lang,
					$target_lang,
					$engine->get_id(),
					$context
				);
			} catch ( TranslationException $e ) {
				// Degradación elegante: mantener el texto original si la API externa falla.
				foreach ( $misses as $orig_idx => $orig_text ) {
					$hits[ $orig_idx ] = $orig_text;
				}
			}
		}

		$result_map = array();
		foreach ( $originals as $idx => $orig_text ) {
			$result_map[ $orig_text ] = $hits[ $idx ] ?? $orig_text;
		}

		return $result_map;
	}

	/**
	 * Comprueba si una etiqueta en WP_HTML_Tag_Processor contiene clases excluidas (.notranslate).
	 *
	 * @param \WP_HTML_Tag_Processor $processor Procesador actual.
	 * @return bool
	 */
	private function has_excluded_class( \WP_HTML_Tag_Processor $processor ): bool {
		if ( true === $processor->has_class( 'notranslate' ) || 'no' === $processor->get_attribute( 'translate' ) ) {
			return true;
		}

		$selectors = $this->settings->get( 'excluded_selectors', array() );
		if ( is_array( $selectors ) ) {
			foreach ( $selectors as $selector ) {
				if ( is_string( $selector ) && str_starts_with( $selector, '.' ) ) {
					$class_name = ltrim( $selector, '.' );
					if ( '' !== $class_name && true === $processor->has_class( $class_name ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Comprueba si una etiqueta <meta> contiene metadatos SEO/Social traducibles.
	 *
	 * @param \WP_HTML_Tag_Processor $processor Procesador actual.
	 * @return bool
	 */
	private function is_translatable_meta_tag( \WP_HTML_Tag_Processor $processor ): bool {
		$name     = strtolower( (string) $processor->get_attribute( 'name' ) );
		$property = strtolower( (string) $processor->get_attribute( 'property' ) );

		$allowed_names = array( 'description', 'twitter:title', 'twitter:description' );
		$allowed_props = array( 'og:title', 'og:description', 'og:site_name' );

		return in_array( $name, $allowed_names, true ) || in_array( $property, $allowed_props, true );
	}

	/**
	 * Determina si una etiqueta HTML cruda contiene `notranslate` o `translate="no"`.
	 *
	 * @param string $tag_html Etiqueta HTML de apertura.
	 * @return bool
	 */
	private function tag_has_notranslate( string $tag_html ): bool {
		if ( preg_match( '/\btranslate\s*=\s*["\']no["\']/i', $tag_html ) ) {
			return true;
		}

		return (bool) preg_match( '/\bclass\s*=\s*["\'][^"\']*\bnotranslate\b[^"\']*["\']/i', $tag_html );
	}

	/**
	 * Filtra cadenas puramente numéricas, símbolos o entidades sin texto lingüístico.
	 *
	 * @param string $text Texto recortado.
	 * @return bool
	 */
	private function is_translatable_text( string $text ): bool {
		$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return (bool) preg_match( '/\p{L}{2,}/u', $decoded );
	}

	/**
	 * Determina si un enlace `href`/`action` apunta al mismo sitio y debe localizarse.
	 *
	 * @param string $url       URL del atributo.
	 * @param string $home_host Host principal de WordPress.
	 * @return bool
	 */
	private function is_internal_localizable_url( string $url, string $home_host ): bool {
		if ( '' === $url || str_starts_with( $url, '#' ) || str_starts_with( $url, 'mailto:' ) || str_starts_with( $url, 'tel:' ) || str_starts_with( $url, 'javascript:' ) ) {
			return false;
		}

		if ( str_contains( $url, '/wp-admin' ) || str_contains( $url, '/wp-login.php' ) || str_contains( $url, '/wp-content/' ) ) {
			return false;
		}

		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return true;
		}

		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		return '' !== $host && strtolower( $host ) === strtolower( $home_host );
	}
}
