<?php
/**
 * Tests for who fills the work plan for being on the list of people of its application.
 *
 * @package Prc
 */

use Prc\Access\ProcedureAccess;
use Prc\Domain\ProcedureState;
use Prc\Meta\ApplicationMetaKeys;
use Prc\Meta\ProcedureMetaKeys;
use Prc\PublicFront\People;
use Prc\PublicFront\Plan;
use Prc\PublicFront\PlanForm;
use Prc\PublicFront\Shell;

/**
 * El plan de trabajo lo rellenan también las personas de la lista (ADR-0056).
 *
 * Un papel de «Participantes» puede llevar «Rellena el plan de trabajo». La
 * cuenta cuyo correo es el de una fila con ese papel escribe el plan de esa
 * solicitud y nada más: ni la solicitud, ni la lista, ni el plan de otro
 * centro. Quien decide es `ProcedureAccess::fills_plan()`.
 */
class Test_Plan_By_List extends WP_UnitTestCase {

	use Prc_Fixtures;

	/**
	 * Con el aplicativo, sus páginas y un catálogo inventado.
	 */
	public function set_up() {
		parent::set_up();
		$this->app();
		$this->pages();
		Plan::register();
		remove_all_filters( 'prc_centres' );
		add_filter(
			'prc_centres',
			static function (): array {
				return array(
					array(
						'code'      => 'C0001',
						'name'      => 'Centro de prueba Norte',
						'ownership' => ProcedureMetaKeys::OWNERSHIP_PUBLIC,
					),
					array(
						'code'      => 'C0002',
						'name'      => 'Centro de prueba Sur',
						'ownership' => ProcedureMetaKeys::OWNERSHIP_PUBLIC,
					),
				);
			}
		);
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	/**
	 * Limpia lo que la pantalla lee de la petición.
	 */
	public function tear_down() {
		$_GET  = array();
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Un procedimiento publicado que pide plan y lista: la coordinación
	 * rellena el plan; quien solo participa, no.
	 *
	 * @param array<string, mixed> $lista Overrides of the people specification.
	 * @return int
	 */
	private function procedimiento( array $lista = array() ): int {
		$area = $this->area( 'Ámbito del plan' );
		$hoy  = ProcedureState::today();
		return $this->procedure(
			$this->manager( array( $area ) ),
			array( $area ),
			array(
				ProcedureMetaKeys::PLAN_SPEC   => array(
					'enabled' => true,
					'fields'  => array(
						array(
							'label'    => 'Nombre de la acción',
							'type'     => 'text',
							'required' => true,
						),
					),
				),
				ProcedureMetaKeys::PEOPLE_SPEC => $lista + array(
					'enabled'   => true,
					'roles'     => array(
						array(
							'key'        => 'r1',
							'label'      => 'Coordinación',
							'fills_plan' => true,
						),
						array(
							'key'   => 'r2',
							'label' => 'Participante',
						),
					),
					'max'       => 10,
					'opens_at'  => gmdate( 'Y-m-d', (int) strtotime( $hoy . ' -1 day' ) ),
					'closes_at' => gmdate( 'Y-m-d', (int) strtotime( $hoy . ' +1 day' ) ),
				),
			),
			array( 'post_title' => 'Red de prueba' )
		);
	}

	/**
	 * Una persona de la lista.
	 *
	 * @param string $correo Email.
	 * @param string $papel  Role key.
	 * @param string $dni    DNI.
	 * @return array<string, string>
	 */
	private function persona( string $correo, string $papel = 'r1', string $dni = '12345678Z' ): array {
		return array(
			'name'    => 'Ana',
			'surname' => 'Pérez Díaz',
			'dni'     => $dni,
			'email'   => $correo,
			'phone'   => '',
			'role'    => $papel,
			'group'   => '',
		);
	}

	/**
	 * Una cuenta cualquiera del sitio, sin centro ni capacidad del aplicativo.
	 *
	 * @param string $correo Email of the account.
	 * @return int
	 */
	private function cuenta( string $correo ): int {
		return (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => $correo,
			)
		);
	}

	/**
	 * La dirección da de alta a una persona en la lista de su solicitud.
	 *
	 * @param int                   $solicitud Application.
	 * @param int                   $direccion Who does it.
	 * @param array<string, string> $persona   The person.
	 * @return void
	 */
	private function alta( int $solicitud, int $direccion, array $persona ): void {
		$res = People::add( $solicitud, $direccion, $persona );
		$this->assertTrue( $res['ok'], $res['error'] );
	}

	/**
	 * Quien está en la lista con un papel que rellena el plan lo escribe con
	 * su cuenta. No ve la solicitud ni toca la lista, y el plan de otro
	 * centro le queda tan cerrado como a cualquiera.
	 */
	public function test_a_person_on_the_list_with_a_plan_role_writes_the_plan_and_nothing_else() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$ajena         = $this->application( $procedimiento, $this->school_head( 'C0002' ) );
		$this->alta( $solicitud, $direccion, $this->persona( 'ana@example.org' ) );
		$this->alta( $solicitud, $direccion, $this->persona( 'luis@example.org', 'r2', '87654321X' ) );

		$coordina  = $this->cuenta( 'ana@example.org' );
		$participa = $this->cuenta( 'luis@example.org' );
		$nadie     = $this->cuenta( 'otra@example.org' );

		$this->assertTrue( ProcedureAccess::fills_plan( $coordina, $solicitud ) );
		$this->assertTrue( ProcedureAccess::can_view_plan( $coordina, $solicitud ) );
		$this->assertTrue( user_can( $coordina, ProcedureAccess::CAP_EDIT_PLAN, $solicitud ) );

		$this->acting_as( $coordina );
		$alta = Plan::add( $solicitud, array( 'answers' => array( 'q1' => 'Huerto escolar' ) ) );
		$this->assertTrue( $alta['ok'], $alta['error'] );
		$this->assertSame( $coordina, Plan::history( (int) $alta['id'] )[0]['user'], 'El historial dice que fue ella.' );

		// Nada más que el plan.
		$this->assertFalse( ProcedureAccess::can_view_application( $coordina, $solicitud ) );
		$this->assertFalse( user_can( $coordina, 'read_post', $solicitud ) );
		$this->assertFalse( user_can( $coordina, 'edit_post', $solicitud ) );
		$this->assertFalse( ProcedureAccess::can_edit_people( $coordina, $solicitud ) );
		$this->assertFalse( user_can( $coordina, 'edit_post', (int) $alta['id'] ), 'La acción solo se escribe por la pantalla.' );
		$this->assertTrue( user_can( $coordina, 'read_post', (int) $alta['id'] ) );

		// Ni el plan de otro centro, ni quien está con otro papel, ni quien no está.
		$this->assertFalse( ProcedureAccess::can_view_plan( $coordina, $ajena ) );
		$this->assertFalse( Plan::add( $ajena, array( 'answers' => array( 'q1' => 'Colada' ) ) )['ok'] );
		foreach ( array( $participa, $nadie, 0 ) as $uid ) {
			$this->assertFalse( ProcedureAccess::fills_plan( $uid, $solicitud ) );
			$this->assertFalse( ProcedureAccess::can_view_plan( $uid, $solicitud ) );
			$this->assertFalse( user_can( $uid, ProcedureAccess::CAP_EDIT_PLAN, $solicitud ) );
		}
	}

