<?php
/**
 * Procesador de textos y fragmentos HTML con caché de 3 niveles y glosario.
 *
 * @package TraduceWP\Processing
 */

declare(strict_types=1);

namespace TraduceWP\Processing;

use TraduceWP\Cache\CacheManager;
use TraduceWP\Core\Settings;
use TraduceWP\Database\GlossaryRepository;
use TraduceWP\Database\MediaRepository;
use TraduceWP\Engines\EngineFactory;
use TraduceWP\Engines\TranslationContext;
use TraduceWP\Engines\TranslationException;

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
	 * Fábrica del motor Open Source.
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
	 * Constructor.
	 *
	 * @param Settings           $settings            Configuración.
	 * @param CacheManager       $cache               Caché de 3 niveles.
	 * @param EngineFactory      $engine_factory      Fábrica de motores.
	 * @param GlossaryRepository $glossary_repository Repositorio de glosario.
	 * @param GlossaryFilter     $glossary_filter     Filtro de glosario.
	 * @param MediaRepository    $media_repository    Repositorio de medios.
	 */
	public function __construct(
		Settings $settings,
		CacheManager $cache,
		EngineFactory $engine_factory,
		GlossaryRepository $glossary_repository,
		GlossaryFilter $glossary_filter,
		MediaRepository $media_repository
	) {
		$this->settings            = $settings;
		$this->cache               = $cache;
		$this->engine_factory      = $engine_factory;
		$this->glossary_repository = $glossary_repository;
		$this->glossary_filter     = $glossary_filter;
		$this->media_repository    = $media_repository;
	}

	/**
	 * Traduce directamente una lista de cadenas usando caché Nivel 1 -> Nivel 2 -> Motor Open Source.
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
			$normalized = (string) preg_replace( '/\s+/u', ' ', trim( (string) $str ) );
			if ( '' !== $normalized && $this->is_translatable_text( $normalized ) ) {
				$unique_map[ $normalized ] = $normalized;
			}
		}

		if ( empty( $unique_map ) || $target_lang === $source_lang ) {
			return $unique_map;
		}

		return $this->translate_unique_map( $unique_map, $source_lang, $target_lang, $context );
	}

	/**
	 * Procesa un fragmento HTML (ej. AJAX de WooCommerce o correos transaccionales).
	 *
	 * @param string $html        HTML original.
	 * @param string $target_lang Idioma destino.
	 * @param string $current_url Identificador de URL para Nivel 3.
	 * @param bool   $live_edit   Reservado para compatibilidad.
	 * @return string HTML traducido.
	 */
	public function process( string $html, string $target_lang, string $current_url, bool $live_edit = false ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$source_lang    = $this->settings->get_source_lang();
		$use_html_cache = ! $live_edit && ! empty( $this->settings->get( 'enable_html_cache', true ) );
		$fragment_hash  = hash( 'sha256', $html );

		if ( $use_html_cache ) {
			$cached_html = $this->cache->get_html_fragment( $fragment_hash, $target_lang );
			if ( null !== $cached_html ) {
				return $cached_html;
			}
		}

		$tokens = preg_split( '/(<!--.*?-->|<[^>]+>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $tokens ) ) {
			return $html;
		}

		$skip_depth = 0;
		$slots      = array();
		$unique     = array();

		foreach ( $tokens as $idx => $token ) {
			if ( '' === $token || str_starts_with( $token, '<!--' ) ) {
				continue;
			}

			if ( str_starts_with( $token, '<' ) ) {
				$is_closing = str_starts_with( $token, '</' );
				$is_self    = str_ends_with( $token, '/>' );
				if ( preg_match( '/^<\/?\s*([a-zA-Z0-9:-]+)/', $token, $m ) ) {
					$tag = strtoupper( $m[1] );
					if ( in_array( $tag, self::SKIP_CONTENT_TAGS, true ) ) {
						$skip_depth = $is_closing ? max( 0, $skip_depth - 1 ) : ( $is_self ? $skip_depth : $skip_depth + 1 );
					}
				}
				continue;
			}

			if ( $skip_depth > 0 ) {
				continue;
			}

			$trimmed = trim( $token );
			if ( '' !== $trimmed && $this->is_translatable_text( $trimmed ) ) {
				$slots[ $idx ]      = array(
					'raw'     => $token,
					'trimmed' => $trimmed,
				);
				$unique[ $trimmed ] = $trimmed;
			}
		}

		if ( ! empty( $unique ) ) {
			$map = $this->translate_unique_map( $unique, $source_lang, $target_lang, 'general' );
			foreach ( $slots as $idx => $slot ) {
				$translated     = $map[ $slot['trimmed'] ] ?? $slot['trimmed'];
				$tokens[ $idx ] = str_replace( $slot['trimmed'], $translated, $slot['raw'] );
			}
		}

		$result = implode( '', $tokens );

		if ( $use_html_cache ) {
			$ttl = (int) $this->settings->get( 'html_cache_ttl', 86400 );
			$this->cache->set_html_fragment( $fragment_hash, $current_url, $target_lang, $result, $ttl );
		}

		return $result;
	}

	/**
	 * Traduce un mapa de cadenas únicas pasando por Caché Nivel 1 -> Nivel 2 -> Motor Open Source.
	 *
	 * @param array<string, string> $unique_map  Mapa [texto => texto].
	 * @param string                $source_lang Idioma origen.
	 * @param string                $target_lang Idioma destino.
	 * @param string                $context     Contexto semántico.
	 * @return array<string, string>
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
					tone: 'neutral',
					context: $context,
					glossary: $glossary_rules
				);

				$api_results = $engine->translate_batch( $masked['texts'], $ctx_obj );
				$restored    = $this->glossary_filter->unmask_and_apply( $api_results, $masked['tokens'], $glossary_rules );

				$new_originals    = array();
				$new_translations = array();

				foreach ( $miss_keys as $pos => $orig_idx ) {
					$translated_val = $restored[ $pos ] ?? $miss_values[ $pos ];
					$hits[ $orig_idx ] = $translated_val;

					// Solo persistir en caché si la traducción es válida y no vacía.
					if ( '' !== trim( $translated_val ) ) {
						$new_originals[ $orig_idx ]    = $miss_values[ $pos ];
						$new_translations[ $orig_idx ] = $translated_val;
					}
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
	 * Filtra cadenas sin contenido lingüístico traducible.
	 *
	 * @param string $text Texto recortado.
	 * @return bool
	 */
	private function is_translatable_text( string $text ): bool {
		$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return (bool) preg_match( '/\p{L}/u', $decoded );
	}
}
