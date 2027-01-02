<?php
/**
 * Tests for what the REST routes of the site itself tell about the application.
 *
 * @package Prc
 */

use Prc\Access\SiteRest;

/**
 * `/wp/v2/users`, `/wp/v2/search` y `/oembed` son de WordPress y no se cierran:
 * lo que se comprueba es que no cuenten quién firma ni cómo se clasifica lo del
 * aplicativo, y que lo demás del sitio siga saliendo.
 */
class Test_Site_Rest extends WP_UnitTestCase {

	use Prc_Fixtures;

	/**
	 * Término del aplicativo con el que se clasifica lo de cada prueba.
	 *
	 * @var int
	 */
	private $area = 0;

	/**
	 * Cuenta que gestiona y que solo ha publicado en el aplicativo.
	 *
	 * @var int
	 */
	private $firma = 0;

	/**
	 * Lo que ha publicado.
	 *
	 * @var int
	 */
	private $pieza = 0;

	/**
	 * Register the app, the REST routes and one published piece.
	 */
	public function set_up() {
		parent::set_up();
		$this->app();

		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();

		$this->area  = $this->area( 'Ámbito que convoca' );
		$this->firma = $this->manager( array( $this->area ) );
		$this->pieza = $this->procedure( $this->firma, array( $this->area ), array(), array( 'post_title' => 'Convocatoria abierta' ) );
	}

	/**
	 * GET a route as somebody.
	 *
	 * @param int                  $user_id User ID; 0 for anonymous.
	 * @param string               $route   Route.
	 * @param array<string, mixed> $params  Query parameters.
	 * @return WP_REST_Response
	 */
	private function get( int $user_id, string $route, array $params = array() ): WP_REST_Response {
		wp_set_current_user( $user_id );
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		return rest_do_request( $request );
	}

	/**
	 * The IDs a collection carries.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return int[]
	 */
	private function ids( WP_REST_Response $response ): array {
		$this->assertSame( 200, $response->get_status() );
		return array_map( 'intval', wp_list_pluck( $response->get_data(), 'id' ) );
	}

	/** Haber publicado solo aquí no pone a nadie en la lista de cuentas del sitio. */
	public function test_an_account_that_only_publishes_here_is_not_listed() {
		$this->assertNotContains( $this->firma, $this->ids( $this->get( 0, '/wp/v2/users' ) ) );
		foreach ( array( '/wp/v2/users/', '/WP/V2/USERS/' ) as $base ) {
			$this->assertSame( 401, $this->get( 0, $base . $this->firma )->get_status(), $base );
		}

		$curioso = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->assertNotContains( $this->firma, $this->ids( $this->get( $curioso, '/wp/v2/users' ) ) );
		$this->assertSame( 403, $this->get( $curioso, '/wp/v2/users/' . $this->firma )->get_status() );
		$this->assertSame( 200, $this->get( $curioso, '/wp/v2/users/' . $curioso )->get_status(), 'la suya sí' );
	}

	/**
	 * Pedir solo a quienes publican aquí deja la condición vacía, y para
	 * WordPress una condición vacía es no tenerla: saldrían todas las cuentas.
	 */
	public function test_asking_only_for_our_authors_lists_nobody() {
		$this->assertSame( array(), $this->ids( $this->get( 0, '/wp/v2/users', array( 'has_published_posts' => array( 'prc_procedure' ) ) ) ) );
	}

