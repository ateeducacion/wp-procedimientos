<?php
/**
 * The «Plan de trabajo» panel of the workshop: whether a procedure asks for
 * a work plan, and the fields of each of its rows.
 *
 * @package Prc
 */

namespace Prc\PublicFront;

use Prc\Domain\PlanSpec;
use Prc\Domain\ProcedureQuestions;
use Prc\Domain\QuestionChanges;
use Prc\Meta\ProcedureMetaKeys;

/**
 * El panel «Plan de trabajo» del taller (ADR-0055).
 *
 * Guarda `prc_plan_spec`. No comprueba ni el nonce ni quién pregunta: eso lo
 * ha hecho {@see ProcedureEditor::handle()} antes de llamar aquí. Los campos
 * se editan con el mismo editor que «Campos
 * adicionales» y con sus mismas reglas ({@see QuestionChanges}): de un campo
 * que alguna acción ya contestó no se cambia el tipo ni se quita.
 */
final class PlanPanel {

	public const OP      = 'plan_spec';
	public const OP_MOVE = 'plan_move';

	/** «Pedir a cada centro un plan de trabajo». */
	public const FIELD_ENABLED = 'prc_plan_enabled';

	/**
	 * What the last submit sent, while it stays refused, and for which procedure.
	 *
	 * Lo deja {@see save()}, que solo corre con el nonce y el permiso ya
	 * comprobados: lo que se repinta no sale nunca de un envío sin validar.
	 *
	 * @var array{procedure:int, enabled:bool, fields:array<int, array<string, mixed>>}|null
	 */
	private static $refused = null;

	/**
	 * Store what the panel sent.
	 *
	 * @param int                              $procedure_id Procedure post ID.
	 * @param array<int, array<string, mixed>> $raw          The fields as the editor sent them.
	 * @param bool                             $enabled      Whether the plan is asked for.
	 * @param bool                             $points_ok    Whether a change of points was confirmed.
	 * @return string Why it was not stored; empty when it was.
	 */
	public static function save( int $procedure_id, array $raw, bool $enabled, bool $points_ok ): string {
		if ( self::for_teachers( $procedure_id ) ) {
			return 'Los procedimientos para profesorado no tienen plan de trabajo: cada solicitud es de una sola persona. No se ha guardado nada.';
		}
		self::$refused = array(
			'procedure' => $procedure_id,
			'enabled'   => $enabled,
			'fields'    => $raw,
		);
		$antes         = Plan::spec( $procedure_id );
		$porque        = QuestionChanges::input_errors( $raw, $antes['fields'] );
		if ( '' !== $porque ) {
			return $porque;
		}
		$spec       = PlanSpec::sanitize(
			array(
				'enabled' => $enabled,
				'fields'  => $raw,
				'seq'     => $antes['seq'],
			)
		);
		$respuestas = array_merge( array(), ...array_values( Plan::answers_of_procedure( $procedure_id ) ) );
		$porque     = QuestionChanges::refusal(
			$antes['fields'],
			$spec['fields'],
			array_fill_keys( array_keys( self::counts( $procedure_id ) ), true ),
			QuestionChanges::used( $antes['fields'], $respuestas ),
			$points_ok
		);
		if ( '' !== $porque ) {
			return $porque;
		}
		update_post_meta( $procedure_id, ProcedureMetaKeys::PLAN_SPEC, wp_slash( $spec ) );
		self::$refused = null;
		return '';
	}

