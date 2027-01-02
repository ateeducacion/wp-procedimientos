<?php
/**
 * Tests for the «Plan de trabajo» screen of a school.
 *
 * @package Prc
 */

use Prc\Meta\ProcedureMetaKeys;
use Prc\PublicFront\ApplyForm;
use Prc\PublicFront\Plan;
use Prc\PublicFront\PlanForm;
use Prc\PublicFront\ProcedureEditor;
use Prc\PublicFront\Shell;

/**
 * La pantalla del plan de trabajo (ADR-0055): la lista de acciones de una
 * solicitud y un formulario, el de añadir o el de la acción que se edita.
 */
class Test_Plan_Form extends WP_UnitTestCase {

	use Prc_Fixtures;

	/**
	 * Con el aplicativo, sus páginas y sin rechazos heredados.
	 */
	public function set_up() {
		parent::set_up();
		$this->app();
		$this->pages();
		$_GET = array();
		\Closure::bind(
			static function (): void {
				self::$rejected = '';
				self::$invalid  = array();
				self::$stale    = false;
			},
			null,
			PlanForm::class
		)();
	}

	/**
	 * Un procedimiento que pide plan y la solicitud de un centro.
	 *
	 * @return array{0:int, 1:int} School head, application.
	 */
	private function solicitud(): array {
		$area          = $this->area( 'Ámbito del plan' );
		$procedimiento = $this->procedure(
			$this->manager( array( $area ) ),
			array( $area ),
			array(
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
			),
			array( 'post_title' => 'Red de prueba' )
		);
		$direccion     = $this->school_head( 'C0001' );
		return array( $direccion, $this->application( $procedimiento, $direccion ) );
	}

	/**
	 * Mandar una operación de la pantalla y devolver por dónde salió.
	 *
	 * @param int                  $uid       Who submits.
	 * @param int                  $solicitud Application.
	 * @param string               $op        Operation.
	 * @param array<string, mixed> $campos    Other fields.
	 * @return string|null
	 */
	private function enviar( int $uid, int $solicitud, string $op, array $campos = array() ): ?string {
		$this->acting_as( $uid );
		$_GET = array( PlanForm::ARG_APPLICATION => (string) $solicitud );
		$this->post(
			array(
				PlanForm::FIELD_OP          => $op,
				PlanForm::FIELD_APPLICATION => (string) $solicitud,
			) + $campos,
			PlanForm::nonce_action( $op, $solicitud ),
			PlanForm::NONCE_FIELD
		);
		return $this->exit_url( array( PlanForm::class, 'handle' ) );
	}

	/**
	 * Añadir, cambiar y quitar desde la pantalla, cada uno con su aviso.
	 */
	public function test_add_change_and_remove_from_the_screen() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$respuestas                    = array(
			'q1' => 'Huerto <b>escolar</b>',
			'q2' => '25',
		);

		$url = $this->enviar( $direccion, $solicitud, PlanForm::OP_ADD, array( ApplyForm::FIELD_ANSWERS => $respuestas ) );
		$this->assertSame( 'accion-alta', $this->query_arg( (string) $url, PlanForm::ARG_NOTICE ) );
		$this->assertSame( (string) $solicitud, $this->query_arg( (string) $url, PlanForm::ARG_APPLICATION ) );
		$filas = Plan::items( $solicitud );
		$this->assertCount( 1, $filas );
		$fila = reset( $filas );
		$this->assertSame( 'Huerto escolar', $fila['title'], 'El texto llega limpio.' );

		$url = $this->enviar(
			$direccion,
			$solicitud,
			PlanForm::OP_CHANGE,
			array(
				PlanForm::FIELD_ITEM     => (string) $fila['id'],
				PlanForm::FIELD_PRINT    => $fila['print'],
				ApplyForm::FIELD_ANSWERS => array( 'q2' => '30' ) + $respuestas,
			)
		);
		$this->assertSame( 'accion-cambio', $this->query_arg( (string) $url, PlanForm::ARG_NOTICE ) );
		$fila = Plan::items( $solicitud )[ $fila['id'] ];
		$this->assertSame( 30, $fila['answers']['q2'] );

