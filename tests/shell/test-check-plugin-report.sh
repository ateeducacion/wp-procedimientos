#!/usr/bin/env sh
# Run each command status and report fixture through the real parser.
set -u

root=$(CDPATH='' cd -- "$(dirname "$0")/../.." && pwd)
parser="$root/scripts/check-plugin-report.php"
temp=$(mktemp -d)
trap 'chmod -R u+rwX "$temp" 2>/dev/null; rm -rf "$temp"' EXIT
failures=0

check_path() {
	label=$1
	expected=$2
	status=$3
	report=$4
	php "$parser" "$status" "$report" > "$temp/salida" 2>&1
	actual=$?
	if [ "$actual" -ne "$expected" ]; then
		echo "FALLO: $label: se esperaba $expected y salió $actual"
		sed 's/^/    /' "$temp/salida"
		failures=$((failures + 1))
	else
		echo "ok: $label"
	fi
}

check_report() {
	printf '%s\n' "$4" > "$temp/informe"
	check_path "$1" "$2" "$3" "$temp/informe"
}

ctrf() {
	echo "{\"reportFormat\":\"CTRF\",\"specVersion\":\"1.0.0\",\"timestamp\":\"2026-01-01T00:00:00+00:00\",\"generatedBy\":\"plugin-check\",\"results\":{\"tool\":{\"name\":\"plugin-check\"},\"summary\":{\"tests\":$1,\"passed\":0,\"failed\":$1,\"skipped\":0,\"pending\":0,\"other\":0,\"start\":1,\"stop\":2},\"tests\":[${2:-}]}}"
}

WARNING_ENTRY='{"name":"code (a.php:3:7)","status":"failed","duration":0,"message":"algo que revisar","line":3,"rawStatus":"WARNING","filePath":"a.php","type":"static-analysis"}'
ERROR_ENTRY='{"name":"otro (a.php:4:7)","status":"failed","duration":0,"message":"algo prohibido","line":4,"rawStatus":"ERROR","filePath":"a.php","type":"static-analysis"}'

check_report "línea de éxito" 0 0 "Success: Checks complete. No errors found."
check_report "línea de éxito con otro idioma detrás" 0 0 "Success: Comprobación terminada sin errores."
check_report "línea de éxito con color" 0 0 "$(printf '\033[32m')Success: Checks complete.$(printf '\033[0m')"
check_report "éxito sin mensaje" 2 0 "Success: "
check_report "éxito aparente con código no nulo" 1 17 "Success: Checks complete."
check_report "éxito seguido de otras líneas" 2 0 "$(printf 'Success: Checks complete.\nWarning: incomplete')"
check_report "éxito seguido de retorno de carro" 2 0 "$(printf 'Success: Checks complete.\rWarning: incomplete')"
check_report "un aviso" 1 0 "$(ctrf 1 "$WARNING_ENTRY")"
check_report "un error" 1 0 "$(ctrf 1 "$ERROR_ENTRY")"
check_report "texto arbitrario" 2 0 "unexpected output"
check_report "éxito sin dos puntos" 2 0 "Success"
check_report "texto de varias líneas" 2 0 "$(printf 'una línea\notra línea')"
check_report "wp-env no arranca" 1 1 "$(ctrf 0)"
check_report "estado que no es un número" 1 "x" "$(ctrf 0)"
check_report "informe vacío" 2 0 ""
check_report "informe con solo espacios" 2 0 "$(printf '  \n\t\n')"
check_report "JSON truncado" 2 0 '{"results":'
check_report "JSON que no es CTRF" 2 0 '[]'
check_report "contador con un tipo que no es entero" 2 0 "$(ctrf 1 "$WARNING_ENTRY" | sed 's/"tests":1/"tests":"1"/')"
check_report "resumen que no cuadra con los hallazgos" 2 0 "$(ctrf 3)"
check_report "resumen con pasados" 2 0 "$(ctrf 1 "$WARNING_ENTRY" | sed 's/"passed":0/"passed":1/')"
check_report "resumen con el final antes del principio" 2 0 "$(ctrf 1 "$WARNING_ENTRY" | sed 's/"start":1,"stop":2/"start":3,"stop":2/')"
check_report "hallazgo sin fichero" 2 0 "$(ctrf 1 "$(echo "$WARNING_ENTRY" | sed 's/"filePath":"a.php",//')")"
check_report "severidad desconocida" 2 0 "$(ctrf 1 "$(echo "$WARNING_ENTRY" | sed 's/"rawStatus":"WARNING"/"rawStatus":"NOTICE"/')")"

check_path "informe que falta" 1 0 "$temp/no-existe"
mkdir -p "$temp/directorio"
check_path "informe que es un directorio" 1 0 "$temp/directorio"

printf '%s\n' "$(ctrf 0)" > "$temp/sin-permiso"
chmod 000 "$temp/sin-permiso"
if [ -r "$temp/sin-permiso" ]; then
	echo "omitido: informe sin permiso de lectura (se ejecuta como root)"
else
	check_path "informe sin permiso de lectura" 1 0 "$temp/sin-permiso"
fi

printf 'basura \000 sin avisos' > "$temp/binario"
check_path "informe binario" 2 0 "$temp/binario"

printf '%s\n' "$(ctrf 2 "$WARNING_ENTRY,$ERROR_ENTRY")" > "$temp/informe"
php "$parser" 0 "$temp/informe" > "$temp/salida" 2>&1
if grep -q '1 error(es) y 1 aviso(s)' "$temp/salida"; then
	echo "ok: cuenta el error y el aviso"
else
	echo "FALLO: el mensaje no cuenta el error y el aviso"
	sed 's/^/    /' "$temp/salida"
	failures=$((failures + 1))
fi

[ "$failures" -eq 0 ] || { echo "$failures caso(s) fallido(s)."; exit 1; }
echo "El veredicto de Plugin Check se comporta como se espera."
