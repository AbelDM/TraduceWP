<?php
/**
 * Contenedor principal y orquestador de servicios de TraduceWP.
 *
 * Ensambla e inicializa todos los subsistemas del plugin siguiendo inyección
 * de dependencias explícita.
 *
 * @package TraduceWP\Core
 */

declare(strict_types=1);

namespace TraduceWP\Core;

use TraduceWP\Admin\AdminPage;
use TraduceWP\Cache\CacheManager;
use TraduceWP\Database\GlossaryRepository;
use TraduceWP\Database\MediaRepository;
use TraduceWP\Database\SlugRepository;
use TraduceWP\Database\TranslationRepository;
use TraduceWP\Engines\EngineFactory;
use TraduceWP\Frontend\Assets;
use TraduceWP\Frontend\SwitcherBlock;
use TraduceWP\Frontend\SwitcherRenderer;
use TraduceWP\Integrations\WooCommerceBridge;
use TraduceWP\Processing\GlossaryFilter;
use TraduceWP\Processing\HtmlProcessor;
use TraduceWP\Processing\OutputBuffer;
use TraduceWP\Rest\LiveEditController;
use TraduceWP\Rest\PublicTranslationController;
use TraduceWP\Rest\RestKernel;
use TraduceWP\Rest\SettingsController;
use TraduceWP\Routing\LanguageDetector;
use TraduceWP\Routing\RewriteManager;
use TraduceWP\Security\Crypto;
use TraduceWP\Security\RateLimiter;
use TraduceWP\SEO\HreflangManager;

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
		$crypto       = new Crypto();
		$rate_limiter = new RateLimiter();

		// 2. Repositorios SQL y Caché de 3 niveles.
		$translation_repo = new TranslationRepository();
		$glossary_repo    = new GlossaryRepository();
		$slug_repo        = new SlugRepository();
		$media_repo       = new MediaRepository();
		$cache_manager    = new CacheManager( $translation_repo );

		// 3. Motores de traducción y filtros.
		$engine_factory  = new EngineFactory( $crypto );
		$glossary_filter = new GlossaryFilter();

		// 4. Enrutamiento y SEO internacional.
		$detector        = new LanguageDetector( $settings );
		$rewrite_manager = new RewriteManager( $settings, $detector, $slug_repo );
		$hreflang        = new HreflangManager( $settings, $detector, $rewrite_manager );

		// 5. Procesador HTML y Output Buffering.
		$html_processor = new HtmlProcessor(
			$settings,
			$cache_manager,
			$engine_factory,
			$glossary_repo,
			$glossary_filter,
			$media_repo,
			$rewrite_manager
		);
		$output_buffer = new OutputBuffer( $settings, $detector, $rewrite_manager, $html_processor );

		// 6. Frontend (Conmutador, Bloque Gutenberg, Assets) y WooCommerce.
		$switcher_renderer = new SwitcherRenderer( $settings, $detector, $rewrite_manager );
		$switcher_block    = new SwitcherBlock( $switcher_renderer );
		$frontend_assets   = new Assets( $settings, $detector, $output_buffer );
		$wc_bridge         = new WooCommerceBridge( $settings, $detector, $html_processor );

		// 7. REST API segura.
		$rest_kernel = new RestKernel(
			new SettingsController( $settings, $crypto, $glossary_repo, $translation_repo, $cache_manager ),
			new LiveEditController( $settings, $translation_repo, $cache_manager ),
			new PublicTranslationController( $settings, $rate_limiter, $html_processor )
		);

		// 8. Panel de administración React.
		$admin_page = new AdminPage( $settings );

		// Registro de hooks.
		$rewrite_manager->register();
		$hreflang->register();
		$output_buffer->register();
		$switcher_renderer->register();
		$switcher_block->register();
		$frontend_assets->register();
		$wc_bridge->register();
		$rest_kernel->register();
		$admin_page->register();

		// Cron diario de purga de caché HTML de Nivel 3 expirado.
		add_action(
			Activator::CRON_CLEANUP_HOOK,
			static function () use ( $cache_manager ): void {
				$cache_manager->purge_expired_html();
			}
		);
	}
}
