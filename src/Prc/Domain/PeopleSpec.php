<?php
/**
 * Pure handling of what a procedure asks about the people of an application.
 *
 * @package Prc
 */

namespace Prc\Domain;

use Prc\Meta\ApplicationMetaKeys;
use Prc\Meta\ProcedureMetaKeys;

/**
 * La especificación de la lista de personas de un procedimiento (ADR-0041).
 *
 * Pura: ni una llamada a WordPress. Se guarda en la meta `prc_people_spec`
 * del procedimiento con esta forma:
 *
 * ```
 * { enabled: true,
 *   roles:  [ { key: 'r1', label: 'Coordinación', needs_group: false, fills_plan: true },
 *             { key: 'r2', label: 'Participante', needs_group: true, fills_plan: false } ],
 *   role_seq: 2,
 *   groups: [ { key: 'g1', label: 'Eje 1' } ], group_seq: 1,
 *   min: 1, max: 20, unique_per_group: false, multi_role: false,
 *   opens_at: '2026-11-01', closes_at: '2026-11-30', admitted_only: false }
 * ```
 *
 * Las claves de papeles y grupos las genera el aplicativo y salen de un
 * contador que nunca baja, como las preguntas (ADR-0040): renombrar no
 * descoloca a nadie y uno nuevo no hereda las personas de uno borrado.
 *
 * `fills_plan` dice que las personas con ese papel rellenan el plan de
 * trabajo de su centro con su propia cuenta (ADR-0056): quién es cada una lo
 * decide {@see \Prc\Access\ProcedureAccess::fills_plan()} por su correo.
 */
final class PeopleSpec {

	/** Most roles a procedure may define. */
	public const MAX_ROLES = 10;

	/** Most groups a procedure may define. */
	public const MAX_GROUPS = 20;

	/** Most people one application may list. */
	public const MAX_PEOPLE = 200;

	/**
	 * The marker that says, in the workshop text, that a role needs a group.
	 */
	public const GROUP_MARK = 'grupo';

	/**
	 * A stored or typed specification, normalised.
	 *
	 * @param mixed $raw Stored value.
	 * @return array{enabled:bool, roles:array<int, array{key:string, label:string, needs_group:bool, fills_plan:bool}>, role_seq:int, groups:array<int, array{key:string, label:string}>, group_seq:int, min:int, max:int, unique_per_group:bool, multi_role:bool, opens_at:string, closes_at:string, admitted_only:bool}
	 */
	public static function sanitize( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$roles  = self::keyed( $raw['roles'] ?? array(), 'r', (int) ( $raw['role_seq'] ?? 0 ), self::MAX_ROLES );
		$groups = self::keyed( $raw['groups'] ?? array(), 'g', (int) ( $raw['group_seq'] ?? 0 ), self::MAX_GROUPS );
		$max    = self::number( $raw['max'] ?? null );
		$min    = self::number( $raw['min'] ?? null );
		return array(
			'enabled'          => ! empty( $raw['enabled'] ),
			'roles'            => array_map(
				static function ( array $role ): array {
					return array(
						'key'         => $role['key'],
						'label'       => $role['label'],
						'needs_group' => ! empty( $role['needs_group'] ),
						'fills_plan'  => ! empty( $role['fills_plan'] ),
					);
				},
				$roles['items']
			),
			'role_seq'         => $roles['seq'],
			'groups'           => array_map(
				static function ( array $group ): array {
					return array(
						'key'   => $group['key'],
						'label' => $group['label'],
					);
				},
				$groups['items']
			),
			'group_seq'        => $groups['seq'],
			'min'              => null === $min ? 0 : max( 0, min( $min, self::MAX_PEOPLE ) ),
			'max'              => null === $max || $max <= 0 ? self::MAX_PEOPLE : min( $max, self::MAX_PEOPLE ),
			'unique_per_group' => ! empty( $raw['unique_per_group'] ),
			'multi_role'       => ! empty( $raw['multi_role'] ),
			'opens_at'         => self::date( $raw['opens_at'] ?? '' ),
			'closes_at'        => self::date( $raw['closes_at'] ?? '' ),
			'admitted_only'    => ! empty( $raw['admitted_only'] ),
		);
	}