	/** Quien firma entradas del sitio sigue saliendo: esa lista no es nuestra. */
	public function test_the_authors_of_the_site_are_still_listed() {
		$autor = (int) self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $autor ) );

		$this->assertContains( $autor, $this->ids( $this->get( 0, '/wp/v2/users' ) ) );
		$this->assertSame( 200, $this->get( 0, '/wp/v2/users/' . $autor )->get_status() );
	}

	/** El editor de bloques enseña quién firma: a quien gestiona no se le quita. */
	public function test_whoever_works_here_still_sees_the_accounts() {
		$otra = $this->manager( array( $this->area( 'Ámbito de al lado' ) ) );
		foreach ( array( $otra, $this->administrator() ) as $quien ) {
			$this->assertContains( $this->firma, $this->ids( $this->get( $quien, '/wp/v2/users' ) ) );
			$this->assertSame( 200, $this->get( $quien, '/wp/v2/users/' . $this->firma )->get_status() );
		}
	}

	/** La búsqueda de términos no enseña los nuestros, y sí los del sitio. */
	public function test_the_term_search_leaves_ours_out() {
		$categoria = (int) self::factory()->category->create( array( 'name' => 'Ámbito de las noticias' ) );
		$buscar    = array(
			'type'     => 'term',
			'search'   => 'Ámbito',
			'per_page' => 100,
		);

		$todo = $this->ids( $this->get( 0, '/wp/v2/search', $buscar ) );
		$this->assertContains( $categoria, $todo );
		$this->assertNotContains( $this->area, $todo );
		$this->assertSame( array(), $this->ids( $this->get( 0, '/wp/v2/search', $buscar + array( 'subtype' => 'prc_area' ) ) ) );
		$this->assertContains( $this->area, $this->ids( $this->get( $this->firma, '/wp/v2/search', $buscar ) ) );
	}

	/** La tarjeta de oEmbed la firma el sitio, no la cuenta; la de una entrada, su autoría. */
	public function test_the_oembed_card_does_not_name_the_account() {
		$tarjeta = $this->get( 0, '/oembed/1.0/embed', array( 'url' => home_url( '/?p=' . $this->pieza ) ) );
		$this->assertSame( 200, $tarjeta->get_status() );
		$this->assertSame( 'Convocatoria abierta', $tarjeta->get_data()['title'] );
		$this->assertSame( get_bloginfo( 'name' ), $tarjeta->get_data()['author_name'] );
		$this->assertSame( get_home_url(), $tarjeta->get_data()['author_url'] );

		$autor   = (int) self::factory()->user->create( array( 'display_name' => 'Firma de noticias' ) );
		$entrada = self::factory()->post->create( array( 'post_author' => $autor ) );
		$tarjeta = $this->get( 0, '/oembed/1.0/embed', array( 'url' => get_permalink( $entrada ) ) );
		$this->assertSame( 'Firma de noticias', $tarjeta->get_data()['author_name'] );
	}

	/** El mapa del sitio de usuarios tampoco: solo salen quienes firman lo del sitio. */
	public function test_publishing_here_puts_nobody_in_the_user_sitemap() {
		$autor = (int) self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $autor ) );

		$mapa = wp_list_pluck( ( new WP_Sitemaps_Users() )->get_url_list( 1 ), 'loc' );
		$this->assertContains( get_author_posts_url( $autor ), $mapa );
		$this->assertNotContains( get_author_posts_url( $this->firma ), $mapa );
	}

	/**
	 * El correo de una cuenta dice quién rellena el plan de trabajo de un
	 * centro (ADR-0056), y la REST lo cambiaría sin confirmar que el buzón es
	 * de quien lo pide: solo lo cambia por ella quien administra las cuentas.
	 */
	public function test_nobody_gives_themselves_another_email_through_the_rest() {
		$cuenta = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'propia@example.org',
			)
		);
		$cambia = static function ( int $quien, string $ruta, array $datos ): WP_REST_Response {
			wp_set_current_user( $quien );
			$request = new WP_REST_Request( 'PUT', $ruta );
			$request->set_body_params( $datos );
			return rest_do_request( $request );
		};

		foreach ( array( '/wp/v2/users/me', '/wp/v2/users/' . $cuenta ) as $ruta ) {
			$respuesta = $cambia( $cuenta, $ruta, array( 'email' => 'coordinacion@example.org' ) );
			$this->assertSame( 403, $respuesta->get_status(), $ruta );
			$this->assertSame( 'prc_rest_email_forbidden', $respuesta->get_data()['code'], $ruta );
		}
		$this->assertSame( 'propia@example.org', get_userdata( $cuenta )->user_email );

		// Lo demás de su ficha lo sigue cambiando, también si manda el correo que ya tiene.
		$respuesta = $cambia(
			$cuenta,
			'/wp/v2/users/me',
			array(
				'email'       => 'Propia@Example.org',
				'description' => 'Doy clase de música.',
			)
		);
		$this->assertSame( 200, $respuesta->get_status() );
		$this->assertSame( 'Doy clase de música.', get_userdata( $cuenta )->description );

		// Y quien administra las cuentas, que ya puede ponerle cualquiera desde el escritorio.
		$admin = $this->administrator();
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		$this->assertSame( 200, $cambia( $admin, '/wp/v2/users/' . $cuenta, array( 'email' => 'nueva@example.org' ) )->get_status() );
		$this->assertSame( 'nueva@example.org', get_userdata( $cuenta )->user_email );
	}

	/**
	 * El cierre del correo no dice de quién es una dirección: acertar o fallar
	 * la de otra cuenta recibe el mismo rechazo, el del núcleo.
	 */
	public function test_the_email_guard_does_not_tell_whose_an_address_is() {
		$ajena = (int) self::factory()->user->create(
			array(
				'role'       => 'author',
				'user_email' => 'ajena@example.org',
			)
		);
		// Con algo publicado, la cuenta es de las que la REST sí enseña.
		self::factory()->post->create( array( 'post_author' => $ajena ) );
		$curiosa = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$prueba  = static function ( int $quien, string $correo ) use ( $ajena ): string {
			wp_set_current_user( $quien );
			$request = new WP_REST_Request( 'PUT', '/wp/v2/users/' . $ajena );
			$request->set_body_params( array( 'email' => $correo ) );
			return (string) rest_do_request( $request )->get_data()['code'];
		};

		foreach ( array( $curiosa, 0 ) as $quien ) {
			$this->assertSame( $prueba( $quien, 'ajena@example.org' ), $prueba( $quien, 'no-es-esa@example.org' ), 'Con sesión o sin ella, la respuesta no distingue.' );
		}
		$this->assertSame( 'ajena@example.org', get_userdata( $ajena )->user_email );
	}

	/**
	 * La cuenta que WordPress enseña no es siempre la de la ruta: un `id` en
	 * la consulta le gana. Apuntar la ruta a una cuenta que sí se ve no enseña
	 * otra que solo ha publicado aquí.
	 */
	public function test_an_id_in_the_query_does_not_show_a_hidden_account() {
		$autor = (int) self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $autor ) );
		$curioso = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );

		foreach ( array( 0, $curioso ) as $quien ) {
			$data = $this->get( $quien, '/wp/v2/users/' . $autor, array( 'id' => $this->firma ) )->get_data();
			$this->assertSame( 'prc_rest_user_forbidden', $data['code'] ?? 'enseña la cuenta ' . ( $data['id'] ?? '?' ) );
		}
	}

	/**
	 * La cuenta que WordPress acaba cambiando no es siempre la de la ruta: un
	 * `id` mandado en el cuerpo o en la consulta le gana. Apuntar la ruta a
	 * otra cuenta no salta el cierre.
	 */
	public function test_an_id_sent_apart_from_the_route_does_not_get_around_the_email_guard() {
		// Una cuenta de las que la REST sí enseña: firma una entrada del sitio.
		$otra = (int) self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $otra ) );
		$yo = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'yo@example.org',
			)
		);

		foreach ( array( 'set_body_params', 'set_query_params' ) as $donde ) {
			wp_set_current_user( $yo );
			$request = new WP_REST_Request( 'PUT', '/wp/v2/users/' . $otra );
			$request->$donde(
				array(
					'id'    => $yo,
					'email' => 'de-otra-persona@example.org',
				)
			);
			$data = rest_do_request( $request )->get_data();
			$this->assertSame( 'prc_rest_email_forbidden', $data['code'] ?? 'cambiado', $donde );
			$this->assertSame( 'yo@example.org', get_userdata( $yo )->user_email, $donde );
		}
	}

	/** Lo que lo quita todo es el enganche de `register()`. */
	public function test_registering_is_what_hides_them() {
		remove_filter( 'rest_user_query', array( SiteRest::class, 'users' ) );
		$this->assertContains( $this->firma, $this->ids( $this->get( 0, '/wp/v2/users' ) ) );
		SiteRest::register();
		$this->assertNotContains( $this->firma, $this->ids( $this->get( 0, '/wp/v2/users' ) ) );
	}
}
