<?php
/**
 * The «Plan de trabajo» screen of one application, and what it does when submitted.
 *
 * @package Prc
 */

namespace Prc\PublicFront;

use Prc\Access\ProcedureAccess;
use Prc\Domain\PlanSpec;
use Prc\Domain\ProcedureQuestions;
use Prc\Meta\ApplicationMetaKeys;
use Prc\PostType\ApplicationPostType;
use Prc\PublicFront\View\PlanView;

/**
 * La pantalla del plan de trabajo de una solicitud (ADR-0055).
 *
 * Lee la petición y decide; pinta {@see View\PlanView}. Tiene página propia
 * y no va dentro de la solicitud porque un plan son decenas de acciones, y
 * porque se rellena durante meses con el plazo de solicitud ya cerrado.
 *
 * Sin `?solicitud=` es la lista de los planes que la cuenta rellena por estar
 * en la lista de participantes de un centro (ADR-0056): es por donde entra
 * quien no es del equipo directivo, que llega desde «Solicitudes de mi centro».
 *
 * La pantalla es la lista de acciones y **un** formulario: el de añadir o,
 * con `?accion=`, el de esa acción, con su historial debajo. Tres
 * operaciones, cada una un POST con su nonce sobre una fila; el cambio y la
 * baja llevan la huella de la fila tal como se pintó. Quién y cuándo lo
 * vuelve a comprobar {@see Plan}, que es quien escribe.
 */
final class PlanForm {

	public const SHORTCODE = 'prc_plan';

	public const ARG_APPLICATION = 'solicitud';
	public const ARG_ITEM        = 'accion';
	public const ARG_NOTICE      = 'aviso';

	public const FIELD_OP = 'prc_plan_op';

	public const OP_ADD    = 'add';
	public const OP_CHANGE = 'change';
	public const OP_REMOVE = 'remove';

	public const FIELD_APPLICATION = 'prc_plan_application';
	public const FIELD_ITEM        = 'prc_plan_item';
	public const FIELD_PRINT       = 'prc_plan_print';
	public const FIELD_GROUP       = 'prc_plan_group';

	/**
	 * Prefix of the nonce action: the operation and the application follow
	 * ({@see nonce_action()}).
	 */
	public const NONCE_ACTION = 'prc_plan';
	public const NONCE_FIELD  = '_prc_plan_nonce';

	/**
	 * Id of the form, and anchor the «Editar» links go to.
	 */
	public const ANCHOR = 'prc-plan-accion';

	/**
	 * Id of the history of a row, and anchor the links of whoever only reads go to.
	 */
	public const HISTORY_ANCHOR = 'prc-plan-historial';

	/**
	 * What each notice code in the URL says, by operation.
	 *
	 * @var array<string, array{0:string, 1:string}>
	 */
	private const DONE = array(
		self::OP_ADD    => array( 'accion-alta', 'Acción añadida al plan.' ),
		self::OP_CHANGE => array( 'accion-cambio', 'Cambios guardados en la acción.' ),
		self::OP_REMOVE => array( 'accion-baja', 'Acción quitada del plan. Queda en el historial.' ),
	);

	private const UNCHANGED = 'accion-sin-cambios';

	/**
	 * Why the last submit did not go through.
	 *
	 * @var string
	 */
	private static $rejected = '';

	/**
	 * The fields the last submit failed on: field code => what names it.
	 *
	 * @var array<string, string>
	 */
	private static $invalid = array();

	/**
	 * Whether the last refusal was because the row changed since it was painted.
	 *
	 * @var bool
	 */
	private static $stale = false;

	/**
	 * Register the shortcode and the POST handler.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
		add_action( 'init', array( self::class, 'handle' ), 20 );
	}

	/**
	 * URL of the plan of one application.
	 *
	 * @param int                  $application_id Application post ID.
	 * @param array<string, mixed> $args           Extra query arguments.
	 * @return string Empty when there is no page for the screen.
	 */
	public static function url( int $application_id, array $args = array() ): string {
		return Shell::url( 'plan', array( self::ARG_APPLICATION => $application_id ) + $args );
	}