	/**
	 * Normalise a list of `{key, label}` items and key the new ones.
	 *
	 * Un elemento sin rótulo o repetido se cae; uno sin clave válida recibe
	 * la siguiente al contador, que se devuelve actualizado.
	 *
	 * @param mixed  $raw    List of items.
	 * @param string $prefix Key prefix.
	 * @param int    $seq    Highest number given so far.
	 * @param int    $max    How many fit.
	 * @return array{items:array<int, array<string, mixed>>, seq:int}
	 */
	private static function keyed( $raw, string $prefix, int $seq, int $max ): array {
		$items = array();
		$mayor = max( 0, $seq );
		foreach ( is_array( $raw ) ? $raw : array() as $item ) {
			$item  = is_array( $item ) ? $item : array( 'label' => $item );
			$label = is_scalar( $item['label'] ?? null ) ? trim( (string) $item['label'] ) : '';
			$key   = is_scalar( $item['key'] ?? null ) ? strtolower( trim( (string) $item['key'] ) ) : '';
			if ( '' === $label || in_array( $label, array_column( $items, 'label' ), true ) || count( $items ) >= $max ) {
				continue;
			}
			$key     = preg_match( '/^' . $prefix . '[1-9]\d{0,3}$/', $key ) && ! in_array( $key, array_column( $items, 'key' ), true ) ? $key : '';
			$mayor   = max( $mayor, (int) substr( $key, 1 ) );
			$items[] = array(
				'key'         => $key,
				'label'       => $label,
				'needs_group' => ! empty( $item['needs_group'] ),
				'fills_plan'  => ! empty( $item['fills_plan'] ),
			);
		}
		foreach ( $items as $i => $item ) {
			if ( '' === $item['key'] ) {
				++$mayor;
				$items[ $i ]['key'] = $prefix . $mayor;
			}
		}
		return array(
			'items' => $items,
			'seq'   => $mayor,
		);
	}

	/**
	 * What the «Personas» panel of the workshop sent, as a specification.
	 *
	 * Los papeles y los grupos llegan como texto, uno por línea; un papel que
	 * termina en «| grupo» exige grupo. La clave de cada línea se deduce de lo
	 * que había, como las filas de una rejilla
	 * ({@see QuestionGrid::match_rows()}): una línea igual es esa; una
	 * cambiada en su mismo sitio es la misma renombrada.
	 *
	 * Qué papeles rellenan el plan de trabajo llega aparte, en `plan`, por el
	 * número de su línea. No es una marca del texto a propósito: da un permiso,
	 * y un rótulo que acabase en «| plan» lo daría sin que nadie lo marcase.
	 *
	 * @param array<string, mixed> $raw      `enabled`, `roles`, `groups`, `plan`, `min`, `max`, `unique_per_group`, `multi_role`, `opens_at`, `closes_at`, `admitted_only`.
	 * @param array<string, mixed> $previous The stored specification.
	 * @return array{spec:array<string, mixed>, error:string} Error empty when it can be stored.
	 */
	public static function from_input( array $raw, array $previous ): array {
		// El texto de papeles va sin recortar: una fila en blanco al principio
		// es un papel que se quita, y las casillas van por el número de línea.
		$previous = self::sanitize( $previous );
		$roles    = self::typed_roles( self::text( $raw, 'roles', '' ), $previous['roles'], (array) ( $raw['plan'] ?? array() ) );
		$groups   = QuestionGrid::match_rows( self::text( $raw, 'groups' ), $previous['groups'] );
		$min      = self::text( $raw, 'min' );
		$max      = self::text( $raw, 'max' );
		$spec     = self::sanitize(
			array(
				'enabled'          => ! empty( $raw['enabled'] ),
				'roles'            => $roles,
				'role_seq'         => $previous['role_seq'],
				'groups'           => $groups,
				'group_seq'        => $previous['group_seq'],
				'min'              => $min,
				'max'              => $max,
				'unique_per_group' => ! empty( $raw['unique_per_group'] ),
				'multi_role'       => ! empty( $raw['multi_role'] ),
				'opens_at'         => self::text( $raw, 'opens_at' ),
				'closes_at'        => self::text( $raw, 'closes_at' ),
				'admitted_only'    => ! empty( $raw['admitted_only'] ),
			)
		);
		$error    = self::input_error( $raw, $spec, count( $roles ), count( $groups ) );
		// Apagada se valida igual: al volver a encenderla, lo guardado tiene
		// que servir tal cual. Solo se le perdona no tener papeles.
		return array(
			'spec'  => $spec,
			'error' => $error,
		);
	}

