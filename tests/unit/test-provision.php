<?php
/**
 * Tests that provisioning leaves roles, vocabulary, pages and demo data in place.
 *
 * @package Prc
 */

use Prc\Access\CentreScope;
use Prc\Access\ProcedureAccess;
use Prc\Domain\PeopleSpec;
use Prc\Domain\ProcedureState;
use Prc\Meta\ApplicationMetaKeys;
use Prc\Meta\ProcedureMetaKeys;
use Prc\PostType\ApplicationPostType;
use Prc\PostType\ProcedurePostType;
use Prc\PublicFront\Applications;
use Prc\PublicFront\People;
use Prc\PublicFront\Plan;
use Prc\PublicFront\Shell;
use Prc\Taxonomy\ProcedureTaxonomies;

/**
 * Los cuatro guiones de `make provision`, corridos aquí en el mismo orden.
 *
 * Cada uno define sus funciones detrás de `function_exists` y se ejecuta al
 * final si `init` ya pasó, así que se pueden requerir una vez por test y el
 * entorno de cada test sale provisionado desde cero. Lo que se comprueba es
 * lo que promete la SDD: roles, el árbol de ámbitos, una página por pantalla,
 * las cuatro cuentas, un procedimiento en cada estado y una solicitud en cada
 * estado de revisión; y que repetirlo no duplica nada.
 */
class Test_Provision extends WP_UnitTestCase {

	use Prc_Fixtures;

	/**
	 * Run the four provisioning scripts, silenced.
	 */
	public function set_up() {
		parent::set_up();
		$this->app();
		$this->provision();
	}

	/**
	 * Run the four scripts in the Makefile order and return what they printed.
	 *
	 * @return string
	 */
	private function provision(): string {
		ob_start();
		try {
			foreach ( array( 'provision-roles', 'setup-vocabulary', 'setup-pages', 'seed-demo' ) as $script ) {
				require dirname( __DIR__, 2 ) . '/scripts/' . $script . '.php';
			}
		} finally {
			$salida = (string) ob_get_clean();
		}
		return $salida;
	}

	/**
	 * Los roles de centro, docente y gestión, con sus capacidades.
	 */
	public function test_roles_exist_with_their_capabilities() {
		$this->assertTrue( get_role( 'prc_manager' )->has_cap( 'prc_manage_procedures' ) );
		$this->assertTrue( get_role( 'prc_manager' )->has_cap( 'edit_prc_procedures' ), 'las del tipo las reparte el aplicativo en la misma pasada' );
		$this->assertTrue( get_role( 'prc_school_head' )->has_cap( 'prc_apply' ) );
		$this->assertTrue( get_role( 'prc_teacher' )->has_cap( 'prc_apply_as_teacher' ) );
		$this->assertTrue( get_role( 'prc_observer' )->has_cap( 'prc_view_applications' ) );
	}

	/**
	 * La cuenta de consulta tiene su zona y un procedimiento observable con
	 * solicitudes de sus centros: se ve funcionando en local (ADR-0043).
	 */
	public function test_the_observer_account_sees_its_zone() {
		$user = get_user_by( 'login', 'consulta' );
		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertNotSame( array(), ProcedureAccess::observer_zones( $user->ID ) );
		$this->assertTrue( ProcedureAccess::can_observe( $user->ID ) );

		$this->acting_as( $user->ID );
		$lista = \Prc\PublicFront\Observe::model( array() )['procedures'];
		$this->assertNotEmpty( $lista, 'hay al menos un procedimiento que consultar' );
		$this->assertGreaterThan( 0, $lista[0]['count'] );
	}

	/**
	 * El árbol de ámbitos —servicio → área— y los cursos.
	 */
	public function test_vocabulary_is_a_tree_of_areas_and_flat_courses() {
		$servicio = get_term_by( 'slug', 'ambito-1', ProcedureTaxonomies::AREA );
		$area     = get_term_by( 'slug', 'subambito-1a', ProcedureTaxonomies::AREA );
		$this->assertInstanceOf( WP_Term::class, $servicio );
		$this->assertInstanceOf( WP_Term::class, $area );
		$this->assertSame( 0, $servicio->parent );
		$this->assertSame( $servicio->term_id, $area->parent, 'el área cuelga de su servicio' );
		foreach ( array( 'ambito-1', 'subambito-1a', 'subambito-1b', 'subambito-1c', 'ambito-2', 'subambito-2a', 'subambito-2b' ) as $slug ) {
			$term = get_term_by( 'slug', $slug, ProcedureTaxonomies::AREA );
			$this->assertSame( $slug . '@example.org', get_term_meta( $term->term_id, ProcedureTaxonomies::EMAIL, true ) );
			$this->assertTrue( wp_attachment_is_image( (int) get_term_meta( $term->term_id, ProcedureTaxonomies::IMAGE_ID, true ) ) );
		}

		$this->assertInstanceOf( WP_Term::class, get_term_by( 'slug', '2026-2027', ProcedureTaxonomies::COURSE ) );
	}

