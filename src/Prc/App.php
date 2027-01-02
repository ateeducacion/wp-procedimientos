<?php
/**
 * Application bootstrap for the procedures CPT app.
 *
 * @package Prc
 */

namespace Prc;

use Prc\Access\ApplicationActions;
use Prc\Access\ProcedureAccess;
use Prc\Access\SiteRest;
use Prc\Admin\ProcedureAdmin;
use Prc\Admin\Settings;
use Prc\Centre\CentreCatalogueSync;
use Prc\Domain\CentreCatalog;
use Prc\Meta\ApplicationMetaRegistration;
use Prc\Meta\ProcedureMetaRegistration;
use Prc\Notifications\Mailer;
use Prc\PostType\ApplicationPostType;
use Prc\PostType\PlanItemPostType;
use Prc\PostType\ProcedurePostType;
use Prc\PublicFront\ApplicationExport;
use Prc\PublicFront\ApplicationHistory;
use Prc\PublicFront\ApplicationOperations;
use Prc\PublicFront\Applications;
use Prc\PublicFront\ApplicationFiles;
use Prc\PublicFront\LinkCopies;
use Prc\PublicFront\ApplyForm;
use Prc\PublicFront\Assets;
use Prc\PublicFront\DraftNotice;
use Prc\PublicFront\EditLock;
use Prc\PublicFront\Help;
use Prc\PublicFront\Home;
use Prc\PublicFront\MyCentre;
use Prc\PublicFront\Observe;
use Prc\PublicFront\PeopleForm;
use Prc\PublicFront\Plan;
use Prc\PublicFront\PlanForm;
use Prc\PublicFront\ProcedureEditor;
use Prc\PublicFront\ProcedureView;
use Prc\PublicFront\ReceiptSignature;
use Prc\PublicFront\Shell;
use Prc\PublicFront\WithdrawForm;
use Prc\PublicFront\Workspace;
use Prc\Taxonomy\ProcedureTaxonomies;

/**
 * Wires hooks for the modular procedures application.
 *
 * Se llama `App` y no `Plugin` a propósito: el validador de Code Snippets
 * compara los nombres declarados ignorando el namespace, así que un
 * `Prc\Plugin` chocaría con el `Code_Snippets\Plugin` del propio plugin y el
 * snippet se rechazaría con «code did not pass validation».
 */
final class App {

	/**
	 * Option holding the parent page the application pages hang from.
	 *
	 * La escribe `scripts/setup-pages.php` y la lee {@see page_slug()}: sin
	 * ella `get_page_by_path()` buscaría «solicitud» en la raíz del sitio y
	 * no encontraría la hija de «/procedimientos/solicitud».
	 */
	public const PAGES_PARENT = 'prc_pages_parent';

	/**
	 * The front-end modules, in the order they hook.
	 *
	 * El armazón primero: manda al acceso a quien no ha entrado y deja
	 * registrada la hoja de estilos que las pantallas dan por puesta. Luego
	 * cada pantalla engancha su shortcode y, si muta, su manejador de POST en
	 * `init` 20, después de los tipos y sus capacidades. La ficha pública del
	 * procedimiento va al final: no es una pantalla del armazón (ADR-0022).
	 *
	 * @var string[]
	 */
	private const FRONT = array(
		Assets::class,
		Shell::class,
		EditLock::class,
		Applications::class,
		// Los documentos privados de una solicitud: el manejador de descarga y
		// la limpieza al borrarla. **No son adjuntos de WordPress** y no tocan
		// la biblioteca de medios (ADR-0028).
		ApplicationFiles::class,
		LinkCopies::class,
		// La exportación a medida: olvida las elecciones guardadas de un
		// procedimiento borrado para siempre (ADR-0039).
		ApplicationExport::class,
		ApplyForm::class,
		PeopleForm::class,
		// El plan de trabajo: la limpieza al borrar la solicitud y la pantalla
		// del centro (ADR-0055).
		Plan::class,
		PlanForm::class,
		// Retirar, restaurar, la prórroga y en nombre de un centro: lo que
		// escriben y su historial, que escucha las acciones (PLAN-0003, PR 9).
		ApplicationOperations::class,
		ApplicationHistory::class,
		WithdrawForm::class,
		// La firma del justificante: el envío, la descarga y su SRI (ADR-0049).
		ReceiptSignature::class,
		MyCentre::class,
		// La consulta de solo lectura por zona (ADR-0043).
		Observe::class,
		Workspace::class,
		ProcedureEditor::class,
		Home::class,
		// La ayuda: dos guías y las preguntas frecuentes (ADR-0045).
		Help::class,
		ProcedureView::class,
		// Un procedimiento en borrador avisa en vez de dar el 404 del tema (ADR-0047).
		DraftNotice::class,
	);

	/**
	 * Boot the application (idempotent).
	 *
	 * @return void
	 */
	public static function boot(): void {
		static $booted = false;
		if ( $booted ) {
			return;
		}
		$booted = true;

		add_action( 'init', array( ProcedureTaxonomies::class, 'register' ), 9 );
		add_action( 'init', array( ProcedurePostType::class, 'register' ), 10 );
		add_action( 'init', array( ApplicationPostType::class, 'register' ), 10 );
		add_action( 'init', array( PlanItemPostType::class, 'register' ), 10 );
		add_action( 'init', array( ProcedurePostType::class, 'grant_caps_to_roles' ), 11 );

		ProcedureMetaRegistration::register();
		ApplicationMetaRegistration::register();
		ProcedureAccess::register();
		SiteRest::register();
		ApplicationActions::register();
		CentreCatalog::register();

		// Las páginas cuelgan de una madre si quien despliega lo pidió, y los
		// enlaces del armazón tienen que llevar la ruta entera.
		add_filter( 'prc_page_slug', array( self::class, 'page_slug' ), 10, 2 );

		// El frontal se engancha módulo a módulo y solo si está cargado: si el
		// snippet llega a medias, el sitio no se rompe.
		foreach ( self::FRONT as $modulo ) {
			if ( class_exists( $modulo ) && method_exists( $modulo, 'register' ) ) {
				call_user_func( array( $modulo, 'register' ) );
			}
		}

		// El correo escucha las acciones que emiten las pantallas; ellas no
		// saben de él (ADR-0038).
		Mailer::register();

		ProcedureAdmin::register();
		Settings::register();
		CentreCatalogueSync::register_cron();
	}

	/**
	 * Prefix a section slug with the parent page, when there is one.
	 *
	 * @param string $slug    Page path proposed by the shell.
	 * @param string $section Section key.
	 * @return string
	 */
	public static function page_slug( string $slug, string $section = '' ): string {
		unset( $section );
		$padre = trim( (string) get_option( self::PAGES_PARENT, '' ), '/' );
		if ( '' === $padre || '' === $slug || 0 === strpos( $slug, $padre . '/' ) ) {
			return $slug;
		}
		return $padre . '/' . $slug;
	}
}
