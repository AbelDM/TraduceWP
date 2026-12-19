<?php
/**
 * Captura optimizada de salida HTML mediante Output Buffering (`ob_start`).
 *
 * Se activa exclusivamente en peticiones frontend traducibles, evitando cualquier
 * sobrecarga en WP Admin, REST API, AJAX, Cron, Feeds o rutas excluidas.
 *
 * @package TraduceWP\Processing
 */

declare(strict_types=1);

namespace TraduceWP\Processing;

use TraduceWP\Core\Settings;
use TraduceWP\Routing\LanguageDetector;
use TraduceWP\Routing\RewriteManager;

defined( 'ABSPATH' ) || exit;

/**
 * Class OutputBuffer
 */
final class OutputBuffer {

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
	 * Procesador HTML.
	 *
	 * @var HtmlProcessor
	 */
	private HtmlProcessor $processor;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings        Configuración.
	 * @param LanguageDetector $detector        Detector de idioma.
	 * @param RewriteManager   $rewrite_manager Gestor de reescritura.
	 * @param HtmlProcessor    $processor       Procesador HTML.
	 */
	public function __construct(
		Settings $settings,
		LanguageDetector $detector,
		RewriteManager $rewrite_manager,
		HtmlProcessor $processor
	) {
		$this->settings        = $settings;
		$this->detector        = $detector;
		$this->rewrite_manager = $rewrite_manager;
		$this->processor       = $processor;
	}

	/**
	 * Registra el inicio del buffer en `template_redirect`.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'start' ), 100 );
	}

	/**
	 * Inicia `ob_start()` si la petición corresponde a un documento HTML traducible.
	 *
	 * @return void
	 */
	public function start(): void {
		if ( ! $this->should_buffer() ) {
			return;
		}

		$target_lang = $this->detector->get_current_lang();
		$current_url = $this->rewrite_manager->get_current_url();
		$live_edit   = $this->is_live_edit_active();

		ob_start(
			function ( string $buffer ) use ( $target_lang, $current_url, $live_edit ): string {
				if ( '' === trim( $buffer ) || ! $this->looks_like_html( $buffer ) ) {
					return $buffer;
				}

				return $this->processor->process( $buffer, $target_lang, $current_url, $live_edit );
			}
		);
	}

	/**
	 * Evalúa si el modo Live Edit está autorizado y activo para el usuario actual.
	 *
	 * @return bool
	 */
	public function is_live_edit_active(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested = isset( $_GET['twp_live_edit'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['twp_live_edit'] ) );

		return $requested && is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Determina si la petición actual debe pasar por el motor de traducción.
	 *
	 * @return bool
	 */
	private function should_buffer(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || is_trackback() ) {
			return false;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		if ( '1' === (string) get_query_var( 'twp_sitemap', '' ) ) {
			return false;
		}

		if ( ! $this->detector->is_translated_request() ) {
			return false;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '/';

		$excluded_paths = $this->settings->get( 'excluded_paths', array() );
		if ( is_array( $excluded_paths ) ) {
			foreach ( $excluded_paths as $excluded ) {
				if ( is_string( $excluded ) && '' !== $excluded && str_contains( $request_uri, $excluded ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Comprueba de forma rápida que el buffer corresponde a un documento HTML.
	 *
	 * @param string $buffer Contenido del buffer de salida.
	 * @return bool
	 */
	private function looks_like_html( string $buffer ): bool {
		$sample = ltrim( substr( $buffer, 0, 256 ) );

		return stripos( $sample, '<!doctype html' ) === 0
			|| stripos( $sample, '<html' ) === 0
			|| str_contains( $buffer, '<body' );
	}
}
