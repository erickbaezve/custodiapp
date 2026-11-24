#!/bin/sh
# 1.9.66 (auditoría INF-01): crea docker/.env con claves al azar distintas en cada instalación. No sobrescribe uno existente.
# INSTALACIÓN NUEVA:      sh docker/generar_env.sh
# INSTALACIÓN EXISTENTE:  RCC_DB_CLAVE_ACTUAL='la-clave-que-ya-usa' sh docker/generar_env.sh
#   (la base de datos ya creada conserva su clave: si se pone otra, la app no podrá conectarse).
# La clave maestra (cifra respaldos y secretos) NO se genera aquí: sigue en datos/.clave_maestra del volumen. Si la quiere fuera del
# volumen, copie ese valor a RCC_CLAVE_MAESTRA (nunca ponga una distinta en una instalación existente: los respaldos no se abrirían).
set -e
D=$(dirname "$0"); F="$D/.env"
if [ -f "$F" ]; then echo "Ya existe $F (no se cambia)."; exit 0; fi
r() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c "$1"; }
DB="${RCC_DB_CLAVE_ACTUAL:-$(r 40)}"
umask 077
{ echo "RCC_DB_CLAVE=$DB"; echo "RCC_CLAVE_INSTALACION=$(r 32)"; echo "RCC_CLAVE_MAESTRA="; echo "RCC_PUERTO_PUBLICO=127.0.0.1:8080"; } > "$F"
echo "Listo: $F (permisos 600)."
[ -n "$RCC_DB_CLAVE_ACTUAL" ] && echo "Se conservó la clave actual de la base de datos." || echo "Instalación nueva: clave de base de datos al azar."
