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
 *
 * Una cosa sí se cierra: cambiar por ellas el correo de una cuenta, que es lo
 * que dice quién rellena el plan de trabajo de un centro ({@see email()}).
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
		add_filter( 'rest_request_before_callbacks', array( self::class, 'email' ), 10, 3 );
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
	 * La cuenta es la que WordPress va a leer, y no siempre es la de la ruta:
	 * un `id` mandado en la consulta o en el cuerpo le gana
	 * (`WP_REST_Request::get_parameter_order()`). Mirar el número de la ruta
	 * dejaba pedir una cuenta que sí se ve y llevarse otra.
	 *
	 * @param mixed                $response Response so far, or a prior error.
	 * @param array<string, mixed> $handler  Route handler.
	 * @param \WP_REST_Request     $request  REST request.
	 * @return mixed
	 */
	public static function user( $response, $handler, $request ) {
		unset( $handler );
		if ( is_wp_error( $response ) || ! preg_match( '#^/wp/v2/users/\d+$#i', $request->get_route() ) ) {
			return $response;
		}
		$user_id = (int) $request['id'];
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
	 * Refuse to change the email of an account through the REST, unless
	 * whoever asks manages the accounts.
	 *
	 * El correo de la cuenta decide quién rellena el plan de trabajo de un
	 * centro ({@see ProcedureAccess::fills_plan()}, ADR-0056), así que nadie
	 * puede ponerse uno sin demostrar que el buzón es suyo. El perfil del
	 * escritorio lo confirma con un mensaje a la dirección nueva; la REST lo
	 * cambia en el acto, y es la única puerta del núcleo que lo hace. Mandar el
	 * correo que la cuenta ya tiene no es cambiarlo.
	 *
	 * No se mira de qué cuenta habla la petición: quien no administra cuentas
	 * solo puede mandar el correo que ya tiene la suya. Decidir por la cuenta
	 * de la ruta fallaba de dos maneras. Compararlo con el de una cuenta ajena
	 * decía, por el rechazo, de quién es una dirección; y dejar pasar lo que
	 * iba a otra cuenta dejaba cambiar el propio, porque la cuenta que
	 * WordPress cambia la decide también un `id` mandado aparte, que gana al
	 * de la ruta.
	 *
	 * @param mixed                $response Response so far, or a prior error.
	 * @param array<string, mixed> $handler  Route handler.
	 * @param \WP_REST_Request     $request  REST request.
	 * @return mixed
	 */
	public static function email( $response, $handler, $request ) {
		unset( $handler );
		if ( is_wp_error( $response ) || 'GET' === $request->get_method() || ! preg_match( '#^/wp/v2/users/(me|\d+)$#i', $request->get_route() ) ) {
			return $response;
		}
		$nuevo = $request['email'];
		if ( ! is_string( $nuevo ) || current_user_can( 'edit_users' ) || 0 === strcasecmp( $nuevo, (string) wp_get_current_user()->user_email ) ) {
			return $response;
		}
		return new \WP_Error( 'prc_rest_email_forbidden', 'El correo de la cuenta se cambia desde el perfil, que lo confirma con un mensaje a la dirección nueva.', array( 'status' => rest_authorization_required_code() ) );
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
