<?php
/**
 * Verdict of Plugin Check.
 *
 * Usage (host):
 *   php scripts/check-plugin-report.php <status> <report>
 *
 * `wp plugin check` exits 0 even with errors or warnings, so the report
 * decides; wp-env, Docker or WP-CLI fail with another status, and that status
 * wins over the report.
 *
 * The report is `wp plugin check --format=ctrf`. Plugin Check 2.2.0 emits, in
 * this order:
 * - no findings: one line from WP_CLI::success(), whose prefix is WP-CLI's
 *   fixed `Success: ` and whose message is translatable, so only the prefix is
 *   read;
 * - findings: a CTRF document with `reportFormat`, `generatedBy`,
 *   `results.tool.name`, `results.summary` counters and one entry per finding
 *   in `results.tests`, each with a `rawStatus` of ERROR or WARNING;
 * - a failure: the error goes to stderr and the exit status is not 0.
 *
 * Exit codes: 0 no errors or warnings, 1 findings or a failed command, 2 the
 * report cannot be understood.
 *
 * @package Prc
 */

$status = $argv[1] ?? '';
$report = $argv[2] ?? '';

// CLI script: its output is plain text to a terminal, not HTML, and there is
// no WordPress or WP_Filesystem where it runs.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions

$fail = static function ( string $message, int $code ): never {
	fwrite( STDERR, $message . "\n" );
	exit( $code );
};

if ( ! ctype_digit( $status ) ) {
	$fail( "Plugin Check: el estado del comando no es un número ({$status}).", 1 );
}
if ( 0 !== (int) $status ) {
	$fail( "Plugin Check: wp-env o WP-CLI fallaron (código {$status}).", 1 );
}
if ( '' === $report || ! is_file( $report ) || ! is_readable( $report ) ) {
	$fail( "Plugin Check: no se puede leer el informe ({$report}).", 1 );
}
$text = file_get_contents( $report );
if ( false === $text ) {
	$fail( "Plugin Check: no se puede leer el informe ({$report}).", 1 );
}

// Accept ANSI color escapes from WP-CLI.
$text = (string) preg_replace( '/\x1b\[[0-9;]*[mK]/', '', $text );
if ( 1 !== preg_match( '//u', $text ) || str_contains( $text, "\0" ) || '' === trim( $text ) ) {
	$fail( 'Plugin Check: el informe está vacío o no es texto.', 2 );
}

// WP-CLI translates the message and keeps the fixed success prefix.
$lines = explode( "\n", trim( $text ) );
if ( 1 === count( $lines ) && 1 === preg_match( '/^Success: [^\p{C}\v]*\S[^\p{C}\v]*$/uD', $lines[0] ) ) {
	echo "Plugin Check: sin errores ni avisos.\n";
	exit( 0 );
}

$data = json_decode( $text, true );
if ( ! is_array( $data ) ) {
	$fail( 'Plugin Check: el informe no es CTRF ni la línea de éxito.', 2 );
}

// Match the structure emitted by Plugin Check 2.2.0.
if ( 'CTRF' !== ( $data['reportFormat'] ?? null ) || 'plugin-check' !== ( $data['generatedBy'] ?? null ) ) {
	$fail( 'Plugin Check: el informe no es un CTRF de plugin-check.', 2 );
}
$results = $data['results'] ?? null;
if (
	! is_array( $results )
	|| 'plugin-check' !== ( $results['tool']['name'] ?? null )
	|| ! is_array( $results['tests'] ?? null )
	|| ! array_is_list( $results['tests'] )
	|| ! is_array( $results['summary'] ?? null )
) {
	$fail( 'Plugin Check: al CTRF le faltan el resumen o los hallazgos.', 2 );
}

$summary = $results['summary'];
$tests   = $results['tests'];
foreach ( array( 'tests', 'passed', 'failed', 'skipped', 'pending', 'other' ) as $counter ) {
	if ( ! is_int( $summary[ $counter ] ?? null ) ) {
		$fail( "Plugin Check: el contador {$counter} del resumen no es un entero.", 2 );
	}
}
// Millisecond timestamps may be floats on 32-bit hosts.
foreach ( array( 'start', 'stop' ) as $stamp ) {
	if ( ! is_int( $summary[ $stamp ] ?? null ) && ! is_float( $summary[ $stamp ] ?? null ) ) {
		$fail( "Plugin Check: la marca {$stamp} del resumen no es un número.", 2 );
	}
}
if (
	count( $tests ) !== $summary['tests']
	|| $summary['failed'] !== $summary['tests']
	|| 0 !== $summary['passed']
	|| 0 !== $summary['skipped']
	|| 0 !== $summary['pending']
	|| 0 !== $summary['other']
	|| $summary['stop'] < $summary['start']
) {
	$fail( 'Plugin Check: el resumen del CTRF no cuadra con sus hallazgos.', 2 );
}

$errors   = 0;
$warnings = 0;
foreach ( $tests as $test ) {
	if (
		! is_array( $test )
		|| 'failed' !== ( $test['status'] ?? null )
		|| ! is_string( $test['filePath'] ?? null )
		|| ! is_int( $test['line'] ?? null )
		|| ! is_string( $test['message'] ?? null )
	) {
		$fail( 'Plugin Check: un hallazgo del CTRF no tiene la forma esperada.', 2 );
	}
	$type = $test['rawStatus'] ?? null;
	if ( 'ERROR' === $type ) {
		++$errors;
	} elseif ( 'WARNING' === $type ) {
		++$warnings;
	} else {
		$fail( 'Plugin Check: un hallazgo tiene una severidad desconocida.', 2 );
	}
	printf( "%s | %s:%d | %s\n", $type, $test['filePath'], $test['line'], $test['message'] );
}

printf( "Plugin Check: %d error(es) y %d aviso(s).\n", $errors, $warnings );
exit( 1 );
