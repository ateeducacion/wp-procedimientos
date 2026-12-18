#!/usr/bin/env sh
# Run each command status and report fixture through the real parser.
set -u

raiz=$(CDPATH='' cd -- "$(dirname "$0")/../.." && pwd)
guion="$raiz/scripts/check-plugin-report.php"
temporal=$(mktemp -d)
trap 'chmod -R u+rwX "$temporal" 2>/dev/null; rm -rf "$temporal"' EXIT
fallos=0

ruta() {
	nombre=$1
	esperado=$2
	estado=$3
	informe=$4
	php "$guion" "$estado" "$informe" > "$temporal/salida" 2>&1
	real=$?
	if [ "$real" -ne "$esperado" ]; then
		echo "FALLO: $nombre: se esperaba $esperado y salió $real"
		sed 's/^/    /' "$temporal/salida"
		fallos=$((fallos + 1))
	else
		echo "ok: $nombre"
	fi
}

caso() {
	printf '%s\n' "$4" > "$temporal/informe"
	ruta "$1" "$2" "$3" "$temporal/informe"
}

ctrf() {
	echo "{\"reportFormat\":\"CTRF\",\"specVersion\":\"1.0.0\",\"timestamp\":\"2026-01-01T00:00:00+00:00\",\"generatedBy\":\"plugin-check\",\"results\":{\"tool\":{\"name\":\"plugin-check\"},\"summary\":{\"tests\":$1,\"passed\":0,\"failed\":$1,\"skipped\":0,\"pending\":0,\"other\":0,\"start\":1,\"stop\":2},\"tests\":[${2:-}]}}"
}

HALLAZGO_AVISO='{"name":"code (a.php:3:7)","status":"failed","duration":0,"message":"algo que revisar","line":3,"rawStatus":"WARNING","filePath":"a.php","type":"static-analysis"}'
HALLAZGO_ERROR='{"name":"otro (a.php:4:7)","status":"failed","duration":0,"message":"algo prohibido","line":4,"rawStatus":"ERROR","filePath":"a.php","type":"static-analysis"}'

caso "línea de éxito" 0 0 "Success: Checks complete. No errors found."
caso "línea de éxito con otro idioma detrás" 0 0 "Success: Comprobación terminada sin errores."
caso "línea de éxito con color" 0 0 "$(printf '\033[32m')Success: Checks complete.$(printf '\033[0m')"
caso "éxito sin mensaje" 2 0 "Success: "
caso "éxito aparente con código no nulo" 1 17 "Success: Checks complete."
caso "éxito seguido de otras líneas" 2 0 "$(printf 'Success: Checks complete.\nWarning: incomplete')"
caso "éxito seguido de retorno de carro" 2 0 "$(printf 'Success: Checks complete.\rWarning: incomplete')"
caso "un aviso" 1 0 "$(ctrf 1 "$HALLAZGO_AVISO")"
caso "un error" 1 0 "$(ctrf 1 "$HALLAZGO_ERROR")"
caso "texto arbitrario" 2 0 "unexpected output"
caso "éxito sin dos puntos" 2 0 "Success"
caso "texto de varias líneas" 2 0 "$(printf 'una línea\notra línea')"
caso "wp-env no arranca" 1 1 "$(ctrf 0)"
caso "estado que no es un número" 1 "x" "$(ctrf 0)"
caso "informe vacío" 2 0 ""
caso "informe con solo espacios" 2 0 "$(printf '  \n\t\n')"
caso "JSON truncado" 2 0 '{"results":'
caso "JSON que no es CTRF" 2 0 '[]'
caso "contador con un tipo que no es entero" 2 0 "$(ctrf 1 "$HALLAZGO_AVISO" | sed 's/"tests":1/"tests":"1"/')"
caso "resumen que no cuadra con los hallazgos" 2 0 "$(ctrf 3)"
caso "resumen con pasados" 2 0 "$(ctrf 1 "$HALLAZGO_AVISO" | sed 's/"passed":0/"passed":1/')"
caso "resumen con el final antes del principio" 2 0 "$(ctrf 1 "$HALLAZGO_AVISO" | sed 's/"start":1,"stop":2/"start":3,"stop":2/')"
caso "hallazgo sin fichero" 2 0 "$(ctrf 1 "$(echo "$HALLAZGO_AVISO" | sed 's/"filePath":"a.php",//')")"
caso "severidad desconocida" 2 0 "$(ctrf 1 "$(echo "$HALLAZGO_AVISO" | sed 's/"rawStatus":"WARNING"/"rawStatus":"NOTICE"/')")"

ruta "informe que falta" 1 0 "$temporal/no-existe"
mkdir -p "$temporal/directorio"
ruta "informe que es un directorio" 1 0 "$temporal/directorio"

printf '%s\n' "$(ctrf 0)" > "$temporal/sin-permiso"
chmod 000 "$temporal/sin-permiso"
if [ -r "$temporal/sin-permiso" ]; then
	echo "omitido: informe sin permiso de lectura (se ejecuta como root)"
else
	ruta "informe sin permiso de lectura" 1 0 "$temporal/sin-permiso"
fi

printf 'basura \000 sin avisos' > "$temporal/binario"
ruta "informe binario" 2 0 "$temporal/binario"

printf '%s\n' "$(ctrf 2 "$HALLAZGO_AVISO,$HALLAZGO_ERROR")" > "$temporal/informe"
php "$guion" 0 "$temporal/informe" > "$temporal/salida" 2>&1
if grep -q '1 error(es) y 1 aviso(s)' "$temporal/salida"; then
	echo "ok: cuenta el error y el aviso"
else
	echo "FALLO: el mensaje no cuenta el error y el aviso"
	sed 's/^/    /' "$temporal/salida"
	fallos=$((fallos + 1))
fi

[ "$fallos" -eq 0 ] || { echo "$fallos caso(s) fallido(s)."; exit 1; }
echo "El veredicto de Plugin Check se comporta como se espera."