	/**
	 * Una página por pantalla, con su shortcode, y la madre anotada.
	 */
	public function test_every_screen_has_its_page_with_its_shortcode() {
		foreach ( Shell::SLUGS as $seccion => $slug ) {
			$shortcode = Shell::SHORTCODES[ $seccion ] ?? '';
			if ( '' === $shortcode ) {
				continue;
			}
			$page = get_page_by_path( $slug );
			$this->assertInstanceOf( WP_Post::class, $page, $slug );
			$this->assertTrue( has_shortcode( $page->post_content, $shortcode ), "«{$slug}» lleva [{$shortcode}]" );
		}
		$this->assertSame( '', get_option( \Prc\App::PAGES_PARENT ), 'sin PRC_PAGES_PARENT las páginas van en la raíz' );
	}

	/**
	 * Las cuatro cuentas, con su ámbito o su centro.
	 */
	public function test_demo_accounts_have_their_scope() {
		foreach ( prc_demo_accounts() as $login => $account ) {
			$user = get_user_by( 'login', $login );
			$this->assertInstanceOf( WP_User::class, $user, $login );
			$this->assertSame( array( $account['role'] ), $user->roles, $login );
			$this->assertSame( array() !== $account['areas'], ProcedureAccess::can_manage_procedures( $user->ID ), $login );
			$this->assertSame( $account['centre'], CentreScope::belongs_to( $user->ID ), $login );
		}

		// El docente es de un centro, y no por eso solicita por él (ADR-0037).
		$profesor = (int) get_user_by( 'login', 'profesor' )->ID;
		$this->assertSame( '90000001', CentreScope::belongs_to( $profesor ) );
		$this->assertSame( array(), CentreScope::codes_for( $profesor ) );
	}

	/**
	 * Un procedimiento en cada estado derivado, con preguntas de los cuatro tipos.
	 */
	public function test_procedures_cover_every_state_and_question_type() {
		$estados = array();
		$tipos   = array();
		foreach ( prc_demo_procedures() as $procedure ) {
			$post = get_page_by_path( $procedure['slug'], OBJECT, ProcedurePostType::POST_TYPE );
			$this->assertInstanceOf( WP_Post::class, $post, $procedure['slug'] );
			$estados[] = ProcedureState::of_post( $post->ID );
			$this->assertNotEmpty( wp_get_object_terms( $post->ID, ProcedureTaxonomies::COURSE ), 'lleva curso' );
			foreach ( (array) get_post_meta( $post->ID, ProcedureMetaKeys::QUESTIONS, true ) as $pregunta ) {
				$tipos[] = $pregunta['type'];
			}
		}
		sort( $estados );
		$esperados = array_keys( ProcedureMetaKeys::states() );
		sort( $esperados );
		$this->assertSame( array(), array_diff( $esperados, $estados ), 'hay al menos un procedimiento por estado derivado' );

		$this->assertSame( array(), array_diff( array( 'text', 'single', 'multiple', 'yesno' ), $tipos ), 'hay preguntas de los cuatro tipos' );
	}

	/**
	 * Una red de ejemplo en sus dos cursos: la del anterior, cerrada y con el
	 * plan de trabajo en marcha; la de este, con la inscripción abierta.
	 */
	public function test_the_demo_network_is_closed_last_course_and_open_this_one() {
		$este     = prc_demo_course( ProcedureState::today() );
		$anterior = ( (int) $este - 1 ) . '-' . (int) $este;
		$redes    = array(
			'red-de-centros-de-ejemplo-curso-anterior' => array( ProcedureMetaKeys::STATE_CLOSED, $anterior ),
			'red-de-centros-de-ejemplo'                => array( ProcedureMetaKeys::STATE_OPEN, $este ),
		);
		$ids      = array();
		foreach ( $redes as $slug => list( $estado, $curso ) ) {
			$post = get_page_by_path( $slug, OBJECT, ProcedurePostType::POST_TYPE );
			$this->assertInstanceOf( WP_Post::class, $post, $slug );
			$ids[] = (int) $post->ID;
			$this->assertSame( $estado, ProcedureState::of_post( $post->ID ), $slug );
			$this->assertSame( array( $curso ), wp_get_object_terms( $post->ID, ProcedureTaxonomies::COURSE, array( 'fields' => 'slugs' ) ), $slug );
			$this->assertStringContainsString( $curso, $post->post_title, $slug );
			$this->assertTrue( Plan::spec( $post->ID )['enabled'], $slug );
			$this->assertNotSame( array(), PeopleSpec::plan_roles( People::spec( $post->ID ) ), $slug );
			$this->assertNotSame( array(), Plan::groups( $post->ID ), 'Cada acción del plan va en un eje.' );
		}
		list( $cerrada, $abierta ) = $ids;

		// El curso pasado ya se está trabajando: la persona docente coordina
		// un eje en un centro, entra por la lista y encuentra acciones.
		$profesor = (int) get_user_by( 'login', 'profesor' )->ID;
		$suyos    = array_values(
			array_filter(
				Plan::by_list( $profesor ),
				static function ( int $id ) use ( $cerrada ): bool {
					return (int) wp_get_post_parent_id( $id ) === $cerrada;
				}
			)
		);
		$this->assertCount( 1, $suyos );
		$this->assertTrue( user_can( $profesor, ProcedureAccess::CAP_EDIT_PLAN, $suyos[0] ) );
		$this->assertCount( 2, Plan::items( $suyos[0] ) );

		// Repetir la provisión no repite las acciones.
		$this->provision();
		$this->assertCount( 2, Plan::items( $suyos[0] ) );

		// La de este curso está por solicitar para el primer centro.
		$this->assertNull( Applications::find( $abierta, '90000001' ) );
	}