	/**
	 * Move one field a place up or down, and go back to the panel.
	 *
	 * Lo llama {@see ProcedureEditor::handle()} después de comprobar el nonce,
	 * el bloqueo y `ProcedureAccess::can_edit()`. En los extremos, o con un
	 * botón que no es de los nuestros, no cambia nada y vuelve sin aviso.
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return void
	 */
	public static function move( int $procedure_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle() comprobó el nonce de esta operación.
		$pedido  = explode( ':', sanitize_text_field( wp_unslash( (string) ( $_POST[ ProcedureEditor::FIELD_Q_MOVE ] ?? '' ) ) ) . ':' );
		$spec    = Plan::spec( $procedure_id );
		$despues = QuestionChanges::move( $spec['fields'], $pedido[0], $pedido[1] );
		$movido  = $despues !== $spec['fields'];
		if ( $movido ) {
			update_post_meta( $procedure_id, ProcedureMetaKeys::PLAN_SPEC, wp_slash( array( 'fields' => $despues ) + $spec ) );
		}
		Shell::leave( ProcedureEditor::url( $procedure_id, ProcedureEditor::PANEL_PLAN, $movido ? array( ProcedureEditor::ARG_NOTICE => 'plan-orden' ) : array() ) );
	}

	/**
	 * What the panel shows: the stored specification, or what was sent when
	 * the last submit was refused.
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return array<string, mixed>
	 */
	public static function model( int $procedure_id ): array {
		$counts = self::counts( $procedure_id );
		$spec   = self::typed( $procedure_id, Plan::spec( $procedure_id ), $counts );
		return array(
			'teachers' => self::for_teachers( $procedure_id ),
			'enabled'  => $spec['enabled'],
			'fields'   => $spec['fields'],
			'types'    => PlanSpec::types(),
			'counts'   => $counts,
			'groups'   => array_column( Plan::groups( $procedure_id ), 'label' ),
		);
	}

	/**
	 * The specification a refused submit repaints, so that correcting it is
	 * not starting over; the stored one when nothing was refused.
	 *
	 * @param int                  $procedure_id Procedure post ID.
	 * @param array<string, mixed> $spec         The stored specification.
	 * @param array<string, int>   $counts       Field key => applications that answered it.
	 * @return array<string, mixed>
	 */
	private static function typed( int $procedure_id, array $spec, array $counts ): array {
		if ( null === self::$refused || $procedure_id !== self::$refused['procedure'] ) {
			return $spec;
		}
		$guardados = array_column( $spec['fields'], null, 'key' );
		$enviados  = array();
		foreach ( self::$refused['fields'] as $campo ) {
			$clave = (string) ( $campo['key'] ?? '' );
			// Un campo ya contestado no se quita nunca: vuelve como estaba
			// guardado, o el siguiente envío se rechazaría por lo mismo.
			$enviados[] = '' === (string) ( $campo['label'] ?? '' ) && isset( $counts[ $clave ], $guardados[ $clave ] ) ? $guardados[ $clave ] : $campo;
		}
		$campos = PlanSpec::sanitize(
			array(
				'fields' => $enviados,
				'seq'    => $spec['seq'],
			)
		)['fields'];
		foreach ( $campos as $i => $campo ) {
			// Un campo nuevo recibe su clave al guardarse, no al repintarse.
			if ( ! isset( $guardados[ $campo['key'] ] ) ) {
				$campos[ $i ]['key'] = '';
			}
		}
		return array(
			'enabled' => self::$refused['enabled'],
			'fields'  => $campos,
		) + $spec;
	}

	/**
	 * How many applications have some row that answered each field.
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return array<string, int> Field key => how many applications.
	 */
	private static function counts( int $procedure_id ): array {
		$out = array();
		foreach ( Plan::answers_of_procedure( $procedure_id ) as $filas ) {
			$dichas = array();
			foreach ( $filas as $respuestas ) {
				$dichas += array_filter( $respuestas, array( ProcedureQuestions::class, 'is_answer' ) );
			}
			foreach ( array_keys( $dichas ) as $clave ) {
				$out[ (string) $clave ] = ( $out[ (string) $clave ] ?? 0 ) + 1;
			}
		}
		return $out;
	}

	/**
	 * Whether the procedure is for teachers: one person per application, no plan.
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return bool
	 */
	private static function for_teachers( int $procedure_id ): bool {
		return ProcedureMetaKeys::AUDIENCE_TEACHERS === get_post_meta( $procedure_id, ProcedureMetaKeys::AUDIENCE, true );
	}
}
