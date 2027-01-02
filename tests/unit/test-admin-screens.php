<?php
/**
 * Tests for the screens the application adds to the WordPress desktop.
 *
 * @package Prc
 */

use Prc\Access\CentreScope;
use Prc\Access\ProcedureAccess;
use Prc\Admin\ProcedureAdmin;
use Prc\Admin\Settings;
use Prc\Meta\ApplicationMetaKeys;
use Prc\Meta\ProcedureMetaKeys;
use Prc\Notifications\Mailer;
use Prc\PostType\ApplicationPostType;
use Prc\PostType\ProcedurePostType;
use Prc\PublicFront\PrivacyNotice;
use Prc\PublicFront\View\ProcedureChrome;

/**
 * El escritorio: las columnas de los dos listados, su acotado por ámbito y
 * la pantalla de diagnóstico.
 *
 * La de diagnóstico es justo la que se abre cuando algo no está donde
 * debería, y una columna que revienta tumba el listado entero.
 */
class Test_Admin_Screens extends WP_UnitTestCase {

	use Prc_Fixtures;

	/**
	 * Con el aplicativo arrancado.
	 */
	public function set_up() {
		parent::set_up();
		$this->app();
	}

	/**
	 * Sin dejar el escritorio simulado puesto para el siguiente test.
	 */
	public function tear_down() {
		unset( $GLOBALS['current_screen'] );
		parent::tear_down();
	}

	// ─── Las columnas del listado de procedimientos ────────────────────────

	/**
	 * Ámbito y estado entran justo detrás del título, y no al final.
	 */
	public function test_the_columns_go_right_after_the_title() {
		$columnas = ProcedureAdmin::columns(
			array(
				'cb'    => '',
				'title' => 'Título',
				'date'  => 'Fecha',
			)
		);

		$this->assertSame( array( 'cb', 'title', 'prc_area', 'prc_state', 'date' ), array_keys( $columnas ) );
		$this->assertSame( 'Ámbito', $columnas['prc_area'] );
		$this->assertSame( 'Estado', $columnas['prc_state'] );
	}

	/**
	 * La columna de ámbito enseña los términos; sin ámbito, una raya.
	 */
	public function test_the_area_column_shows_the_terms_or_a_dash() {
		$con = $this->procedure( $this->administrator(), array( $this->area( 'Innovación de prueba' ) ) );
		$sin = $this->procedure( $this->administrator() );

		$this->assertSame( 'Innovación de prueba', $this->celda( 'prc_area', $con ) );
		$this->assertSame( '—', $this->celda( 'prc_area', $sin ) );
	}

	/**
	 * El estado sale derivado, con su etiqueta, y dice cuándo es histórico.
	 */
	public function test_the_state_column_derives_from_the_dates() {
		$procedimiento = $this->procedure(
			$this->administrator(),
			array(),
			array(
				ProcedureMetaKeys::OPENS_AT  => '2020-01-01',
				ProcedureMetaKeys::CLOSES_AT => '2020-01-02',
			)
		);

		$this->assertSame( 'Cerrado', $this->celda( 'prc_state', $procedimiento ) );

		update_post_meta( $procedimiento, ProcedureMetaKeys::ARCHIVED, '1' );
		$this->assertSame( 'Histórico', $this->celda( 'prc_state', $procedimiento ) );
	}

	/**
	 * Una columna que no es nuestra no pinta nada.
	 */
	public function test_a_column_of_somebody_else_prints_nothing() {
		$procedimiento = $this->procedure( $this->administrator() );
		$this->assertSame( '', $this->celda( 'author', $procedimiento ) );
	}

	// ─── Las columnas del listado de solicitudes ───────────────────────────

	/**
	 * Procedimiento, centro y revisión, detrás del título.
	 */
	public function test_the_application_columns_say_what_and_who() {
		$columnas = ProcedureAdmin::application_columns(
			array(
				'cb'    => '',
				'title' => 'Título',
				'date'  => 'Fecha',
			)
		);
		$this->assertSame( array( 'cb', 'title', 'prc_procedure', 'prc_centre', 'prc_review', 'date' ), array_keys( $columnas ) );

		$procedimiento = $this->procedure( $this->administrator(), array(), array(), array( 'post_title' => 'Red de prueba' ) );
		$solicitud     = $this->application( $procedimiento, $this->school_head( 'C0001' ), '', array( ApplicationMetaKeys::REVIEW_STATE => 'amend' ) );

		$this->assertSame( 'Red de prueba', $this->celda_solicitud( 'prc_procedure', $solicitud ) );
		$this->assertSame( 'Centro de prueba (C0001)', $this->celda_solicitud( 'prc_centre', $solicitud ) );
		$this->assertSame( 'A subsanar', $this->celda_solicitud( 'prc_review', $solicitud ) );
	}

