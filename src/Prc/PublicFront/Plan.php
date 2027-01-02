<?php
/**
 * The work plan of an application: read its rows and change them one at a time.
 *
 * @package Prc
 */

namespace Prc\PublicFront;

use Prc\Access\ProcedureAccess;
use Prc\Domain\ApplicationInput;
use Prc\Domain\PlanSpec;
use Prc\Meta\ApplicationMetaKeys;
use Prc\Meta\ProcedureMetaKeys;
use Prc\PostType\ApplicationPostType;
use Prc\PostType\PlanItemPostType;

/**
 * Las acciones del plan de trabajo de una solicitud, guardadas (ADR-0055).
 *
 * Cada acción es una entrada {@see PlanItemPostType} que cuelga de la
 * solicitud. Tres operaciones, cada una sobre **una** fila: añadir, cambiar
 * y quitar. El cambio y la baja llevan la huella de la fila tal como se pintó
 * ({@see PlanSpec::fingerprint()}): si otra cuenta la cambió desde entonces,
 * se rechaza con aviso en vez de pisarla.
 *
 * Quién y cuándo lo decide {@see ProcedureAccess::can_edit_plan()}, aquí
 * también y no solo en la pantalla, y siempre sobre quien tiene la sesión: es
 * también quien firma la revisión.
 *
 * El historial son las revisiones de WordPress de cada entrada
 * ({@see history()}): no se anota en el de la solicitud, que tiene tope.
 */
final class Plan {

