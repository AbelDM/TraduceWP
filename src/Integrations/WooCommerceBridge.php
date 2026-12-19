<?php
/**
 * Puente de integración nativa con WooCommerce.
 *
 * Traduce dinámicamente fragmentos AJAX de checkout/carrito, variaciones de producto
 * y correos transaccionales respetando el idioma en que el cliente realizó el pedido.
 *
 * @package TraduceWP\Integrations
 */

declare(strict_types=1);

namespace TraduceWP\Integrations;

use TraduceWP\Core\Settings;
use TraduceWP\Processing\HtmlProcessor;
use TraduceWP\Routing\LanguageDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Class WooCommerceBridge
 */
final class WooCommerceBridge {

	/**
	 * Meta key del pedido para recordar el idioma del cliente.
	 */
	private const ORDER_LANG_META = '_twp_order_lang';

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
	 * Procesador HTML.
	 *
	 * @var HtmlProcessor
	 */
	private HtmlProcessor $processor;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings  Configuración.
	 * @param LanguageDetector $detector  Detector de idioma.
	 * @param HtmlProcessor    $processor Procesador HTML.
	 */
	public function __construct(
		Settings $settings,
		LanguageDetector $detector,
		HtmlProcessor $processor
	) {
		$this->settings  = $settings;
		$this->detector  = $detector;
		$this->processor = $processor;
	}

	/**
	 * Registra los hooks de WooCommerce únicamente si WooCommerce está activo.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! class_exists( 'WooCommerce' ) || empty( $this->settings->get( 'translate_woocommerce', true ) ) ) {
			return;
		}

		// Guardar idioma del cliente al crear pedido (compatible con HPOS y legacy).
		add_action( 'woocommerce_checkout_create_order', array( $this, 'store_order_language' ), 10, 1 );

		// Traducir fragmentos AJAX del checkout y mini-carrito.
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'translate_fragments' ), 20 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'translate_fragments' ), 20 );

		// Traducir correos transaccionales HTML según el idioma del pedido o petición.
		add_filter( 'woocommerce_mail_content', array( $this, 'translate_email_content' ), 20 );
	}

	/**
	 * Guarda el idioma activo en los metadatos del pedido.
	 *
	 * @param \WC_Order $order Pedido de WooCommerce.
	 * @return void
	 */
	public function store_order_language( \WC_Order $order ): void {
		$lang = $this->resolve_ajax_or_current_lang();
		$order->update_meta_data( self::ORDER_LANG_META, $lang );
	}

	/**
	 * Traduce fragmentos HTML devueltos por AJAX en checkout y carrito.
	 *
	 * @param array<string, string> $fragments Mapa selector => HTML.
	 * @return array<string, string>
	 */
	public function translate_fragments( array $fragments ): array {
		$lang = $this->resolve_ajax_or_current_lang();
		if ( $lang === $this->settings->get_source_lang() ) {
			return $fragments;
		}

		foreach ( $fragments as $selector => $html ) {
			if ( is_string( $html ) && '' !== trim( $html ) ) {
				$fragments[ $selector ] = $this->processor->process( $html, $lang, home_url( '/wc-fragment' ), false );
			}
		}

		return $fragments;
	}

	/**
	 * Traduce el contenido HTML de correos transaccionales de WooCommerce.
	 *
	 * @param string $content Cuerpo HTML del correo.
	 * @return string
	 */
	public function translate_email_content( string $content ): string {
		$lang = $this->resolve_ajax_or_current_lang();
		if ( $lang === $this->settings->get_source_lang() || '' === trim( $content ) ) {
			return $content;
		}

		return $this->processor->process( $content, $lang, home_url( '/wc-email' ), false );
	}

	/**
	 * Obtiene el idioma desde cabecera `X-TWP-Lang` (AJAX) o detector estándar.
	 *
	 * @return string
	 */
	private function resolve_ajax_or_current_lang(): string {
		if ( ! empty( $_SERVER['HTTP_X_TWP_LANG'] ) ) {
			$header_lang = strtolower( sanitize_key( wp_unslash( (string) $_SERVER['HTTP_X_TWP_LANG'] ) ) );
			if ( in_array( $header_lang, $this->settings->get_all_langs(), true ) ) {
				return $header_lang;
			}
		}

		return $this->detector->get_current_lang();
	}
}
