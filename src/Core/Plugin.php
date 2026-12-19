<?php
/**
 * Contenedor principal y orquestador de servicios de TraduceWP.
 *
 * Arquitectura 100% Open Source, traducción instantánea sin recarga ni slugs /en/.
 *
 * @package TraduceWP\Core
 */

declare(strict_types=1);

namespace TraduceWP\Core;

use TraduceWP\Admin\AdminPage;
use TraduceWP\Cache\CacheManager;
use TraduceWP\Database\GlossaryRepository;
use TraduceWP\Database\MediaRepository;
use TraduceWP\Database\TranslationRepository;
use TraduceWP\Engines\EngineFactory;
use TraduceWP\Frontend\Assets;
use TraduceWP\Frontend\SwitcherBlock;
use TraduceWP\Frontend\SwitcherRenderer;
use TraduceWP\Integrations\WooCommerceBridge;
use TraduceWP\Processing\GlossaryFilter;
use TraduceWP\Processing\HtmlProcessor;
use TraduceWP\Rest\LiveEditController;
use TraduceWP\Rest\PublicTranslationController;
use TraduceWP\Rest\RestKernel;
use TraduceWP\Rest\SettingsController;
use TraduceWP\Routing\LanguageDetector;
use TraduceWP\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Instancia singleton del contenedor.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Bandera para evitar doble inicialización.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Devuelve la instancia única del plugin.
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor privado (Singleton).
	 */
	private function __construct() {}

	/**
	 * Inicializa e interconecta todos los servicios y hooks de WordPress.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// 1. Servicios base y seguridad.
		$settings     = new Settings();
		$rate_limiter = new RateLimiter();

		// 2. Repositorios SQL y Caché de 3 niveles.
		$translation_repo = new TranslationRepository();
		$glossary_repo    = new GlossaryRepository();
		$media_repo       = new MediaRepository();
		$cache_manager    = new CacheManager( $translation_repo );

		// 3. Motor de traducción Open Source y filtro de glosario.
		$engine_factory  = new EngineFactory();
		$glossary_filter = new GlossaryFilter();

		// 4. Detector de idioma y Procesador HTML/Texto.
		$detector       = new LanguageDetector( $settings );
		$html_processor = new HtmlProcessor(
			$settings,
			$cache_manager,
			$engine_factory,
			$glossary_repo,
			$glossary_filter,
			$media_repo
		);

		// 5. Frontend (Conmutador personalizable, Bloque Gutenberg, Assets) y WooCommerce.
		$switcher_renderer = new SwitcherRenderer( $settings, $detector );
		$switcher_block    = new SwitcherBlock( $switcher_renderer );
		$frontend_assets   = new Assets( $settings, $detector );
		$wc_bridge         = new WooCommerceBridge( $settings, $detector, $html_processor );

		// 6. REST API segura.
		$rest_kernel = new RestKernel(
			new SettingsController( $settings, $glossary_repo, $translation_repo, $cache_manager ),
			new LiveEditController( $settings, $translation_repo, $cache_manager ),
			new PublicTranslationController( $settings, $rate_limiter, $html_processor )
		);

		// 7. Panel de administración React.
		$admin_page = new AdminPage( $settings );

		// Registro de hooks.
		$switcher_renderer->register();
		$switcher_block->register();
		$frontend_assets->register();
		$wc_bridge->register();
		$rest_kernel->register();
		$admin_page->register();

		// Cron diario de purga de caché expirada.
		add_action(
			Activator::CRON_CLEANUP_HOOK,
			static function () use ( $cache_manager ): void {
				$cache_manager->purge_expired_html();
			}
		);
	}
}