	// ─── El acotado de los listados ────────────────────────────────────────

	/**
	 * Cada ámbito ve sus procedimientos y los de sus áreas hijas, y nada más;
	 * sin ámbito, ninguno; administración, todos.
	 */
	public function test_the_procedure_list_is_scoped_by_area() {
		$servicio = $this->area( 'Servicio de prueba' );
		$area     = $this->area( 'Área hija', $servicio );
		$otro     = $this->area( 'Otro ámbito' );
		$admin    = $this->administrator();
		$mio      = $this->procedure( $admin, array( $servicio ) );
		$hijo     = $this->procedure( $admin, array( $area ) );
		$ajeno    = $this->procedure( $admin, array( $otro ) );

		$this->acting_as( $this->manager( array( $servicio ) ) );
		$this->assertEqualsCanonicalizing( array( $mio, $hijo ), $this->listado( ProcedurePostType::POST_TYPE ) );

		$this->acting_as( $this->manager() );
		$this->assertSame( array(), $this->listado( ProcedurePostType::POST_TYPE ), 'sin ámbito, ni una fila' );

		$this->acting_as( $admin );
		$this->assertEqualsCanonicalizing( array( $mio, $hijo, $ajeno ), $this->listado( ProcedurePostType::POST_TYPE ) );
	}

	/**
	 * Y las solicitudes se acotan por el procedimiento del que cuelgan.
	 */
	public function test_the_application_list_is_scoped_by_the_procedure_area() {
		$area  = $this->area( 'Área de prueba' );
		$otro  = $this->area( 'Otro ámbito' );
		$admin = $this->administrator();
		$head  = $this->school_head( 'C0001' );
		$mia   = $this->application( $this->procedure( $admin, array( $area ) ), $head );
		$ajena = $this->application( $this->procedure( $admin, array( $otro ) ), $head );

		$this->acting_as( $this->manager( array( $area ) ) );
		$this->assertSame( array( $mia ), $this->listado( ApplicationPostType::POST_TYPE ) );

		$this->acting_as( $this->manager() );
		$this->assertSame( array(), $this->listado( ApplicationPostType::POST_TYPE ) );

		$this->acting_as( $admin );
		$this->assertEqualsCanonicalizing( array( $mia, $ajena ), $this->listado( ApplicationPostType::POST_TYPE ) );
	}

	/**
	 * Fuera del escritorio el acotado no toca nada: el frontal hace el suyo.
	 */
	public function test_outside_the_desktop_the_query_is_left_alone() {
		$area  = $this->area( 'Área de prueba' );
		$ajeno = $this->procedure( $this->administrator(), array( $area ) );
		$this->acting_as( $this->manager() );

		$this->assertSame( array( $ajeno ), $this->listado( ProcedurePostType::POST_TYPE, false ) );
	}

	// ─── La pantalla de diagnóstico ────────────────────────────────────────

	/**
	 * Quien administra ve el diagnóstico, con los tipos, las taxonomías y el catálogo.
	 */
	public function test_the_diagnostics_screen_lists_what_is_registered() {
		$this->acting_as( $this->administrator() );
		$this->assertTrue( ProcedureAccess::is_manager() );

		ob_start();
		Settings::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Ajustes y diagnóstico de procedimientos', $html );
		foreach ( array( 'Procedimientos', 'Solicitudes', 'Ámbito', 'Curso escolar', 'Catálogo de centros', 'todos los ámbitos' ) as $rotulo ) {
			$this->assertStringContainsString( $rotulo, $html );
		}
		$this->assertStringContainsString( '<td>Registrado</td>', $html );
		$this->assertStringNotContainsString( '<td>Sin registrar</td>', $html );
	}

	/**
	 * «Su acotado» dice de qué centro es la cuenta, no con qué código
	 * solicita: quien tiene todas las capacidades —el superadministrador de
	 * una red— tiene también la de docente, y leería «Sin código de centro»
	 * con el código puesto.
	 */
	public function test_the_diagnostics_show_the_school_the_account_is_from() {
		$admin = $this->administrator();
		get_userdata( $admin )->add_cap( ProcedureAccess::CAP_APPLY_AS_TEACHER );
		update_user_meta( $admin, CentreScope::meta_key(), '90000001' );
		$this->acting_as( $admin );

		$html = $this->settings_screen();

		$this->assertStringContainsString( 'Código de centro: 90000001.', $html );
		$this->assertStringNotContainsString( 'Sin código de centro.', $html );
	}

