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

		$stored = get_option( self::OPTION_NAME, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$this->cache = wp_parse_args( $stored, self::defaults() );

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
		$merged    = array_merge( $this->all(), $new_values );
		$sanitized = self::sanitize( $merged );
		$updated   = update_option( self::OPTION_NAME, $sanitized, true );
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
	 * Valores por defecto del plugin.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'source_lang'              => 'es',
			'target_langs'             => array( 'en', 'fr', 'pt' ),
			'translation_mode'         => 'instant', // instant (sin recargar ni /en/) | seo_url (/en/ subdirectorio/subdominio).
			'flag_variants'            => array(
				'es' => 'pe', // Perú por defecto; configurable a es, mx, ar, co, cl.
				'en' => 'us', // USA por defecto; configurable a gb, ca, au.
				'pt' => 'br', // Brasil por defecto; configurable a pt.
				'fr' => 'fr', // Francia por defecto; configurable a ca.
				'de' => 'de', // Alemania por defecto; configurable a ch, at.
			),
			'url_structure'            => 'subdirectory',
			'domain_map'               => array(),
			'default_engine'           => 'opensource',
			'libretranslate_url'       => '',
			'context_engines'          => array(),
			'engine_models'            => array(
				'openai'    => 'gpt-4o-mini',
				'anthropic' => 'claude-3-5-haiku-latest',
				'gemini'    => 'gemini-2.5-flash',
			),
			'tone'                     => 'neutral',
			'browser_detect'           => true,
			'browser_detect_mode'      => 'banner',
			'excluded_selectors'       => array( '.notranslate', 'code', 'pre', 'script', 'style' ),
			'excluded_paths'           => array( '/wp-admin/', '/wp-login.php', '/wp-json/' ),
			'translate_slugs'          => true,
			'translate_seo_meta'       => true,
			'translate_woocommerce'    => true,
			'enable_html_cache'        => true,
			'html_cache_ttl'           => 86400,
			'rate_limit_rpm'           => 120,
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

		$allowed_structures = array( 'subdirectory', 'subdomain', 'domain' );
		$allowed_modes      = array( 'instant', 'seo_url' );
		$allowed_engines    = array( 'opensource', 'deepl', 'google', 'openai', 'anthropic', 'gemini' );
		$allowed_tones      = array( 'neutral', 'formal', 'informal', 'technical', 'commercial' );
		$allowed_detect     = array( 'banner', 'redirect', 'off' );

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

		$domain_map = array();
		if ( isset( $input['domain_map'] ) && is_array( $input['domain_map'] ) ) {
			foreach ( $input['domain_map'] as $lang => $host ) {
				$clean_lang = strtolower( substr( sanitize_key( (string) $lang ), 0, 5 ) );
				$clean_host = strtolower( trim( sanitize_text_field( (string) $host ) ) );
				$clean_host = (string) preg_replace( '#^https?://#i', '', $clean_host );
				$clean_host = rtrim( $clean_host, '/' );

				if ( '' !== $clean_lang && '' !== $clean_host ) {
					$domain_map[ $clean_lang ] = $clean_host;
				}
			}
		}

		$context_engines = array();
		if ( isset( $input['context_engines'] ) && is_array( $input['context_engines'] ) ) {
			foreach ( $input['context_engines'] as $ctx => $eng ) {
				$clean_ctx = sanitize_key( (string) $ctx );
				$clean_eng = sanitize_key( (string) $eng );
				if ( '' !== $clean_ctx && in_array( $clean_eng, $allowed_engines, true ) ) {
					$context_engines[ $clean_ctx ] = $clean_eng;
				}
			}
		}

		$engine_models = $defaults['engine_models'];
		if ( isset( $input['engine_models'] ) && is_array( $input['engine_models'] ) ) {
			foreach ( array( 'openai', 'anthropic', 'gemini' ) as $llm ) {
				if ( ! empty( $input['engine_models'][ $llm ] ) ) {
					$engine_models[ $llm ] = sanitize_text_field( (string) $input['engine_models'][ $llm ] );
				}
			}
		}

		$excluded_selectors = array();
		if ( isset( $input['excluded_selectors'] ) && is_array( $input['excluded_selectors'] ) ) {
			foreach ( $input['excluded_selectors'] as $sel ) {
				$clean = trim( sanitize_text_field( (string) $sel ) );
				if ( '' !== $clean ) {
					$excluded_selectors[] = $clean;
				}
			}
		}

		$excluded_paths = array();
		if ( isset( $input['excluded_paths'] ) && is_array( $input['excluded_paths'] ) ) {
			foreach ( $input['excluded_paths'] as $path ) {
				$clean = trim( sanitize_text_field( (string) $path ) );
				if ( '' !== $clean ) {
					$excluded_paths[] = $clean;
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

		$translation_mode   = sanitize_key( (string) ( $input['translation_mode'] ?? $defaults['translation_mode'] ) );
		$libretranslate_url = esc_url_raw( trim( (string) ( $input['libretranslate_url'] ?? '' ) ) );

		$url_structure  = sanitize_key( (string) ( $input['url_structure'] ?? $defaults['url_structure'] ) );
		$default_engine = sanitize_key( (string) ( $input['default_engine'] ?? $defaults['default_engine'] ) );
		$tone           = sanitize_key( (string) ( $input['tone'] ?? $defaults['tone'] ) );
		$detect_mode    = sanitize_key( (string) ( $input['browser_detect_mode'] ?? $defaults['browser_detect_mode'] ) );

		return array(
			'source_lang'              => $source_lang,
			'target_langs'             => $target_langs,
			'translation_mode'         => in_array( $translation_mode, $allowed_modes, true ) ? $translation_mode : 'instant',
			'flag_variants'            => $flag_variants,
			'url_structure'            => in_array( $url_structure, $allowed_structures, true ) ? $url_structure : 'subdirectory',
			'domain_map'               => $domain_map,
			'default_engine'           => in_array( $default_engine, $allowed_engines, true ) ? $default_engine : 'opensource',
			'libretranslate_url'       => $libretranslate_url,
			'context_engines'          => $context_engines,
			'engine_models'            => $engine_models,
			'tone'                     => in_array( $tone, $allowed_tones, true ) ? $tone : 'neutral',
			'browser_detect'           => ! empty( $input['browser_detect'] ),
			'browser_detect_mode'      => in_array( $detect_mode, $allowed_detect, true ) ? $detect_mode : 'banner',
			'excluded_selectors'       => ! empty( $excluded_selectors ) ? array_values( array_unique( $excluded_selectors ) ) : $defaults['excluded_selectors'],
			'excluded_paths'           => ! empty( $excluded_paths ) ? array_values( array_unique( $excluded_paths ) ) : $defaults['excluded_paths'],
			'translate_slugs'          => ! empty( $input['translate_slugs'] ),
			'translate_seo_meta'       => ! empty( $input['translate_seo_meta'] ),
			'translate_woocommerce'    => ! empty( $input['translate_woocommerce'] ),
			'enable_html_cache'        => ! empty( $input['enable_html_cache'] ),
			'html_cache_ttl'           => max( 300, min( 2592000, (int) ( $input['html_cache_ttl'] ?? 86400 ) ) ),
			'rate_limit_rpm'           => max( 5, min( 600, (int) ( $input['rate_limit_rpm'] ?? 60 ) ) ),
			'delete_data_on_uninstall' => ! empty( $input['delete_data_on_uninstall'] ),
		);
	}
}
