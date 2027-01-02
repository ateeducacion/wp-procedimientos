<?php
/**
 * Tests for the rows of the work plan of an application: who writes them,
 * what each change leaves behind and which doors stay shut.
 *
 * @package Prc
 */

use Prc\Access\ProcedureAccess;
use Prc\Meta\ApplicationMetaKeys;
use Prc\Meta\ProcedureMetaKeys;
use Prc\PostType\PlanItemPostType;
use Prc\PublicFront\Plan;

/**
 * Las acciones del plan de trabajo, guardadas (ADR-0055).
 *
 * Cada acción es una entrada que cuelga de su solicitud. El guardián es
 * `ProcedureAccess::can_edit_plan()`: el centro de la solicitud, mientras el
 * procedimiento no sea histórico ni la solicitud esté excluida. El historial
 * son las revisiones de WordPress de cada entrada.
 */
class Test_Plan_Items extends WP_UnitTestCase {

	use Prc_Fixtures;

	/**
	 * Con el aplicativo y un catálogo inventado.
	 */
	public function set_up() {
		parent::set_up();
		$this->app();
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
	}

	/**
	 * Un procedimiento publicado que pide plan: un texto obligatorio y un número.
	 *
	 * @param array<string, mixed> $meta Extra meta.
	 * @return int
	 */
	private function procedimiento( array $meta = array() ): int {
		$area = $this->area( 'Ámbito del plan' );
		return $this->procedure(
			$this->manager( array( $area ) ),
			array( $area ),
			$meta + array(
				ProcedureMetaKeys::PLAN_SPEC => array(
					'enabled' => true,
					'fields'  => array(
						array(
							'label'    => 'Nombre de la acción',
							'type'     => 'text',
							'required' => true,
						),
						array(
							'label' => 'Alumnado previsto',
							'type'  => 'number',
						),
					),
				),
			)
		);
	}

	/**
	 * Una acción que pasa la validación.
	 *
	 * @param array<string, mixed> $respuestas Answers to override.
	 * @return array<string, mixed>
	 */
	private function accion( array $respuestas = array() ): array {
		return array(
			'answers' => $respuestas + array(
				'q1' => 'Huerto escolar',
				'q2' => '25',
			),
		);
	}

	/**
	 * Alta, cambio y baja: cada paso queda en el historial con quién lo hizo, y nada se borra.
	 */
	public function test_add_change_and_remove_leave_a_revision_each() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$jefatura      = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$avisos        = array();
		add_action(
			'prc_plan_changed',
			static function ( $application_id, $change, $item_id, $user_id ) use ( &$avisos ) {
				$avisos[] = array( $application_id, $change, $item_id, $user_id );
			},
			10,
			4
		);

		$this->acting_as( $direccion );
		$alta = Plan::add( $solicitud, $this->accion() );
		$this->assertTrue( $alta['ok'], $alta['error'] );
		$id    = (int) $alta['id'];
		$filas = Plan::items( $solicitud );
		$this->assertSame( array( $id ), array_keys( $filas ) );
		$this->assertSame( 'Huerto escolar', $filas[ $id ]['title'] );
		$this->assertSame( 25, $filas[ $id ]['answers']['q2'] );
		$this->assertSame( $solicitud, (int) wp_get_post_parent_id( $id ) );

		// Otra cuenta del mismo centro la cambia y luego la quita.
		$this->acting_as( $jefatura );
		$cambio = Plan::change( $solicitud, $id, $filas[ $id ]['print'], $this->accion( array( 'q2' => '30' ) ) );
		$this->assertTrue( $cambio['ok'], $cambio['error'] );
		$this->assertSame( 30, Plan::items( $solicitud )[ $id ]['answers']['q2'] );

		$baja = Plan::remove( $solicitud, $id, Plan::items( $solicitud )[ $id ]['print'] );
		$this->assertTrue( $baja['ok'], $baja['error'] );
		$this->assertSame( array(), Plan::items( $solicitud ) );
		$this->assertSame( 'publish', get_post_status( $id ), 'Quitar no borra ni manda a la papelera.' );