	/**
	 * El remitente y las copias del correo se guardan desde los ajustes, con
	 * la capacidad del aplicativo, y vacías por defecto.
	 */
	public function test_the_mail_options_are_registered_and_painted() {
		$this->acting_as( $this->administrator() );
		Settings::register_settings();

		$registradas = get_registered_settings();
		foreach ( Mailer::options() as $opcion ) {
			$this->assertArrayHasKey( $opcion, $registradas );
			$this->assertSame( Settings::MAIL_GROUP, $registradas[ $opcion ]['group'] );
			$this->assertSame( '', get_option( $opcion ), $opcion . ' vacía por defecto' );
		}
		$this->assertSame( ProcedureAccess::CAP_MANAGE, apply_filters( 'option_page_capability_' . Settings::MAIL_GROUP, 'manage_options' ) );

		update_option( Mailer::OPTION_FROM, 'no es un correo' );
		$this->assertSame( '', get_option( Mailer::OPTION_FROM ), 'una dirección inválida se queda vacía' );
		update_option( Mailer::OPTION_COPY, ' Copia@Example.org ' );
		$this->assertSame( 'copia@example.org', get_option( Mailer::OPTION_COPY ) );
		update_option( Mailer::OPTION_FROM_NAME, "<b>Nombre</b>\nOtro" );
		$this->assertSame( 'Nombre Otro', get_option( Mailer::OPTION_FROM_NAME ) );

		ob_start();
		Settings::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Correo', $html );
		$this->assertStringNotContainsString( '«Avisos»', $html, 'el taller ya no tiene pestaña «Avisos» (#81)' );
		foreach ( Mailer::options() as $opcion ) {
			$this->assertStringContainsString( 'name="' . $opcion . '"', $html );
		}
		$this->assertMatchesRegularExpression( '/name=[\'"]option_page[\'"] value=[\'"]' . Settings::MAIL_GROUP . '[\'"]/', $html, 'el formulario va por la API de ajustes' );
	}

	/**
	 * El texto de protección de datos se guarda desde los ajustes con la
	 * capacidad del aplicativo, vacío por defecto y saneado como contenido.
	 */
	public function test_the_privacy_notice_is_a_setting_of_the_app() {
		Settings::register_settings();
		$registradas = get_registered_settings();
		$this->assertSame( Settings::PRIVACY_GROUP, $registradas[ PrivacyNotice::OPTION ]['group'] ?? null );
		$this->assertSame( '', get_option( PrivacyNotice::OPTION ), 'vacío por defecto (ADR-0009)' );
		$this->assertSame( '', PrivacyNotice::text() );

		// Lo que comprueba options.php antes de guardar el grupo.
		$capacidad  = apply_filters( 'option_page_capability_' . Settings::PRIVACY_GROUP, 'manage_options' );
		$permitidas = apply_filters( 'allowed_options', array() );
		$this->assertContains( PrivacyNotice::OPTION, (array) ( $permitidas[ Settings::PRIVACY_GROUP ] ?? array() ) );
		$gestion = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $gestion )->add_cap( ProcedureAccess::CAP_MANAGE );
		wp_set_current_user( $gestion );
		$this->assertFalse( current_user_can( 'manage_options' ) );
		$this->assertTrue( current_user_can( $capacidad ), 'con prc_manage_app guarda el texto' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( current_user_can( $capacidad ), 'sin prc_manage_app, no' );

		update_option( PrivacyNotice::OPTION, '<p>Responsable: <a href="https://example.org/">quien sea</a> & cía.</p><script>alert(1)</script><style>p{}</style>' );
		$this->assertSame( '<p>Responsable: <a href="https://example.org/">quien sea</a> &amp; cía.</p>', get_option( PrivacyNotice::OPTION ), 'admite enlaces; ni guiones ni estilos, ni su contenido' );

		$this->acting_as( $this->administrator() );
		$html = $this->settings_screen();
		$this->assertStringContainsString( 'Protección de datos', $html );
		$this->assertStringContainsString( 'name="' . PrivacyNotice::OPTION . '"', $html );
		$this->assertStringContainsString( '&lt;a href=&quot;https://example.org/&quot;&gt;', $html, 'el texto vuelve escapado al campo' );
		$this->assertStringContainsString( 'quien sea&lt;/a&gt; &amp; cía.', $html, 'el & vuelve como se escribió, sin escaparse dos veces' );
		$this->assertMatchesRegularExpression( '/name=[\'"]option_page[\'"] value=[\'"]' . Settings::PRIVACY_GROUP . '[\'"]/', $html );
		$this->assertStringNotContainsString( 'filtro prc_chrome', $html, 'sin filtro, no hay aviso' );
	}

