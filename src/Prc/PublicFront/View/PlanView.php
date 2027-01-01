<?php
/**
 * Paints the work plan: the screen of the school and the panel of the workshop.
 *
 * @package Prc
 */

namespace Prc\PublicFront\View;

use Prc\Domain\ProcedureQuestions;
use Prc\PublicFront\Assets;
use Prc\PublicFront\PlanForm;
use Prc\PublicFront\PlanPanel;
use Prc\PublicFront\ProcedureEditor;
use Prc\PublicFront\Shell;

/**
 * Solo pinta (ADR-0055): recibe lo que decidieron {@see PlanForm::model()} y
 * {@see PlanPanel::model()} y devuelve HTML escapado.
 *
 * Los campos de una acción se pintan con {@see ApplyFormView::question()},
 * los mismos controles que los de la solicitud; por eso la pantalla lleva un
 * solo formulario: sus `id` salen de la clave del campo.
 */
final class PlanView {

	/**
	 * The screen of the plan of one application.
	 *
	 * @param array<string, mixed> $m What PlanForm::model() returned.
	 * @return string
	 */
	public static function html( array $m ): string {
		if ( '' !== (string) $m['aviso'] ) {
			return Shell::render( 'Plan de trabajo', '', Shell::notice( 'error', (string) $m['aviso'] ) );
		}
		$flash = (array) $m['flash'];
		$body  = array() !== (array) $m['invalid']
			? FieldErrorView::summary( (string) $flash['texto'], (array) $m['invalid'] )
			: Shell::notice( (string) $flash['tipo'], (string) $flash['texto'], true );
		$body .= '' !== (string) $m['back']
			? '<p class="prc-volver"><a href="' . esc_url( (string) $m['back'] ) . '">Volver a las solicitudes</a></p>'
			: '';
		$body .= self::rows( $m );
		if ( ! empty( $m['can_edit'] ) ) {
			$body .= self::form( $m ) . self::history( (array) $m['history'] );
		} else {
			$body .= Shell::notice( 'aviso', (string) $m['why'] );
		}
		return Shell::render( 'Plan de trabajo', trim( (string) $m['title'] . ' · ' . (string) $m['centre'], ' ·' ), $body );
	}

	/**
	 * The rows of the plan, each with what it says and, when it can be written, its buttons.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function rows( array $m ): string {
		$filas    = (array) $m['rows'];
		$editable = ! empty( $m['can_edit'] );
		$grupos   = array() !== (array) $m['groups'];
		$titulo   = '<h2 class="prc-seccion__titulo" id="prc-plan-lista">' . esc_html( sprintf( 'Acciones del plan (%d)', count( $filas ) ) ) . '</h2>';
		if ( array() === $filas ) {
			return '<section class="prc-seccion-campos" aria-labelledby="prc-plan-lista">' . $titulo
				. '<p class="prc-vacio">Este plan todavía no tiene acciones.</p></section>';
		}

		ob_start();
		?>
		<section class="prc-seccion-campos" aria-labelledby="prc-plan-lista">
			<?php echo $titulo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<div class="prc-tabla-caja">
				<table class="prc-tabla prc-tabla--densa">
					<caption class="screen-reader-text">Acciones del plan de trabajo</caption>
					<thead>
						<tr>
							<th class="prc-th" scope="col">Acción</th>
							<?php if ( $grupos ) : ?>
								<th class="prc-th" scope="col">Grupo</th>
							<?php endif; ?>
							<?php if ( $editable ) : ?>
								<th class="prc-th" scope="col">Editar o quitar</th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $filas as $fila ) : ?>
							<tr<?php echo (int) $fila['id'] === (int) $m['editing'] ? ' class="prc-subsanar"' : ''; ?>>
								<th scope="row" class="prc-celda prc-celda--titulo">
									<details>
										<summary><?php echo esc_html( (string) $fila['title'] ); ?></summary>
										<dl class="prc-respuestas">
											<?php foreach ( (array) $fila['data'] as $rotulo => $texto ) : ?>
												<dt><?php echo esc_html( (string) $rotulo ); ?></dt>
												<dd><?php echo nl2br( esc_html( (string) $texto ) ); ?></dd>
											<?php endforeach; ?>
										</dl>
									</details>
								</th>
								<?php if ( $grupos ) : ?>
									<td class="prc-celda" data-rotulo="Grupo"><?php echo esc_html( (string) $fila['group'] ); ?></td>
								<?php endif; ?>
								<?php if ( $editable ) : ?>
									<td class="prc-celda" data-rotulo="Editar o quitar"><?php echo self::remove_form( $m, (array) $fila ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The buttons of one row: the link that edits it and the form that removes
	 * it, with its confirmation. The link goes inside the form only to sit
	 * beside its button.
	 *
	 * @param array<string, mixed> $m    Model.
	 * @param array<string, mixed> $fila Row.
	 * @return string
	 */
	private static function remove_form( array $m, array $fila ): string {
		$pregunta = sprintf( '¿Quitar «%s» del plan de trabajo? Quedará anotado en su historial.', (string) $fila['title'] );
		return '<form class="prc-acciones" method="post" action="' . esc_url( '#' . Shell::NOTICE_ANCHOR ) . '"'
			. ' data-prc-confirm="' . esc_attr( $pregunta ) . '" data-prc-confirm-ok="Quitar">'
			. self::hidden( $m, PlanForm::OP_REMOVE, (int) $fila['id'], (string) $fila['print'] )
			. '<a class="' . esc_attr( Assets::button_class() ) . '" href="' . esc_url( (string) $fila['edit'] ) . '" title="' . esc_attr( 'Editar «' . (string) $fila['title'] . '»' ) . '">Editar</a>'
			. '<button type="submit" class="' . esc_attr( Assets::button_class( 'danger' ) ) . '" title="' . esc_attr( 'Quitar «' . (string) $fila['title'] . '»' ) . '">Quitar</button>'
			. '</form>';
	}