	/**
	 * The roles typed in the workshop, matched to the ones there were.
	 *
	 * @param string                           $text     One role per line.
	 * @param array<int, array<string, mixed>> $previous Stored roles.
	 * @param array<int, mixed>                $plan     Line number => whether that role fills the work plan.
	 * @return array<int, array{key:string, label:string, needs_group:bool, fills_plan:bool}>
	 */
	private static function typed_roles( string $text, array $previous, array $plan ): array {
		$marcas = array();
		$lineas = array();
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $text ) as $n => $linea ) {
			list( $rotulo, $grupo ) = self::split_role( (string) $linea );
			$lineas[]               = $rotulo;
			$marcas[]               = array(
				'needs_group' => $grupo,
				'fills_plan'  => ! empty( $plan[ $n ] ),
			);
		}
		$out = array();
		// match_rows() devuelve una fila por línea no vacía y en su orden:
		// las marcas, sin las de las líneas en blanco, se emparejan por
		// posición, no buscando el rótulo.
		$marcas = array_values( array_intersect_key( $marcas, array_filter( $lineas, 'strlen' ) ) );
		foreach ( QuestionGrid::match_rows( implode( "\n", $lineas ), $previous ) as $i => $role ) {
			$out[] = $role + $marcas[ $i ];
		}
		return $out;
	}

	/**
	 * One line of the roles text: its label and whether it needs a group.
	 *
	 * @param string $linea One line, maybe ending in «| grupo».
	 * @return array{0:string, 1:bool}
	 */
	private static function split_role( string $linea ): array {
		// La marca es el último trozo, y solo detrás de una barra: un papel
		// que se llame «grupo» es un papel.
		preg_match( '/^(.*?)(\|\s*' . self::GROUP_MARK . '\s*)?$/is', $linea, $m );
		// Sin trozos vacíos: «Coordinación |» o «A ||» se quedan en su
		// rótulo, y una línea que solo lleva barras no es un papel.
		return array( implode( ' | ', array_filter( array_map( 'trim', explode( '|', $m[1] ) ), 'strlen' ) ), isset( $m[2] ) );
	}

	/**
	 * The roles text as the workshop paints it: one row per role, with its
	 * «Exige grupo» checkbox.
	 *
	 * Las líneas en blanco del medio se quedan como filas vacías: un papel
	 * quitado en un envío rechazado sigue ocupando su sitio, y lo que se
	 * reenvía empareja cada papel con su clave por la misma posición
	 * ({@see QuestionGrid::match_rows()}). Solo sobran las del final.
	 *
	 * @param string $text One role per line, «| grupo» behind the ones that need a group.
	 * @return array<int, array{label:string, needs_group:bool}>
	 */
	public static function role_lines( string $text ): array {
		$out = array();
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $text ) as $linea ) {
			list( $rotulo, $marca ) = self::split_role( (string) $linea );
			$out[]                  = array(
				'label'       => $rotulo,
				'needs_group' => '' !== $rotulo && $marca,
			);
		}
		$ultima = end( $out );
		while ( false !== $ultima && '' === $ultima['label'] ) {
			array_pop( $out );
			$ultima = end( $out );
		}
		return $out;
	}

	/**
	 * Why the coordination would be asked twice: in «Datos» and in the list.
	 *
	 * Con la lista recogiendo la coordinación ({@see collects_coordination()}),
	 * el formulario ya no la pide; pedirla también en «Datos» es configurarla
	 * dos veces. Se rechaza lo que trae el choque nuevo: un procedimiento que
	 * ya tenía las dos cosas se sigue guardando.
	 *
	 * @param array<string, mixed> $before       Specification stored.
	 * @param array<string, mixed> $after        Specification to store.
	 * @param int                  $count_before Coordinators «Datos» asks for now.
	 * @param int                  $count_after  Coordinators «Datos» would ask for.
	 * @return string Empty when there is no new clash.
	 */
	public static function coordination_clash( array $before, array $after, int $count_before, int $count_after ): string {
		$ya_estaba = $count_before > 0 && self::collects_coordination( $before, $count_before );
		if ( $ya_estaba || $count_after <= 0 || ! self::collects_coordination( $after, $count_after ) ) {
			return '';
		}
		return $count_after !== $count_before
			? 'La coordinación ya se da de alta en la lista de la pestaña «Participantes»: deje aquí «No se piden». No se ha guardado nada.'
			: 'En «Datos» se piden personas coordinadoras: para recogerlas en esta lista, deje antes «No se piden» en «Datos». No se ha guardado nada.';
	}

	/**
	 * Why a typed specification cannot be stored, in words.
	 *
	 * @param array<string, mixed> $raw    What was typed.
	 * @param array<string, mixed> $spec   The normalised specification.
	 * @param int                  $roles  How many roles were typed.
	 * @param int                  $groups How many groups were typed.
	 * @return string Empty when it can.
	 */
	private static function input_error( array $raw, array $spec, int $roles, int $groups ): string {
		$fechas = array( self::text( $raw, 'opens_at' ), self::text( $raw, 'closes_at' ) );
		$checks = array(
			'Caben como mucho ' . self::MAX_ROLES . ' papeles.' => $roles > self::MAX_ROLES,
			'Caben como mucho ' . self::MAX_GROUPS . ' grupos.' => $groups > self::MAX_GROUPS,
			'Escriba al menos un papel, uno por línea.' => $spec['enabled'] && array() === $spec['roles'],
			'Un papel exige grupo, pero no hay grupos: escriba los grupos o quite «| grupo».' => array() === $spec['groups'] && in_array( true, array_column( $spec['roles'], 'needs_group' ), true ),
			'El mínimo y el máximo de participantes tienen que ser números enteros, sin decimales.' => ! self::is_count( self::text( $raw, 'min' ) ) || ! self::is_count( self::text( $raw, 'max' ) ),
			'El máximo de participantes no puede pasar de ' . self::MAX_PEOPLE . '.' => (int) self::text( $raw, 'max' ) > self::MAX_PEOPLE,
			'El mínimo de participantes no puede ser mayor que el máximo.' => $spec['min'] > $spec['max'],
			'Las fechas de la lista de participantes tienen que ser días que existen.' => ( '' !== $fechas[0] && '' === $spec['opens_at'] ) || ( '' !== $fechas[1] && '' === $spec['closes_at'] ),
			'La lista de participantes no puede cerrarse antes de abrirse.' => '' !== $spec['opens_at'] && '' !== $spec['closes_at'] && $spec['closes_at'] < $spec['opens_at'],
		);
		foreach ( $checks as $texto => $falla ) {
			if ( $falla ) {
				return $texto;
			}
		}
		return '';
	}

	/**
	 * Why a new specification would leave people without their role or group.
	 *
	 * Quitar un papel o un grupo que alguna solicitud usa se rechaza: las
	 * personas dadas de alta con él se quedarían sin rótulo. Renombrarlo sí
	 * se puede, porque la clave no cambia. Tampoco se puede pedir una sola
	 * persona por papel y grupo si alguna solicitud ya tiene dos: esas filas
	 * ya no se podrían cambiar.
	 *
	 * @param array<string, mixed>               $before The stored specification.
	 * @param array<string, mixed>               $after  The new one.
	 * @param array<string, array<string, bool>> $used   `roles` and `groups`: key => true; `shared`: «role|group» => true.
	 * @return string Empty when nothing used goes away.
	 */
	public static function refusal( array $before, array $after, array $used ): string {
		if ( ! empty( $after['unique_per_group'] ) && empty( $before['unique_per_group'] ) && ! empty( $used['shared'] ) ) {
			return 'Alguna solicitud ya tiene más de una persona con el mismo papel en el mismo grupo: no se puede pedir una sola por papel y grupo hasta que cada centro lo corrija. No se ha guardado nada.';
		}
		foreach ( array(
			'roles'  => 'El papel',
			'groups' => 'El grupo',
		) as $lista => $nombre ) {
			$quedan = array_column( (array) ( $after[ $lista ] ?? array() ), 'key' );
			foreach ( (array) ( $before[ $lista ] ?? array() ) as $item ) {
				if ( ! in_array( $item['key'], $quedan, true ) && ! empty( $used[ $lista ][ $item['key'] ] ) ) {
					return $nombre . ' «' . $item['label'] . '» tiene personas dadas de alta en alguna solicitud: no se puede quitar. Puede cambiarle el nombre. No se ha guardado nada.';
				}
			}
		}
		return '';
	}

	/**
	 * The roles as the workshop writes them: one per line, «| grupo» behind.
	 *
	 * @param array<string, mixed> $spec Specification.
	 * @return string
	 */
	public static function roles_text( array $spec ): string {
		$lineas = array();
		foreach ( (array) ( $spec['roles'] ?? array() ) as $role ) {
			$lineas[] = (string) $role['label'] . ( ! empty( $role['needs_group'] ) ? ' | ' . self::GROUP_MARK : '' );
		}
		return implode( "\n", $lineas );
	}

	/**
	 * The keys of the roles whose people fill the work plan.
	 *
	 * Con la lista apagada, ninguno: el centro ya no la puede corregir, y un
	 * permiso que nadie puede retirar no se da.
	 *
	 * @param mixed $spec Specification.
	 * @return string[]
	 */
	public static function plan_roles( $spec ): array {
		$spec = self::sanitize( $spec );
		return $spec['enabled'] ? array_keys( array_filter( array_column( $spec['roles'], 'fills_plan', 'key' ) ) ) : array();
	}

	/**
	 * The groups as the workshop writes them: one per line.
	 *
	 * @param array<string, mixed> $spec Specification.
	 * @return string
	 */
	public static function groups_text( array $spec ): string {
		return implode( "\n", array_column( (array) ( $spec['groups'] ?? array() ), 'label' ) );
	}

	/**
	 * Label of one role or group, by key.
	 *
	 * @param array<string, mixed> $spec Specification.
	 * @param string               $which `roles` or `groups`.
	 * @param string               $key  Key.
	 * @return string Empty when the key is not there.
	 */
	public static function label( array $spec, string $which, string $key ): string {
		foreach ( (array) ( $spec[ $which ] ?? array() ) as $item ) {
			if ( $key === (string) $item['key'] ) {
				return (string) $item['label'];
			}
		}
		return '';
	}

	/**
	 * Whether the list can take over the coordination the form used to ask for.
	 *
	 * Los papeles son texto libre y la lista no tiene un mínimo por papel: la
	 * lista recoge la coordinación solo si **todos** sus papeles la nombran y
	 * su mínimo cubre las personas coordinadoras que se piden. Así no se
	 * completa con quien no coordina. Si no, la coordinación se sigue pidiendo
	 * en el formulario, y no se pierde un dato que era obligatorio.
	 *
	 * @param array<string, mixed> $spec   Specification.
	 * @param int                  $wanted How many coordinators the procedure asks for.
	 * @return bool
	 */
	public static function collects_coordination( array $spec, int $wanted ): bool {
		$spec = self::sanitize( $spec );
		if ( true !== $spec['enabled'] || (int) $spec['min'] < max( 1, $wanted ) || array() === (array) $spec['roles'] ) {
			return false;
		}
		$papeles = array_column( (array) $spec['roles'], 'label' );
		return count( $papeles ) === count( array_filter( $papeles, array( self::class, 'names_coordination' ) ) );
	}

	/**
	 * Whether a role label means coordination: it says «coordina».
	 *
	 * @param string $label Role label.
	 * @return bool
	 */
	public static function names_coordination( string $label ): bool {
		return false !== strpos( strtolower( $label ), 'coordina' );
	}

	/**
	 * Why the list of an application cannot be written now, in words.
	 *
	 * Primero lo que la cierra siempre —apagada, profesorado, histórico,
	 * excluida, «solo admitidas»— y después la ventana. Con fechas propias,
	 * la ventana es esa, día de apertura y de cierre incluidos, aunque el
	 * plazo de solicitud esté cerrado: es lo que hoy obliga a reabrir. Sin
	 * fechas, es la de la solicitud: mientras el centro pueda editarla.
	 *
	 * @param array<string, mixed> $spec Specification.
	 * @param array<string, mixed> $ctx  `today` (Y-m-d), `archived`, `teacher`, `review` (review state), `state` (procedure state).
	 * @return string Empty when it can be written.
	 */
	public static function why_closed( array $spec, array $ctx ): string {
		$spec   = self::sanitize( $spec );
		$review = (string) ( $ctx['review'] ?? '' );
		$checks = array(
			'Este procedimiento no pide una lista de participantes.' => ! $spec['enabled'] || ! empty( $ctx['teacher'] ),
			'El procedimiento está marcado como histórico: la lista de participantes ya no se cambia.' => ! empty( $ctx['archived'] ),
			'La solicitud está excluida: su lista de participantes ya no se cambia.' => ApplicationMetaKeys::REVIEW_EXCLUDED === $review,
			'La lista de participantes se gestiona cuando la solicitud esté admitida, y todavía no lo está.' => $spec['admitted_only'] && ApplicationMetaKeys::REVIEW_ADMITTED !== $review,
		);
		foreach ( $checks as $texto => $cierra ) {
			if ( $cierra ) {
				return $texto;
			}
		}
		return self::window( $spec, (string) ( $ctx['today'] ?? '' ), (string) ( $ctx['state'] ?? '' ), $review, ! empty( $ctx['late'] ) );
	}

	/**
	 * Whether the window of the list is open today, and why not.
	 *
	 * @param array<string, mixed> $spec   Normalised specification.
	 * @param string               $today  Y-m-d.
	 * @param string               $state  Procedure state.
	 * @param string               $review Review state.
	 * @param bool                 $late   Whether the application has a live extension.
	 * @return string Empty when open.
	 */
	private static function window( array $spec, string $today, string $state, string $review, bool $late = false ): string {
		$abre   = (string) $spec['opens_at'];
		$cierra = (string) $spec['closes_at'];
		if ( '' === $abre && '' === $cierra ) {
			return self::application_editable( $state, $review, $late )
				? ''
				: 'La lista de participantes sigue el plazo de la solicitud, y no está abierto para la suya.';
		}
		if ( '' !== $abre && $today < $abre ) {
			return 'La lista de participantes se abre el ' . self::day( $abre ) . '.';
		}
		if ( '' !== $cierra && $today > $cierra ) {
			return 'El plazo de la lista de participantes terminó el ' . self::day( $cierra ) . '.';
		}
		return '';
	}

	/**
	 * The last day the list can be changed, to say it before it is too late.
	 *
	 * Con fechas propias, su último día; sin ninguna, el cierre del plazo de
	 * solicitud, que es la ventana que sigue. Una ventana con apertura y sin
	 * cierre no tiene último día que decir, y uno que ya ha pasado tampoco:
	 * en subsanación o con prórroga la ventana es otra, y la dice el motivo
	 * de {@see why_closed()}.
	 *
	 * @param array<string, mixed> $spec      Specification.
	 * @param string               $closes_at Last day of the application window, Y-m-d.
	 * @param string               $today     Today, Y-m-d.
	 * @return string Y-m-d, or empty.
	 */
	public static function until( array $spec, string $closes_at, string $today ): string {
		$spec = self::sanitize( $spec );
		if ( true !== $spec['enabled'] ) {
			return '';
		}
		$propia = '' !== (string) $spec['opens_at'] || '' !== (string) $spec['closes_at'];
		$ultimo = $propia ? (string) $spec['closes_at'] : self::date( $closes_at );
		return '' !== $ultimo && $ultimo >= $today ? $ultimo : '';
	}

	/**
	 * Whether the school may edit its application in this state: the rule of
	 * the application screen (ADR-0020).
	 *
	 * Sin fechas propias, la lista sigue la ventana de la solicitud, y con
	 * ella su prórroga (ADR-0044): la regla es la de
	 * {@see ProcedureState::application_window()}.
	 *
	 * @param string $state  Procedure state.
	 * @param string $review Review state.
	 * @param bool   $late   Whether the application has a live extension.
	 * @return bool
	 */
	public static function application_editable( string $state, string $review, bool $late = false ): bool {
		return '' === ProcedureState::application_window( $state, $review, false, $late );
	}

	/**
	 * A Y-m-d day as d-m-Y.
	 *
	 * @param string $ymd Day.
	 * @return string
	 */
	private static function day( string $ymd ): string {
		return implode( '-', array_reverse( explode( '-', $ymd ) ) );
	}

	/**
	 * A valid calendar day, or ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function date( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return ProcedureInput::is_valid_date( $value ) ? $value : '';
	}

	/**
	 * A whole number, or null.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	private static function number( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_scalar( $value ) ? ProcedureQuestions::integer( (string) $value ) : null;
	}

	/**
	 * Whether a typed count is empty or a whole number from zero.
	 *
	 * @param string $value Typed value.
	 * @return bool
	 */
	private static function is_count( string $value ): bool {
		$n = ProcedureQuestions::integer( $value );
		return '' === $value || ( null !== $n && $n >= 0 );
	}

	/**
	 * One typed field, as trimmed text.
	 *
	 * @param array<string, mixed> $raw   Raw fields.
	 * @param string               $key   Field.
	 * @param string               $chars What to trim: nothing for a text whose line numbers matter.
	 * @return string
	 */
	private static function text( array $raw, string $key, string $chars = " \n\r\t\v\0" ): string {
		$value = $raw[ $key ] ?? '';
		return is_scalar( $value ) ? trim( (string) $value, $chars ) : '';
	}
}
