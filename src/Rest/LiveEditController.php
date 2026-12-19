<?php
/**
 * Controlador REST para el Editor Visual en Tiempo Real (Live Edit).
 *
 * Permite a los administradores corregir cualquier texto traducido directamente
 * desde el frontend y bloquearlo (`is_locked = 1`) contra sobrescrituras de motores.
 *
 * @package TraduceWP\Rest
 */

declare(strict_types=1);

namespace TraduceWP\Rest;

use TraduceWP\Cache\CacheManager;
use TraduceWP\Core\Settings;
use TraduceWP\Database\TranslationRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class LiveEditController
 */
final class LiveEditController {

	/**
	 * Configuración.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Repositorio de traducciones.
	 *
	 * @var TranslationRepository
	 */
	private TranslationRepository $repository;

	/**
	 * Gestor de caché.
	 *
	 * @var CacheManager
	 */
	private CacheManager $cache;

	/**
	 * Constructor.
	 *
	 * @param Settings              $settings   Configuración.
	 * @param TranslationRepository $repository Repositorio de traducciones.
	 * @param CacheManager          $cache      Gestor de caché.
	 */
	public function __construct(
		Settings $settings,
		TranslationRepository $repository,
		CacheManager $cache
	) {
		$this->settings   = $settings;
		$this->repository = $repository;
		$this->cache      = $cache;
	}

	/**
	 * Registra el endpoint de guardado manual de Live Edit.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			SettingsController::NAMESPACE,
			'/live-edit/save',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_override' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'source_text'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'wp_kses_post',
					),
					'translated_text' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'wp_kses_post',
					),
					'target_lang'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'context'         => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'general',
						'sanitize_callback' => 'sanitize_key',
					),
					'lock'            => array(
						'required' => false,
						'type'     => 'boolean',
						'default'  => true,
					),
				),
			)
		);
	}

	/**
	 * Persiste la traducción editada manualmente y purga el caché HTML de ese idioma.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return \WP_REST_Response
	 */
	public function save_override( \WP_REST_Request $request ): \WP_REST_Response {
		$source_text     = trim( (string) $request->get_param( 'source_text' ) );
		$translated_text = trim( (string) $request->get_param( 'translated_text' ) );
		$target_lang     = strtolower( sanitize_key( (string) $request->get_param( 'target_lang' ) ) );
		$context         = sanitize_key( (string) $request->get_param( 'context' ) );
		$lock            = (bool) $request->get_param( 'lock' );

		if ( '' === $source_text || '' === $translated_text ) {
			return new \WP_REST_Response(
				array( 'message' => __( 'El texto original y la traducción son obligatorios.', 'traducewp' ) ),
				422
			);
		}

		if ( ! in_array( $target_lang, $this->settings->get_target_langs(), true ) ) {
			return new \WP_REST_Response(
				array( 'message' => __( 'Idioma destino no válido.', 'traducewp' ) ),
				422
			);
		}

		$source_lang = $this->settings->get_source_lang();
		$hash        = TranslationRepository::hash_source( $source_text, $context );

		$saved = $this->repository->save_manual_override(
			$hash,
			$source_text,
			$translated_text,
			$source_lang,
			$target_lang,
			$context,
			$lock
		);

		if ( $saved ) {
			$this->cache->flush_html_cache( $target_lang );
		}

		return new \WP_REST_Response(
			array(
				'saved'           => $saved,
				'source_hash'     => $hash,
				'translated_text' => $translated_text,
				'locked'          => $lock,
			),
			$saved ? 200 : 500
		);
	}
}
