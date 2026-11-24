# Plan de despliegue de Custodiapp 1.9.71: actualización desde 1.9.69, lista de comprobación y rollback

**Para aprobar por el administrador antes de tocar producción.** No modifique el VPS productivo sin esa aprobación.

Todos los pasos de este documento se ensayaron en un staging equivalente: Docker con php:8.3-apache, MariaDB 11.8 y Nginx 1.27 con HTTPS. Ver `evidencias/1.9.71_actualizacion_1.9.69_y_rollback.txt` y `evidencias/1.9.71_staging_nginx_docker.txt`.

## 0. Antes de empezar
- [ ] Ventana de bajo uso acordada; los custodios pueden seguir trabajando sin señal, y lo que envíen se guarda y se sube después.
- [ ] Huellas del paquete comprobadas contra `SHA256SUMS.txt` (`sha256sum -c SHA256SUMS.txt`).
- [ ] **Respaldo de datos y de archivos creados con 1.9.69** y descargados (Integraciones → Respaldos). Desde 1.9.70 los respaldos nuevos son `RCCENC2`, y 1.9.69 no los abre: este respaldo es el que sirve para volver atrás.
- [ ] Clave maestra guardada fuera del servidor y huella comprobada (`php cli/clave_maestra.php huella`).
- [ ] En Docker: imagen actual etiquetada (`docker tag <carpeta>-app:latest <carpeta>-app:1.9.69`).

## 1. Staging (obligatorio antes de producción)
1. Instale 1.9.71 desde cero en el staging (§4) o copie allí la instalación de producción y su respaldo.
2. Si tiene MariaDB y S3 de pruebas, corra la suite: `RCC_PRUEBAS_MYSQL=host:puerto:usuario:clave RCC_S3_PRUEBA="endpoint|bucket|clave|secreto" python3 herramientas/pruebas_todas.py`. Debe dar «N/N».
3. Corra la prueba de actualización real: `bash herramientas/prueba_actualizacion_docker.sh 5e3a5c5 /tmp/upd`. Debe dar 10/10.
4. Corra `RCC_INSEGURO=1 sh docker/verificar_vps.sh https://STAGING` en el staging y desde otra red con `solo-http`.
5. Pruebas a mano:
   - Ingreso con app de códigos.
   - Un custodio inicia una ruta, reporta sin señal y vuelve la señal.
   - Llega una posición GPS.
   - Aprobar una lectura de odómetro.
   - Crear un respaldo y ver «copia externa completada y verificada».
   - Restaurar un respaldo de prueba.
   - La licencia se ve en «Mi membresía».

## 2. Producción
- **Hosting con actualizador:** use Más → Actualizar → «Actualizar ahora». Verifica la firma, guarda el código actual y no toca `datos/` ni `config.local.php`.
- **Docker:** descomprima `custodiapp-proyecto.zip` en la carpeta del proyecto **conservando** `docker/.env`. Después:
  1. `docker compose --env-file docker/.env -f docker/docker-compose.yml up -d --build`
  2. `docker compose ... exec app php cli/migrar.php` (debe terminar en «el esquema está al día»)
- **Nginx delante:** si todavía no lo usa, adapte y copie `docker/nginx/custodiapp.conf` y `docker/nginx/custodiapp-proxy.inc`, y ponga `RCC_CONFIAR_PROXY=1` en `docker/.env`.

## 3. Comprobación después de actualizar (criterio de éxito)
- [ ] `php cli/migrar.php` termina con «el esquema está al día».
- [ ] `sh docker/verificar_vps.sh https://SU-DOMINIO` da 0 por revisar (y desde otra red con `solo-http`).
- [ ] Un coordinador ingresa y cierra sesión. Un custodio con la sesión abierta sigue trabajando.
- [ ] Llegan posiciones GPS y se ven en el mapa.
- [ ] Respaldos: un respaldo nuevo queda «Copia externa completada y verificada», si hay S3.
- [ ] El Centro de seguridad no muestra errores nuevos en la última hora.

## 4. Instalación desde cero (sin pasos ocultos)
1. En el servidor: Docker y Compose, firewall con solo 22, 80 y 443, y Nginx con certificado (certbot).
2. `sh docker/generar_env.sh` (con `RCC_CLAVE_MAESTRA_NUEVA=1` para tener la clave fuera del volumen). Guarde fuera del servidor la línea `RCC_CLAVE_MAESTRA`.
3. `docker compose --env-file docker/.env -f docker/docker-compose.yml up -d --build`.
4. Abra `https://SU-DOMINIO/instalar.php` con la clave de instalación (`RCC_CLAVE_INSTALACION` de `docker/.env`). Al terminar, el instalador se bloquea solo.
5. Corra `php cli/migrar.php` y `sh docker/verificar_vps.sh https://SU-DOMINIO`.

El paquete no trae credenciales ni claves predeterminadas: todas se generan al azar en el paso 2.

## 5. Criterio de reversión (cuándo volver atrás)
Vuelva atrás si, dentro de las 2 horas siguientes, pasa cualquiera de estas cosas y no se resuelve en 15 minutos:
- No se puede ingresar.
- No llegan las posiciones GPS.
- Errores 500 repetidos en el Centro de seguridad.
- `verificar_vps.sh` con fallas que antes no tenía.
- `cli/migrar.php` no termina bien.
- Pérdida de datos visible.

## 6. Rollback a 1.9.69 (probado)
1. Vuelva al código anterior:
   - Hosting: «Deshacer actualización».
   - Docker: `docker tag <carpeta>-app:1.9.69 <carpeta>-app:latest` y después `docker compose ... up -d --force-recreate app`, o recompile desde el zip de 1.9.69.
2. **Datos:** no hace falta tocarlos. 1.9.69 ignora las columnas y tablas nuevas (`MIGRACIONES.md`). En el ensayo, la 1.9.69 arrancó con los datos de 1.9.71 y se pudo ingresar.
3. **Respaldos:** use el respaldo hecho con 1.9.69 en el paso 0. Los `RCCENC2` creados por 1.9.71 solo los abre 1.9.70 o posterior.
4. **Clave maestra en `b64:`:** si la pasó a `RCC_CLAVE_MAESTRA` con formato `b64:` y vuelve a una versión anterior a 1.9.68, deje primero la clave en `datos/.clave_maestra`. 1.9.68 y 1.9.69 ya entienden `b64:`.
5. Si algo se dañó: restaure el respaldo del paso 0 (Respaldos → Restaurar).