	/**
	 * The link to the plan of one application, for whoever is looking.
	 *
	 * @param int $application_id Application post ID.
	 * @return string Empty when they cannot read it, or it has none.
	 */
	public static function link( int $application_id ): string {
		return ProcedureAccess::can_view_plan( get_current_user_id(), $application_id ) ? self::url( $application_id ) : '';
	}

	/**
	 * Nonce action of one operation on one application: a nonce of one
	 * application does not serve for another.
	 *
	 * @param string $op             Operation.
	 * @param int    $application_id Application post ID.
	 * @return string
	 */
	public static function nonce_action( string $op, int $application_id ): string {
		return self::NONCE_ACTION . '_' . $op . '_' . $application_id;
	}

	/**
	 * Take a submit, when it is ours.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$op = self::posted_op();
		if ( ! isset( self::DONE[ $op ] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! self::nonce_ok() ) {
			self::$rejected = 'El formulario estuvo abierto demasiado tiempo y el envío caducó. Vuelva a enviarlo.';
			return;
		}

		$solicitud = self::posted_application();
		$accion    = absint( self::field( self::FIELD_ITEM ) );
		$huella    = self::field( self::FIELD_PRINT );
		if ( self::OP_ADD === $op ) {
			$res = Plan::add( $solicitud, self::row() );
		} elseif ( self::OP_CHANGE === $op ) {
			$res = Plan::change( $solicitud, $accion, $huella, self::row() );
		} else {
			$res = Plan::remove( $solicitud, $accion, $huella );
		}
		if ( ! $res['ok'] ) {
			self::$rejected = $res['error'];
			self::$invalid  = $res['fields'];
			self::$stale    = $res['stale'];
			return;
		}
		Shell::leave( self::url( $solicitud, array( self::ARG_NOTICE => $res['changed'] ? self::DONE[ $op ][0] : self::UNCHANGED ) ) );
	}

	/**
	 * The row the form sent, its texts cleaned.
	 *
	 * @return array{group:string, answers:array<string, mixed>}
	 */
	private static function row(): array {
		if ( ! self::nonce_ok() ) {
			return array(
				'group'   => '',
				'answers' => array(),
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce_ok() lo comprobó justo arriba; clean_answers() sanea cada respuesta.
		$crudas = isset( $_POST[ ApplyForm::FIELD_ANSWERS ] ) ? wp_unslash( $_POST[ ApplyForm::FIELD_ANSWERS ] ) : array();
		return array(
			'group'   => sanitize_key( self::field( self::FIELD_GROUP ) ),
			'answers' => ApplyForm::clean_answers( is_array( $crudas ) ? $crudas : array() ),
		);
	}

	/**
	 * One submitted field, trimmed and sanitised.
	 *
	 * @param string $nombre Field name.
	 * @return string
	 */
	private static function field( string $nombre ): string {
		if ( ! self::nonce_ok() ) {
			return '';
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce_ok() lo comprobó justo arriba.
		return isset( $_POST[ $nombre ] ) && is_string( $_POST[ $nombre ] )
			? trim( sanitize_text_field( wp_unslash( $_POST[ $nombre ] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Whether the POST carries our nonce.
	 *
	 * @return bool
	 */
	private static function nonce_ok(): bool {
		return isset( $_POST[ self::NONCE_FIELD ] ) && is_string( $_POST[ self::NONCE_FIELD ] )
			&& false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::nonce_action( self::posted_op(), self::posted_application() ) );
	}

	/**
	 * The operation the POST asks for, before checking its nonce: the nonce
	 * action is made from it.
	 *
	 * @return string
	 */
	private static function posted_op(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- solo compone la acción del nonce, que se comprueba con ella.
		return isset( $_POST[ self::FIELD_OP ] ) && is_string( $_POST[ self::FIELD_OP ] ) ? sanitize_key( wp_unslash( $_POST[ self::FIELD_OP ] ) ) : '';
	}

	/**
	 * The application the POST is about, before checking its nonce.
	 *
	 * @return int
	 */
	private static function posted_application(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- solo compone la acción del nonce, que se comprueba con ella.
		return isset( $_POST[ self::FIELD_APPLICATION ] ) && is_string( $_POST[ self::FIELD_APPLICATION ] ) ? absint( wp_unslash( $_POST[ self::FIELD_APPLICATION ] ) ) : 0;
	}

	/**
	 * Everything the screen decides before painting.
	 *
	 * @return array<string, mixed> With `aviso` when there is no plan to show, or `plans` when no application is asked for.
	 */
	public static function model(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- lectura de qué solicitud y qué acción se miran; mutar lleva su nonce.
		$solicitud = absint( wp_unslash( $_GET[ self::ARG_APPLICATION ] ?? 0 ) );
		$accion    = absint( wp_unslash( $_GET[ self::ARG_ITEM ] ?? 0 ) );
		$hecho     = sanitize_key( wp_unslash( (string) ( $_GET[ self::ARG_NOTICE ] ?? '' ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$user_id = get_current_user_id();

		if ( $solicitud <= 0 ) {
			return array(
				'aviso' => '',
				'plans' => self::plans( $user_id ),
			);
		}
		// Una solicitud que no existe y una que no es suya responden igual.
		if ( ApplicationPostType::POST_TYPE !== get_post_type( $solicitud ) || ! ProcedureAccess::can_view_plan( $user_id, $solicitud ) ) {
			return array( 'aviso' => 'Esa solicitud no existe o no es de su centro, o su procedimiento no pide plan de trabajo.' );
		}

		$procedure_id = (int) wp_get_post_parent_id( $solicitud );
		$spec         = Plan::spec( $procedure_id );
		$grupos       = array_column( Plan::groups( $procedure_id ), 'label', 'key' );
		$filas        = Plan::items( $solicitud );
		$porque       = ProcedureAccess::why_not_plan( $user_id, $solicitud );
		$quitadas     = Plan::items( $solicitud, true );

		list( $volver, $rotulo, $suyo ) = self::way_back( $user_id, $solicitud );
		// La acción que se mira: quien escribe la edita; quien solo lee, lee su
		// historial. Una quitada solo se lee, la mire quien la mire.
		$vista   = $filas[ $accion ] ?? $quitadas[ $accion ] ?? null;
		$editada = '' === $porque ? ( $filas[ $accion ] ?? null ) : null;
		// Rechazado por la huella, el formulario se repinta con lo guardado
		// ahora y su huella nueva, no con lo tecleado: así un segundo envío no
		// pisa a ciegas el cambio de la otra cuenta. Y con el envío caducado,
		// igual: lo tecleado no se puede leer, y en blanco lo borraría.
		$tecleado = '' !== self::$rejected && ! self::$stale && self::nonce_ok() ? self::row() : null;

		return array(
			'aviso'          => '',
			'application_id' => $solicitud,
			'title'          => (string) get_post_field( 'post_title', $procedure_id ),
			'centre'         => self::centre( $solicitud ),
			'back'           => $volver,
			'back_label'     => $rotulo,
			'url'            => self::url( $solicitud ),
			'fields'         => $spec['fields'],
			'groups'         => $grupos,
			'rows'           => self::rows( $solicitud, $filas, $spec['fields'], $grupos, '' === $porque ? self::ANCHOR : self::HISTORY_ANCHOR ),
			'max'            => PlanSpec::MAX_ITEMS,
			'can_edit'       => '' === $porque,
			'why'            => $suyo ? $porque : '',
			'flash'          => self::flash( $hecho ),
			'invalid'        => self::$invalid,
			'viewing'        => null !== $vista ? (int) $vista['id'] : 0,
			'editing'        => null !== $editada ? (int) $editada['id'] : 0,
			'print'          => null !== $editada ? (string) $editada['print'] : '',
			'form'           => $tecleado ?? ( null !== $editada
				? array(
					'group'   => (string) $editada['group'],
					'answers' => (array) $editada['answers'],
				)
				: array(
					'group'   => '',
					'answers' => array(),
				) ),
			'history'        => null !== $vista ? self::history( (int) $vista['id'] ) : array(),
			'removed'        => self::removed( $solicitud, $quitadas ),
		);
	}

	/**
	 * The plans the account fills for being on the list of people of a school.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array{title:string, centre:string, url:string}>
	 */
	private static function plans( int $user_id ): array {
		$out = array();
		foreach ( Plan::by_list( $user_id ) as $id ) {
			$out[] = array(
				'title'  => (string) get_post_field( 'post_title', (int) wp_get_post_parent_id( $id ) ),
				'centre' => self::centre( $id ),
				'url'    => self::url( $id ),
			);
		}
		return $out;
	}

	/**
	 * The school of an application, as the screen names it.
	 *
	 * @param int $application_id Application post ID.
	 * @return string
	 */
	private static function centre( int $application_id ): string {
		return trim( (string) get_post_meta( $application_id, ApplicationMetaKeys::CENTRE_NAME, true ) . ' (' . (string) get_post_meta( $application_id, ApplicationMetaKeys::CENTRE_CODE, true ) . ')' );
	}

	/**
	 * Where whoever looks at a plan goes back to, and whether the plan is theirs to write.
	 *
	 * El equipo directivo vuelve a «Solicitudes de mi centro»; quien entra por
	 * la lista, a sus planes. A quien revisa no se le explica por qué no
	 * escribe: el plan es del centro.
	 *
	 * @param int $user_id        User ID.
	 * @param int $application_id Application post ID.
	 * @return array{0:string, 1:string, 2:bool} URL, its label and whether they write it.
	 */
	private static function way_back( int $user_id, int $application_id ): array {
		if ( ProcedureAccess::can_view_application( $user_id, $application_id, ProcedureAccess::VIEW_OWN ) ) {
			return array( Shell::url( 'mine' ), 'Volver a las solicitudes', true );
		}
		return ProcedureAccess::fills_plan( $user_id, $application_id )
			? array( Shell::url( 'plan' ), 'Volver a mis planes de trabajo', true )
			: array( '', '', false );
	}

	/**
	 * The rows as the list shows them, by group, in the order the procedure declares them.
	 *
	 * @param int                              $solicitud Application post ID.
	 * @param array<int, array<string, mixed>> $filas     Rows of {@see Plan::items()}.
	 * @param array<int, array<string, mixed>> $fields    Fields of the plan.
	 * @param array<string, string>            $grupos    Group key => label.
	 * @param string                           $anchor    Where the link of each row lands: the form, or the history.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( int $solicitud, array $filas, array $fields, array $grupos, string $anchor ): array {
		$orden = array_flip( array_keys( $grupos ) );
		uasort( $filas, static fn( array $a, array $b ): int => array( $orden[ $a['group'] ] ?? -1, $a['id'] ) <=> array( $orden[ $b['group'] ] ?? -1, $b['id'] ) );

		$rows = array();
		foreach ( $filas as $id => $fila ) {
			$rows[] = array(
				'id'    => (int) $id,
				'title' => self::name( $fila ),
				'group' => (string) ( $grupos[ $fila['group'] ] ?? '' ),
				'print' => (string) $fila['print'],
				'data'  => self::data( $fields, (array) $fila['answers'] ),
				'edit'  => self::url( $solicitud, array( self::ARG_ITEM => (int) $id ) ) . '#' . $anchor,
			);
		}
		return $rows;
	}

	/**
	 * What a row is called on the screen.
	 *
	 * @param array<string, mixed> $fila Row of {@see Plan::items()}.
	 * @return string
	 */
	private static function name( array $fila ): string {
		return '' !== (string) $fila['title'] ? (string) $fila['title'] : 'Acción sin nombre';
	}

	/**
	 * The removed rows of a plan: what each was called, when and who removed
	 * it, and where its whole history is read.
	 *
	 * @param int                              $application_id Application post ID.
	 * @param array<int, array<string, mixed>> $filas          Removed rows of {@see Plan::items()}.
	 * @return array<int, array{title:string, when:string, who:string, history:string}>
	 */
	private static function removed( int $application_id, array $filas ): array {
		$out = array();
		foreach ( $filas as $id => $fila ) {
			// La baja es lo último de su historial.
			$baja  = self::history( (int) $id )[0] ?? array();
			$out[] = array(
				'title'   => self::name( $fila ),
				'when'    => (string) ( $baja['when'] ?? '' ),
				'who'     => (string) ( $baja['who'] ?? '' ),
				'history' => self::url( $application_id, array( self::ARG_ITEM => (int) $id ) ) . '#' . self::HISTORY_ANCHOR,
			);
		}
		return $out;
	}

	/**
	 * What one row says, field by field, for whoever reads it.
	 *
	 * @param array<int, array<string, mixed>> $fields  Fields of the plan.
	 * @param array<string, mixed>             $answers Answers of the row.
	 * @return array<int, array{label:string, text:string}> Only what was answered; two fields may share a label.
	 */
	private static function data( array $fields, array $answers ): array {
		$out = array();
		foreach ( $fields as $campo ) {
			$respuesta = $answers[ (string) $campo['key'] ] ?? null;
			if ( ProcedureQuestions::is_answer( $respuesta ) ) {
				$out[] = array(
					'label' => (string) $campo['label'],
					'text'  => ProcedureQuestions::as_text( $campo, $respuesta ),
				);
			}
		}
		return $out;
	}

	/**
	 * The history of one row, as lines to read.
	 *
	 * @param int $item_id Row ID.
	 * @return array<int, array{when:string, who:string, what:string}>
	 */
	private static function history( int $item_id ): array {
		$dice = array(
			Plan::ADDED   => 'Añadió la acción',
			Plan::REMOVED => 'Quitó la acción',
		);
		$out  = array();
		foreach ( Plan::history( $item_id ) as $entrada ) {
			$quien = get_userdata( (int) $entrada['user'] );
			$out[] = array(
				'when' => (string) get_date_from_gmt( (string) $entrada['at'], 'd-m-Y H:i' ),
				'who'  => false !== $quien ? (string) $quien->display_name : 'Una cuenta que ya no existe',
				'what' => $dice[ $entrada['event'] ] ?? ( array() !== $entrada['fields'] ? 'Cambió ' . implode( ', ', $entrada['fields'] ) : 'Guardó la acción' ),
			);
		}
		return $out;
	}

	/**
	 * The result of the last submit: the refusal, or what the URL says was done.
	 *
	 * @param string $hecho Notice code of the URL.
	 * @return array{tipo:string, texto:string}
	 */
	private static function flash( string $hecho ): array {
		if ( '' !== self::$rejected ) {
			return array(
				'tipo'  => 'error',
				'texto' => self::$rejected,
			);
		}
		if ( self::UNCHANGED === $hecho ) {
			return array(
				'tipo'  => 'aviso',
				'texto' => 'La acción ya tenía esos datos: no había nada que cambiar.',
			);
		}
		$textos = array_column( self::DONE, 1, 0 );
		return array(
			'tipo'  => isset( $textos[ $hecho ] ) ? 'ok' : '',
			'texto' => (string) ( $textos[ $hecho ] ?? '' ),
		);
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts = array() ): string {
		unset( $atts );
		Assets::enqueue();
		return PlanView::html( self::model() );
	}
}
