<?php
/**
 * What a procedure asks in its work plan, and what one row of it may hold.
 *
 * @package Prc
 */

namespace Prc\Domain;

use Prc\Meta\ApplicationMetaKeys;

/**
 * El plan de trabajo de un procedimiento (ADR-0055). Puro.
 *
 * El procedimiento dice qué campos tiene cada acción del plan
 * (`prc_plan_spec`) con los mismos tipos de pregunta de la solicitud
 * ({@see ProcedureQuestions}), salvo el documento: un fichero no es un dato
 * de una fila. Las claves (`q1`…) salen de un contador propio que nunca baja,
 * como el de las preguntas, para que un campo nuevo no herede las respuestas
 * de uno borrado.
 *
 * Una fila guarda su grupo —uno de los de «Participantes», si el
 * procedimiento los tiene—, sus respuestas y si se quitó. Quitar no borra:
 * deja la fila marcada, con su historial.
 */
final class PlanSpec {

	/** Most rows the plan of one application holds. */
	public const MAX_ITEMS = 300;

	/**
	 * The types a field of the plan may have: every question type but the document.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		return array_diff_key( ProcedureQuestions::types(), array( ProcedureQuestions::TYPE_FILE => true ) );
	}

	/**
	 * Normalise the specification: whether it is asked, its fields and their counter.
	 *
	 * @param mixed $raw Raw specification.
	 * @return array{enabled:bool, fields:array<int, array<string, mixed>>, seq:int}
	 */
	public static function sanitize( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$seq    = is_numeric( $raw['seq'] ?? null ) ? max( 0, (int) $raw['seq'] ) : 0;
		$fields = ProcedureQuestions::sanitize( $raw['fields'] ?? array(), $seq );
		return array(
			'enabled' => ! empty( $raw['enabled'] ),
			'fields'  => array_values(
				array_filter(
					$fields,
					static function ( array $field ): bool {
						return ProcedureQuestions::TYPE_FILE !== $field['type'];
					}
				)
			),
			'seq'     => $seq,
		);
	}

	/**
	 * Why the plan of an application cannot be written now; empty when it can.
	 *
	 * Quién puede lo dice {@see \Prc\Access\ProcedureAccess::why_not_plan()}
	 * antes de llegar aquí.
	 *
	 * @param mixed                $raw Raw specification.
	 * @param array<string, mixed> $now `archived`, `teacher` and `review` (review state of the application).
	 * @return string
	 */
	public static function why_closed( $raw, array $now ): string {
		$spec = self::sanitize( $raw );
		if ( ! $spec['enabled'] || array() === $spec['fields'] || ! empty( $now['teacher'] ) ) {
			return 'Este procedimiento no pide plan de trabajo.';
		}
		if ( ! empty( $now['archived'] ) ) {
			return 'Este procedimiento es histórico: su plan de trabajo ya no se cambia.';
		}
		if ( ApplicationMetaKeys::REVIEW_EXCLUDED === ( $now['review'] ?? '' ) ) {
			return 'Su solicitud está excluida de este procedimiento: no tiene plan de trabajo que rellenar.';
		}
		return '';
	}

	/**
	 * One stored row, in its shape.
	 *
	 * @param mixed $raw Raw row.
	 * @return array{group:string, answers:array<string, mixed>, removed:bool}
	 */
	public static function row( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'group'   => is_string( $raw['group'] ?? null ) ? $raw['group'] : '',
			'answers' => is_array( $raw['answers'] ?? null ) ? $raw['answers'] : array(),
			'removed' => ! empty( $raw['removed'] ),
		);
	}

	/**
	 * Check one row against the fields of the plan and the groups of the procedure.
	 *
	 * Con grupos en el procedimiento, cada fila va en uno; sin ellos, en
	 * ninguno. Lo que no es un campo del plan no se guarda.
	 *
	 * @param array<string, mixed>             $spec   Normalised specification.
	 * @param array<int, array<string, mixed>> $groups Groups of the procedure, `{key, label}`.
	 * @param array<string, mixed>             $raw    The row: `group` and `answers`.
	 * @return array{ok:bool, fields:string[], data:array{group:string, answers:array<string, mixed>, removed:bool}}
	 */
	public static function validate( array $spec, array $groups, array $raw ): array {
		$raw    = self::row( $raw );
		$res    = ProcedureQuestions::validate_answers( (array) $spec['fields'], $raw['answers'] );
		$fields = array();
		foreach ( $res['errors'] as $key ) {
			$fields[] = 'answer:' . $key;
		}
		$keys  = array_column( $groups, 'key' );
		$group = array() === $keys ? '' : $raw['group'];
		if ( array() !== $keys && ! in_array( $group, $keys, true ) ) {
			$fields[] = 'group';
		}
		return array(
			'ok'     => array() === $fields,
			'fields' => $fields,
			'data'   => array(
				'group'   => $group,
				'answers' => $res['data'],
				'removed' => false,
			),
		);
	}

	/**
	 * The fingerprint of a row as it was painted: a change on a row that
	 * changed since then is refused.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return string
	 */
	public static function fingerprint( array $row ): string {
		return substr( hash( 'sha256', (string) wp_json_encode( self::row( $row ) ) ), 0, 16 );
	}

	/**
	 * What names a row in a list: the first of its answers that says something.
	 *
	 * @param array<string, mixed> $spec Normalised specification.
	 * @param array<string, mixed> $row  Row.
	 * @return string
	 */
	public static function title( array $spec, array $row ): string {
		$row = self::row( $row );
		foreach ( (array) $spec['fields'] as $field ) {
			if ( ProcedureQuestions::TYPE_YESNO === $field['type'] ) {
				continue;
			}
			$text = trim( (string) preg_replace( '/\s+/u', ' ', ProcedureQuestions::as_text( $field, $row['answers'][ $field['key'] ] ?? '' ) ) );
			if ( '' !== $text ) {
				return mb_substr( $text, 0, 120 );
			}
		}
		return '';
	}

	/**
	 * What differs between two versions of a row, by the label of each field.
	 *
	 * @param array<string, mixed> $spec   Normalised specification.
	 * @param array<string, mixed> $before The row before.
	 * @param array<string, mixed> $after  The row after.
	 * @return string[]
	 */
	public static function changed( array $spec, array $before, array $after ): array {
		$before = self::row( $before );
		$after  = self::row( $after );
		$out    = $before['group'] !== $after['group'] ? array( 'Grupo' ) : array();
		foreach ( (array) $spec['fields'] as $field ) {
			$key = (string) $field['key'];
			if ( ProcedureQuestions::as_text( $field, $before['answers'][ $key ] ?? '' ) !== ProcedureQuestions::as_text( $field, $after['answers'][ $key ] ?? '' ) ) {
				$out[] = (string) $field['label'];
			}
		}
		return $out;
	}
}
