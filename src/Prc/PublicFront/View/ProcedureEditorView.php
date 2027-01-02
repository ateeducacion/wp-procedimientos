<?php
/**
 * The procedure workshop, painted from what ProcedureEditor::model() decided.
 *
 * @package Prc
 */

namespace Prc\PublicFront\View;

use Prc\Domain\ProcedureQuestions;
use Prc\Domain\QuestionChanges;
use Prc\Domain\QuestionPoints;
use Prc\Meta\ProcedureMetaKeys;
use Prc\PublicFront\Assets;
use Prc\PublicFront\ProcedureEditor;
use Prc\PublicFront\ProcedurePoster;
use Prc\PublicFront\Shell;

/**
 * Solo pinta: no lee la petición, no consulta, no decide.
 *
 * El marco del taller —la cabecera del procedimiento, las pestañas y el
 * aviso de lo último que se hizo— y los paneles del taller.
 */
final class ProcedureEditorView {

	/**
	 * Blank rows the «Preguntas» panel offers to add questions at once.
	 */
	private const NEW_QUESTIONS = 3;

	/**
	 * The sections of «Datos»: anchor => title, for the page and for its index (#129).
	 *
	 * «Promociona» y «Más información» comparten fila, y también entrada.
	 */
	private const DATA_INDEX = array(
		'prc-datos-generales'          => 'Ajustes generales',
		'prc-datos-promociona'         => 'Promociona y más información',
		'prc-datos-diseno'             => 'Aspectos de diseño',
		'prc-datos-plazos'             => 'Plazos',
		'prc-datos-solicitud'          => 'La solicitud',
		ProcedurePoster::SECTION       => 'Cartel',
		ProcedureEditor::SECTION_LINKS => 'Enlaces: resolución y listados',
	);