	public const ADDED   = 'added';
	public const CHANGED = 'changed';
	public const REMOVED = 'removed';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'before_delete_post', array( self::class, 'on_delete' ) );
		// Antes de que el núcleo borre o reasigne lo de una cuenta. En un
		// multisitio la cuenta se quita sitio a sitio, con el sitio ya cambiado.
		add_action( 'delete_user', array( self::class, 'on_delete_user' ) );
		add_action( 'remove_user_from_blog', array( self::class, 'on_delete_user' ) );
	}

	/**
	 * The specification of a procedure, normalised.
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return array{enabled:bool, fields:array<int, array<string, mixed>>, seq:int}
	 */
	public static function spec( int $procedure_id ): array {
		return PlanSpec::sanitize( $procedure_id > 0 ? get_post_meta( $procedure_id, ProcedureMetaKeys::PLAN_SPEC, true ) : array() );
	}

	/**
	 * Whether the applications of a procedure have a work plan to fill in.
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return bool
	 */
	public static function enabled( int $procedure_id ): bool {
		$spec = self::spec( $procedure_id );
		return $spec['enabled'] && array() !== $spec['fields']
			&& ProcedureMetaKeys::AUDIENCE_TEACHERS !== get_post_meta( $procedure_id, ProcedureMetaKeys::AUDIENCE, true );
	}

	/**
	 * The groups a row may go in: the ones of «Participantes».
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return array<int, array<string, mixed>> `{key, label}`.
	 */
	public static function groups( int $procedure_id ): array {
		return (array) People::spec( $procedure_id )['groups'];
	}

	/**
	 * The rows of the plan of an application: the ones it has, or the removed ones.
	 *
	 * @param int  $application_id Application post ID.
	 * @param bool $removed        Whether to return the removed rows instead.
	 * @return array<int, array<string, mixed>> Row ID => `{id, title, print, group, answers, removed}`.
	 */
	public static function items( int $application_id, bool $removed = false ): array {
		$out = array();
		foreach ( self::posts( array( $application_id ) ) as $post ) {
			$row = PlanSpec::row( get_post_meta( $post->ID, PlanItemPostType::META, true ) );
			if ( $removed === $row['removed'] ) {
				$out[ (int) $post->ID ] = array(
					'id'    => (int) $post->ID,
					'title' => (string) $post->post_title,
					'print' => PlanSpec::fingerprint( $row ),
				) + $row;
			}
		}
		return $out;
	}

	/**
	 * The answers of every row of every application of a procedure, removed rows too.
	 *
	 * Es lo que decide qué campos del plan ya no pueden cambiar de tipo. Las
	 * solicitudes retiradas cuentan: se pueden restaurar, y su plan vuelve
	 * con ellas (ADR-0044).
	 *
	 * @param int $procedure_id Procedure post ID.
	 * @return array<int, array<int, array<string, mixed>>> Application ID => answers of each of its rows.
	 */
	public static function answers_of_procedure( int $procedure_id ): array {
		// ponytail: lee todas las acciones del procedimiento, miles en uno
		// grande; solo lo pide el panel del taller. Si pesa, contar con una
		// consulta agregada o guardar el recuento al escribir.
		$solicitudes = $procedure_id <= 0 ? array() : get_posts(
			array(
				'post_type'   => ApplicationPostType::POST_TYPE,
				'post_parent' => $procedure_id,
				'post_status' => array( 'publish', 'trash' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$out         = array();
		foreach ( self::posts( $solicitudes ) as $post ) {
			$out[ (int) $post->post_parent ][] = PlanSpec::row( get_post_meta( $post->ID, PlanItemPostType::META, true ) )['answers'];
		}
		return $out;
	}

	/**
	 * Add one row to the plan.
	 *
	 * @param int                  $application_id Application post ID.
	 * @param array<string, mixed> $raw            The row: `group` and `answers`.
	 * @return array{ok:bool, error:string, fields:array<string, string>, changed:bool, stale:bool, id:int}
	 */
	public static function add( int $application_id, array $raw ): array {
		return self::apply( $application_id, self::ADDED, 0, '', $raw );
	}

	/**
	 * Change one row.
	 *
	 * @param int                  $application_id Application post ID.
	 * @param int                  $item_id        Row ID.
	 * @param string               $huella         Fingerprint of the row as it was painted.
	 * @param array<string, mixed> $raw            The row as it should stay.
	 * @return array{ok:bool, error:string, fields:array<string, string>, changed:bool, stale:bool, id:int}
	 */
	public static function change( int $application_id, int $item_id, string $huella, array $raw ): array {
		return self::apply( $application_id, self::CHANGED, $item_id, $huella, $raw );
	}

	/**
	 * Remove one row: it stays stored, marked, with its history.
	 *
	 * @param int    $application_id Application post ID.
	 * @param int    $item_id        Row ID.
	 * @param string $huella         Fingerprint of the row as it was painted.
	 * @return array{ok:bool, error:string, fields:array<string, string>, changed:bool, stale:bool, id:int}
	 */
	public static function remove( int $application_id, int $item_id, string $huella ): array {
		return self::apply( $application_id, self::REMOVED, $item_id, $huella, array() );
	}

	/**
	 * Do one change on the plan as it is now.
	 *
	 * @param int                  $application_id Application post ID.
	 * @param string               $change         One of the three changes.
	 * @param int                  $item_id        Row ID; 0 when adding.
	 * @param string               $huella         Fingerprint as painted; empty when adding.
	 * @param array<string, mixed> $raw            The row; empty when removing.
	 * @return array{ok:bool, error:string, fields:array<string, string>, changed:bool, stale:bool, id:int}
	 */
	private static function apply( int $application_id, string $change, int $item_id, string $huella, array $raw ): array {
		$user_id = get_current_user_id();
		if ( ! user_can( $user_id, ProcedureAccess::CAP_EDIT_PLAN, $application_id ) ) {
			return self::refused( ProcedureAccess::why_not_plan( $user_id, $application_id ) );
		}
		$procedure_id = (int) wp_get_post_parent_id( $application_id );
		$spec         = self::spec( $procedure_id );
		$filas        = self::items( $application_id );
		$antes        = $filas[ $item_id ] ?? null;

		if ( self::ADDED === $change ) {
			if ( count( $filas ) >= PlanSpec::MAX_ITEMS ) {
				return self::refused( sprintf( 'El plan ha llegado al máximo de %d acciones. Para añadir otra, quite antes alguna.', PlanSpec::MAX_ITEMS ) );
			}
		} elseif ( null === $antes ) {
			return self::refused( 'Esa acción ya no está en el plan: otra persona de su centro la ha quitado mientras tanto. Revise el plan tal como está ahora.', true );
		} elseif ( ! hash_equals( (string) $antes['print'], $huella ) ) {
			// ponytail: comprobar y escribir no es atómico; si dos guardados pasan
			// a la vez gana el último. El otro suele quedar como revisión, pero
			// no siempre: la revisión copia lo que hay guardado cuando se hace.
			// Un `UPDATE … WHERE post_modified_gmt = …` lo cerraría si se mide que ocurre.
			return self::refused( 'Otra persona de su centro ha cambiado esta acción mientras usted la tenía abierta, y no se ha guardado nada para no pisar su cambio. Abajo está como queda ahora: revísela y vuelva a intentarlo.', true );
		}

		if ( self::REMOVED === $change ) {
			$fila = array( 'removed' => true ) + PlanSpec::row( $antes );
		} else {
			$res = PlanSpec::validate( $spec, self::groups( $procedure_id ), $raw );
			if ( ! $res['ok'] ) {
				$campos  = ApplicationInput::labels( $res['fields'], $spec['fields'] ) + ( in_array( 'group', $res['fields'], true ) ? array( 'group' => 'el grupo' ) : array() );
				$nombres = array_values( $campos );
				$ultimo  = (string) array_pop( $nombres );
				return array(
					'error'  => 'Revise ' . ( array() === $nombres ? $ultimo : implode( ', ', $nombres ) . ' y ' . $ultimo ) . '.',
					'fields' => $campos,
				) + self::refused( '' );
			}
			// Como va a quedar guardada: el nombre y la huella salen de ahí.
			$fila = PlanItemPostType::sanitize( $res['data'] );
			// Un cambio que deja la fila igual no escribe ni deja revisión.
			if ( null !== $antes && PlanSpec::fingerprint( $fila ) === $antes['print'] ) {
				return array(
					'ok' => true,
					'id' => $item_id,
				) + self::refused( '' );
			}
		}

		$id = self::write( $application_id, $item_id, $fila, PlanSpec::title( $spec, $fila ) );
		if ( $id <= 0 ) {
			return self::refused( 'No se ha podido guardar la acción. Vuelva a intentarlo.' );
		}

		/**
		 * One row of the work plan of an application has just been added, changed or removed.
		 *
		 * Solo después de que la fila quede escrita, con su revisión.
		 *
		 * @param int    $application_id Application post ID.
		 * @param string $change         `added`, `changed` or `removed`.
		 * @param int    $item_id        Row ID.
		 * @param int    $user_id        Account that did it.
		 */
		do_action( 'prc_plan_changed', $application_id, $change, $id, $user_id );

		return array(
			'ok'      => true,
			'changed' => true,
			'id'      => $id,
		) + self::refused( '' );
	}

	/**
	 * Write one row, new or not, and leave its revision.
	 *
	 * @param int                  $application_id Application post ID.
	 * @param int                  $item_id        Row ID; 0 for a new one.
	 * @param array<string, mixed> $row            The row.
	 * @param string               $title          What names it.
	 * @return int Row ID; 0 when it could not be written.
	 */
	private static function write( int $application_id, int $item_id, array $row, string $title ): int {
		$entrada = array(
			'post_title' => $title,
			'meta_input' => array( PlanItemPostType::META => $row ),
		);
		if ( $item_id > 0 ) {
			// La meta se escribe antes de `post_updated`, que es donde el núcleo
			// guarda la revisión: la revisión ya la lleva.
			$id = wp_update_post( wp_slash( array( 'ID' => $item_id ) + $entrada ), true );
			return is_wp_error( $id ) ? 0 : (int) $id;
		}
		$id = wp_insert_post(
			wp_slash(
				$entrada + array(
					'post_type'   => PlanItemPostType::POST_TYPE,
					'post_status' => 'publish',
					'post_parent' => $application_id,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		// Al crear no hay `post_updated`: la primera revisión se pide a mano.
		wp_save_post_revision( (int) $id );
		return (int) $id;
	}

	/**
	 * The history of one row, newest first: who, when and what.
	 *
	 * Son sus revisiones. La primera es el alta; de las demás se dice qué
	 * campos cambian respecto de la anterior, o que se quitó.
	 *
	 * @param int $item_id Row ID.
	 * @return array<int, array{at:string, user:int, event:string, fields:string[]}>
	 */
	public static function history( int $item_id ): array {
		if ( PlanItemPostType::POST_TYPE !== get_post_type( $item_id ) ) {
			return array();
		}
		$spec  = self::spec( (int) wp_get_post_parent_id( (int) wp_get_post_parent_id( $item_id ) ) );
		$out   = array();
		$antes = null;
		foreach ( array_reverse( wp_get_post_revisions( $item_id ) ) as $revision ) {
			$fila = PlanSpec::row( get_post_meta( $revision->ID, PlanItemPostType::META, true ) );
			if ( null === $antes ) {
				$evento = self::ADDED;
			} else {
				$evento = $fila['removed'] && ! $antes['removed'] ? self::REMOVED : self::CHANGED;
			}
			$out[] = array(
				'at'     => (string) $revision->post_date_gmt,
				'user'   => (int) $revision->post_author,
				'event'  => $evento,
				'fields' => self::CHANGED === $evento ? PlanSpec::changed( $spec, $antes, $fila ) : array(),
			);
			$antes = $fila;
		}
		return array_reverse( $out );
	}

	/**
	 * The applications whose plan an account reads for being on their list of
	 * people, newest first (ADR-0056).
	 *
	 * La consulta solo trae candidatas —la lista nombra ese correo—; quién
	 * entra lo decide el guardián, una a una.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function by_list( int $user_id ): array {
		$busca = array( 'relation' => 'OR' );
		foreach ( ProcedureAccess::account_emails( $user_id ) as $correo ) {
			$busca[] = array(
				'key'     => ApplicationMetaKeys::PEOPLE,
				// La lista se guarda serializada: cada correo va entre comillas.
				'value'   => '"' . $correo . '"',
				'compare' => 'LIKE',
			);
		}
		if ( 1 === count( $busca ) ) {
			return array();
		}
		// ponytail: un LIKE sobre la lista serializada recorre las de todas las
		// solicitudes, y cada una que nombra el correo se comprueba después,
		// sin tope: uno puesto antes de comprobar escondería un plan detrás de
		// las listas que no cuentan. Si pesa, una meta por correo en la
		// solicitud, escrita con la lista y solo para los papeles que rellenan.
		$ids = get_posts(
			array(
				'post_type'   => ApplicationPostType::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'orderby'     => 'date',
				'order'       => 'DESC',
				'meta_query'  => $busca, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- no hay otra forma de saber en qué listas está un correo.
			)
		);
		return array_values(
			array_filter(
				array_map( 'intval', $ids ),
				static function ( int $id ) use ( $user_id ): bool {
					return ProcedureAccess::fills_plan( $user_id, $id ) && ProcedureAccess::can_view_plan( $user_id, $id );
				}
			)
		);
	}

	/**
	 * Take the plan with its application when this one is deleted for good.
	 *
	 * @param int $post_id Post about to be deleted.
	 * @return void
	 */
	public static function on_delete( $post_id ): void {
		if ( ApplicationPostType::POST_TYPE !== get_post_type( (int) $post_id ) ) {
			return;
		}
		foreach ( self::posts( array( (int) $post_id ) ) as $post ) {
			wp_delete_post( (int) $post->ID, true );
		}
	}

	/**
	 * Detach the rows and their revisions from an account that is about to go.
	 *
	 * Las revisiones son del tipo `revision`, que el núcleo borra con la cuenta
	 * o pasa a nombre de otra. Sin autor no las toca: el historial conserva qué
	 * y cuándo, y de quién dice que la cuenta ya no existe, como el de la
	 * solicitud.
	 *
	 * @param int $user_id Account about to be deleted, or removed from this site.
	 * @return void
	 */
	public static function on_delete_user( $user_id ): void {
		global $wpdb;
		// ponytail: en un multisitio también al quitar la cuenta de este sitio
		// sin borrarla, y ahí se pierde un nombre que se podría conservar.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- una vez, al borrar una cuenta; el núcleo no busca revisiones por el tipo de su entrada.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT r.ID FROM $wpdb->posts r LEFT JOIN $wpdb->posts p ON p.ID = r.post_parent
				WHERE r.post_author = %d AND ( r.post_type = %s OR ( r.post_type = 'revision' AND p.post_type = %s ) )",
				(int) $user_id,
				PlanItemPostType::POST_TYPE,
				PlanItemPostType::POST_TYPE
			)
		);
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- `wp_update_post()` dejaría otra revisión, a nombre de quien borra la cuenta.
			$wpdb->update( $wpdb->posts, array( 'post_author' => 0 ), array( 'ID' => (int) $id ) );
			clean_post_cache( (int) $id );
		}
	}

	/**
	 * The row posts of some applications, oldest first.
	 *
	 * @param int[] $application_ids Application post IDs.
	 * @return \WP_Post[]
	 */
	private static function posts( array $application_ids ): array {
		if ( array() === $application_ids ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'       => PlanItemPostType::POST_TYPE,
				'post_status'     => 'publish',
				'post_parent__in' => $application_ids,
				'posts_per_page'  => -1,
				'orderby'         => 'ID',
				'order'           => 'ASC',
			)
		);
	}

	/**
	 * A refusal, with its reason; and the shape every result has.
	 *
	 * @param string $why   Why.
	 * @param bool   $stale Whether it is because the row changed since it was painted.
	 * @return array{ok:bool, error:string, fields:array<string, string>, changed:bool, stale:bool, id:int}
	 */
	private static function refused( string $why, bool $stale = false ): array {
		return array(
			'ok'      => false,
			'error'   => $why,
			'fields'  => array(),
			'changed' => false,
			'stale'   => $stale,
			'id'      => 0,
		);
	}
}