	/**
	 * El relevo no pide nada a nadie: al cambiar el correo de la fila, entra
	 * la persona nueva y la anterior deja de entrar.
	 */
	public function test_replacing_the_person_on_the_list_moves_the_access() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$this->alta( $solicitud, $direccion, $this->persona( 'ana@example.org' ) );
		$antes   = $this->cuenta( 'ana@example.org' );
		$despues = $this->cuenta( 'berta@example.org' );
		$this->assertTrue( ProcedureAccess::can_edit_plan( $antes, $solicitud ) );
		$this->assertFalse( ProcedureAccess::can_edit_plan( $despues, $solicitud ) );

		$fila = People::of( $solicitud )[0];
		$res  = People::change( $solicitud, $direccion, $fila['id'], \Prc\Domain\ApplicationPeople::fingerprint( $fila ), $this->persona( 'berta@example.org', 'r1', '87654321X' ) );
		$this->assertTrue( $res['ok'], $res['error'] );

		$this->assertFalse( ProcedureAccess::can_edit_plan( $antes, $solicitud ) );
		$this->assertTrue( ProcedureAccess::can_edit_plan( $despues, $solicitud ) );
	}

	/**
	 * El correo se compara sin mirar mayúsculas, y una instalación puede
	 * decir que una cuenta tiene más de uno (`prc_account_emails`).
	 */
	public function test_the_match_ignores_case_and_takes_the_aliases_an_installation_declares() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$this->alta( $solicitud, $direccion, $this->persona( 'Ana.Perez@Example.org' ) );

		$this->assertTrue( ProcedureAccess::fills_plan( $this->cuenta( 'ana.perez@EXAMPLE.org' ), $solicitud ) );

		$alias = $this->cuenta( 'aperez@otro.example.org' );
		$this->assertFalse( ProcedureAccess::fills_plan( $alias, $solicitud ) );
		add_filter(
			'prc_account_emails',
			static function ( array $correos, int $user_id ) use ( $alias ): array {
				return $user_id === $alias ? array_merge( $correos, array( 'ANA.PEREZ@example.org' ) ) : $correos;
			},
			10,
			2
		);
		$this->assertTrue( ProcedureAccess::fills_plan( $alias, $solicitud ) );
		$this->assertFalse( ProcedureAccess::fills_plan( $this->cuenta( 'otra@example.org' ), $solicitud ) );
	}

	/**
	 * Falla en cerrado: con la lista apagada o el papel sin la marca nadie
	 * entra por ella, y lo que cierra el plan al centro se lo cierra igual.
	 */
	public function test_the_list_opens_nothing_when_switched_off_and_the_plan_closes_for_everyone() {
		$direccion = $this->school_head( 'C0001' );
		$coordina  = $this->cuenta( 'ana@example.org' );
		$fila      = array( array( 'id' => 'abc123abc123' ) + $this->persona( 'ana@example.org' ) );

		$apagada   = $this->procedimiento( array( 'enabled' => false ) );
		$solicitud = $this->application( $apagada, $direccion, '', array( ApplicationMetaKeys::PEOPLE => $fila ) );
		$this->assertFalse( ProcedureAccess::fills_plan( $coordina, $solicitud ) );
		$this->assertFalse( ProcedureAccess::can_view_plan( $coordina, $solicitud ) );

		// Un histórico se lee y no se escribe; una solicitud excluida, tampoco.
		$historico = $this->procedimiento();
		$solicitud = $this->application( $historico, $direccion, '', array( ApplicationMetaKeys::PEOPLE => $fila ) );
		$this->assertTrue( ProcedureAccess::can_edit_plan( $coordina, $solicitud ) );
		update_post_meta( $solicitud, ApplicationMetaKeys::REVIEW_STATE, ApplicationMetaKeys::REVIEW_EXCLUDED );
		$this->assertStringContainsString( 'excluida', ProcedureAccess::why_not_plan( $coordina, $solicitud ) );
		update_post_meta( $solicitud, ApplicationMetaKeys::REVIEW_STATE, ApplicationMetaKeys::REVIEW_ADMITTED );
		update_post_meta( $historico, ProcedureMetaKeys::ARCHIVED, 1 );
		$this->assertFalse( ProcedureAccess::can_edit_plan( $coordina, $solicitud ) );
		$this->assertTrue( ProcedureAccess::can_view_plan( $coordina, $solicitud ) );

		// Una solicitud retirada ya no es de nadie.
		wp_trash_post( $solicitud );
		$this->assertFalse( ProcedureAccess::can_view_plan( $coordina, $solicitud ) );
	}

	/**
	 * Quien rellena planes por la lista los encuentra: una entrada en el menú
	 * y, en la pantalla sin solicitud, la lista de los suyos. Quien no tiene
	 * ninguno no ve la entrada.
	 */
	public function test_whoever_fills_plans_by_the_list_finds_them() {
		$procedimiento = $this->procedimiento();
		$norte         = $this->school_head( 'C0001' );
		$sur           = $this->school_head( 'C0002' );
		$del_norte     = $this->application( $procedimiento, $norte, '', array( ApplicationMetaKeys::CENTRE_NAME => 'Centro de prueba Norte' ) );
		$del_sur       = $this->application( $procedimiento, $sur, '', array( ApplicationMetaKeys::CENTRE_NAME => 'Centro de prueba Sur' ) );
		$this->alta( $del_norte, $norte, $this->persona( 'ana@example.org' ) );
		// En el otro centro está, pero con un papel que no rellena el plan.
		$this->alta( $del_sur, $sur, $this->persona( 'ana@example.org', 'r2' ) );
		$coordina = $this->cuenta( 'ana@example.org' );
		$nadie    = $this->cuenta( 'otra@example.org' );

		$this->assertSame( array( $del_norte ), Plan::by_list( $coordina ) );
		$this->assertSame( array(), Plan::by_list( $nadie ) );
		$this->assertSame( array(), Plan::by_list( 0 ) );

		// Con uno solo, la entrada del menú lleva derecho a él.
		$this->assertSame( PlanForm::url( $del_norte ), Shell::sections( $coordina )['plan']['url'] );
		$this->assertArrayNotHasKey( 'plan', Shell::sections( $nadie ) );
		$this->assertArrayNotHasKey( 'plan', Shell::sections( $norte ), 'El equipo directivo entra por «Solicitudes de mi centro».' );

		$this->acting_as( $coordina );
		$html = PlanForm::render();
		$this->assertStringContainsString( 'Red de prueba', $html );
		$this->assertStringContainsString( 'Centro de prueba Norte', $html );
		$this->assertStringContainsString( esc_url( PlanForm::url( $del_norte ) ), $html );
		$this->assertStringNotContainsString( 'Centro de prueba Sur', $html );

		// Con dos, la entrada lleva a la lista.
		$this->alta( $del_sur, $sur, $this->persona( 'ana@example.org', 'r1', '87654321X' ) );
		$this->assertSame( Shell::url( 'plan' ), Shell::sections( $coordina )['plan']['url'] );

		$this->acting_as( $nadie );
		$this->assertStringContainsString( 'No tiene ningún plan de trabajo', PlanForm::render() );
	}

	/**
	 * Estar en muchas listas con un papel que no rellena el plan no tapa el
	 * plan que sí se rellena, por antiguo que sea.
	 */
	public function test_many_lists_that_do_not_count_never_hide_the_plan_that_does() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$this->alta( $solicitud, $direccion, $this->persona( 'ana@example.org' ) );
		wp_update_post(
			array(
				'ID'            => $solicitud,
				'post_date'     => '2020-01-01 10:00:00',
				'post_date_gmt' => '2020-01-01 10:00:00',
			)
		);
		// Más recientes, y en todas está con un papel que no rellena el plan.
		$fila = array( 'id' => 'fila00000001' ) + $this->persona( 'ana@example.org', 'r2' );
		foreach ( self::factory()->post->create_many(
			101,
			array(
				'post_type'   => 'prc_application',
				'post_status' => 'publish',
				'post_parent' => $procedimiento,
			)
		) as $otra ) {
			update_post_meta( $otra, ApplicationMetaKeys::PEOPLE, array( $fila ) );
		}

		$this->assertSame( array( $solicitud ), Plan::by_list( $this->cuenta( 'ana@example.org' ) ) );
	}

	/**
	 * La pantalla del plan, para quien entra por la lista: el formulario, la
	 * vuelta a sus planes y, con el plan cerrado, por qué.
	 */
	public function test_the_plan_screen_serves_whoever_enters_by_the_list() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$this->alta( $solicitud, $direccion, $this->persona( 'ana@example.org' ) );
		$coordina = $this->cuenta( 'ana@example.org' );

		$this->acting_as( $coordina );
		$_GET[ PlanForm::ARG_APPLICATION ] = (string) $solicitud;
		$html                              = PlanForm::render();
		$this->assertStringContainsString( 'id="' . PlanForm::ANCHOR . '"', $html, 'el formulario de añadir' );
		$this->assertStringContainsString( 'href="' . esc_url( Shell::url( 'plan' ) ) . '"', $html, 'la vuelta a sus planes' );
		$this->assertStringNotContainsString( esc_url( Shell::url( 'mine' ) ), $html, '«Solicitudes de mi centro» no es suya' );

		update_post_meta( $procedimiento, ProcedureMetaKeys::ARCHIVED, 1 );
		$html = PlanForm::render();
		$this->assertStringNotContainsString( 'id="' . PlanForm::ANCHOR . '"', $html );
		$this->assertStringContainsString( 'histórico', $html, 'se le dice por qué ya no escribe' );
	}
}
