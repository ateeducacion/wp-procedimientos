<?php
/**
 * What the REST routes of the site itself tell about the application.
 *
 * @package Prc
 */

namespace Prc\Access;

/**
 * Las rutas del aplicativo las cierra {@see ProcedureAccess::guard_rest_routes()}.
 * Las de aquí son de WordPress y del sitio entero, así que no se cierran: se
 * quita de ellas lo que es del aplicativo y la web no enseña, que es quién firma
 * y cómo se clasifica. Quien gestiona procedimientos las sigue viendo enteras,
 * porque las usa el editor de bloques.
 */
final class SiteRest {

	/**
	 * Register the filters.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'rest_user_query', array( self::class, 'users' ) );
		add_filter( 'wp_sitemaps_users_query_args', array( self::class, 'users' ) );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'user' ), 10, 3 );
		add_filter( 'rest_term_search_query', array( self::class, 'terms' ) );
		add_filter( 'oembed_response_data', array( self::class, 'oembed_author' ), 10, 2 );
	}

	/**
	 * Leave out of the users collection whoever has only published here.
	 *
	 * El mapa del sitio de usuarios hace la misma consulta, y vale el mismo filtro.
	 *
	 * @param array<string, mixed> $args WP_User_Query arguments.
	 * @return array<string, mixed>
	 */
	public static function users( $args ) {
		if ( empty( $args['has_published_posts'] ) || ! is_array( $args['has_published_posts'] ) || self::sees_all() ) {
			return $args;
		}
		$args['has_published_posts'] = self::not_ours( $args['has_published_posts'] );
		if ( array() === $args['has_published_posts'] ) {
			// Vacío no es «nadie»: es «sin filtrar», y saldrían todas las cuentas.
			$args['include'] = array( 0 );
		}
		return $args;
	}

	/**
	 * And the same for the item route, which counts the posts on its own.
	 *
	 * @param mixed                $response Response so far, or a prior error.
	 * @param array<string, mixed> $handler  Route handler.
	 * @param \WP_REST_Request     $request  REST request.
	 * @return mixed
	 */
	public static function user( $response, $handler, $request ) {
		unset( $handler );
		if ( is_wp_error( $response ) || ! preg_match( '#^/wp/v2/users/(\d+)$#i', $request->get_route(), $ruta ) ) {
			return $response;
		}
		$user_id = (int) $ruta[1];
		if ( get_current_user_id() === $user_id || self::sees_all() || current_user_can( 'edit_user', $user_id ) ) {
			return $response;
		}
		$types = self::not_ours( get_post_types( array( 'show_in_rest' => true ) ) );
		if ( count_user_posts( $user_id, $types ) > 0 ) {
			return $response;
		}
		return new \WP_Error( 'prc_rest_user_forbidden', 'No puede ver esta cuenta.', array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Leave the taxonomies of the application out of the term search.
	 *
	 * @param array<string, mixed> $args WP_Term_Query arguments.
	 * @return array<string, mixed>
	 */
	public static function terms( $args ) {
		if ( ! self::sees_all() ) {
			$args['taxonomy'] = self::not_ours( (array) ( $args['taxonomy'] ?? array() ) );
			if ( array() === $args['taxonomy'] ) {
				$args['include'] = array( 0 );
			}
		}
		return $args;
	}

	/**
	 * Sign the oEmbed card with the site, not with the account that wrote it.
	 *
	 * @param array<string, mixed> $data Response data.
	 * @param \WP_Post             $post Post.
	 * @return array<string, mixed>
	 */
	public static function oembed_author( $data, $post ) {
		if ( array() === self::not_ours( array( $post->post_type ) ) ) {
			$data['author_name'] = get_bloginfo( 'name' );
			$data['author_url']  = get_home_url();
		}
		return $data;
	}

	/**
	 * Whether the current user works here, or may list the accounts anyway.
	 *
	 * @return bool
	 */
	private static function sees_all(): bool {
		return current_user_can( 'edit_prc_procedures' ) || ProcedureAccess::can_manage_procedures() || ProcedureAccess::is_manager() || current_user_can( 'list_users' );
	}

	/**
	 * The types or taxonomies that do not belong to the application.
	 *
	 * @param string[] $names Names.
	 * @return string[]
	 */
	private static function not_ours( array $names ): array {
		return array_values( (array) preg_grep( '/^prc_/', $names, PREG_GREP_INVERT ) );
	}
}
