<?php
/**
 * Bloque nativo de Gutenberg `traducewp/switcher` con renderizado dinámico en servidor.
 *
 * @package TraduceWP\Frontend
 */

declare(strict_types=1);

namespace TraduceWP\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class SwitcherBlock
 */
final class SwitcherBlock {

	/**
	 * Renderizador compartido del conmutador.
	 *
	 * @var SwitcherRenderer
	 */
	private SwitcherRenderer $renderer;

	/**
	 * Constructor.
	 *
	 * @param SwitcherRenderer $renderer Instancia de SwitcherRenderer.
	 */
	public function __construct( SwitcherRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Registra el bloque dinámico en `init`.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Define el bloque `traducewp/switcher` para FSE y Gutenberg.
	 *
	 * @return void
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			'traducewp/switcher',
			array(
				'api_version'     => 3,
				'title'           => __( 'Conmutador de Idiomas (TraduceWP)', 'traducewp' ),
				'category'        => 'widgets',
				'icon'            => 'translation',
				'attributes'      => array(
					'style'      => array(
						'type'    => 'string',
						'default' => 'dropdown',
					),
					'show_flags' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'show_names' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Renderiza el bloque reutilizando `SwitcherRenderer`.
	 *
	 * @param array<string, mixed> $attributes Atributos del bloque.
	 * @return string
	 */
	public function render_block( array $attributes ): string {
		return $this->renderer->render_shortcode(
			array(
				'style'      => (string) ( $attributes['style'] ?? 'dropdown' ),
				'show_flags' => ! empty( $attributes['show_flags'] ) ? '1' : '0',
				'show_names' => ! empty( $attributes['show_names'] ) ? '1' : '0',
			)
		);
	}
}
