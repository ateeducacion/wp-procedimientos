<?php
/**
 * Register the prc_plan_item custom post type.
 *
 * @package Prc
 */

namespace Prc\PostType;

use Prc\Domain\PlanSpec;
use Prc\Meta\ApplicationMetaRegistration;

/**
 * Una acción del plan de trabajo de una solicitud (ADR-0055).
 *
 * Cuelga de su solicitud por `post_parent`, y es una entrada y no una meta
 * por lo que WordPress ya hace con una entrada: cada guardado deja una
 * **revisión** con quién y cuándo, así que el historial no hay que
 * escribirlo; dos personas que añaden a la vez son dos `INSERT`, y el plan de
 * un centro no viaja en la caché de metas de su solicitud.
 *
 * No tiene ninguna puerta propia: ni escritorio, ni REST, ni URL, ni
 * búsqueda, y sus capacidades no las tiene ningún rol. Solo la escribe
 * {@see \Prc\PublicFront\Plan}, después de preguntar a
 * {@see \Prc\Access\ProcedureAccess::can_edit_plan()}.
 *
 * Lo que guarda va en una sola meta ({@see META}): el grupo, las respuestas
 * y si se quitó. Quitar es marcarla, no mandarla a la papelera: la papelera
 * del núcleo se vacía sola.
 */
final class PlanItemPostType {

	public const POST_TYPE = 'prc_plan_item';

	/** The row: `{group, answers, removed}`. Its revisions are the history. */
	public const META = 'prc_plan_row';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => 'Acciones del plan de trabajo',
					'singular_name' => 'Acción del plan de trabajo',
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'revisions' ),
				'capability_type'     => array( 'prc_plan_item', 'prc_plan_items' ),
				'map_meta_cap'        => true,
				'delete_with_user'    => false,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META,
			array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'auth_callback'     => '__return_false',
				'show_in_rest'      => false,
				'revisions_enabled' => true,
			)
		);
		// El historial no puede depender de cuántas revisiones guarde el sitio
		// de destino, ni de que las tenga apagadas.
		add_filter( 'wp_' . self::POST_TYPE . '_revisions_to_keep', array( self::class, 'keep_every_revision' ) );
	}

	/**
	 * Every revision of a row is kept.
	 *
	 * @return int
	 */
	public static function keep_every_revision(): int {
		return -1;
	}

	/**
	 * One row as it is stored, with its texts cleaned.
	 *
	 * @param mixed $value Raw value.
	 * @return array{group:string, answers:array<string, mixed>, removed:bool}
	 */
	public static function sanitize( $value ): array {
		$row            = PlanSpec::row( $value );
		$row['group']   = sanitize_key( $row['group'] );
		$row['answers'] = ApplicationMetaRegistration::sanitize_answers( $row['answers'] );
		return $row;
	}
}
