<?php
/**
 * Plugin kernel.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS;

use PublicLMS\Admin\AdminModule;
use PublicLMS\Cli\CliModule;
use PublicLMS\Commerce\Bridges\BridgesModule;
use PublicLMS\Commerce\CommerceModule;
use PublicLMS\Container\Container;
use PublicLMS\Content\ContentModule;
use PublicLMS\Content\Library\ContentBankModule;
use PublicLMS\Content\Library\PortabilityModule;
use PublicLMS\Content\Library\QuestionBanksModule;
use PublicLMS\Core\CoreModule;
use PublicLMS\Core\Edition\Edition;
use PublicLMS\Core\Edition\LiteEdition;
use PublicLMS\Core\Features\FeatureCatalog;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Module;
use PublicLMS\Core\Requirements;
use PublicLMS\Core\Settings\SettingsRegistry;
use PublicLMS\Frontend\Builders\BuildersModule;
use PublicLMS\Frontend\FrontendModule;
use PublicLMS\Learning\LearningModule;
use PublicLMS\Migration\MigrationModule;
use PublicLMS\People\PeopleModule;
use PublicLMS\RestApi\RestApiModule;

defined( 'ABSPATH' ) || exit;

/**
 * Checks requirements, builds the container and boots every available module.
 */
final class Plugin {

	/**
	 * Edition chosen before boot. Free unless the Pro bootstrap registers itself.
	 *
	 * @var Edition|null
	 */
	private static ?Edition $edition = null;

	/**
	 * Booted instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Modules that registered, in boot order.
	 *
	 * @var list<Module>
	 */
	private array $modules = array();

	/**
	 * Constructor.
	 *
	 * @param Container $container       Service container.
	 * @param Edition   $running_edition Running edition.
	 */
	private function __construct(
		private readonly Container $container,
		private readonly Edition $running_edition
	) {
	}

	/**
	 * Choose the edition. Only effective before boot.
	 *
	 * @param Edition $edition Edition to run.
	 */
	public static function use_edition( Edition $edition ): void {
		if ( null === self::$instance ) {
			self::$edition = $edition;
		}
	}

	/**
	 * The edition that is (or will be) running.
	 */
	public static function edition(): Edition {
		self::$edition ??= new LiteEdition();
		return self::$edition;
	}

	/**
	 * Entry point, hooked to plugins_loaded.
	 */
	public static function boot(): void {
		if ( null !== self::$instance ) {
			return;
		}

		$requirements = new Requirements();
		$problems     = $requirements->check();
		if ( array() !== $problems ) {
			$requirements->show_admin_notice( $problems );
			return;
		}

		self::$instance = new self( new Container(), self::edition() );
		self::$instance->start();
	}

	/**
	 * The booted plugin, or null when requirements failed or boot has not run.
	 */
	public static function instance(): ?self {
		return self::$instance;
	}

	/**
	 * Service container.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Modules that registered.
	 *
	 * @return list<Module>
	 */
	public function modules(): array {
		return $this->modules;
	}

	/**
	 * Register kernel services, then register and boot modules.
	 */
	private function start(): void {
		$edition = $this->running_edition;

		$this->container->instance( Edition::class, $edition );
		$this->container->set(
			Features::class,
			static fn(): Features => new Features( $edition, FeatureCatalog::all() )
		);
		$this->container->set( SettingsRegistry::class, static fn(): SettingsRegistry => new SettingsRegistry() );

		// Modules in boot order: content first (post types), then everything that uses them.
		$modules = array_merge(
			array( new CoreModule(), new ContentModule(), new QuestionBanksModule(), new ContentBankModule(), new PortabilityModule(), new FrontendModule(), new BuildersModule(), new LearningModule(), new PeopleModule(), new CommerceModule(), new BridgesModule(), new MigrationModule(), new RestApiModule(), new AdminModule(), new CliModule() ),
			$edition->modules()
		);

		/**
		 * Filter the modules that load.
		 *
		 * @since 0.1.0
		 * @param list<Module> $modules Module instances in registration order.
		 * @param Edition      $edition Running edition.
		 */
		$modules = apply_filters( 'publms_modules', $modules, $edition );

		$features = $this->container->get( Features::class );
		foreach ( (array) $modules as $module ) {
			if ( ! $module instanceof Module ) {
				continue;
			}
			$feature = $module->feature();
			if ( null !== $feature && ! $features->is_available( $feature ) ) {
				continue;
			}
			$module->register( $this->container );
			$this->modules[] = $module;
		}

		foreach ( $this->modules as $module ) {
			$module->boot( $this->container );
		}

		/**
		 * Fires once every module has booted.
		 *
		 * @since 0.1.0
		 * @param Plugin $plugin Plugin kernel.
		 */
		do_action( 'publms_loaded', $this );
	}
}