	/**
	 * Paint the workshop.
	 *
	 * @param array<string, mixed> $m What ProcedureEditor::model() returned.
	 * @return string
	 */
	public static function html( array $m ): string {
		if ( '' !== (string) $m['aviso'] ) {
			return Shell::render(
				'Taller del procedimiento',
				'',
				Shell::notice( (string) $m['aviso_tipo'], (string) $m['aviso'] ) . self::back_link( $m )
			);
		}
		if ( true === $m['nuevo'] ) {
			return self::new_procedure( $m );
		}

		$panel = (string) $m['panel'];

		ob_start();
		echo self::head( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		// «Borrar» pide confirmación en su propia pantalla: sin pestañas ni
		// paneles, solo lo que se va a borrar y la palabra que lo confirma.
		if ( true === $m['confirm_delete'] ) {
			echo self::flash( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
			echo self::delete_confirmation( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
			return Shell::render( '', '', (string) ob_get_clean() );
		}
		echo self::tabs( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		echo self::flash( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		echo self::archived_notice( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		// Lo que falta para publicar: el curso y las fechas de las entregas.
		echo Shell::notice( 'aviso', implode( ' ', (array) $m['not_ready'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.

		// Solo lectura: un `fieldset` desactivado apaga de una vez todos los
		// controles de dentro. Los enlaces siguen funcionando: consultar y
		// exportar no se cierran.
		$cerrado = self::read_only( $m, $panel );
		if ( $cerrado ) {
			echo '<fieldset class="prc-solo-lectura" disabled><legend class="screen-reader-text">Procedimiento en solo lectura</legend>';
		}

		echo self::panel( $m, $panel ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.

		if ( $cerrado ) {
			echo '</fieldset>';
		}
		// El interruptor de histórico va fuera de lo que se apaga —si estuviera
		// dentro del panel bloqueado, marcar sería un viaje sin vuelta— y al
		// final: es lo último que se hace con un procedimiento.
		if ( ProcedureEditor::PANEL_PUBLISH === $panel ) {
			echo self::archive_switch( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		}
		return Shell::render( '', '', (string) ob_get_clean() );
	}

	/**
	 * The open panel, by its slug; «Datos» when the slug is none of the others.
	 *
	 * @param array<string, mixed> $m     Model.
	 * @param string               $panel Panel slug.
	 * @return string
	 */
	private static function panel( array $m, string $panel ): string {
		return match ( $panel ) {
			ProcedureEditor::PANEL_QUESTIONS => self::questions_panel( $m ),
			ProcedureEditor::PANEL_APPLICATIONS => ApplicationsPanelView::html( $m ),
			ProcedureEditor::PANEL_PUBLISH => self::publish_panel( $m ),
			ProcedureEditor::PANEL_PEOPLE => PeopleView::spec_panel( $m ),
			ProcedureEditor::PANEL_PLAN => PlanView::spec_panel( $m ),
			ProcedureEditor::PANEL_ADVANCED => AdvancedPanelView::html( $m ),
			default => true === $m['nuevo'] ? self::data_panel( $m ) : PanelParts::indexed( self::DATA_INDEX, self::data_panel( $m ) . self::poster_section( $m ) . self::links_section( $m ) ),
		};
	}

	/**
	 * Whether this panel opens read-only: by permission, by the edit lock or
	 * because the procedure is archived. No other state closes anything (ADR-0050).
	 *
	 * @param array<string, mixed> $m     Model.
	 * @param string               $panel Panel slug.
	 * @return bool
	 */
	private static function read_only( array $m, string $panel ): bool {
		// «Solicitudes» apaga ella misma lo que escribe: filtrar y pasar de
		// página siguen abiertos aunque no se gestionen las solicitudes.
		return ProcedureEditor::PANEL_APPLICATIONS !== $panel && true !== $m['can_edit'];
	}

	/**
	 * The «create a procedure» screen: the data panel and nothing else.
	 *
	 * El alta es la misma pantalla de «Datos» con lo mínimo: el título, el
	 * curso, a quién se dirige, desde dónde se convoca, a quién se escribe y
	 * de qué color sale la cabecera. Ni identificador interno —es el `ID` del
	 * post, y sale en la URL del taller— ni estado: nace en borrador y a
	 * partir de ahí lo derivan las fechas (ADR-0013).
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function new_procedure( array $m ): string {
		ob_start();
		?>
		<p class="prc-miga"><a href="<?php echo esc_url( (string) $m['workspace_url'] ); ?>">&larr; Gestión de procedimientos</a></p>
		<div class="prc-h1-fila">
			<h1 class="prc-h1">Crear un procedimiento</h1>
		</div>
		<p class="prc-intro">
			Rellene lo mínimo para crearlo. Queda en <strong>borrador</strong>: nadie lo ve hasta que
			lo publique. Después, en su taller, podrá añadir <strong>los plazos, los campos adicionales y los
			enlaces</strong>.
		</p>
		<?php
		echo PanelParts::help_link( (string) ( $m['help_new_url'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		echo self::flash( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		echo self::data_panel( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado.
		return Shell::render( '', '', (string) ob_get_clean() );
	}

	/**
	 * The notice of the last action, if any.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function flash( array $m ): string {
		$flash = (array) $m['flash'];
		return Shell::notice( (string) $flash['tipo'], (string) $flash['texto'], true );
	}

	/**
	 * The name of the procedure, its state, its ámbito, and where to see it.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function head( array $m ): string {
		ob_start();
		?>
		<p class="prc-miga"><a href="<?php echo esc_url( (string) $m['workspace_url'] ); ?>">&larr; Gestión de procedimientos</a></p>
		<div class="prc-h1-fila">
			<h1 class="prc-h1"><?php echo esc_html( '' !== (string) $m['title'] ? (string) $m['title'] : 'Procedimiento sin título' ); ?></h1>
			<?php echo self::badge( (string) $m['state'], (string) $m['state_label'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo self::badge( (string) $m['status'], (string) $m['status_label'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo self::badge( 'audience', (string) ( $m['audience_label'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo PanelParts::icon_link( (string) $m['view_url'], 'ojo', (string) $m['view_label'], 'prc-cabecera__ojo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo self::menu( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</div>
		<p class="prc-sub"><?php echo esc_html( 'Ámbito: ' . (string) $m['area_names'] ); ?></p>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * «Más acciones»: ver la ficha, duplicar y borrar, en un menú de tres puntos.
	 *
	 * Va en la cabecera, fuera de lo que el solo lectura apaga: un histórico
	 * o un procedimiento que otra persona tiene abierto también se miran y se
	 * duplican. Sin JavaScript es un `details` que se abre y se cierra; el
	 * guion solo añade cerrarlo con Escape y al pulsar fuera. Lo que no se
	 * puede hacer no se pinta, tampoco apagado, y sin nada que ofrecer no hay
	 * menú.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function menu( array $m ): string {
		$view_url      = (string) $m['view_url'];
		$can_duplicate = true === $m['can_duplicate'];
		$can_delete    = true === $m['can_delete'] && '' !== (string) $m['delete_url'];
		if ( '' === $view_url && ! $can_duplicate && ! $can_delete ) {
			return '';
		}
		$label = 'Más acciones para este procedimiento';
		ob_start();
		?>
		<details class="prc-mas" data-prc-menu>
			<summary class="<?php echo esc_attr( Assets::button_class() . ' prc-mini prc-mas__boton' ); ?>" title="<?php echo esc_attr( $label ); ?>">
				<span aria-hidden="true">&#8942;</span><span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
			</summary>
			<div class="prc-mas__menu">
				<?php if ( '' !== $view_url ) : ?>
					<a class="prc-mas__opcion" href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( (string) $m['view_label'] ); ?></a>
				<?php endif; ?>
				<?php if ( $can_duplicate ) : ?>
					<?php echo self::duplicate_form( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
				<?php endif; ?>
				<?php if ( $can_delete ) : ?>
					<a class="prc-mas__opcion prc-mas__opcion--borrar" href="<?php echo esc_url( (string) $m['delete_url'] ); ?>">Borrar</a>
				<?php endif; ?>
			</div>
		</details>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * «Duplicar»: otro borrador como este, en cualquier estado.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function duplicate_form( array $m ): string {
		$op = ProcedureEditor::OP_DUPLICATE;
		ob_start();
		?>
		<form class="prc-mas__form" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>"
			data-prc-confirm="<?php echo esc_attr( self::duplicate_question( (string) $m['title'] ) ); ?>"
			data-prc-confirm-ok="Duplicar" data-prc-once>
			<?php wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false ); ?>
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) (int) $m['procedure_id'] ); ?>" />
			<button type="submit" class="prc-mas__opcion">Duplicar</button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * «Borrar», confirmado escribiendo la palabra: sin JavaScript, igual.
	 *
	 * El servidor vuelve a mirar la palabra y la regla al recibirlo
	 * ({@see \Prc\PublicFront\ProcedureDelete}); aquí solo se pinta.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function delete_confirmation( array $m ): string {
		$op    = ProcedureEditor::OP_DELETE;
		$id    = (int) $m['procedure_id'];
		$title = '' !== (string) $m['title'] ? (string) $m['title'] : 'Procedimiento sin título';
		ob_start();
		?>
		<section class="prc-borrar" aria-labelledby="prc-borrar-titulo">
			<h2 id="prc-borrar-titulo"><?php echo esc_html( '¿Borrar «' . $title . '»?' ); ?></h2>
			<p>Se envía a la papelera; quien administra el aplicativo puede recuperarlo. Deja de verse en «Gestión de procedimientos» y nadie podrá solicitarlo.</p>
			<form class="prc-form" method="post" action="<?php echo esc_url( (string) $m['delete_url'] . '#' . Shell::NOTICE_ANCHOR ); ?>" data-prc-once>
				<?php wp_nonce_field( ProcedureEditor::nonce_action( $op, $id ), ProcedureEditor::nonce_name( $op, $id ), false ); ?>
				<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
				<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) $id ); ?>" />
				<div class="prc-campo">
					<label class="prc-campo__etiqueta" for="prc-confirm-word">Para confirmarlo, escriba <strong>BORRAR</strong></label>
					<input class="prc-control" type="text" id="prc-confirm-word" name="<?php echo esc_attr( ProcedureEditor::FIELD_CONFIRM ); ?>"
						required autocomplete="off" autocapitalize="characters" spellcheck="false" />
				</div>
				<div class="prc-acciones">
					<button type="submit" class="<?php echo esc_attr( Assets::button_class( 'danger' ) ); ?>">Enviar a la papelera</button>
					<a class="<?php echo esc_attr( Assets::button_class() ); ?>" href="<?php echo esc_url( ProcedureEditor::url( $id ) ); ?>">Cancelar</a>
				</div>
			</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * What «Duplicar» asks before going on: the same words in the workshop and in «Gestión».
	 *
	 * @param string $title Title of the procedure.
	 * @return string
	 */
	public static function duplicate_question( string $title ): string {
		return sprintf(
			'¿Duplicar «%s»? Se creará un borrador nuevo con sus datos, sus campos adicionales y su configuración, sin plazos, sin curso y sin solicitudes.',
			'' !== $title ? $title : 'Procedimiento sin título'
		);
	}

	/**
	 * The inner tabs, each with its count where there is something to count.
	 *
	 * En una fila y sin grupos (#80): «Avanzado» es una pestaña más.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function tabs( array $m ): string {
		$activa = (string) $m['panel'];

		ob_start();
		?>
		<nav class="prc-tabs prc-tabs--taller" aria-label="Paneles del procedimiento">
			<div class="prc-tabs-fila">
				<?php foreach ( (array) $m['panels'] as $clave => $panel ) : ?>
					<a class="prc-tab<?php echo $clave === $activa ? ' prc-tab-on' : ''; ?>"
						<?php echo $clave === $activa ? ' aria-current="page"' : ''; ?>
						href="<?php echo esc_url( (string) $panel['url'] ); ?>"><?php echo esc_html( (string) $panel['label'] ); ?>
						<?php if ( null !== ( $panel['count'] ?? null ) ) : ?>
							<span class="prc-tab-n"><?php echo esc_html( (string) (int) $panel['count'] ); ?></span>
						<?php endif; ?></a>
				<?php endforeach; ?>
			</div>
		</nav>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Why this workshop opens without a single «Guardar».
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function archived_notice( array $m ): string {
		if ( true !== $m['archived'] ) {
			return '';
		}
		return Shell::notice(
			'aviso',
			true === $m['can_edit']
				? 'Este procedimiento está marcado como histórico: su ámbito ya no puede editarlo. Usted sí, porque administra el aplicativo.'
				: 'Este procedimiento está marcado como histórico: se puede consultar y exportar, pero ya no se edita. Para volver a abrirlo, pídalo a quien administre el aplicativo.'
		);
	}

	// ─── Datos ─────────────────────────────────────────────────────────────

	/**
	 * The «Datos» panel: what the procedure is, when, and to whom.
	 *
	 * Es también la pantalla de alta: con `nuevo` solo se pintan las cuatro
	 * secciones que hacen falta para crearlo, y los plazos y lo que se le pide
	 * al centro quedan para el taller, con el procedimiento ya en su sitio.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function data_panel( array $m ): string {
		$v      = (array) $m['values'];
		$listas = (array) $m['terms'];
		$op     = ProcedureEditor::PANEL_DATA;
		$nuevo  = true === $m['nuevo'];

		// Los cuatro rótulos son los literales del sistema que se sustituye: quien
		// da de alta lleva años leyéndolos y pidió esta pantalla igual que aquella.
		$secciones  = self::indexed_section( 'prc-datos-generales', self::general_fields( $m, $v, $listas, $nuevo ) );
		$secciones .= '<div class="prc-form__mitades">'
			. PanelParts::section( 'Promociona', self::area_field( $v, (array) ( $listas['area'] ?? array() ), (array) ( $m['foreign_areas'] ?? array() ) ), 'prc-datos-promociona' )
			. PanelParts::section( 'Más información', self::email_fields( $v ) )
			. '</div>';
		$secciones .= self::indexed_section( 'prc-datos-diseno', self::palette_field( $m, $v ) );
		if ( ! $nuevo ) {
			$secciones .= self::indexed_section( 'prc-datos-plazos', self::date_fields( $v, (string) $m['today'] ) );
			$secciones .= self::indexed_section( 'prc-datos-solicitud', self::request_fields( $v ) );
			// Qué centros pueden solicitar va en «Avanzado» (#80).
		}

		ob_start();
		?>
		<form class="prc-form prc-form--taller <?php echo $nuevo ? 'prc-form--alta' : 'prc-isla'; ?>" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>" data-prc-dirty-guard>
			<?php wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false ); ?>
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) (int) $m['procedure_id'] ); ?>" />
			<?php echo $secciones; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo PanelParts::submit( $nuevo ? 'Crear el procedimiento' : 'Guardar los datos' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * A section of «Datos» with the anchor and the title its index uses.
	 *
	 * @param string $id        Anchor, a key of DATA_INDEX.
	 * @param string $contenido Already escaped markup of the fields.
	 * @return string
	 */
	private static function indexed_section( string $id, string $contenido ): string {
		return PanelParts::section( self::DATA_INDEX[ $id ], $contenido, $id );
	}

	/**
	 * «Ajustes generales»: título, curso, quién solicita y a qué centros se dirige.
	 *
	 * @param array<string, mixed> $m      Model.
	 * @param array<string, mixed> $v      Field values.
	 * @param array<string, mixed> $listas Term lists.
	 * @param bool                 $nuevo  Whether this is the create screen.
	 * @return string
	 */
	private static function general_fields( array $m, array $v, array $listas, bool $nuevo ): string {
		$clases      = (array) $v[ ProcedureMetaKeys::CENTRE_KINDS ];
		$modo        = in_array( ProcedureMetaKeys::KIND_SCHOOL, $clases, true ) && in_array( ProcedureMetaKeys::KIND_RURAL_GROUP, $clases, true )
			? 'both'
			: ( in_array( ProcedureMetaKeys::KIND_RURAL_GROUP, $clases, true ) ? ProcedureMetaKeys::KIND_RURAL_GROUP : ProcedureMetaKeys::KIND_SCHOOL );
		$modalidades = array(
			ProcedureMetaKeys::KIND_SCHOOL      => 'Cada centro, con su código',
			ProcedureMetaKeys::KIND_RURAL_GROUP => 'El CER como colectivo, con su código',
			'both'                              => 'Ambos',
		);
		// El desplegable se arma antes de la plantilla: dentro de ella el
		// escapado ya lo hace `term_select()`, y así el `phpcs:ignore` cabe en
		// la misma línea del `echo`.
		$sel_course = self::term_select(
			'prc-course',
			ProcedureEditor::FIELD_COURSE,
			'Curso',
			(array) ( $listas['course'] ?? array() ),
			(int) $v[ ProcedureEditor::FIELD_COURSE ],
			'En la forma 2026-2027.'
		);

		ob_start();
		?>
		<div class="prc-seccion__cuerpo">
			<div class="prc-campo prc-campo--medio">
				<label class="prc-campo__etiqueta" for="prc-title">Título del procedimiento <?php echo self::obl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></label>
				<input class="prc-control" type="text" id="prc-title" name="<?php echo esc_attr( ProcedureEditor::FIELD_TITLE ); ?>"
					maxlength="120" required aria-describedby="prc-title-ayuda"
					value="<?php echo esc_attr( (string) $v[ ProcedureEditor::FIELD_TITLE ] ); ?>" />
				<p class="prc-campo__ayuda" id="prc-title-ayuda">Máximo 120 caracteres. El curso no se escribe aquí: se elige al lado.</p>
			</div>
			<div class="prc-campo prc-campo--cuarto">
				<?php echo $sel_course; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			</div>
			<div class="prc-campo prc-campo--cuarto">
				<label class="prc-campo__etiqueta" for="prc-audience">Quién solicita <?php echo self::obl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></label>
				<select class="prc-control" id="prc-audience" name="<?php echo esc_attr( ProcedureMetaKeys::AUDIENCE ); ?>" required aria-describedby="prc-audience-ayuda">
					<?php foreach ( (array) $m['audiences'] as $clave => $rotulo ) : ?>
						<option value="<?php echo esc_attr( (string) $clave ); ?>" <?php selected( (string) $clave, (string) $v[ ProcedureMetaKeys::AUDIENCE ] ); ?>><?php echo esc_html( (string) $rotulo ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="prc-campo__ayuda" id="prc-audience-ayuda">
					<span data-prc-schools-only <?php echo ProcedureMetaKeys::AUDIENCE_SCHOOLS === $v[ ProcedureMetaKeys::AUDIENCE ] ? '' : 'hidden'; ?>>Solicita la dirección del centro con su cuenta personal, no con la cuenta genérica del centro, y con el cargo de dirección en su perfil.</span>
					<span class="prc-solo-docentes">Cada docente presenta su propia solicitud con su cuenta personal.</span>
				</p>
			</div>
			<div class="prc-campo prc-campo--medio" data-prc-schools-only <?php echo ProcedureMetaKeys::AUDIENCE_SCHOOLS === $v[ ProcedureMetaKeys::AUDIENCE ] ? '' : 'hidden'; ?>>
				<fieldset>
					<legend class="prc-campo__etiqueta">Dirigido a <?php echo self::obl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></legend>
					<div class="prc-opciones prc-opciones--vertical">
						<?php foreach ( (array) $m['ownerships'] as $clave => $rotulo ) : ?>
							<div class="prc-opcion">
								<input type="checkbox" id="prc-ownership-<?php echo esc_attr( (string) $clave ); ?>"
									name="<?php echo esc_attr( ProcedureMetaKeys::OWNERSHIP ); ?>[]" value="<?php echo esc_attr( (string) $clave ); ?>"
									<?php checked( in_array( $clave, (array) $v[ ProcedureMetaKeys::OWNERSHIP ], true ) ); ?> />
								<label for="prc-ownership-<?php echo esc_attr( (string) $clave ); ?>"><?php echo esc_html( (string) $rotulo ); ?></label>
							</div>
						<?php endforeach; ?>
					</div>
					<p class="prc-campo__ayuda">Marque al menos una. Un centro de otra titularidad no podrá solicitar, y la ficha le dirá por qué.</p>
					<?php echo self::centre_warning( $m, 'ownership' ) . self::centre_warning( $m, 'catalogue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
				</fieldset>
			</div>
			<div class="prc-campo prc-campo--medio" data-prc-schools-only <?php echo ProcedureMetaKeys::AUDIENCE_SCHOOLS === $v[ ProcedureMetaKeys::AUDIENCE ] ? '' : 'hidden'; ?>>
				<fieldset aria-describedby="prc-centre-kind-mode-help">
					<legend class="prc-campo__etiqueta">Modalidad para centros CER <?php echo self::obl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></legend>
					<div class="prc-opciones prc-opciones--vertical">
						<?php foreach ( $modalidades as $clave => $rotulo ) : ?>
							<div class="prc-opcion">
								<input type="radio" id="prc-centre-kind-<?php echo esc_attr( $clave ); ?>"
									name="<?php echo esc_attr( ProcedureMetaKeys::CENTRE_KINDS ); ?>" value="<?php echo esc_attr( $clave ); ?>"
									required <?php checked( $modo, $clave ); ?> />
								<label for="prc-centre-kind-<?php echo esc_attr( $clave ); ?>"><?php echo esc_html( $rotulo ); ?></label>
							</div>
						<?php endforeach; ?>
					</div>
					<p class="prc-campo__ayuda" id="prc-centre-kind-mode-help">Si elige «Ambos», quien dirige un centro y coordina un CER podrá solicitar como centro, como CER o de las dos formas. Cada solicitud se presenta por separado.</p>
				</fieldset>
			</div>
			<?php if ( ! $nuevo ) : ?>
				<div class="prc-campo prc-campo--completo">
					<label class="prc-campo__etiqueta" for="prc-description">Descripción</label>
					<textarea class="prc-control" id="prc-description" name="<?php echo esc_attr( ProcedureEditor::FIELD_DESCRIPTION ); ?>" rows="8"
						aria-describedby="prc-description-ayuda"><?php echo esc_textarea( (string) $v[ ProcedureEditor::FIELD_DESCRIPTION ] ); ?></textarea>
					<p class="prc-campo__ayuda" id="prc-description-ayuda">De qué va y a quién se dirige. Es lo que se lee en la ficha, debajo del título.</p>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * «Promociona»: el árbol de ámbitos, con sus casillas.
	 *
	 * @param array<string, mixed>             $v     Field values.
	 * @param array<int, array<string, mixed>> $arbol Ámbito tree.
	 * @param string[]                         $foreign Read-only organiser labels.
	 * @return string
	 */
	private static function area_field( array $v, array $arbol, array $foreign ): string {
		$elegidos = array_map( 'intval', (array) $v[ ProcedureEditor::FIELD_AREA ] );

		ob_start();
		?>
		<div class="prc-campo">
			<fieldset>
				<legend class="prc-campo__etiqueta">Ámbito convocante <?php echo self::obl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></legend>
				<?php if ( array() === $arbol ) : ?>
					<p class="prc-vacio">No tiene ningún ámbito asignado. Pídalo a quien administre el aplicativo.</p>
				<?php else : ?>
					<ul class="prc-arbol">
						<?php foreach ( $arbol as $nodo ) : ?>
							<?php echo self::area_node( (array) $nodo, $elegidos ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( $foreign ) : ?>
					<p>Otros ámbitos organizadores (solo lectura):</p>
					<ul>
					<?php
					foreach ( $foreign as $label ) :
						?>
						<li><?php echo esc_html( $label ); ?></li><?php endforeach; ?></ul>
					<p>Se conservarán al guardar. Solo administración o una persona de ese ámbito puede modificar su participación.</p>
				<?php endif; ?>
				<p class="prc-campo__ayuda">
					Puede marcar varios: todos ellos editan el procedimiento y gestionan sus
					solicitudes. Solo salen los suyos; para pasarlo a otro, pídalo a quien
					administra el aplicativo.
				</p>
			</fieldset>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * One node of the ámbito tree: its checkbox and, if it has any, its branch.
	 *
	 * El plegado es una casilla sin `name` —no se envía— que una regla de CSS
	 * usa para esconder la rama: sin JavaScript el árbol se pliega igual, y
	 * donde `:has()` no llegue se queda abierto, que es el fallo bueno. Una
	 * rama viene abierta cuando ella o alguno de los suyos está marcado.
	 *
	 * @param array<string, mixed> $nodo     Node.
	 * @param int[]                $elegidos Selected term IDs.
	 * @return string
	 */
	private static function area_node( array $nodo, array $elegidos ): string {
		$id      = (int) $nodo['id'];
		$hijos   = (array) $nodo['children'];
		$rama    = array() !== $hijos;
		$abierta = self::area_selected( $nodo, $elegidos );

		ob_start();
		?>
		<li class="prc-arbol__nodo<?php echo $rama ? ' prc-arbol__nodo--rama' : ''; ?>">
			<div class="prc-arbol__fila prc-opcion">
				<?php if ( $rama ) : ?>
					<input class="prc-arbol__pliegue" type="checkbox" id="prc-rama-<?php echo esc_attr( (string) $id ); ?>" <?php checked( $abierta ); ?> />
					<label class="prc-arbol__tri" for="prc-rama-<?php echo esc_attr( (string) $id ); ?>">
						<span class="screen-reader-text"><?php echo esc_html( 'Desplegar o plegar «' . (string) $nodo['name'] . '»' ); ?></span>
					</label>
				<?php else : ?>
					<span class="prc-arbol__hueco" aria-hidden="true"></span>
				<?php endif; ?>
				<input class="prc-arbol__casilla" type="checkbox" id="prc-area-<?php echo esc_attr( (string) $id ); ?>"
					name="<?php echo esc_attr( ProcedureEditor::FIELD_AREA ); ?>[]" value="<?php echo esc_attr( (string) $id ); ?>"
					<?php checked( in_array( $id, $elegidos, true ) ); ?> />
				<label for="prc-area-<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( (string) $nodo['name'] ); ?></label>
			</div>
			<?php if ( $rama ) : ?>
				<ul class="prc-arbol prc-arbol--rama">
					<?php foreach ( $hijos as $hijo ) : ?>
						<?php echo self::area_node( (array) $hijo, $elegidos ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Whether this node or any below it is selected.
	 *
	 * @param array<string, mixed> $nodo     Node.
	 * @param int[]                $elegidos Selected term IDs.
	 * @return bool
	 */
	private static function area_selected( array $nodo, array $elegidos ): bool {
		if ( in_array( (int) $nodo['id'], $elegidos, true ) ) {
			return true;
		}
		foreach ( (array) $nodo['children'] as $hijo ) {
			if ( self::area_selected( (array) $hijo, $elegidos ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * «Más información»: el correo de contacto, y los otros dos, opcionales.
	 *
	 * Los dos de más van juntos bajo un solo rótulo, «Otros correos de
	 * contacto (opcional)»: «2.º correo» y «3.er correo» parecían dos campos
	 * que había que rellenar.
	 *
	 * @param array<string, mixed> $v Field values.
	 * @return string
	 */
	private static function email_fields( array $v ): string {
		$correos = array_pad( array_values( (array) $v[ ProcedureMetaKeys::CONTACT_EMAILS ] ), ProcedureMetaKeys::CONTACT_EMAILS_MAX, '' );

		ob_start();
		?>
		<div class="prc-campo">
			<label class="prc-campo__etiqueta" for="prc-contact-0">Correo de contacto <?php echo self::obl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></label>
			<input class="prc-control" type="email" id="prc-contact-0" name="<?php echo esc_attr( ProcedureMetaKeys::CONTACT_EMAILS ); ?>[]" required
				aria-describedby="prc-contact-ayuda" value="<?php echo esc_attr( (string) $correos[0] ); ?>" />
			<p class="prc-campo__ayuda" id="prc-contact-ayuda">Para las dudas de los centros sobre el procedimiento, no sobre el aplicativo. Sale en la ficha pública.</p>
		</div>
		<fieldset class="prc-campo prc-campo--grupo">
			<legend class="prc-campo__etiqueta">Otros correos de contacto (opcional)</legend>
			<?php for ( $i = 1; $i < ProcedureMetaKeys::CONTACT_EMAILS_MAX; ++$i ) : ?>
				<label class="screen-reader-text" for="prc-contact-<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_html( sprintf( 'Otro correo de contacto %d', $i ) ); ?></label>
				<input class="prc-control" type="email" id="prc-contact-<?php echo esc_attr( (string) $i ); ?>"
					name="<?php echo esc_attr( ProcedureMetaKeys::CONTACT_EMAILS ); ?>[]"
					value="<?php echo esc_attr( (string) $correos[ $i ] ); ?>" />
			<?php endfor; ?>
		</fieldset>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * «Aspecto»: la paleta de color de la cabecera.
	 *
	 * Diez muestras, no cuarenta y nueve, y ninguna es una fotografía: la
	 * lista está cerrada y todas contrastan con el blanco del rótulo que
	 * llevan encima. La elegida se ve elegida, que en el original no se veía.
	 *
	 * @param array<string, mixed> $m Model.
	 * @param array<string, mixed> $v Field values.
	 * @return string
	 */
	private static function palette_field( array $m, array $v ): string {
		$elegido = (string) $v[ ProcedureMetaKeys::HEADER_COLOR ];
		$elegido = '' !== $elegido ? $elegido : ProcedureMetaKeys::HEADER_COLOR_NEUTRAL;

		ob_start();
		?>
		<div class="prc-campo">
			<fieldset>
				<?php // Sin asterisco: ya viene uno elegido, y no hay forma de dejarlo vacío. ?>
				<legend class="prc-campo__etiqueta">Color de cabecera</legend>
				<div class="prc-paleta">
					<?php foreach ( (array) $m['header_colors'] as $clave => $color ) : ?>
						<label class="prc-muestra" style="--prc-muestra: <?php echo esc_attr( (string) $color['hex'] ); ?>">
							<input type="radio" name="<?php echo esc_attr( ProcedureMetaKeys::HEADER_COLOR ); ?>"
								value="<?php echo esc_attr( (string) $clave ); ?>" <?php checked( (string) $clave, $elegido ); ?> />
							<span class="prc-muestra__nombre"><?php echo esc_html( (string) $color['label'] ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<p class="prc-campo__ayuda">Es la franja de color sobre el cartel en la tarjeta de la portada y junto al título en «Mis procedimientos».</p>
			</fieldset>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * «Plazos»: las cuatro fechas de las que sale el estado.
	 *
	 * The closing date asks for confirmation when changed to a day already
	 * past, or cleared while the opening day is past: with the window open,
	 * saving closes it at once (ADR-0050).
	 *
	 * @param array<string, mixed> $v   Field values.
	 * @param string               $hoy Today, Y-m-d.
	 * @return string
	 */
	private static function date_fields( array $v, string $hoy ): string {
		$fechas = array(
			ProcedureMetaKeys::OPENS_AT        => array( 'prc-opens', 'Inicio del plazo de solicitud', 'Sin fecha, el procedimiento se publica como próximo y nadie puede solicitar.' ),
			ProcedureMetaKeys::CLOSES_AT       => array( 'prc-closes', 'Fin del plazo de solicitud', 'Inclusive. En blanco, el plazo dura el día de inicio.' ),
			ProcedureMetaKeys::AMEND_OPENS_AT  => array( 'prc-amend-opens', 'Inicio de la subsanación', 'Después del plazo de solicitud. Solo editan los centros a los que se pida subsanar.' ),
			ProcedureMetaKeys::AMEND_CLOSES_AT => array( 'prc-amend-closes', 'Fin de la subsanación', 'Inclusive. En blanco, dura el día de inicio.' ),
		);

		ob_start();
		?>
		<p class="prc-campo__ayuda">De estas fechas sale el estado del procedimiento —próximo, abierto, cerrado, en subsanación—, así que no hay que marcarlo a mano en ningún sitio.</p>
		<div class="prc-seccion__cuerpo">
			<?php foreach ( $fechas as $clave => $texto ) : ?>
				<div class="prc-campo prc-campo--medio">
					<label class="prc-campo__etiqueta" for="<?php echo esc_attr( $texto[0] ); ?>"><?php echo esc_html( $texto[1] ); ?></label>
					<input class="prc-control" type="date" id="<?php echo esc_attr( $texto[0] ); ?>" name="<?php echo esc_attr( (string) $clave ); ?>"
						value="<?php echo esc_attr( (string) $v[ $clave ] ); ?>"
						<?php if ( ProcedureMetaKeys::CLOSES_AT === $clave ) : ?>
							data-prc-confirm-before="<?php echo esc_attr( $hoy ); ?>"
							data-prc-confirm-blank="prc-opens"
							data-prc-confirm-text="¿Guardar con un fin de plazo que ya ha pasado? Si el plazo de solicitud está abierto, se cierra en cuanto guarde: los centros ya no podrán presentar ni cambiar su solicitud."
						<?php endif; ?>
						/>
					<p class="prc-campo__ayuda"><?php echo esc_html( $texto[2] ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * `hidden` when the procedure is not for schools, so that without the
	 * script the page starts as the saved audience says.
	 *
	 * @param array<string, mixed> $v Field values.
	 * @return string
	 */
	private static function hidden_unless_schools( array $v ): string {
		return ProcedureMetaKeys::AUDIENCE_SCHOOLS === $v[ ProcedureMetaKeys::AUDIENCE ] ? '' : 'hidden';
	}

	/**
	 * «La solicitud»: lo que se le pide al centro además de las preguntas.
	 *
	 * @param array<string, mixed> $v Field values.
	 * @return string
	 */
	private static function request_fields( array $v ): string {
		$numero = (int) $v[ ProcedureMetaKeys::COORDINATOR_COUNT ];
		$tipo   = 0 === $numero ? 'none' : ( 1 === $numero ? 'one' : 'several' );
		$varias = max( 2, $numero );

		ob_start();
		?>
		<fieldset class="prc-campo" data-prc-schools-only <?php echo esc_attr( self::hidden_unless_schools( $v ) ); ?>>
			<legend class="prc-campo__etiqueta">¿Pide la solicitud personas coordinadoras?</legend>
			<div class="prc-opciones prc-opciones--vertical">
				<div class="prc-opcion">
					<label>
						<input type="radio" name="<?php echo esc_attr( ProcedureEditor::FIELD_COORDINATOR_KIND ); ?>" value="none" <?php checked( 'none', $tipo ); ?> />
						No se piden
					</label>
				</div>
				<div class="prc-opcion">
					<label>
						<input type="radio" name="<?php echo esc_attr( ProcedureEditor::FIELD_COORDINATOR_KIND ); ?>" value="one" <?php checked( 'one', $tipo ); ?> />
						Sí, una persona
					</label>
				</div>
				<div class="prc-opcion prc-opcion--varias">
					<label>
						<input type="radio" name="<?php echo esc_attr( ProcedureEditor::FIELD_COORDINATOR_KIND ); ?>" value="several" <?php checked( 'several', $tipo ); ?> />
						Sí, varias personas:
					</label>
					<select class="prc-control" id="prc-coordinator-count" name="<?php echo esc_attr( ProcedureMetaKeys::COORDINATOR_COUNT ); ?>" aria-label="Número de personas coordinadoras">
						<?php for ( $count = 2; $count <= ProcedureMetaKeys::COORDINATOR_COUNT_MAX; ++$count ) : ?>
							<option value="<?php echo esc_attr( (string) $count ); ?>" <?php selected( $count, $varias ); ?>><?php echo esc_html( (string) $count ); ?></option>
						<?php endfor; ?>
					</select>
				</div>
			</div>
			<p class="prc-campo__ayuda">Lo habitual es pedir una persona coordinadora. El centro indicará su nombre y apellidos, DNI o NIE y correo. Si necesita varios papeles o ejes (coordinación general, coordinación de eje…), deje aquí «No se piden» y configúrelos en la pestaña «Participantes».</p>
		</fieldset>
		<div class="prc-campo">
			<label class="prc-campo__etiqueta" for="prc-commitments">Compromisos del centro</label>
			<textarea class="prc-control" id="prc-commitments" name="<?php echo esc_attr( ProcedureMetaKeys::COMMITMENTS ); ?>" rows="5"
				aria-describedby="prc-commitments-ayuda"><?php echo esc_textarea( (string) $v[ ProcedureMetaKeys::COMMITMENTS ] ); ?></textarea>
			<p class="prc-campo__ayuda" id="prc-commitments-ayuda">Lo que el centro acepta al solicitar, con una casilla obligatoria. En blanco, no se pide nada.</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * One warning about the centre rules, when the model has it.
	 *
	 * @param array<string, mixed> $m   Model.
	 * @param string               $key `ownership` or `catalogue`.
	 * @return string
	 */
	public static function centre_warning( array $m, string $key ): string {
		$texto = (string) ( $m['centre_warnings'][ $key ] ?? '' );
		return '' === $texto ? '' : '<p class="prc-aviso prc-aviso-warning prc-aviso-centros" role="status">' . esc_html( $texto ) . '</p>';
	}

	/**
	 * The asterisk that says a field is required.
	 *
	 * @return string
	 */
	private static function obl(): string {
		return '<abbr class="prc-campo__obligatorio" title="obligatorio">*</abbr>';
	}

	/**
	 * One taxonomy dropdown, with its help line.
	 *
	 * @param string             $id       Field id.
	 * @param string             $nombre   Field name.
	 * @param string             $rotulo   Label.
	 * @param array<int, string> $terminos term_id => nombre.
	 * @param int                $elegido  Selected term ID.
	 * @param string             $ayuda    Help text.
	 * @return string
	 */
	private static function term_select( string $id, string $nombre, string $rotulo, array $terminos, int $elegido, string $ayuda ): string {
		ob_start();
		?>
		<label class="prc-campo__etiqueta" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $rotulo ); ?> <?php echo self::obl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?></label>
		<select class="prc-control" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $nombre ); ?>" required aria-describedby="<?php echo esc_attr( $id . '-ayuda' ); ?>">
			<option value="0">— Elija —</option>
			<?php foreach ( $terminos as $term_id => $texto ) : ?>
				<option value="<?php echo esc_attr( (string) (int) $term_id ); ?>" <?php selected( (int) $term_id, $elegido ); ?>><?php echo esc_html( (string) $texto ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="prc-campo__ayuda" id="<?php echo esc_attr( $id . '-ayuda' ); ?>"><?php echo esc_html( $ayuda ); ?></p>
		<?php
		return (string) ob_get_clean();
	}

	// ─── Preguntas ─────────────────────────────────────────────────────────

	/**
	 * The «Preguntas» panel: the question list, plus three blank rows to add more.
	 *
	 * **No es un constructor de formularios**: una pregunta tiene rótulo,
	 * indicaciones, tipo, opciones y si es obligatoria. Ni condiciones ni
	 * reglas (ADR-0019). Sin JavaScript: las filas son campos paralelos y las
	 * tres últimas van en blanco, la primera a la vista y las otras dos en
	 * «Añadir otra pregunta»; la que se guarda sin rótulo no se crea. Una
	 * guardada se quita con su casilla «Quitar esta pregunta».
	 *
	 * Cada grupo de campos dice para qué tipos es (`data-prc-q-for`) y el CSS
	 * esconde con `:has()` los que no tocan al tipo elegido; sin `:has()` se
	 * ven todos, como antes.
	 *
	 * «Subir» y «bajar» son botones de otro formulario, el de mover, que va
	 * fuera de este (`form="prc-q-mover"`): mueven una pregunta por POST y
	 * nada más (ADR-0040).
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function questions_panel( array $m ): string {
		$op = ProcedureEditor::PANEL_QUESTIONS;

		ob_start();
		?>
		<form class="prc-form prc-form--taller" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>" data-prc-dirty-guard>
			<?php wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false ); ?>
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) (int) $m['procedure_id'] ); ?>" />

			<p class="prc-intro">
				Los campos adicionales de este procedimiento, hasta <?php echo esc_html( (string) (int) $m['q_max'] ); ?>. El resto de la
				solicitud —centro, cargo, coordinación y compromisos— es siempre el mismo y se ajusta en «Datos».
				«Subir» y «Bajar» cambian el orden al momento: guarde antes lo que haya escrito.
			</p>
			<p class="prc-intro">¿Los mismos campos que el curso pasado? Abra aquel procedimiento y pulse «Duplicar»: se copia con sus campos, sin plazos ni solicitudes.</p>
			<?php echo PanelParts::help_link( (string) ( $m['help_questions_url'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>

			<?php echo self::question_rows( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo PanelParts::submit( 'Guardar los campos' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</form>
		<?php
		return (string) ob_get_clean() . self::mover_form( $m, ProcedureEditor::OP_MOVE_QUESTION );
	}

	/**
	 * The rows of the editor of fields: the saved ones, the blank ones to add
	 * more and the confirmation of a change of points.
	 *
	 * Lo usan «Campos adicionales» y «Plan de trabajo» (ADR-0055): lee
	 * `questions`, `q_max`, `q_types` y `answers` del modelo.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	public static function question_rows( array $m ): string {
		$guardas   = (array) $m['questions'];
		$total     = count( $guardas );
		$nuevas    = max( 0, min( self::NEW_QUESTIONS, (int) $m['q_max'] - $total ) );
		$en_blanco = array(
			'key'      => '',
			'label'    => '',
			'help'     => '',
			'type'     => ProcedureQuestions::TYPE_TEXT,
			'required' => false,
			'choices'  => array(),
		);

		$out = '';
		foreach ( $guardas as $i => $pregunta ) {
			$out .= self::question_row( (int) $i, (array) $pregunta, $m, $total );
		}
		for ( $n = 0; $n < $nuevas; $n++ ) {
			$out .= ( 1 === $n ? '<details class="prc-preguntas-mas"><summary>Añadir otro campo</summary>' : '' )
				. self::question_row( $total + $n, $en_blanco, $m, $total );
		}
		return $out . ( $nuevas > 1 ? '</details>' : '' ) . self::points_ok( $guardas, (array) ( $m['answers'] ?? array() ) );
	}

	/**
	 * The form the «Subir» and «Bajar» buttons of the rows submit.
	 *
	 * @param array<string, mixed> $m  Model.
	 * @param string               $op Operation that moves a field.
	 * @return string
	 */
	public static function mover_form( array $m, string $op ): string {
		return '<form id="prc-q-mover" method="post" action="' . esc_url( '#' . Shell::NOTICE_ANCHOR ) . '">'
			. wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false, false )
			. '<input type="hidden" name="' . esc_attr( ProcedureEditor::FIELD_DO ) . '" value="' . esc_attr( $op ) . '" />'
			. '<input type="hidden" name="' . esc_attr( ProcedureEditor::FIELD_PROCEDURE ) . '" value="' . esc_attr( (string) (int) $m['procedure_id'] ) . '" />'
			. '</form>';
	}

	/**
	 * The checkbox that confirms a change of points, when some «varias opciones» has answers.
	 *
	 * Sin marcarla, cambiar los puntos de una opción ya elegida se rechaza
	 * al guardar (ADR-0051).
	 *
	 * @param array<int, array<string, mixed>> $questions Saved questions.
	 * @param array<string, int>               $answers   Question key => applications that answered it.
	 * @return string
	 */
	private static function points_ok( array $questions, array $answers ): string {
		foreach ( $questions as $pregunta ) {
			if ( ProcedureQuestions::TYPE_MULTIPLE === ( $pregunta['type'] ?? '' ) && ! empty( $answers[ (string) $pregunta['key'] ] ) ) {
				return '<div class="prc-campo prc-campo--completo"><span class="prc-opcion">'
					. '<input type="checkbox" id="prc-q-points-ok" name="' . esc_attr( ProcedureEditor::FIELD_Q_POINTS_OK ) . '" value="1" aria-describedby="prc-q-points-ok-help" />'
					. '<label for="prc-q-points-ok">' . esc_html( QuestionChanges::POINTS_OK_LABEL ) . '</label></span>'
					. '<p class="prc-campo__ayuda" id="prc-q-points-ok-help">Solo hace falta si cambia los puntos de una opción que ya han elegido: la puntuación de esas solicitudes cambia con ellos.</p></div>';
			}
		}
		return '';
	}

	/**
	 * The «Subir» and «Bajar» buttons of one saved question, and its «Quitar».
	 *
	 * Secundarios: no compiten con «Guardar las preguntas». Una contestada no
	 * se quita (ADR-0051): en vez de la casilla, lo dice.
	 *
	 * @param int                  $i         Row index.
	 * @param array<string, mixed> $p         Question.
	 * @param int                  $total     Saved questions.
	 * @param int                  $contestan Applications that answered it.
	 * @return string
	 */
	private static function move_buttons( int $i, array $p, int $total, int $contestan = 0 ): string {
		$botones = array(
			QuestionChanges::MOVE_UP   => array( 'Subir', 0 === $i ),
			QuestionChanges::MOVE_DOWN => array( 'Bajar', $i >= $total - 1 ),
		);
		$out     = '';
		foreach ( $botones as $hacia => $boton ) {
			$out .= sprintf(
				'<button type="submit" class="%1$s" form="prc-q-mover" name="%2$s" value="%3$s" aria-label="%4$s"%5$s>%6$s</button> ',
				esc_attr( Assets::button_class() ),
				esc_attr( ProcedureEditor::FIELD_Q_MOVE ),
				esc_attr( (string) $p['key'] . ':' . $hacia ),
				esc_attr( $boton[0] . ' el campo ' . ( $i + 1 ) ),
				$boton[1] ? ' disabled' : '',
				esc_html( $boton[0] )
			);
		}
		$quitar = $contestan > 0
			? '<span class="prc-pregunta__quitar">Con respuestas: no se puede quitar.</span>'
			: '<span class="prc-opcion prc-pregunta__quitar">'
				. '<input type="checkbox" id="prc-q-x-' . esc_attr( (string) $i ) . '" name="' . esc_attr( ProcedureEditor::FIELD_Q . 'remove[' . $i . ']' ) . '" value="1" />'
				. '<label for="prc-q-x-' . esc_attr( (string) $i ) . '">Quitar este campo al guardar</label></span>';
		return '<div class="prc-campo prc-pregunta__orden">' . $out . $quitar . '</div>';
	}

	/**
	 * The fields only some types use: the range of a number and the rows of a grid.
	 *
	 * @param int                  $i Row index.
	 * @param array<string, mixed> $p Question.
	 * @return string
	 */
	private static function type_fields( int $i, array $p ): string {
		$campo = ProcedureEditor::FIELD_Q;
		$filas = implode( "\n", array_map( 'strval', wp_list_pluck( (array) ( $p['rows'] ?? array() ), 'label' ) ) );

		ob_start();
		?>
		<div data-prc-q-for="number">
			<div class="prc-seccion__cuerpo">
				<?php
				foreach ( array(
					'min' => 'Mínimo',
					'max' => 'Máximo',
				) as $limite => $rotulo ) :
					?>
					<div class="prc-campo prc-campo--medio">
						<label class="prc-campo__etiqueta" for="prc-q-<?php echo esc_attr( $limite . '-' . $i ); ?>"><?php echo esc_html( $rotulo ); ?></label>
						<input class="prc-control" type="number" step="1" id="prc-q-<?php echo esc_attr( $limite . '-' . $i ); ?>" name="<?php echo esc_attr( $campo . $limite ); ?>[<?php echo esc_attr( (string) $i ); ?>]"
							value="<?php echo esc_attr( (string) ( $p[ $limite ] ?? '' ) ); ?>" aria-describedby="prc-q-n-help-<?php echo esc_attr( (string) $i ); ?>" />
					</div>
				<?php endforeach; ?>
			</div>
			<p class="prc-campo__ayuda" id="prc-q-n-help-<?php echo esc_attr( (string) $i ); ?>">Solo para «Número»: un número entero. Sin mínimo, se admite desde 0; sin máximo, no hay tope.</p>
		</div>
		<div class="prc-campo" data-prc-q-for="grid">
			<label class="prc-campo__etiqueta" for="prc-q-rows-<?php echo esc_attr( (string) $i ); ?>">Filas, una por línea</label>
			<textarea class="prc-control" id="prc-q-rows-<?php echo esc_attr( (string) $i ); ?>" name="<?php echo esc_attr( $campo . 'rows' ); ?>[<?php echo esc_attr( (string) $i ); ?>]" rows="3"
				aria-describedby="prc-q-rows-help-<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_textarea( $filas ); ?></textarea>
			<p class="prc-campo__ayuda" id="prc-q-rows-help-<?php echo esc_attr( (string) $i ); ?>">Solo para «Cantidades por fila»: hasta <?php echo esc_html( (string) ProcedureQuestions::MAX_ROWS ); ?> filas, y en cada una se pide una cantidad. Para cambiar el nombre de una fila, escríbalo en su misma línea; para quitarla, deje su línea en blanco (si ya tiene cantidades, no se quita).</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * «Entrega con plazo propio» and its two dates: only for «Archivo».
	 *
	 * The closing date asks for confirmation when changed to a day already
	 * past, like the procedure's own (ADR-0050).
	 *
	 * @param int                  $i   Row index.
	 * @param array<string, mixed> $p   Question.
	 * @param string               $hoy Today, Y-m-d.
	 * @return string
	 */
	private static function delivery_fields( int $i, array $p, string $hoy ): string {
		$campo = ProcedureEditor::FIELD_Q;
		$ayuda = 'prc-q-d-help-' . $i;
		$out   = '<div data-prc-q-for="file"><div class="prc-campo prc-opcion">'
			. '<input type="checkbox" id="prc-q-d-' . esc_attr( (string) $i ) . '" name="' . esc_attr( $campo . 'delivery[' . $i . ']' ) . '" value="1"' . checked( ProcedureQuestions::is_delivery( $p ), true, false ) . ' aria-describedby="' . esc_attr( $ayuda ) . '" />'
			. '<label for="prc-q-d-' . esc_attr( (string) $i ) . '">Entrega con plazo propio (solo para «Archivo»)</label>'
			. '<p class="prc-campo__ayuda" id="' . esc_attr( $ayuda ) . '">Se entrega por separado después de presentar la solicitud. Puede seguir abierta tras la inscripción o el listado definitivo. Sus fechas se cambian aquí, también después de cerrar la inscripción, hasta que el procedimiento sea histórico.</p></div>';
		foreach ( array(
			'opens_at'  => 'Apertura de la entrega',
			'closes_at' => 'Cierre de la entrega (inclusive)',
		) as $date_key => $date_label ) {
			$id       = 'prc-q-' . $date_key . '-' . $i;
			$confirma = 'closes_at' === $date_key && '' !== $hoy
				? ' data-prc-confirm-before="' . esc_attr( $hoy ) . '" data-prc-confirm-text="' . esc_attr( '¿Guardar con un cierre de entrega que ya ha pasado? La entrega «' . (string) ( $p['label'] ?? '' ) . '» se cierra en cuanto guarde: los centros ya no podrán subir su documento.' ) . '"'
				: '';
			$out     .= '<div class="prc-campo"><label for="' . esc_attr( $id ) . '">' . esc_html( $date_label ) . '</label>'
				. '<input class="prc-control" type="date" id="' . esc_attr( $id ) . '" name="' . esc_attr( $campo . $date_key . '[' . $i . ']' ) . '" value="' . esc_attr( (string) ( $p[ $date_key ] ?? '' ) ) . '" aria-describedby="' . esc_attr( $ayuda ) . '"' . $confirma . ' /></div>';
		}
		return $out . '</div>';
	}

	/**
	 * One question row.
	 *
	 * @param int                  $i     Row index.
	 * @param array<string, mixed> $p     Question.
	 * @param array<string, mixed> $m     Model: `q_types` and `answers`.
	 * @param int                  $total Saved questions, to know the last one.
	 * @return string
	 */
	private static function question_row( int $i, array $p, array $m, int $total ): string {
		$nueva     = '' === (string) $p['key'];
		$campo     = ProcedureEditor::FIELD_Q;
		$rotulo    = $nueva ? 'Campo nuevo' : 'Campo ' . ( $i + 1 );
		$contestan = $nueva ? 0 : (int) ( ( (array) ( $m['answers'] ?? array() ) )[ (string) $p['key'] ] ?? 0 );
		$aviso     = 'prc-q-l-aviso-' . $i;

		ob_start();
		?>
		<fieldset class="prc-seccion-campos prc-pregunta">
			<legend class="prc-seccion__titulo"><?php echo esc_html( $rotulo ); ?></legend>
			<?php echo $nueva ? '' : self::move_buttons( $i, $p, $total, $contestan ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<input type="hidden" name="<?php echo esc_attr( $campo . 'key' ); ?>[<?php echo esc_attr( (string) $i ); ?>]" value="<?php echo esc_attr( (string) $p['key'] ); ?>" />
			<div class="prc-seccion__cuerpo">
				<div class="prc-campo prc-campo--medio">
					<label class="prc-campo__etiqueta" for="prc-q-l-<?php echo esc_attr( (string) $i ); ?>">Título</label>
					<input class="prc-control" type="text" id="prc-q-l-<?php echo esc_attr( (string) $i ); ?>" name="<?php echo esc_attr( $campo . 'label' ); ?>[<?php echo esc_attr( (string) $i ); ?>]"
						maxlength="200" value="<?php echo esc_attr( (string) $p['label'] ); ?>"<?php echo $contestan > 0 ? ' aria-describedby="' . esc_attr( $aviso ) . '"' : ''; ?> />
					<?php if ( $contestan > 0 ) : ?>
						<p class="prc-aviso prc-aviso-warning prc-pregunta__contestada" id="<?php echo esc_attr( $aviso ); ?>"><?php echo esc_html( sprintf( 'Ya lo han contestado %1$d %2$s. Corrija la redacción, no el sentido: si va a pedir otra cosa, cree un campo nuevo.', $contestan, 1 === $contestan ? 'solicitud' : 'solicitudes' ) ); ?></p>
					<?php endif; ?>
				</div>
				<div class="prc-campo prc-campo--medio">
					<label class="prc-campo__etiqueta" for="prc-q-t-<?php echo esc_attr( (string) $i ); ?>">Tipo</label>
					<select class="prc-control prc-pregunta__tipo" id="prc-q-t-<?php echo esc_attr( (string) $i ); ?>" name="<?php echo esc_attr( $campo . 'type' ); ?>[<?php echo esc_attr( (string) $i ); ?>]">
						<?php foreach ( (array) $m['q_types'] as $valor => $nombre ) : ?>
							<option value="<?php echo esc_attr( (string) $valor ); ?>" <?php selected( (string) $valor, (string) $p['type'] ); ?>><?php echo esc_html( (string) $nombre ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<div class="prc-campo">
				<label class="prc-campo__etiqueta" for="prc-q-h-<?php echo esc_attr( (string) $i ); ?>">Indicaciones</label>
				<input class="prc-control" type="text" id="prc-q-h-<?php echo esc_attr( (string) $i ); ?>" name="<?php echo esc_attr( $campo . 'help' ); ?>[<?php echo esc_attr( (string) $i ); ?>]"
					value="<?php echo esc_attr( (string) $p['help'] ); ?>" />
				<p class="prc-campo__ayuda">Una línea bajo el campo que ayude a contestarlo. Puede dejarse en blanco.</p>
			</div>
			<div class="prc-campo" data-prc-q-for="single multiple">
				<label class="prc-campo__etiqueta" for="prc-q-c-<?php echo esc_attr( (string) $i ); ?>">Opciones, una por línea</label>
				<textarea class="prc-control" id="prc-q-c-<?php echo esc_attr( (string) $i ); ?>" name="<?php echo esc_attr( $campo . 'choices' ); ?>[<?php echo esc_attr( (string) $i ); ?>]" rows="3"
					aria-describedby="prc-q-c-help-<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_textarea( implode( "\n", QuestionPoints::lines( $p ) ) ); ?></textarea>
				<p class="prc-campo__ayuda" id="prc-q-c-help-<?php echo esc_attr( (string) $i ); ?>">Solo para «Una opción» y «Varias opciones». En «Varias opciones», una opción escrita «Texto | 3» vale 3 puntos y quien solicita solo ve «Texto»; la solicitud suma los puntos de lo que marque.</p>
			</div>
			<?php echo self::type_fields( $i, $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php // La entrega con plazo propio es de «Archivo»: donde no lo hay —el plan de trabajo— no se ofrece. ?>
			<?php echo isset( $m['q_types'][ ProcedureQuestions::TYPE_FILE ] ) ? self::delivery_fields( $i, $p, (string) ( $m['today'] ?? '' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<div class="prc-campo prc-opcion">
				<input type="checkbox" id="prc-q-r-<?php echo esc_attr( (string) $i ); ?>" name="<?php echo esc_attr( $campo . 'required' ); ?>[<?php echo esc_attr( (string) $i ); ?>]" value="1"
					<?php checked( (bool) $p['required'] ); ?> />
				<label for="prc-q-r-<?php echo esc_attr( (string) $i ); ?>">Obligatorio</label>
			</div>
		</fieldset>
		<?php
		return (string) ob_get_clean();
	}

	// ─── Cartel ────────────────────────────────────────────────────────────

	/**
	 * The «Cartel» section of «Datos»: upload, alternative text and remove (#126).
	 *
	 * A plain multipart form; the image field itself is poster_field().
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function poster_section( array $m ): string {
		$poster = (array) ( $m['poster'] ?? array() );
		$op     = ProcedurePoster::OP;

		ob_start();
		?>
		<form class="prc-form prc-form--taller prc-isla" id="<?php echo esc_attr( ProcedurePoster::SECTION ); ?>" method="post" enctype="multipart/form-data" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>" data-prc-dirty-guard>
			<?php wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false ); ?>
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) (int) $m['procedure_id'] ); ?>" />
			<fieldset class="prc-seccion-campos">
				<legend class="prc-seccion__titulo"><?php echo esc_html( self::DATA_INDEX[ ProcedurePoster::SECTION ] ); ?></legend>
				<p class="prc-intro">Es la imagen de la tarjeta en la portada y de la ficha pública. Sin cartel, la tarjeta lleva el logo del ámbito.</p>
				<?php echo self::poster_field( $poster ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
				<div class="prc-campo">
					<label class="prc-campo__etiqueta" for="<?php echo esc_attr( ProcedurePoster::FIELD_ALT ); ?>">Texto alternativo</label>
					<input class="prc-control" type="text" id="<?php echo esc_attr( ProcedurePoster::FIELD_ALT ); ?>" name="<?php echo esc_attr( ProcedurePoster::FIELD_ALT ); ?>" value="<?php echo esc_attr( (string) ( $poster['alt'] ?? '' ) ); ?>" />
					<p class="prc-campo__ayuda">Lo que se lee en lugar de la imagen: lo que dice el cartel, en una frase. Si cambia la imagen, revíselo.</p>
				</div>
			</fieldset>
			<?php echo PanelParts::submit( 'Guardar el cartel' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The image field of «Cartel»: the drop zone, or the poster with its X and «Reemplazar».
	 *
	 * The state (`vacia`, `guardada`, `nueva`, `quitada`) lives in
	 * `data-prc-cartel-estado` and the stylesheet draws it; the server only
	 * paints the first two, the script (`prc-app.js`, section 11) the rest.
	 *
	 * @param array<string, mixed> $poster The poster, as ProcedurePoster::summary() gives it.
	 * @return string
	 */
	private static function poster_field( array $poster ): string {
		$url     = (string) ( $poster['url'] ?? '' );
		$width   = (int) ( $poster['width'] ?? 0 );
		$height  = (int) ( $poster['height'] ?? 0 );
		$details = (string) ( $poster['name'] ?? '' );
		if ( $width > 0 && $height > 0 ) {
			$details .= ( '' !== $details ? ' · ' : '' ) . $width . ' × ' . $height . ' px';
		}
		$file   = ProcedurePoster::FIELD_FILE;
		$remove = ProcedurePoster::FIELD_REMOVE;
		// Sin guion, pulsar en cualquier punto de la zona abre el selector (las
		// dos piezas son `<label for>`), y soltar funciona sobre la entrada,
		// que se ve dentro. Con guion, la entrada cubre la zona entera y soltar
		// funciona en cualquier punto; fuera de ella, el guion lo impide.
		$title = '' !== $url ? 'Reemplazar la imagen' : 'Elija una imagen o arrástrela aquí';

		ob_start();
		?>
		<div class="prc-campo prc-campo--completo prc-cartel" data-prc-cartel data-prc-cartel-estado="<?php echo esc_attr( '' !== $url ? 'guardada' : 'vacia' ); ?>" data-prc-cartel-tipos="<?php echo esc_attr( implode( ',', ProcedurePoster::mimes() ) ); ?>" data-prc-cartel-max="<?php echo esc_attr( (string) ProcedurePoster::max_bytes() ); ?>" data-prc-cartel-error-tipo="<?php echo esc_attr( ProcedurePoster::type_error() ); ?>" data-prc-cartel-error-peso="<?php echo esc_attr( ProcedurePoster::size_error() ); ?>">
			<label class="prc-campo__etiqueta" id="prc-cartel-etiqueta" for="<?php echo esc_attr( $file ); ?>">Imagen</label>
			<p class="prc-campo__ayuda" id="prc-cartel-ayuda"><?php echo esc_html( 'Mejor en vertical, como un cartel. ' . ProcedurePoster::types_label() . ', de ' . size_format( ProcedurePoster::max_bytes() ) . ' como mucho.' ); ?></p>
			<div class="prc-cartel__marco">
				<label class="prc-cartel__vista" for="<?php echo esc_attr( $file ); ?>">
					<img class="prc-cartel__img"<?php echo '' !== $url ? ' src="' . esc_url( $url ) . '"' : ''; ?> alt="" />
					<span class="prc-cartel__reemplazar" aria-hidden="true">
						<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
						Reemplazar
					</span>
				</label>
				<label class="prc-cartel__vacio" for="<?php echo esc_attr( $file ); ?>">
					<span class="prc-cartel__icono" aria-hidden="true">
						<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg>
					</span>
					<span class="prc-cartel__texto"><strong>Elija una imagen</strong> o arrástrela aquí</span>
				</label>
				<input class="prc-cartel__fichero" type="file" id="<?php echo esc_attr( $file ); ?>" name="<?php echo esc_attr( $file ); ?>" accept="<?php echo esc_attr( implode( ',', ProcedurePoster::mimes() ) ); ?>" autocomplete="off" title="<?php echo esc_attr( $title ); ?>" aria-labelledby="prc-cartel-etiqueta" aria-describedby="prc-cartel-ayuda prc-cartel-error" />
				<button class="prc-cartel__quitar" type="button" aria-label="Quitar el cartel" title="Quitar el cartel">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" focusable="false" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
				</button>
			</div>
			<p class="prc-cartel__barra"><span id="prc-cartel-quitado">Se quitará al guardar.</span> <button class="prc-cartel__deshacer" type="button" aria-describedby="prc-cartel-quitado">Deshacer</button></p>
			<p class="prc-cartel__datos" data-prc-cartel-guardado="<?php echo esc_attr( $details ); ?>"><?php echo esc_html( $details ); ?></p>
			<p class="prc-cartel__nota">Se aplicará al guardar.</p>
			<p class="prc-cartel__error" id="prc-cartel-error" aria-live="polite"></p>
			<?php if ( '' !== $url ) : ?>
				<div class="prc-opcion prc-cartel__casilla">
					<?php // autocomplete="off": el navegador no la devuelve marcada al recargar, con el cartel a la vista. ?>
					<input type="checkbox" id="<?php echo esc_attr( $remove ); ?>" name="<?php echo esc_attr( $remove ); ?>" value="1" autocomplete="off" />
					<label for="<?php echo esc_attr( $remove ); ?>">Quitar el cartel</label>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	// ─── Enlaces ───────────────────────────────────────────────────────────

	/**
	 * «Enlaces», at the end of «Datos»: links in public, a private copy for the workshop (ADR-0021, ADR-0048).
	 *
	 * Formerly a tab of its own; now a section of «Datos» with its own form
	 * and button (ADR-0050).
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function links_section( array $m ): string {
		$v      = (array) $m['values'];
		$copias = (array) ( $m['link_copies'] ?? array() );
		$op     = ProcedureEditor::OP_LINKS;
		$campos = array(
			ProcedureMetaKeys::RESOLUTION_URL       => array( 'Resolución', 'La resolución que aprueba el procedimiento, donde esté publicada.' ),
			ProcedureMetaKeys::PROVISIONAL_LIST_URL => array( 'Listado provisional', 'Los centros admitidos provisionalmente.' ),
			ProcedureMetaKeys::FINAL_LIST_URL       => array( 'Listado definitivo', 'Con este enlace el procedimiento pasa a «Resuelto» y los centros lo ven en su solicitud.' ),
		);

		ob_start();
		?>
		<form class="prc-form prc-form--taller prc-isla" id="<?php echo esc_attr( ProcedureEditor::SECTION_LINKS ); ?>" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>" data-prc-dirty-guard>
			<?php wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false ); ?>
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) (int) $m['procedure_id'] ); ?>" />
			<fieldset class="prc-seccion-campos">
				<legend class="prc-seccion__titulo"><?php echo esc_html( self::DATA_INDEX[ ProcedureEditor::SECTION_LINKS ] ); ?></legend>
				<p class="prc-intro">Son enlaces a donde ya están publicados, y en público se enlaza esa dirección.
					Al guardar, el aplicativo se queda además una copia privada del PDF por si el enlace deja de funcionar:
					solo la descarga quien gestiona el procedimiento.</p>
				<?php foreach ( $campos as $clave => $texto ) : ?>
					<div class="prc-campo">
						<label class="prc-campo__etiqueta" for="<?php echo esc_attr( $clave ); ?>"><?php echo esc_html( $texto[0] ); ?></label>
						<input class="prc-control" type="url" id="<?php echo esc_attr( $clave ); ?>" name="<?php echo esc_attr( $clave ); ?>" placeholder="https://"
							value="<?php echo esc_attr( (string) $v[ $clave ] ); ?>" />
						<p class="prc-campo__ayuda"><?php echo esc_html( $texto[1] ); ?></p>
						<?php if ( isset( $copias[ $clave ] ) ) : ?>
							<p class="prc-campo__ayuda">
								<?php echo esc_html( 'Copia guardada el ' . $copias[ $clave ]['date'] . ( $copias[ $clave ]['stale'] ? ', de un enlace anterior' : '' ) ); ?>
								· <a href="<?php echo esc_url( $copias[ $clave ]['url'] ); ?>">Descargar</a>
							</p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</fieldset>
			<?php echo PanelParts::submit( 'Guardar los enlaces' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	// ─── Solicitudes ───────────────────────────────────────────────────────

	// ─── Publicación ───────────────────────────────────────────────────────

	/**
	 * The «Publicación» panel: publish, and what the state means.
	 *
	 * Primero la línea de etapas; en borrador, «Antes de publicar» y el
	 * botón; publicado, cerrar las solicitudes y devolver a borrador, cada uno
	 * con su consecuencia al lado. El histórico va aparte, al final
	 * ({@see archive_switch()}).
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function publish_panel( array $m ): string {
		ob_start();
		?>
		<section class="prc-seccion-campos">
			<h2 class="prc-seccion__titulo">Estado</h2>
			<?php echo self::publish_timeline( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<p class="prc-intro">
				<?php echo self::badge( (string) $m['state'], (string) $m['state_label'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
				El estado sale de las fechas y los enlaces; no hay que marcarlo a mano. Con el listado definitivo enlazado pasa a «Resuelto».
				Si necesita cerrar las solicitudes antes, puede hacerlo aquí sin cambiar esos datos ni los plazos de entrega documental.
			</p>
			<?php echo self::checklist( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php if ( true === $m['can_publish'] ) : ?>
				<?php $op = ProcedureEditor::OP_PUBLISH; ?>
				<p class="prc-intro">En borrador no se ve fuera y ningún centro puede solicitar. Al publicarlo sale en la portada,
					y los centros solicitan cuando abra el plazo.</p>
				<form class="prc-acciones" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>"
					data-prc-confirm="<?php echo esc_attr( sprintf( '¿Publicar «%s»? Pasará a verse en la portada.', (string) $m['title'] ) ); ?>"
					data-prc-confirm-ok="Publicar">
					<?php echo self::op_fields( $m, $op ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
					<button class="<?php echo esc_attr( Assets::button_class( true ) . ' prc-envio' ); ?>" type="submit">Publicar el procedimiento</button>
				</form>
			<?php elseif ( 'publish' === (string) $m['status'] ) : ?>
				<p class="prc-intro">Publicado: se ve en la portada y en su ficha. Si necesita retirarlo temporalmente,
					puede devolverlo a borrador.</p>
			<?php endif; ?>
			<?php echo self::toggle_form( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
			<?php echo self::unpublish_form( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The hidden fields of one operation of the workshop, with its nonce.
	 *
	 * @param array<string, mixed> $m  Model.
	 * @param string               $op Operation.
	 * @return string
	 */
	private static function op_fields( array $m, string $op ): string {
		return wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false, false )
			. '<input type="hidden" name="' . esc_attr( ProcedureEditor::FIELD_DO ) . '" value="' . esc_attr( $op ) . '" />'
			. '<input type="hidden" name="' . esc_attr( ProcedureEditor::FIELD_PROCEDURE ) . '" value="' . esc_attr( (string) (int) $m['procedure_id'] ) . '" />';
	}

	/**
	 * The stages of the procedure, with the current one marked.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function publish_timeline( array $m ): string {
		$etapas = array(
			ProcedureMetaKeys::STATE_DRAFT    => 0,
			ProcedureMetaKeys::STATE_ARCHIVED => 4,
			ProcedureMetaKeys::STATE_RESOLVED => 3,
			ProcedureMetaKeys::STATE_CLOSED   => empty( $m['pending_documentation'] ) ? 3 : 2,
		);
		$stage  = $etapas[ (string) $m['state'] ] ?? 1;
		$steps  = array(
			array( 'Borrador', 'Solo quienes gestionan el procedimiento pueden verlo; los centros aún no pueden solicitar.' ),
			array( 'Publicado', 'La ficha se muestra públicamente. Los centros pueden solicitar cuando se abre el plazo.' ),
			array( 'Pendiente de documentación', 'Las solicitudes están cerradas y los centros ya inscritos aún pueden entregar documentos dentro de su plazo.' ),
			array( 'Cerrado', 'No se admiten solicitudes. Cuando ya no quede nada que gestionar, puede marcar el procedimiento como histórico.' ),
			array( 'Histórico', 'Se conserva para consulta y exportación; el procedimiento queda en solo lectura.' ),
		);
		$out    = '<ol class="prc-ciclo-publicacion" aria-label="Etapas del procedimiento">';
		foreach ( $steps as $index => $step ) {
			$clase  = $index < $stage ? ' prc-ciclo-publicacion__paso--completado' : ( $index === $stage ? ' prc-ciclo-publicacion__paso--actual' : '' );
			$actual = $index === $stage;
			$out   .= '<li class="prc-ciclo-publicacion__paso' . $clase . '"' . ( $actual ? ' aria-current="step"' : '' ) . '>'
				. '<h3>' . esc_html( $step[0] ) . ( $actual ? ' <span class="prc-ciclo-publicacion__actual">Etapa actual</span>' : '' ) . '</h3>'
				. '<p>' . esc_html( $step[1] ) . '</p></li>';
		}
		return $out . '</ol>';
	}

	/**
	 * «Antes de publicar»: what is done, what is missing and what only warns.
	 *
	 * Cada punto lleva su marca a la vista (✓, ✗, !) y su palabra para el
	 * lector de pantalla: el color no es lo único que lo dice.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string Empty once published.
	 */
	private static function checklist( array $m ): string {
		$puntos = (array) ( $m['checklist'] ?? array() );
		if ( array() === $puntos ) {
			return '';
		}
		$out = '<div class="prc-antes-de-publicar"><h3 class="prc-antes-de-publicar__titulo">Antes de publicar</h3><ul class="prc-comprobaciones">';
		foreach ( $puntos as $punto ) {
			$tipo = ! empty( $punto['ok'] ) ? array( 'ok', '✓', 'Hecho:' ) : ( ! empty( $punto['blocks'] ) ? array( 'falta', '✗', 'Falta:' ) : array( 'aviso', '!', 'Aviso:' ) );
			$out .= '<li class="prc-comprobacion prc-comprobacion--' . esc_attr( $tipo[0] ) . '">'
				. '<span class="prc-comprobacion__marca" aria-hidden="true">' . esc_html( $tipo[1] ) . '</span> '
				. '<span class="screen-reader-text">' . esc_html( $tipo[2] ) . '</span> '
				. esc_html( (string) $punto['text'] ) . '</li>';
		}
		return $out . '</ul>' . PanelParts::help_link( (string) ( $m['help_publish_url'] ?? '' ) ) . '</div>';
	}

	/**
	 * «Cerrar solicitudes ahora» or «Volver al calendario automático».
	 *
	 * Cerrar es de peligro —los centros dejan de poder solicitar— y lleva la
	 * consecuencia al lado; volver al calendario no lo es.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function toggle_form( array $m ): string {
		if ( true !== $m['can_toggle_applications'] || 'publish' !== (string) $m['status'] ) {
			return '';
		}
		$cerrada = true === $m['applications_closed'];
		if ( $cerrada ) {
			$texto = 'La inscripción está cerrada manualmente. Se mantienen los plazos de subsanación y de entrega de documentos ya solicitados.';
		} else {
			$texto = true === $m['pending_documentation']
				? 'Hay documentos pendientes de entrega. Cerrar solicitudes no cerrará esos plazos.'
				: 'Las solicitudes se abren y cierran según las fechas configuradas.';
		}
		$pregunta = sprintf(
			'¿Cerrar la inscripción de «%s» ahora? No se aceptarán nuevas solicitudes; se mantienen los plazos de subsanación y entrega documental que ya estén abiertos.',
			(string) $m['title']
		);
		$confirma = $cerrada ? '' : ' data-prc-confirm="' . esc_attr( $pregunta ) . '" data-prc-confirm-ok="Cerrar solicitudes"';
		return '<p class="prc-intro">' . esc_html( $texto ) . '</p>'
			. '<form class="prc-acciones" method="post" action="' . esc_url( '#' . Shell::NOTICE_ANCHOR ) . '"' . $confirma . '>'
			. self::op_fields( $m, ProcedureEditor::OP_TOGGLE_APPLICATIONS )
			. '<button class="' . esc_attr( Assets::button_class( $cerrada ? false : 'danger' ) ) . '" type="submit">'
			. ( $cerrada ? 'Volver al calendario automático' : 'Cerrar solicitudes ahora' ) . '</button>'
			. ( $cerrada ? '' : ' <span class="prc-consecuencia">Los centros dejan de poder solicitar.</span>' )
			. '</form>';
	}

	/**
	 * «Devolver a borrador», with its consequence beside it.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function unpublish_form( array $m ): string {
		if ( true !== $m['can_unpublish'] ) {
			return '';
		}
		$pregunta = sprintf(
			'¿Devolver «%s» a borrador? Dejará de verse públicamente y no se podrá solicitar hasta que vuelva a publicarse.',
			(string) $m['title']
		);
		return '<form class="prc-acciones" method="post" action="' . esc_url( '#' . Shell::NOTICE_ANCHOR ) . '" data-prc-confirm="' . esc_attr( $pregunta ) . '" data-prc-confirm-ok="Devolver a borrador">'
			. self::op_fields( $m, ProcedureEditor::OP_UNPUBLISH )
			. '<button class="' . esc_attr( Assets::button_class( 'danger' ) ) . '" type="submit">Devolver a borrador</button>'
			. ' <span class="prc-consecuencia">Deja de verse en la portada y nadie puede solicitar.</span>'
			. '</form>';
	}

	/**
	 * The switch that closes the procedure for good, or opens it again.
	 *
	 * Cerrarlo es una acción normal del ámbito que convoca; reabrirlo es de
	 * administración y va en el recuadro amarillo (ADR-0023).
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function archive_switch( array $m ): string {
		if ( true === $m['can_unarchive'] ) {
			return Shell::admin_box(
				'Volver a abrir el procedimiento',
				self::archive_form( $m, false ),
				'Cerrar un procedimiento lo hace su ámbito; volver a abrirlo, solo quien administra el aplicativo.'
			);
		}
		if ( true !== $m['can_archive'] ) {
			return '';
		}

		ob_start();
		?>
		<section class="prc-seccion-campos">
			<h2 class="prc-seccion__titulo">Dar el procedimiento por terminado</h2>
			<p class="prc-intro">Cuando ya no quede nada que tocar —resuelto, con los listados enlazados y las solicitudes revisadas—, márquelo como histórico y quedará cerrado tal y como está. Seguirá entrando a consultarlo y a exportarlo, y la ficha pública se verá igual; lo que ya no podrá es cambiar nada. <strong>Para volver a abrirlo tendrá que pedírselo a quien administre el aplicativo.</strong></p>
			<?php echo self::archive_form( $m, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- construido escapado. ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The form of one half of the switch.
	 *
	 * @param array<string, mixed> $m      Model.
	 * @param bool                 $marcar Whether this is the marking half.
	 * @return string
	 */
	private static function archive_form( array $m, bool $marcar ): string {
		$op       = $marcar ? ProcedureEditor::OP_ARCHIVE : ProcedureEditor::OP_UNARCHIVE;
		$rotulo   = $marcar ? 'Marcar como histórico' : 'Volver a abrir el procedimiento';
		$pregunta = $marcar
			? sprintf( '¿Marcar «%s» como histórico? Dejará de poder editarlo y de gestionar sus solicitudes, y no hay vuelta atrás: solo quien administre el aplicativo puede volver a abrirlo.', (string) $m['title'] )
			: '¿Volver a abrir este procedimiento? Su ámbito podrá editarlo otra vez.';

		ob_start();
		?>
		<form class="prc-acciones" method="post" action="<?php echo esc_url( '#' . Shell::NOTICE_ANCHOR ); ?>"
			data-prc-confirm="<?php echo esc_attr( $pregunta ); ?>"
			data-prc-confirm-ok="<?php echo esc_attr( $rotulo ); ?>">
			<?php wp_nonce_field( ProcedureEditor::nonce_action( $op ), ProcedureEditor::nonce_name( $op ), false ); ?>
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_DO ); ?>" value="<?php echo esc_attr( $op ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( ProcedureEditor::FIELD_PROCEDURE ); ?>" value="<?php echo esc_attr( (string) (int) $m['procedure_id'] ); ?>" />
			<button type="submit" class="<?php echo esc_attr( Assets::button_class( $marcar ? 'danger' : false ) ); ?>"><?php echo esc_html( $rotulo ); ?></button>
			<?php if ( $marcar ) : ?>
				<span class="prc-consecuencia">Queda en solo lectura; solo administración lo vuelve a abrir.</span>
			<?php endif; ?>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	// ─── piezas ────────────────────────────────────────────────────────────

	/**
	 * A state chip: procedure state, post status or review state.
	 *
	 * @param string $slug  State slug.
	 * @param string $label Human label.
	 * @return string
	 */
	public static function badge( string $slug, string $label ): string {
		if ( '' === $label ) {
			return '';
		}
		return '<span class="' . esc_attr( Assets::state_class( $slug ) ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Way out when there is no procedure to work on.
	 *
	 * @param array<string, mixed> $m Model.
	 * @return string
	 */
	private static function back_link( array $m ): string {
		$url = (string) $m['workspace_url'];
		if ( '' === $url ) {
			return '';
		}
		return '<p><a class="' . esc_attr( Assets::button_class( true ) ) . '" href="' . esc_url( $url ) . '">Ver mis procedimientos</a></p>';
	}
}