	/**
	 * The hidden fields every form of the screen carries.
	 *
	 * @param array<string, mixed> $m      Model.
	 * @param string               $op     Operation.
	 * @param int                  $item   Row it acts on; 0 to add.
	 * @param string               $huella Fingerprint of that row as painted.
	 * @return string
	 */
	private static function hidden( array $m, string $op, int $item = 0, string $huella = '' ): string {
		$solicitud = (int) $m['application_id'];
		$campos    = array(
			PlanForm::NONCE_FIELD       => wp_create_nonce( PlanForm::nonce_action( $op, $solicitud ) ),
			PlanForm::FIELD_OP          => $op,
			PlanForm::FIELD_APPLICATION => (string) $solicitud,
		);
		if ( $item > 0 ) {
			$campos[ PlanForm::FIELD_ITEM ]  = (string) $item;
			$campos[ PlanForm::FIELD_PRINT ] = $huella;
		}
		$out = '';
		foreach ( $campos as $nombre => $valor ) {
			$out .= '<input type="hidden" name="' . esc_attr( $nombre ) . '" value="' . esc_attr( $valor ) . '" />';
		}
		return $out;
	}

	/**
	 * The one form of the screen: to add a row, or to change the one being edited.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function form( array $m ): string {
		$editando = (int) $m['editing'];
		$form     = (array) $m['form'];
		$falla    = (array) $m['invalid'];
		if ( 0 === $editando && count( (array) $m['rows'] ) >= (int) $m['max'] ) {
			return Shell::notice( 'aviso', sprintf( 'El plan ha llegado al máximo de %d acciones. Para añadir otra, quite antes alguna.', (int) $m['max'] ) );
		}

		ob_start();
		?>
		<section class="prc-seccion-campos" id="<?php echo esc_attr( PlanForm::ANCHOR ); ?>" aria-labelledby="prc-plan-accion-titulo">
			<h2 class="prc-seccion__titulo" id="prc-plan-accion-titulo"><?php echo $editando > 0 ? 'Editar la acción' : 'Añadir una acción'; ?></h2>
			<form class="prc-form" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>" data-prc-dirty-guard>
				<?php echo self::hidden( $m, $editando > 0 ? PlanForm::OP_CHANGE : PlanForm::OP_ADD, $editando, (string) $m['print'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
				<div class="prc-seccion__cuerpo">
					<?php if ( array() !== (array) $m['groups'] ) : ?>
						<div class="prc-campo prc-campo--medio">
							<label class="prc-campo__etiqueta" for="prc-group">Grupo <?php echo ApplyFormView::REQUIRED_MARK; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constante. ?></label>
							<select class="prc-control<?php echo esc_attr( FieldErrorView::css( $falla, 'group' ) ); ?>" id="prc-group" name="<?php echo esc_attr( PlanForm::FIELD_GROUP ); ?>" required<?php echo FieldErrorView::attrs( $falla, 'group' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>>
								<option value="">Elija un grupo</option>
								<?php foreach ( (array) $m['groups'] as $clave => $rotulo ) : ?>
									<option value="<?php echo esc_attr( (string) $clave ); ?>"<?php selected( (string) $form['group'], (string) $clave ); ?>><?php echo esc_html( (string) $rotulo ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php echo FieldErrorView::feedback( $falla, 'group' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
						</div>
					<?php endif; ?>
					<?php foreach ( (array) $m['fields'] as $campo ) : ?>
						<?php echo ApplyFormView::question( (array) $campo, (array) $form['answers'], array(), $falla ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
					<?php endforeach; ?>
				</div>
				<p class="prc-acciones">
					<button type="submit" class="<?php echo esc_attr( Assets::button_class( true ) ); ?>"><?php echo $editando > 0 ? 'Guardar los cambios' : 'Añadir la acción'; ?></button>
					<?php if ( $editando > 0 ) : ?>
						<a class="<?php echo esc_attr( Assets::button_class() ); ?>" href="<?php echo esc_url( (string) $m['url'] ); ?>">Dejar de editar</a>
					<?php endif; ?>
				</p>
			</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The history of the row being edited, newest first.
	 *
	 * @param array<int, array<string, string>> $entries What PlanForm::model() put in `history`.
	 * @return string Empty when no row is being edited.
	 */
	private static function history( array $entries ): string {
		if ( array() === $entries ) {
			return '';
		}
		$out = '<details class="prc-historial-caja" open><summary class="prc-revision__abrir">Historial de la acción</summary><ol class="prc-historial">';
		foreach ( $entries as $entrada ) {
			$out .= '<li>' . esc_html( implode( ' · ', array( $entrada['when'], $entrada['who'], $entrada['what'] ) ) ) . '</li>';
		}
		return $out . '</ol></details>';
	}

