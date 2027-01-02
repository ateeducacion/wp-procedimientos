<?php
/**
 * Tests for what a procedure asks in its work plan, and what a row may hold.
 *
 * @package Prc
 */

use Prc\Domain\PlanSpec;
use Prc\Meta\ApplicationMetaKeys;

/**
 * El plan de trabajo, en el dominio (ADR-0055): puro, sin base de datos.
 */
class Test_Plan_Spec extends WP_UnitTestCase {

	/**
	 * Un plan con un texto obligatorio, un número y un documento que no cabe.
	 *
	 * @return array<string, mixed>
	 */
	private function spec(): array {
		return PlanSpec::sanitize(
			array(
				'enabled' => '1',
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
					array(
						'label' => 'Memoria en PDF',
						'type'  => 'file',
					),
				),
			)
		);
	}

	/**
	 * Los campos reciben clave y el documento se queda fuera.
	 */
	public function test_fields_get_a_key_and_documents_are_left_out() {
		$spec = $this->spec();

		$this->assertTrue( $spec['enabled'] );
		$this->assertSame( array( 'q1', 'q2' ), array_column( $spec['fields'], 'key' ) );
		$this->assertArrayNotHasKey( 'file', PlanSpec::types() );
		$this->assertArrayHasKey( 'grid', PlanSpec::types() );
		$this->assertSame(
			array(
				'enabled' => false,
				'fields'  => array(),
				'seq'     => 0,
			),
			PlanSpec::sanitize( 'basura' )
		);
	}

	/**
	 * Un campo nuevo no hereda la clave de uno borrado.
	 */
	public function test_a_key_is_never_given_twice() {
		$spec = $this->spec();
		array_pop( $spec['fields'] );
		$spec['fields'][] = array(
			'label' => 'Otro campo',
			'type'  => 'text',
		);

		$claves = array_column( PlanSpec::sanitize( $spec )['fields'], 'key' );

		$this->assertSame( 'q1', $claves[0] );
		$this->assertNotContains( 'q2', $claves );
		$this->assertNotContains( 'q3', $claves, 'Ni la del documento que se descartó.' );
	}

	/**
	 * Una fila pide sus campos obligatorios, sus tipos y un grupo de la lista.
	 */
	public function test_a_row_needs_its_fields_and_a_group_of_the_list() {
		$spec   = $this->spec();
		$grupos = array(
			array(
				'key'   => 'g1',
				'label' => 'Grupo uno',
			),
		);

		$mal = PlanSpec::validate(
			$spec,
			$grupos,
			array(
				'group'   => 'g9',
				'answers' => array( 'q2' => '-3' ),
			)
		);
		$this->assertFalse( $mal['ok'] );
		$this->assertSame( array( 'answer:q1', 'answer:q2', 'group' ), $mal['fields'] );

		$bien = PlanSpec::validate(
			$spec,
			$grupos,
			array(
				'group'   => 'g1',
				'answers' => array(
					'q1' => ' Huerto escolar ',
					'q2' => '25',
					'q9' => 'no es un campo',
				),
			)
		);
		$this->assertTrue( $bien['ok'] );
		$this->assertSame(
			array(
				'group'   => 'g1',
				'answers' => array(
					'q1' => 'Huerto escolar',
					'q2' => 25,
				),
				'removed' => false,
			),
			$bien['data']
		);
	}

	/**
	 * Sin grupos en el procedimiento, la fila no lleva ninguno.
	 */
	public function test_without_groups_a_row_has_none() {
		$res = PlanSpec::validate(
			$this->spec(),
			array(),
			array(
				'group'   => 'g1',
				'answers' => array( 'q1' => 'Huerto' ),
			)
		);

		$this->assertTrue( $res['ok'] );
		$this->assertSame( '', $res['data']['group'] );
	}

	/**
	 * Cuándo se rellena: si se pide, no es histórico y la solicitud no está excluida.
	 */
	public function test_why_closed() {
		$spec = $this->spec();

		$this->assertSame( '', PlanSpec::why_closed( $spec, array() ) );
		$this->assertStringContainsString( 'no pide plan', PlanSpec::why_closed( array( 'enabled' => false ) + $spec, array() ) );
		$this->assertStringContainsString( 'no pide plan', PlanSpec::why_closed( array( 'fields' => array() ) + $spec, array() ), 'Un plan sin campos no se puede rellenar.' );
		$this->assertStringContainsString( 'no pide plan', PlanSpec::why_closed( $spec, array( 'teacher' => true ) ) );
		$this->assertStringContainsString( 'histórico', PlanSpec::why_closed( $spec, array( 'archived' => true ) ) );
		$this->assertStringContainsString( 'excluida', PlanSpec::why_closed( $spec, array( 'review' => ApplicationMetaKeys::REVIEW_EXCLUDED ) ) );
		$this->assertSame( '', PlanSpec::why_closed( $spec, array( 'review' => ApplicationMetaKeys::REVIEW_AMEND ) ) );
	}

	/**
	 * La huella sigue al contenido; el título y lo cambiado salen de los campos.
	 */
	public function test_fingerprint_title_and_changed_follow_the_content() {
		$spec  = $this->spec();
		$antes = array(
			'group'   => 'g1',
			'answers' => array(
				'q1' => "Huerto\nescolar",
				'q2' => 25,
			),
		);
		$luego = array(
			'group'   => 'g2',
			'answers' => array(
				'q1' => "Huerto\nescolar",
				'q2' => 30,
			),
		);

		$this->assertSame( PlanSpec::fingerprint( $antes ), PlanSpec::fingerprint( $antes + array( 'removed' => false ) ) );
		$this->assertNotSame( PlanSpec::fingerprint( $antes ), PlanSpec::fingerprint( $luego ) );
		$this->assertSame( 'Huerto escolar', PlanSpec::title( $spec, $antes ) );
		$this->assertSame( '', PlanSpec::title( $spec, array() ) );
		$this->assertSame( array( 'Grupo', 'Alumnado previsto' ), PlanSpec::changed( $spec, $antes, $luego ) );
		$this->assertSame( array(), PlanSpec::changed( $spec, $antes, $antes ) );
	}
}
