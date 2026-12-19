<?php
/**
 * Controlador REST para configuración, estilos del botón, glosario y caché.
 *
 * Sin gestión de API Keys ni servicios de IA de pago.
 *
 * @package TraduceWP\Rest
 */

declare(strict_types=1);

namespace TraduceWP\Rest;

use TraduceWP\Cache\CacheManager;
use TraduceWP\Core\Settings;
use TraduceWP\Database\GlossaryRepository;
use TraduceWP\Database\TranslationRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class SettingsController
 */
final class SettingsController {

	/**
	 * Namespace REST del plugin.
	 */
	public const NAMESPACE = 'traducewp/v1';

	/**
	 * Configuración.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Repositorio de glosario.
	 *
	 * @var GlossaryRepository
	 */
	private GlossaryRepository $glossary;

	/**
	 * Repositorio de traducciones.
	 *
	 * @var TranslationRepository
	 */
	private TranslationRepository $translations;

	/**
	 * Gestor de caché.
	 *
	 * @var CacheManager
	 */
	private CacheManager $cache;

	/**
	 * Constructor.
	 *
	 * @param Settings              $settings     Configuración.
	 * @param GlossaryRepository    $glossary     Repositorio de glosario.
	 * @param TranslationRepository $translations Repositorio de traducciones.
	 * @param CacheManager          $cache        Gestor de caché.
	 */
	public function __construct(
		Settings $settings,
		GlossaryRepository $glossary,
		TranslationRepository $translations,
		CacheManager $cache
	) {
		$this->settings     = $settings;
		$this->glossary     = $glossary;
		$this->translations = $translations;
		$this->cache        = $cache;
	}

	/**
	 * Registra las rutas administrativas en `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/glossary',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_glossary' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_glossary_rule' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/glossary/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_glossary_rule' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'validate_callback' => static fn( mixed $v ): bool => is_numeric( $v ) && (int) $v > 0,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/stats',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_cache_stats' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/flush',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'flush_cache' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);
	}

	/**
	 * Verifica capacidad de administrador.
	 *
	 * @return bool|\WP_Error
	 */
	public function check_admin_permission(): bool|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'twp_forbidden',
				__( 'No tienes permisos para administrar TraduceWP.', 'traducewp' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Devuelve la configuración actual.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'settings' => $this->settings->all(),
			),
			200
		);
	}

	/**
	 * Guarda la configuración sanitizada.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return \WP_REST_Response
	 */
	public function save_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new \WP_REST_Response( array( 'message' => __( 'Cuerpo JSON inválido.', 'traducewp' ) ), 400 );
		}

		$this->settings->update( $params );

		return new \WP_REST_Response(
			array(
				'saved'    => true,
				'settings' => $this->settings->all(),
			),
			200
		);
	}

	/**
	 * Lista todas las reglas del glosario.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_glossary(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'items' => $this->glossary->get_all(),
			),
			200
		);
	}

	/**
	 * Crea una nueva regla de glosario o exclusión.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return \WP_REST_Response
	 */
	public function create_glossary_rule( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new \WP_REST_Response( array( 'message' => __( 'Datos inválidos.', 'traducewp' ) ), 400 );
		}

		$id = $this->glossary->create( $params );
		if ( $id <= 0 ) {
			return new \WP_REST_Response( array( 'message' => __( 'El término origen es obligatorio.', 'traducewp' ) ), 422 );
		}

		$this->cache->flush_html_cache();

		return new \WP_REST_Response(
			array(
				'id'    => $id,
				'items' => $this->glossary->get_all(),
			),
			201
		);
	}

	/**
	 * Elimina una regla del glosario por ID.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return \WP_REST_Response
	 */
	public function delete_glossary_rule( \WP_REST_Request $request ): \WP_REST_Response {
		$id      = (int) $request->get_param( 'id' );
		$deleted = $this->glossary->delete( $id );

		if ( $deleted ) {
			$this->cache->flush_html_cache();
		}

		return new \WP_REST_Response(
			array(
				'deleted' => $deleted,
				'items'   => $this->glossary->get_all(),
			),
			$deleted ? 200 : 404
		);
	}

	/**
	 * Devuelve estadísticas de caché Nivel 2.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_cache_stats(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'stats' => $this->translations->get_stats(),
			),
			200
		);
	}

	/**
	 * Vacía la caché HTML y memoria local.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return \WP_REST_Response
	 */
	public function flush_cache( \WP_REST_Request $request ): \WP_REST_Response {
		$params      = $request->get_json_params();
		$target_lang = is_array( $params ) && ! empty( $params['lang'] )
			? sanitize_key( (string) $params['lang'] )
			: null;

		$this->cache->flush_html_cache( $target_lang );

		return new \WP_REST_Response(
			array(
				'flushed' => true,
				'lang'    => $target_lang,
			),
			200
		);
	}
}