	/**
	 * The «Plan de trabajo» panel of the workshop.
	 *
	 * @param array<string, mixed> $m Model of the workshop; `plan` is what PlanPanel::model() returned.
	 * @return string
	 */
	public static function spec_panel( array $m ): string {
		$p  = (array) ( $m['plan'] ?? array() );
		$op = PlanPanel::OP;
		if ( ! empty( $p['teachers'] ) ) {
			return '<section class="prc-seccion-campos"><h2 class="prc-seccion__titulo">Plan de trabajo</h2>'
				. '<p class="prc-intro">Este procedimiento es para profesorado: cada solicitud es de una sola persona y no tiene plan de trabajo.</p></section>';
		}
		// El editor de campos es el de «Campos adicionales», con los del plan.
		$editor = array(
			'questions' => (array) ( $p['fields'] ?? array() ),
			'q_types'   => (array) ( $p['types'] ?? array() ),
			'answers'   => (array) ( $p['counts'] ?? array() ),
			'q_max'     => ProcedureQuestions::MAX,
		) + $m;
		$grupos = (array) ( $p['groups'] ?? array() );

		ob_start();
		?>
		<form class="prc-form prc-form--taller" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>" data-prc-dirty-guard>
			<?php wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false ); ?>
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) (int) $m['procedure_id'] ); ?>" />
			<fieldset class="prc-seccion-campos">
				<legend class="prc-seccion__titulo">Plan de trabajo</legend>
				<p class="prc-intro">Con el plan encendido, cada centro con solicitud presentada rellena su plan de trabajo: una lista de acciones, cada una con los campos de abajo. Lo escriben las cuentas del centro; cada cambio queda en el historial de la acción, con quién y cuándo.</p>
				<div class="prc-campo prc-campo--completo"><div class="prc-opciones prc-opciones--vertical"><div class="prc-opcion">
					<input type="checkbox" id="<?php echo esc_attr( PlanPanel::FIELD_ENABLED ); ?>" name="<?php echo esc_attr( PlanPanel::FIELD_ENABLED ); ?>" value="1"<?php checked( ! empty( $p['enabled'] ) ); ?> />
					<label for="<?php echo esc_attr( PlanPanel::FIELD_ENABLED ); ?>">Pedir a cada centro un plan de trabajo</label>
				</div></div></div>
				<p class="prc-campo__ayuda prc-campo--completo">
					<?php
					echo esc_html(
						array() !== $grupos
							? 'Cada acción va en uno de los grupos de «Participantes»: ' . implode( ', ', $grupos ) . '.'
							: 'Para repartir las acciones en grupos, defínalos en «Participantes».'
					);
					?>
				</p>
			</fieldset>
			<p class="prc-intro">Los campos de cada acción. El primero que se conteste le da nombre en la lista. «Subir» y «Bajar» cambian el orden al momento: guarde antes lo que haya escrito.</p>
			<?php echo ProcedureEditorView::question_rows( $editor ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo PanelParts::submit( 'Guardar el plan de trabajo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</form>
		<?php
		return (string) ob_get_clean() . ProcedureEditorView::mover_form( $m, PlanPanel::OP_MOVE );
	}
}