	/**
	 * Si la lista de participantes de una solicitud no se guarda, la provisión
	 * se cae: no termina en verde con una cuenta que no entra a su plan.
	 */
	public function test_provisioning_stops_when_a_list_of_people_is_not_saved() {
		delete_post_meta_by_key( ApplicationMetaKeys::PEOPLE );
		add_filter(
			'update_post_metadata',
			static function ( $check, $id, $key ) {
				return ApplicationMetaKeys::PEOPLE === $key ? false : $check;
			},
			10,
			3
		);

		$this->expectException( RuntimeException::class );
		$this->provision();
	}

	/**
	 * Una solicitud en cada estado de revisión, cada una del centro de quien la presenta.
	 */
	public function test_applications_cover_every_review_state() {
		$solicitudes = get_posts(
			array(
				'post_type'   => ApplicationPostType::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
			)
		);
		$estados     = array();
		$docente     = false;
		foreach ( $solicitudes as $solicitud ) {
			if ( ApplicationMetaKeys::TYPE_TEACHER === get_post_meta( $solicitud->ID, ApplicationMetaKeys::APPLICANT_TYPE, true ) ) {
				$this->assertSame( 'profesor', get_userdata( (int) $solicitud->post_author )->user_login );
				$this->assertSame( '', get_post_meta( $solicitud->ID, ApplicationMetaKeys::CENTRE_CODE, true ) );
				$docente = true;
				continue;
			}
			$estados[] = get_post_meta( $solicitud->ID, ApplicationMetaKeys::REVIEW_STATE, true );
			$this->assertSame(
				CentreScope::code_for( (int) $solicitud->post_author ),
				get_post_meta( $solicitud->ID, ApplicationMetaKeys::CENTRE_CODE, true ),
				'la solicitud es del centro de quien la presenta'
			);
			$this->assertSame( ProcedurePostType::POST_TYPE, get_post_type( $solicitud->post_parent ), 'cuelga de su procedimiento' );
		}
		$esperados = array_keys( ApplicationMetaKeys::review_states() );
		sort( $esperados );
		$estados = array_values( array_unique( $estados ) );
		sort( $estados );
		$this->assertSame( $esperados, $estados );
		$this->assertTrue( $docente, 'hay una solicitud individual de ejemplo para profesorado' );
	}

	/**
	 * Repetir la provisión no duplica nada: ni páginas, ni términos, ni cuentas,
	 * ni procedimientos, ni solicitudes.
	 */
	public function test_provisioning_twice_creates_nothing_new() {
		$cuenta = static function (): array {
			$posts = static function ( string $tipo ): int {
				return count(
					get_posts(
						array(
							'post_type'   => $tipo,
							'post_status' => 'any',
							'numberposts' => -1,
						)
					)
				);
			};
			return array(
				'pages'        => $posts( 'page' ),
				'areas'        => wp_count_terms(
					array(
						'taxonomy'   => ProcedureTaxonomies::AREA,
						'hide_empty' => false,
					)
				),
				'users'        => count_users()['total_users'],
				'procedures'   => $posts( ProcedurePostType::POST_TYPE ),
				'applications' => $posts( ApplicationPostType::POST_TYPE ),
				'demo_images'  => count(
					get_posts(
						array(
							'post_type'   => 'attachment',
							'post_status' => 'inherit',
							'numberposts' => -1,
							'meta_key'    => '_prc_demo_scope_image', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- el test cuenta el adjunto único de demostración.
							'meta_value'  => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						)
					)
				),
			);
		};

		$antes = $cuenta();
		$this->provision();

		$this->assertSame( $antes, $cuenta() );
	}
}
