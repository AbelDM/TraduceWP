<?php
/**
 * Núcleo de registro de todos los controladores REST de TraduceWP.
 *
 * @package TraduceWP\Rest
 */

declare(strict_types=1);

namespace TraduceWP\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Class RestKernel
 */
final class RestKernel {

	/**
	 * Controlador de ajustes/glosario/caché.
	 *
	 * @var SettingsController
	 */
	private SettingsController $settings_controller;

	/**
	 * Controlador de Live Edit.
	 *
	 * @var LiveEditController
	 */
	private LiveEditController $live_edit_controller;

	/**
	 * Controlador público con rate limit.
	 *
	 * @var PublicTranslationController
	 */
	private PublicTranslationController $public_controller;

	/**
	 * Constructor.
	 *
	 * @param SettingsController          $settings_controller  Controlador admin.
	 * @param LiveEditController          $live_edit_controller Controlador Live Edit.
	 * @param PublicTranslationController $public_controller    Controlador público.
	 */
	public function __construct(
		SettingsController $settings_controller,
		LiveEditController $live_edit_controller,
		PublicTranslationController $public_controller
	) {
		$this->settings_controller  = $settings_controller;
		$this->live_edit_controller = $live_edit_controller;
		$this->public_controller    = $public_controller;
	}

	/**
	 * Engancha el registro de rutas en `rest_api_init`.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action(
			'rest_api_init',
			function (): void {
				$this->settings_controller->register_routes();
				$this->live_edit_controller->register_routes();
				$this->public_controller->register_routes();
			}
		);
	}
}