		$historial = Plan::history( $id );
		$this->assertSame( array( Plan::REMOVED, Plan::CHANGED, Plan::ADDED ), array_column( $historial, 'event' ) );
		$this->assertSame( array( $jefatura, $jefatura, $direccion ), array_column( $historial, 'user' ) );
		$this->assertSame( array( 'Alumnado previsto' ), $historial[1]['fields'] );
		$this->assertSame(
			array(
				array( $solicitud, Plan::ADDED, $id, $direccion ),
				array( $solicitud, Plan::CHANGED, $id, $jefatura ),
				array( $solicitud, Plan::REMOVED, $id, $jefatura ),
			),
			$avisos
		);
	}

	/**
	 * Un cambio que deja la fila igual no escribe ni anota nada.
	 */
	public function test_a_change_without_differences_does_nothing() {
		$direccion = $this->school_head( 'C0001' );
		$solicitud = $this->application( $this->procedimiento(), $direccion );
		$this->acting_as( $direccion );
		$id = (int) Plan::add( $solicitud, $this->accion() )['id'];

		$res = Plan::change( $solicitud, $id, Plan::items( $solicitud )[ $id ]['print'], $this->accion() );

		$this->assertTrue( $res['ok'] );
		$this->assertFalse( $res['changed'] );
		$this->assertCount( 1, Plan::history( $id ) );
	}

	/**
	 * Un cambio sobre una fila que cambió desde que se pintó se rechaza.
	 */
	public function test_a_change_on_a_row_changed_since_it_was_painted_is_refused() {
		$direccion = $this->school_head( 'C0001' );
		$solicitud = $this->application( $this->procedimiento(), $direccion );
		$this->acting_as( $direccion );
		$id      = (int) Plan::add( $solicitud, $this->accion() )['id'];
		$pintada = Plan::items( $solicitud )[ $id ]['print'];
		Plan::change( $solicitud, $id, $pintada, $this->accion( array( 'q1' => 'Huerto y compost' ) ) );

		$tarde = Plan::change( $solicitud, $id, $pintada, $this->accion( array( 'q1' => 'Otra cosa' ) ) );
		$this->assertFalse( $tarde['ok'] );
		$this->assertTrue( $tarde['stale'] );
		$this->assertSame( 'Huerto y compost', Plan::items( $solicitud )[ $id ]['title'] );

		$baja = Plan::remove( $solicitud, $id, $pintada );
		$this->assertFalse( $baja['ok'] );
		$this->assertTrue( $baja['stale'] );
		$this->assertCount( 1, Plan::items( $solicitud ) );
	}

	/**
	 * Lo que el dominio rechaza no se guarda, y dice qué campo falla.
	 */
	public function test_what_the_domain_refuses_is_not_stored() {
		$direccion = $this->school_head( 'C0001' );
		$solicitud = $this->application( $this->procedimiento(), $direccion );
		$this->acting_as( $direccion );

		$res = Plan::add(
			$solicitud,
			$this->accion(
				array(
					'q1' => '',
					'q2' => 'muchos',
				)
			)
		);

		$this->assertFalse( $res['ok'] );
		$this->assertSame( array( 'answer:q1', 'answer:q2' ), array_keys( $res['fields'] ) );
		$this->assertStringContainsString( 'Nombre de la acción', $res['error'] );
		$this->assertSame( array(), Plan::items( $solicitud ) );
		$this->assertSame( array(), get_posts( array( 'post_type' => PlanItemPostType::POST_TYPE ) ) );
	}

	/**
	 * Con grupos en «Participantes», cada acción va en uno de ellos.
	 */
	public function test_with_groups_every_row_goes_in_one() {
		$procedimiento = $this->procedimiento(
			array(
				ProcedureMetaKeys::PEOPLE_SPEC => array(
					'enabled' => true,
					'roles'   => array( array( 'label' => 'Coordinación' ) ),
					'groups'  => array( array( 'label' => 'Grupo uno' ), array( 'label' => 'Grupo dos' ) ),
					'max'     => 5,
				),
			)
		);
		$direccion     = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$this->acting_as( $direccion );
		$grupos = array_column( Plan::groups( $procedimiento ), 'key' );
		$this->assertCount( 2, $grupos );

		$sin = Plan::add( $solicitud, $this->accion() );
		$this->assertFalse( $sin['ok'] );
		$this->assertArrayHasKey( 'group', $sin['fields'] );

		$con = Plan::add( $solicitud, array( 'group' => $grupos[1] ) + $this->accion() );
		$this->assertTrue( $con['ok'], $con['error'] );
		$this->assertSame( $grupos[1], Plan::items( $solicitud )[ (int) $con['id'] ]['group'] );
	}

	/**
	 * Solo el centro de la solicitud escribe su plan; quien la revisa lo lee.
	 */
	public function test_only_the_own_school_writes_and_whoever_reviews_reads() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$otro_centro   = $this->school_head( 'C0002' );
		$gestion       = (int) get_post_field( 'post_author', $procedimiento );
		$otra_gestion  = $this->manager( array( $this->area( 'Otro ámbito' ) ) );
		$solicitud     = $this->application( $procedimiento, $direccion );

		$this->assertTrue( user_can( $direccion, ProcedureAccess::CAP_EDIT_PLAN, $solicitud ) );
		$this->assertTrue( ProcedureAccess::can_view_plan( $direccion, $solicitud ) );

		foreach ( array( $otro_centro, $gestion, $otra_gestion, 0 ) as $ajena ) {
			$this->assertFalse( user_can( $ajena, ProcedureAccess::CAP_EDIT_PLAN, $solicitud ) );
			$this->acting_as( $ajena );
			$res = Plan::add( $solicitud, $this->accion() );
			$this->assertFalse( $res['ok'] );
			$this->assertNotSame( '', $res['error'] );
		}
		$this->assertSame( array(), Plan::items( $solicitud ) );

		$this->assertTrue( ProcedureAccess::can_view_plan( $gestion, $solicitud ), 'Quien revisa la solicitud lee su plan.' );
		$this->assertFalse( ProcedureAccess::can_view_plan( $otra_gestion, $solicitud ) );
		$this->assertFalse( ProcedureAccess::can_view_plan( $otro_centro, $solicitud ) );
		$this->assertFalse( ProcedureAccess::can_view_plan( 0, $solicitud ) );
	}

	/**
	 * Cerrado si no se pide, si es histórico, si está excluida o retirada, o sin publicar.
	 */
	public function test_closed_when_not_asked_archived_excluded_withdrawn_or_unpublished() {
		$direccion = $this->school_head( 'C0001' );
		$abierto   = $this->procedimiento();
		$solicitud = $this->application( $abierto, $direccion );
		$this->assertSame( '', ProcedureAccess::why_not_plan( $direccion, $solicitud ) );

		$sin_plan = $this->application( $this->procedimiento( array( ProcedureMetaKeys::PLAN_SPEC => array() ) ), $direccion );
		$this->assertStringContainsString( 'no pide plan', ProcedureAccess::why_not_plan( $direccion, $sin_plan ) );
		$this->assertFalse( ProcedureAccess::can_view_plan( $direccion, $sin_plan ) );

		$historico = $this->application( $this->procedimiento( array( ProcedureMetaKeys::ARCHIVED => true ) ), $direccion );
		$this->assertStringContainsString( 'histórico', ProcedureAccess::why_not_plan( $direccion, $historico ) );
		$this->assertTrue( ProcedureAccess::can_view_plan( $direccion, $historico ), 'Un plan cerrado se sigue leyendo.' );

		$excluida = $this->application( $this->procedimiento(), $direccion, '', array( ApplicationMetaKeys::REVIEW_STATE => ApplicationMetaKeys::REVIEW_EXCLUDED ) );
		$this->assertStringContainsString( 'excluida', ProcedureAccess::why_not_plan( $direccion, $excluida ) );

		$borrador = $this->application( $this->procedimiento(), $direccion );
		wp_update_post(
			array(
				'ID'          => (int) wp_get_post_parent_id( $borrador ),
				'post_status' => 'draft',
			)
		);
		$this->assertStringContainsString( 'no está publicado', ProcedureAccess::why_not_plan( $direccion, $borrador ) );

		wp_trash_post( $solicitud );
		$this->assertNotSame( '', ProcedureAccess::why_not_plan( $direccion, $solicitud ) );
		$this->assertFalse( ProcedureAccess::can_view_plan( $direccion, $solicitud ) );
	}

	/**
	 * Quien revisa sigue leyendo el plan de un procedimiento histórico, aunque ya no lo revise.
	 */
	public function test_whoever_reviews_still_reads_the_plan_of_an_archived_procedure() {
		$procedimiento = $this->procedimiento( array( ProcedureMetaKeys::ARCHIVED => true ) );
		$gestion       = (int) get_post_field( 'post_author', $procedimiento );
		$solicitud     = $this->application( $procedimiento, $this->school_head( 'C0001' ) );

		$this->assertFalse( ProcedureAccess::can_review( $gestion, $solicitud ), 'Un histórico ya no se revisa.' );
		$this->assertTrue( ProcedureAccess::can_view_plan( $gestion, $solicitud ), 'Leer no es revisar.' );
		$this->assertFalse( ProcedureAccess::can_view_plan( $this->manager( array( $this->area( 'Otro ámbito' ) ) ), $solicitud ), 'El ámbito sigue contando.' );
		$this->assertFalse( user_can( $gestion, ProcedureAccess::CAP_EDIT_PLAN, $solicitud ) );
	}

	/**
	 * Borrar una cuenta, reasignando su contenido o no, no se lleva el historial
	 * ni se lo atribuye a otra: queda qué y cuándo, sin quién.
	 */
	public function test_deleting_an_account_keeps_the_history_without_crediting_another() {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$procedimiento = $this->procedimiento();
		$gestion       = (int) get_post_field( 'post_author', $procedimiento );
		$direccion     = $this->school_head( 'C0001' );
		$jefatura      = $this->school_head( 'C0001' );
		$solicitud     = $this->application( $procedimiento, $direccion );

		$this->acting_as( $direccion );
		$id = (int) Plan::add( $solicitud, $this->accion() )['id'];
		$this->acting_as( $jefatura );
		Plan::change( $solicitud, $id, (string) Plan::items( $solicitud )[ $id ]['print'], $this->accion( array( 'q2' => '30' ) ) );

		wp_delete_user( $direccion );
		$historial = Plan::history( $id );
		$this->assertSame( array( Plan::CHANGED, Plan::ADDED ), array_column( $historial, 'event' ), 'El alta sigue en el historial.' );
		$this->assertSame( array( $jefatura, 0 ), array_column( $historial, 'user' ) );

		wp_delete_user( $jefatura, $gestion );
		$this->assertSame( array( 0, 0 ), array_column( Plan::history( $id ), 'user' ), 'No pasa a nombre de quien hereda el contenido.' );
		$this->assertArrayHasKey( $id, Plan::items( $solicitud ) );
	}

	/**
	 * Las puertas del núcleo siguen cerradas: nadie edita ni borra una acción por fuera.
	 */
	public function test_core_doors_stay_shut() {
		$procedimiento = $this->procedimiento();
		$direccion     = $this->school_head( 'C0001' );
		$otro_centro   = $this->school_head( 'C0002' );
		$solicitud     = $this->application( $procedimiento, $direccion );
		$this->acting_as( $direccion );
		$id = (int) Plan::add( $solicitud, $this->accion() )['id'];

		$tipo = get_post_type_object( PlanItemPostType::POST_TYPE );
		$this->assertFalse( $tipo->public );
		$this->assertFalse( $tipo->show_ui );
		$this->assertFalse( $tipo->show_in_rest );
		$this->assertFalse( $tipo->publicly_queryable );
		$this->assertTrue( $tipo->exclude_from_search );

		foreach ( array( $direccion, $otro_centro, (int) get_post_field( 'post_author', $procedimiento ), $this->administrator() ) as $cuenta ) {
			$this->assertFalse( user_can( $cuenta, 'edit_post', $id ) );
			$this->assertFalse( user_can( $cuenta, 'delete_post', $id ) );
		}
		$this->assertTrue( user_can( $direccion, 'read_post', $id ) );
		$this->assertFalse( user_can( $otro_centro, 'read_post', $id ) );
	}

	/**
	 * El historial no depende de cuántas revisiones guarde el sitio.
	 */
	public function test_history_does_not_depend_on_the_revisions_of_the_site() {
		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		$direccion = $this->school_head( 'C0001' );
		$solicitud = $this->application( $this->procedimiento(), $direccion );
		$this->acting_as( $direccion );
		$id = (int) Plan::add( $solicitud, $this->accion() )['id'];
		Plan::change( $solicitud, $id, Plan::items( $solicitud )[ $id ]['print'], $this->accion( array( 'q2' => '40' ) ) );

		$this->assertCount( 2, Plan::history( $id ) );
	}

	/**
	 * Borrar para siempre una solicitud se lleva su plan.
	 */
	public function test_deleting_the_application_takes_its_plan() {
		$direccion = $this->school_head( 'C0001' );
		$solicitud = $this->application( $this->procedimiento(), $direccion );
		$this->acting_as( $direccion );
		$id = (int) Plan::add( $solicitud, $this->accion() )['id'];

		// Solo administración borra una solicitud para siempre (ADR-0044).
		$this->acting_as( $this->administrator() );
		wp_delete_post( $solicitud, true );

		$this->assertNull( get_post( $id ) );
		$this->assertSame( array(), wp_get_post_revisions( $id ) );
	}
}
