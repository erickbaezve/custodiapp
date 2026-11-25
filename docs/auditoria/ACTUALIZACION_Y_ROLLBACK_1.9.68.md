# Actualizar de 1.9.66 a 1.9.68 y volver atrás (rollback)

Hágalo primero en un servidor de prueba o en un horario de poco uso. **No despliegue directo en producción sin la copia del paso 1.**

## 1. Antes de actualizar

1. **Respaldo de datos.** Vaya a Respaldos → «Crear copia ahora» y descárguela.
2. **Respaldo de los archivos.** 1.9.66 todavía no tiene el respaldo de archivos, así que copie la carpeta `datos/fotos` (y `datos/audios`, si existe) por SFTP o con `tar`. En Docker:
   `docker compose exec app tar czf - -C /var/www/html datos > datos-antes-1.9.68.tgz`
3. **Copia de la clave maestra fuera del servidor** (en un gestor de contraseñas o en papel guardado en una caja fuerte). Elija la forma según su instalación:
   - Hosting: el contenido de `datos/.clave_maestra`.
   - Docker: el valor de `RCC_CLAVE_MAESTRA` en `docker/.env`. Si está vacío, la clave está en el volumen y la saca así: `docker compose exec app cat datos/.clave_maestra`.
4. **Copia del código actual.** El actualizador en línea ya la guarda solo en `datos/versiones/` («Deshacer actualización»). En Docker, conserve la imagen anterior. Busque su nombre con `docker images` (Compose la llama «<carpeta>-app», por ejemplo `docker-app`) y etiquétela: `docker tag docker-app:latest docker-app:1.9.66`.

## 2. Actualizar

- **Hosting o cPanel con el actualizador.** Use Más → Actualizar → «Actualizar ahora». El actualizador verifica la firma, crea una copia y reemplaza el código; nunca toca `datos/` ni `config.local.php`.
- **Hosting sin actualizador.** Suba el contenido de `rastreo-instalador/` del zip **sin** las carpetas `datos/` ni `config.local.php`.
- **Docker.**
  1. Descomprima el zip en la carpeta del proyecto, conservando `docker/.env`.
  2. Ejecute `docker compose --env-file docker/.env -f docker/docker-compose.yml up -d --build`.
  3. Importante: en 1.9.66 el `docker-compose.yml` no arrancaba (tenía YAML inválido). Si usted lo había corregido a mano, reemplácelo por el de 1.9.68.

## 3. Qué cambia para los usuarios al actualizar

- **Sesiones.** Las de más de 180 días (teléfono y custodios) o de más de 90 días (navegador) se cierran una vez. Esas personas vuelven a ingresar con su código. Lo que tenían en la cola sin enviar se manda solo cuando ingresa la misma persona.
- **Odómetro.** Las lecturas que no cuadren aparecen en Camiones → «Lecturas de odómetro por revisar». El coordinador las aprueba o las rechaza.
- **Respaldo de archivos.** Se crea solo en los 7 días siguientes, o al tocar Respaldos → «Crear respaldo de archivos ahora». Créelo apenas actualice y descárguelo.
- **Apps del teléfono.** Siguen funcionando sin cambios: el servidor acepta la clave como antes. La protección con Keystore y Keychain llega cuando se compilen e instalen las apps nuevas.

## 4. Plan de retiro de `k=` (GPS-04)

1. **Desde 1.9.68.** Configure los equipos que lo permitan con el encabezado `X-RCC-Clave` o con usuario y clave (Basic): OwnTracks, Traccar en modo servidor y webhooks.
2. **Revise quién lo sigue usando.** La lista de equipos GPS muestra para cada uno el último uso de `k=` (campo `k_url`).
3. **Mientras queden equipos con `k=`.** Aplique la regla de `docs/HARDENING.md` para que el servidor web no registre la consulta de `r=gps`.
4. **Cuando ningún equipo lo use en 30 días.** Apáguelo con `gps_k_url` = «no» (endpoint `gps_k_url`, solo para el coordinador). Un equipo que siga mandando `k=` recibe un 401 que explica cómo enviarla.
5. **Si un equipo solo admite `k=`** (Traccar Client u OsmAnd), déjelo encendido. También puede ponerlo detrás de un Traccar propio que reenvíe con encabezado.

## 5. Comprobar después de actualizar

- `php cli/clave_maestra.php huella`. En Docker: `docker compose exec app php cli/clave_maestra.php huella`. Debe coincidir con la huella que muestra Respaldos.
- `sh docker/verificar_vps.sh https://SU-DOMINIO`, en el servidor y desde otra red con `solo-http`.
- Que un custodio envíe un reporte y que se vea su posición GPS.
- Respaldos → «Crear respaldo de archivos ahora» termina y muestra la cantidad de archivos.

## 6. Volver atrás (rollback) a 1.9.66

- **Con el actualizador.** Use Más → Actualizar → «Deshacer actualización». Vuelve al código anterior guardado en `datos/versiones/`.
- **Docker.**
  1. Apague la versión nueva: `docker compose ... down` (**sin** `-v`).
  2. Vuelva a la imagen anterior con `docker tag custodiapp-app:1.9.66 custodiapp-app:latest`, o recompile desde el zip de 1.9.66.
  3. Levántela otra vez con `up -d`.
- **Datos.**
  - 1.9.68 solo **agrega** cosas: la tabla `gps_odo_anomalias`, columnas nuevas en `sesiones` y campos nuevos en `telem`. 1.9.66 las ignora, así que no hace falta restaurar la base.
  - Si algo se dañó, restaure el respaldo del paso 1 desde Respaldos.
  - Los respaldos de archivos `.rccarc` no se pueden abrir con 1.9.66. Para eso use la copia `tar` del paso 1.
- **Sesiones.** Al volver, las sesiones creadas con 1.9.68 siguen valiendo con las reglas de 1.9.66.
- **Clave maestra en `b64:`.** Si pasó la clave a `RCC_CLAVE_MAESTRA` con formato `b64:` y vuelve a 1.9.66, que no entiende ese formato, **antes** de bajar de versión vacíe esa variable y deje la clave en `datos/.clave_maestra`. Si no lo hace, 1.9.66 derivará otra clave y no abrirá los secretos.

## 7. Huellas SHA-256 de los paquetes

Están en `docs/auditoria/SHA256_1.9.68.txt`. Compruébelas antes de instalar:
- Linux y Mac: `sha256sum Custodiapp-v1.9.68.zip`
- Windows: `certutil -hashfile Custodiapp-v1.9.68.zip SHA256`