	/**
	 * Lo que guarda Ajustes cabe dentro de un formulario: ni controles ni
	 * etiquetas sin cerrar que lo rompan.
	 */
	public function test_the_privacy_notice_cannot_break_the_form() {
		$limpio = PrivacyNotice::sanitize( '<form action="https://example.org/"><p>Texto <strong>fuerte</p><input name="x" /><button>Ya</button><select><option>1</option></select><textarea>t</textarea><fieldset><label>L</label></fieldset></form>' );
		$this->assertStringStartsWith( '<p>Texto <strong>fuerte</strong></p>', $limpio, 'las etiquetas se cierran' );
		foreach ( array( 'form', 'input', 'button', 'select', 'option', 'textarea', 'fieldset', 'label' ) as $etiqueta ) {
			$this->assertStringNotContainsString( '<' . $etiqueta, $limpio, $etiqueta );
		}
		$this->assertSame( '<p>Sin cerrar</p>', PrivacyNotice::sanitize( '<p>Sin cerrar<script>alert(1)' ) );
		$this->assertSame( '', PrivacyNotice::sanitize( array( 'no' ) ) );
	}

	/**
	 * Si el texto lo fija el filtro del armazón, manda él, y Ajustes lo dice
	 * en vez de guardar en silencio algo que no se va a ver.
	 */
	public function test_the_settings_say_when_the_filter_owns_the_privacy_notice() {
		Settings::register_settings();
		update_option( PrivacyNotice::OPTION, '<p>De los ajustes.</p>' );
		$this->assertSame( '<p>De los ajustes.</p>', PrivacyNotice::text() );
		add_filter(
			ProcedureChrome::HOOK,
			static function ( array $chrome ): array {
				$chrome['privacy_notice'] = '<p>Del filtro.</p>';
				return $chrome;
			}
		);
		$this->assertSame( '<p>Del filtro.</p>', PrivacyNotice::text(), 'el filtro manda encima' );

		$this->acting_as( $this->administrator() );
		$this->assertStringContainsString( 'Este texto lo fija la configuración de la instalación (filtro prc_chrome) y se ignora lo que escriba aquí.', $this->settings_screen() );
	}

	/**
	 * The settings screen, painted.
	 *
	 * @return string
	 */
	private function settings_screen(): string {
		ob_start();
		Settings::render();
		return (string) ob_get_clean();
	}

	/**
	 * Al volver de guardar en `options.php`, la pantalla dice que se guardó.
	 */
	public function test_the_settings_screen_says_it_saved() {
		$this->acting_as( $this->administrator() );
		set_transient(
			'settings_errors',
			array(
				array(
					'setting' => 'general',
					'code'    => 'settings_updated',
					'message' => 'Configuración guardada.',
					'type'    => 'success',
				),
			),
			30
		);
		$_GET['settings-updated'] = 'true';

		ob_start();
		Settings::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Configuración guardada.', $html );
	}

	/**
	 * La pantalla está en el menú, y colgando del listado de procedimientos.
	 */
	public function test_the_diagnostics_screen_hangs_from_the_procedures_menu() {
		global $submenu;
		$this->acting_as( $this->administrator() );

		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- se restaura solo entre tests.
		Settings::menu();

		$padre = 'edit.php?post_type=' . ProcedurePostType::POST_TYPE;
		$this->assertArrayHasKey( $padre, $submenu );
		$this->assertContains( Settings::PAGE, wp_list_pluck( $submenu[ $padre ], 2 ) );
	}

	/**
	 * Lo que pinta una celda del listado de procedimientos.
	 *
	 * @param string $columna Column key.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	private function celda( string $columna, int $post_id ): string {
		ob_start();
		ProcedureAdmin::column_content( $columna, $post_id );
		return trim( (string) ob_get_clean() );
	}

	/**
	 * Lo que pinta una celda del listado de solicitudes.
	 *
	 * @param string $columna Column key.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	private function celda_solicitud( string $columna, int $post_id ): string {
		ob_start();
		ProcedureAdmin::application_column_content( $columna, $post_id );
		return trim( (string) ob_get_clean() );
	}

	/**
	 * The IDs the main list query returns for whoever is logged in.
	 *
	 * La consulta principal del escritorio, simulada: `set_current_screen()`
	 * hace que `is_admin()` diga que sí, y ponerla en `$wp_the_query` hace
	 * que `is_main_query()` diga que sí. `pre_get_posts` hace el resto.
	 *
	 * @param string $tipo      Post type.
	 * @param bool   $escritorio Whether to simulate the desktop.
	 * @return int[]
	 */
	private function listado( string $tipo, bool $escritorio = true ): array {
		if ( $escritorio ) {
			set_current_screen( 'edit-' . $tipo );
		} else {
			unset( $GLOBALS['current_screen'] );
		}
		$query                   = new WP_Query();
		$GLOBALS['wp_the_query'] = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WP_UnitTestCase lo repone en tear_down.
		$query->query(
			array(
				'post_type'      => $tipo,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		return array_map( 'intval', $query->posts );
	}
}