		$url = $this->enviar(
			$direccion,
			$solicitud,
			PlanForm::OP_REMOVE,
			array(
				PlanForm::FIELD_ITEM  => (string) $fila['id'],
				PlanForm::FIELD_PRINT => $fila['print'],
			)
		);
		$this->assertSame( 'accion-baja', $this->query_arg( (string) $url, PlanForm::ARG_NOTICE ) );
		$this->assertSame( array(), Plan::items( $solicitud ) );
	}

	/**
	 * Sin nonce, o con el de otra solicitud, no se guarda nada.
	 */
	public function test_without_its_nonce_nothing_is_stored() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$this->acting_as( $direccion );
		$this->post(
			array(
				PlanForm::FIELD_OP          => PlanForm::OP_ADD,
				PlanForm::FIELD_APPLICATION => (string) $solicitud,
				ApplyForm::FIELD_ANSWERS    => array( 'q1' => 'Huerto' ),
			),
			PlanForm::nonce_action( PlanForm::OP_ADD, $solicitud + 1 ),
			PlanForm::NONCE_FIELD
		);

		$this->assertNull( $this->exit_url( array( PlanForm::class, 'handle' ) ) );
		$this->assertSame( array(), Plan::items( $solicitud ) );
	}

	/**
	 * Un envío rechazado repinta lo tecleado y dice en qué campo falla.
	 */
	public function test_a_refused_submit_repaints_what_was_typed() {
		list( $direccion, $solicitud ) = $this->solicitud();

		$url = $this->enviar(
			$direccion,
			$solicitud,
			PlanForm::OP_ADD,
			array(
				ApplyForm::FIELD_ANSWERS => array(
					'q1' => '',
					'q2' => 'veinticinco',
				),
			)
		);
		$this->assertNull( $url );

		$html = PlanForm::render();
		$this->assertStringContainsString( 'Revise', $html );
		$this->assertStringContainsString( 'value="veinticinco"', $html );
		$this->assertStringContainsString( 'aria-invalid="true"', $html );
		$this->assertSame( array(), Plan::items( $solicitud ) );
	}

	/**
	 * Un envío caducado no deja la acción en blanco en el formulario: se repinta
	 * lo guardado, que es lo que un segundo envío daría por bueno.
	 */
	public function test_an_expired_submit_repaints_what_is_stored() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$this->acting_as( $direccion );
		$id   = (int) Plan::add(
			$solicitud,
			array(
				'answers' => array(
					'q1' => 'Huerto escolar',
					'q2' => '25',
				),
			)
		)['id'];
		$_GET = array(
			PlanForm::ARG_APPLICATION => (string) $solicitud,
			PlanForm::ARG_ITEM        => (string) $id,
		);
		$this->post(
			array(
				PlanForm::FIELD_OP          => PlanForm::OP_CHANGE,
				PlanForm::FIELD_APPLICATION => (string) $solicitud,
				PlanForm::FIELD_ITEM        => (string) $id,
				PlanForm::FIELD_PRINT       => (string) Plan::items( $solicitud )[ $id ]['print'],
				ApplyForm::FIELD_ANSWERS    => array( 'q1' => 'Otra cosa' ),
			),
			'un-nonce-de-otra-cosa',
			PlanForm::NONCE_FIELD
		);

		$this->assertNull( $this->exit_url( array( PlanForm::class, 'handle' ) ) );
		$html = PlanForm::render();
		$this->assertStringContainsString( 'caducó', $html );
		$this->assertMatchesRegularExpression( '#<textarea id="prc-q-q1"[^>]*>\s*Huerto escolar\s*</textarea>#', $html );
		$this->assertStringContainsString( 'value="25"', $html );
	}

	/**
	 * Dos campos con el mismo rótulo salen los dos, cada uno con lo suyo.
	 */
	public function test_fields_with_the_same_label_are_both_shown() {
		list( $direccion, $solicitud ) = $this->solicitud();
		update_post_meta(
			(int) wp_get_post_parent_id( $solicitud ),
			ProcedureMetaKeys::PLAN_SPEC,
			array(
				'enabled' => true,
				'fields'  => array(
					array(
						'label' => 'Nombre',
						'type'  => 'text',
					),
					array(
						'label' => 'Nombre',
						'type'  => 'text',
					),
				),
			)
		);
		$this->acting_as( $direccion );
		Plan::add(
			$solicitud,
			array(
				'answers' => array(
					'q1' => 'Uno',
					'q2' => 'Dos',
				),
			)
		);

		$_GET = array( PlanForm::ARG_APPLICATION => (string) $solicitud );
		$html = PlanForm::render();
		$this->assertStringContainsString( '<dd>Uno</dd>', $html );
		$this->assertStringContainsString( '<dd>Dos</dd>', $html );
	}

	/**
	 * Quien solo lee el plan también lee su historial: el de cada acción y
	 * quién quitó las que ya no están.
	 */
	public function test_whoever_only_reads_sees_the_history_and_the_removed_rows() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$this->acting_as( $direccion );
		$viva    = (int) Plan::add( $solicitud, array( 'answers' => array( 'q1' => 'Huerto escolar' ) ) )['id'];
		$quitada = (int) Plan::add( $solicitud, array( 'answers' => array( 'q1' => 'Recreos activos' ) ) )['id'];
		Plan::remove( $solicitud, $quitada, (string) Plan::items( $solicitud )[ $quitada ]['print'] );
		$nombre = (string) get_userdata( $direccion )->display_name;

		$this->acting_as( (int) get_post_field( 'post_author', (int) wp_get_post_parent_id( $solicitud ) ) );
		$_GET = array( PlanForm::ARG_APPLICATION => (string) $solicitud );
		$html = PlanForm::render();
		$this->assertStringContainsString( 'Acciones del plan (1)', $html );
		$this->assertStringContainsString( 'Acciones quitadas (1)', $html );
		$this->assertStringContainsString( 'Recreos activos', $html );
		$this->assertStringContainsString( $nombre, $html, 'Dice quién la quitó.' );
		$this->assertStringNotContainsString( 'Historial de la acción', $html );

		$_GET[ PlanForm::ARG_ITEM ] = (string) $viva;
		$html                       = PlanForm::render();
		$this->assertStringContainsString( 'Historial de la acción', $html );
		$this->assertStringContainsString( 'Añadió la acción', $html );
		$this->assertStringNotContainsString( PlanForm::NONCE_FIELD, $html, 'Leer el historial no da formularios.' );
	}

	/**
	 * El historial de una acción quitada se sigue leyendo, desde su línea de
	 * «Acciones quitadas»: lo lee el centro y quien revisa, y ninguno la edita.
	 */
	public function test_the_history_of_a_removed_row_is_read_and_never_edited() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$this->acting_as( $direccion );
		$quitada = (int) Plan::add( $solicitud, array( 'answers' => array( 'q1' => 'Recreos activos' ) ) )['id'];
		Plan::remove( $solicitud, $quitada, (string) Plan::items( $solicitud )[ $quitada ]['print'] );
		$revisa = (int) get_post_field( 'post_author', (int) wp_get_post_parent_id( $solicitud ) );

		foreach ( array( $direccion, $revisa ) as $quien ) {
			$this->acting_as( $quien );
			$_GET = array( PlanForm::ARG_APPLICATION => (string) $solicitud );
			$html = PlanForm::render();
			$this->assertMatchesRegularExpression( '/Recreos activos.*' . PlanForm::ARG_ITEM . '=' . $quitada . '#' . PlanForm::HISTORY_ANCHOR . '"[^>]*>Ver el historial/s', $html );

			$_GET[ PlanForm::ARG_ITEM ] = (string) $quitada;
			$html                       = PlanForm::render();
			$this->assertStringContainsString( 'Historial de la acción', $html );
			$this->assertStringContainsString( 'Añadió la acción', $html );
			$this->assertStringContainsString( 'Quitó la acción', $html );
			$this->assertStringNotContainsString( 'value="' . PlanForm::OP_CHANGE . '"', $html, 'Una acción quitada no se edita.' );
			$this->assertStringNotContainsString( 'name="' . PlanForm::FIELD_PRINT . '"', $html, 'Ni lleva la huella con que se cambiaría.' );
		}
	}

	/**
	 * El centro ve sus acciones, el formulario de añadir y, al editar una, su historial.
	 */
	public function test_the_school_sees_its_rows_the_form_and_the_history() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$this->acting_as( $direccion );
		$id = (int) Plan::add( $solicitud, array( 'answers' => array( 'q1' => 'Huerto & "escolar"' ) ) )['id'];

		$_GET = array( PlanForm::ARG_APPLICATION => (string) $solicitud );
		$html = PlanForm::render();
		$this->assertStringContainsString( 'Red de prueba', $html );
		$this->assertStringContainsString( 'Huerto &amp; &quot;escolar&quot;', $html );
		$this->assertStringNotContainsString( 'Huerto & "escolar"', $html );
		$this->assertStringContainsString( 'Añadir una acción', $html );
		$this->assertStringContainsString( 'name="' . PlanForm::FIELD_OP . '" value="' . PlanForm::OP_REMOVE . '"', $html );

		$_GET[ PlanForm::ARG_ITEM ] = (string) $id;
		$html                       = PlanForm::render();
		$this->assertStringContainsString( 'name="' . PlanForm::FIELD_OP . '" value="' . PlanForm::OP_CHANGE . '"', $html );
		$this->assertStringContainsString( 'name="' . PlanForm::FIELD_PRINT . '" value="' . Plan::items( $solicitud )[ $id ]['print'] . '"', $html );
		$this->assertStringContainsString( 'Historial', $html );
		$this->assertStringContainsString( get_userdata( $direccion )->display_name, $html );
	}

	/**
	 * Otro centro no ve nada; quien revisa lee y no tiene formularios.
	 */
	public function test_another_school_sees_nothing_and_whoever_reviews_only_reads() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$this->acting_as( $direccion );
		Plan::add( $solicitud, array( 'answers' => array( 'q1' => 'Huerto escolar' ) ) );
		$_GET = array( PlanForm::ARG_APPLICATION => (string) $solicitud );

		$this->acting_as( $this->school_head( 'C0002' ) );
		$html = PlanForm::render();
		$this->assertStringNotContainsString( 'Huerto escolar', $html );
		$this->assertStringNotContainsString( 'Red de prueba', $html );
		$this->assertStringContainsString( 'no existe o no es de su centro', $html );

		$this->acting_as( (int) get_post_field( 'post_author', (int) wp_get_post_parent_id( $solicitud ) ) );
		$html = PlanForm::render();
		$this->assertStringContainsString( 'Huerto escolar', $html );
		$this->assertStringNotContainsString( PlanForm::NONCE_FIELD, $html );
	}

	/**
	 * Quien revisa llega al plan de cada solicitud desde «Solicitudes» del taller.
	 */
	public function test_whoever_reviews_gets_a_link_in_the_workshop() {
		list( , $solicitud ) = $this->solicitud();
		$procedimiento       = (int) wp_get_post_parent_id( $solicitud );
		$this->acting_as( (int) get_post_field( 'post_author', $procedimiento ) );
		$_GET = array(
			ProcedureEditor::ARG_PROCEDURE => (string) $procedimiento,
			ProcedureEditor::ARG_PANEL     => ProcedureEditor::PANEL_APPLICATIONS,
		);

		$this->assertStringContainsString( esc_url( PlanForm::url( $solicitud ) ), ProcedureEditor::render() );

		delete_post_meta( $procedimiento, ProcedureMetaKeys::PLAN_SPEC );
		$this->assertStringNotContainsString( 'Ver el plan de trabajo', ProcedureEditor::render() );
	}

	/**
	 * La pantalla tiene su página y su enlace desde «Solicitudes de mi centro».
	 */
	public function test_the_screen_has_its_page_and_a_link_from_the_applications_of_the_school() {
		list( $direccion, $solicitud ) = $this->solicitud();
		$this->acting_as( $direccion );

		$url = PlanForm::url( $solicitud );
		$this->assertStringStartsWith( (string) get_permalink( get_page_by_path( Shell::SLUGS['plan'] ) ), $url );
		$this->assertSame( (string) $solicitud, $this->query_arg( $url, PlanForm::ARG_APPLICATION ) );
		$this->assertStringContainsString( esc_url( $url ), \Prc\PublicFront\MyCentre::render() );
	}
}
