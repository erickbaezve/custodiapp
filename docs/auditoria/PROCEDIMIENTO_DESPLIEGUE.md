# Procedimiento de despliegue (1.9.66)

## A. VPS con aaPanel / Nginx / Apache (lo habitual)
1. Respaldo antes de actualizar: Más → Integraciones y sistema → Respaldos → «Crear respaldo» y descargarlo; copie también `datos/.clave_maestra` (o el valor de `RCC_CLAVE_MAESTRA`) **fuera del servidor**.
2. Actualizar desde el panel de licencias (o subir el zip y usar «Actualizar»).
3. Comprobar con peticiones reales que no se descargan archivos internos: `curl -I https://SU-DOMINIO/config.local.php`, `/datos/`, `/lib/db.php` deben dar 403 o 404 (reglas de Nginx en `docs/HARDENING.md` §2; con Apache las trae `.htaccess`).
4. Firewall: solo 22 (SSH), 80 y 443 públicos (`docs/HARDENING.md`); el puerto de aaPanel limitado a su IP.

## B. Docker
1. Instalación nueva: `sh docker/generar_env.sh` y luego `docker compose --env-file docker/.env -f docker/docker-compose.yml up -d`.
2. Instalación existente (venía con «cambie-esta-clave»): `RCC_DB_CLAVE_ACTUAL='cambie-esta-clave' sh docker/generar_env.sh` y arrancar igual; después cambie la clave de la base de datos con `ALTER USER` y actualice `docker/.env`.
3. Ponga delante un proxy con HTTPS (Nginx, aaPanel o Caddy) hacia `127.0.0.1:8080`; la base de datos no se publica.

## C. Reversión
«Deshacer actualización» en Integraciones y sistema, o reinstale el zip anterior. Esta versión no cambia el esquema de la base de datos. Si restaura un respaldo, todos vuelven a ingresar (es intencional).
