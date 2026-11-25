#!/bin/sh
# 1.9.66 (auditoría INF-01): crea docker/.env con claves al azar distintas en cada instalación. No sobrescribe uno existente.
# INSTALACIÓN NUEVA:      sh docker/generar_env.sh
# INSTALACIÓN EXISTENTE:  RCC_DB_CLAVE_ACTUAL='la-clave-que-ya-usa' sh docker/generar_env.sh
#   (la base de datos ya creada conserva su clave: si se pone otra, la app no podrá conectarse).
# CLAVE MAESTRA (cifra respaldos y secretos). Por omisión NO se genera: queda en datos/.clave_maestra del volumen.
#   1.9.68 (auditoría INF-03): para que una copia del volumen de datos no lleve también la clave:
#   · Instalación NUEVA (volumen vacío):  RCC_CLAVE_MAESTRA_NUEVA=1 sh docker/generar_env.sh   (la crea aquí, en docker/.env)
#   · Instalación EXISTENTE: docker compose exec app php cli/clave_maestra.php exportar  → copie la línea «b64:…» a
#     RCC_CLAVE_MAESTRA en docker/.env (es la misma clave, no cambia nada), reinicie y compruebe que la huella es igual.
#   Nunca ponga una clave distinta en una instalación existente: los respaldos y secretos guardados no se abrirían.
set -e
D=$(dirname "$0"); F="$D/.env"
if [ -f "$F" ]; then echo "Ya existe $F (no se cambia)."; exit 0; fi
r() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c "$1"; }
DB="${RCC_DB_CLAVE_ACTUAL:-$(r 40)}"
umask 077
MK=""; [ "$RCC_CLAVE_MAESTRA_NUEVA" = "1" ] && MK="b64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
{ echo "RCC_DB_CLAVE=$DB"; echo "RCC_CLAVE_INSTALACION=$(r 32)"; echo "RCC_CLAVE_MAESTRA=$MK"; echo "RCC_PUERTO_PUBLICO=127.0.0.1:8080"; } > "$F"
echo "Listo: $F (permisos 600)."
[ -n "$RCC_DB_CLAVE_ACTUAL" ] && echo "Se conservó la clave actual de la base de datos." || echo "Instalación nueva: clave de base de datos al azar."
if [ -n "$MK" ]; then echo "Clave maestra nueva en $F: guarde una copia de esa línea fuera del servidor (gestor de contraseñas o papel en caja fuerte)."; fi
exit 0 # 1.9.71: antes la última condición devolvía 1 sin clave nueva y rompía las automatizaciones
