<?php
/**
 * Tests for the «Plan de trabajo» panel of the workshop.
 *
 * @package Prc
 */

use Prc\Meta\ProcedureMetaKeys;
use Prc\PublicFront\Plan;
use Prc\PublicFront\PlanPanel;
use Prc\PublicFront\ProcedureEditor;

/**
 * El panel «Plan de trabajo» del taller (ADR-0055): si el procedimiento pide
 * plan y qué campos tiene cada acción, con el mismo editor de campos que
 * «Campos adicionales».
 */
class Test_Plan_Panel extends WP_UnitTestCase {

	use Prc_Fixtures;

	/**
	 * Con el aplicativo, sus páginas y sin rechazos heredados.
	 */
	public function set_up() {
		parent::set_up();
		$this->app();
		$this->pages();
		\Closure::bind(
			static function (): void {
				self::$rejected = '';
			},
			null,
			ProcedureEditor::class
		)();
	}

	/**
	 * Quien gestiona un ámbito y un procedimiento suyo.
	 *
	 * @param array<string, mixed> $meta Extra meta.
	 * @return array{0:int, 1:int} Manager, procedure.
	 */
	private function mio( array $meta = array() ): array {
		$area = $this->area( 'Área de prueba' );
		$uid  = $this->manager( array( $area ) );
		return array( $uid, $this->procedure( $uid, array( $area ), $meta ) );
	}

	/**
	 * Mandar una operación del panel y devolver por dónde salió.
	 *
	 * @param int                  $uid          Who submits.
	 * @param int                  $procedure_id Procedure.
	 * @param array<string, mixed> $campos       Fields of the panel.
	 * @param string               $op           Operation.
	 * @return string|null
	 */
	private function guardar( int $uid, int $procedure_id, array $campos, string $op = PlanPanel::OP ): ?string {
		$this->acting_as( $uid );
		$this->post(
			array(
				ProcedureEditor::FIELD_DO        => $op,
				ProcedureEditor::FIELD_PROCEDURE => (string) $procedure_id,
			) + $campos,
			ProcedureEditor::nonce_action( $op ),
			ProcedureEditor::nonce_name( $op )
		);
		return $this->exit_url( array( ProcedureEditor::class, 'handle' ) );
	}

	/**
	 * Los campos del panel: el plan activado y dos campos nuevos.
	 *
	 * @return array<string, mixed>
	 */
	private function campos(): array {
		$q = ProcedureEditor::FIELD_Q;
		return array(
			PlanPanel::FIELD_ENABLED => '1',
			$q . 'key'               => array( '', '' ),
			$q . 'label'             => array( 'Nombre de la acción', 'Alumnado previsto' ),
			$q . 'type'              => array( 'text', 'number' ),
			$q . 'required'          => array( '1' ),
		);
	}

	/**
	 * El panel guarda si se pide plan y sus campos, y la pestaña lo pinta.
	 */
	public function test_the_panel_saves_the_fields_and_paints_them() {
		list( $uid, $id ) = $this->mio();

		$url = $this->guardar( $uid, $id, $this->campos() );

		$this->assertSame( 'plan', $this->query_arg( (string) $url, ProcedureEditor::ARG_NOTICE ) );
		$this->assertSame( ProcedureEditor::PANEL_PLAN, $this->query_arg( (string) $url, ProcedureEditor::ARG_PANEL ) );
		$spec = Plan::spec( $id );
		$this->assertTrue( $spec['enabled'] );
		$this->assertSame( array( 'q1', 'q2' ), array_column( $spec['fields'], 'key' ) );
		$this->assertSame( array( true, false ), array_column( $spec['fields'], 'required' ) );

		$_GET  = array(
			ProcedureEditor::ARG_PROCEDURE => (string) $id,
			ProcedureEditor::ARG_PANEL     => ProcedureEditor::PANEL_PLAN,
		);
		$_POST = array();
		$html  = ProcedureEditor::render();
		$this->assertStringContainsString( 'Plan de trabajo', $html );
		$this->assertStringContainsString( 'value="Alumnado previsto"', $html );
		$this->assertStringContainsString( PlanPanel::FIELD_ENABLED, $html );
		$this->assertStringNotContainsString( '<option value="file"', $html, 'Un campo del plan no es un documento.' );
	}

	/**
	 * Subir y bajar cambian el orden de los campos y nada más.
	 */
	public function test_fields_move_up_and_down() {
		list( $uid, $id ) = $this->mio();
		$this->guardar( $uid, $id, $this->campos() );

		$url = $this->guardar( $uid, $id, array( ProcedureEditor::FIELD_Q_MOVE => 'q2:up' ), PlanPanel::OP_MOVE );

		$this->assertSame( 'plan-orden', $this->query_arg( (string) $url, ProcedureEditor::ARG_NOTICE ) );
		$this->assertSame( array( 'q2', 'q1' ), array_column( Plan::spec( $id )['fields'], 'key' ) );
		$this->assertTrue( Plan::spec( $id )['enabled'] );
	}

	/**
	 * Un campo con respuestas no cambia de tipo ni se quita.
	 */
	public function test_an_answered_field_keeps_its_type() {
		list( $uid, $id ) = $this->mio();
		$this->guardar( $uid, $id, $this->campos() );
		$direccion = $this->school_head( 'C0001' );
		$solicitud = $this->application( $id, $direccion, 'C0001' );
		$this->acting_as( $direccion );
		$alta = Plan::add(
			$solicitud,
			array(
				'answers' => array(
					'q1' => 'Huerto',
					'q2' => '12',
				),
			)
		);
		$this->assertTrue( $alta['ok'], $alta['error'] );

		$q      = ProcedureEditor::FIELD_Q;
		$campos = array(
			$q . 'key'   => array( 'q1', 'q2' ),
			$q . 'label' => array( 'Nombre de la acción', 'Alumnado previsto' ),
			$q . 'type'  => array( 'text', 'yesno' ),
		) + $this->campos();
		$this->assertNull( $this->guardar( $uid, $id, $campos ), 'Un envío rechazado no redirige.' );
		$this->assertSame( 'number', Plan::spec( $id )['fields'][1]['type'] );
	}

	/**
	 * Quien no edita el procedimiento no toca su plan, ni lo tiene uno para profesorado.
	 */
	public function test_only_who_edits_the_procedure_saves_and_never_for_teachers() {
		list( $uid, $id ) = $this->mio();
		$ajena            = $this->manager( array( $this->area( 'Otra área' ) ) );

		$this->assertNull( $this->guardar( $ajena, $id, $this->campos() ) );
		$this->assertFalse( Plan::spec( $id )['enabled'] );

		update_post_meta( $id, ProcedureMetaKeys::AUDIENCE, ProcedureMetaKeys::AUDIENCE_TEACHERS );
		$this->assertNull( $this->guardar( $uid, $id, $this->campos() ) );
		$this->assertFalse( Plan::spec( $id )['enabled'] );
	}
}
