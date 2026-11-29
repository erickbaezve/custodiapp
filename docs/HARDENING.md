# Hardening de Custodiapp en un VPS (Hostinger, Ubuntu)

Estado de la aplicación (v91) y lo que debe hacer usted en el servidor. Marque cada punto.

## 0.1 Auditoría de 1.9.68 (GPS-04, INF-02, INF-04)
- **Clave de los equipos GPS.** Mándela en el encabezado `X-RCC-Clave` o con usuario y clave (Basic). Así no queda en los registros de acceso.
- **Equipos que solo admiten `k=` en la dirección** (Traccar Client, OsmAnd). Mientras existan, que el servidor web no registre la consulta de la ruta del GPS:
  - Nginx (dentro del `server`):
    `location = /api/index.php { if ($arg_r = gps) { access_log off; } try_files $uri =404; fastcgi_pass …; include fastcgi_params; }`
    También puede usar un `log_format` sin `$args` (`$uri` en lugar de `$request_uri`).
  - Apache: `SetEnvIf Request_URI "^/api/index\.php" rcc_api` y `SetEnvIf Query_String "(^|&)r=gps(&|$)" rcc_gps`, más `CustomLog ${APACHE_LOG_DIR}/access.log combined env=!rcc_gps`.
  - El plan de retiro de `k=` está en `docs/auditoria/ACTUALIZACION_Y_ROLLBACK_1.9.68.md` §4.
- **Comprobación en el VPS real:** `sh docker/verificar_vps.sh https://SU-DOMINIO`, en el servidor y desde otra red con `solo-http`. Revisa rutas sensibles, HTTPS, HSTS, CSP, redirección de HTTP, permisos de `.env`, reinicio automático, base sin publicar, puertos y firewall.
- **Ya validado en Docker** (Apache real): `datos/`, la clave maestra, los respaldos, `lib/`, `cli/`, `config.local.php` y `.htaccess` dan 403, y `instalar.php` da 404 después de instalar (`docs/auditoria/evidencias/1.9.68_docker_desde_cero.txt`).

## 0. Auditoría de 1.9.66
Hallazgos, estado y pruebas en `docs/auditoria/`. Docker: claves al azar con `docker/generar_env.sh`, puerto solo en 127.0.0.1 y base en red interna. Comprobar en su servidor (pendiente del dueño): `curl -I https://SU-DOMINIO/config.local.php`, `/datos/`, `/lib/db.php` → 403 o 404.

## 1. Ya hecho en el programa
- Claves con bcrypt, bloqueo por intentos, sesión única, verificación en dos pasos, límites de intentos por IP y usuario.
- Consultas preparadas (sin inyección SQL), permisos por rol en el servidor, tokens por encabezado (sin CSRF).
- Fotos: cada rol solo ve las que subió o las que aparecen en documentos que puede leer (v91); administradores y operadores ven todas. Límite de subidas masivas.
- Fotos y firmas comprimidas en el servidor; tipo validado por el contenido del archivo.
- Cabeceras: HTTPS forzado (HSTS), CSP, X-Frame-Options, nosniff, Referrer-Policy, Cross-Origin-Opener/Resource-Policy, sin X-Powered-By.
- Panel: Menú → Limpieza, optimización y uso → **Revisión de seguridad** (comprueba que config.local.php, datos/, lib/ y la base no se descargan).

## 2. Servidor web (lo más importante)
Si usa **nginx**, el `.htaccess` NO se aplica. Agregue en el bloque `server {}` del sitio:

```
location ~ ^/(lib|datos|herramientas|cli|\.git)(/|$) { deny all; return 404; }   # 1.9.68: cli/ (herramienta de la clave maestra)
location ~ ^/(config\.local\.php|config\.ejemplo\.php|cron\.php)$ { deny all; return 404; }
location = /.well-known/assetlinks.json { rewrite ^ /api/index.php?r=assetlinks last; }   # 1.9.103: passkeys dentro de la app Android (va antes de la regla de archivos ocultos)
location ~ /\. { deny all; }
location ~* \.(sqlite|sqlite-wal|sqlite-shm|sql|bak|log|zip|ini|lock|md)$ { deny all; }
location ~ ^/blob/([a-f0-9]{32})$ { rewrite ^ /api/index.php?r=foto&id=$1 last; }
server_tokens off;
client_max_body_size 16m;
```
Cabeceras de seguridad en nginx (el `.htaccess` no las aplica). Desde la v96 la política **ya no usa `unsafe-inline` en scripts**:

```
add_header Content-Security-Policy "default-src 'self'; script-src 'self' https://www.google.com https://www.gstatic.com; style-src 'self' https://fonts.googleapis.com; style-src-attr 'unsafe-inline'; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob: https:; media-src 'self' blob: data:; connect-src 'self' https://nominatim.openstreetmap.org https://router.project-osrm.org https://us1.locationiq.com; frame-src https://www.google.com; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; upgrade-insecure-requests" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "same-origin" always;
add_header Cross-Origin-Opener-Policy "same-origin" always;
add_header Cross-Origin-Resource-Policy "same-origin" always;
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
```
(El instalador `instalar.php` usa estilos en línea: bórrelo al terminar la instalación, como indica el manual.)

Luego `nginx -t && systemctl reload nginx` y pulse «Revisar ahora» en el panel.
**Apache**: `AllowOverride All`, módulos `rewrite` y `headers`. **OpenLiteSpeed**: «Auto Load from .htaccess».

Mejor aún: mueva `datos/` fuera de la carpeta web y apunte `dir_datos` y la base (`db_dsn`) a esa ruta en `config.local.php`.

## 3. HTTPS
- Use un dominio (no la IP) y un certificado: `certbot --nginx -d su-dominio.com`. Renovación automática activa.
- Redirija todo HTTP a HTTPS.

## 4. Sistema operativo
```
apt update && apt upgrade -y && apt install -y unattended-upgrades fail2ban ufw
ufw default deny incoming && ufw allow OpenSSH && ufw allow 80,443/tcp && ufw enable
```
- SSH: solo llaves (`PasswordAuthentication no`, `PermitRootLogin no`), cambie el puerto si quiere.
- fail2ban activo para sshd y para nginx (`nginx-http-auth`).
- Actualizaciones automáticas de seguridad activas.

## 5. PHP (php.ini)
```
display_errors = Off
expose_php = Off
session.cookie_httponly = 1
upload_max_filesize = 16M
post_max_size = 20M
disable_functions = exec,passthru,shell_exec,system,proc_open,popen
```
Use PHP 8.2 o superior con parches al día (`php -v`).

## 6. Permisos de archivos
```
chown -R www-data:www-data /ruta/del/sitio
find /ruta/del/sitio -type d -exec chmod 750 {} \;
find /ruta/del/sitio -type f -exec chmod 640 {} \;
chmod 600 /ruta/del/sitio/config.local.php
```
`datos/` debe ser escribible solo por el usuario del servidor web.

## 7. Respaldos y recuperación
- Respaldo automático diario y **copia fuera del VPS** (otro proveedor o S3/R2). Pruebe restaurar una vez al mes.
- Active «Verificación en dos pasos para todos» en Configuración → Seguridad.

## 8. Hecho en 1.9.19 (antes pendiente)
- **Sin `unsafe-inline` en scripts en ninguna parte.** La app ya no lo usaba (v96). Ahora tampoco el instalador, que manda su política con nonce y no usa `onclick`, ni el panel de licencias: su `.htaccess` ya no pisa la política con nonce de `index.php`. Los estilos en atributos (`style-src-attr`) siguen permitidos: no ejecutan código.
  - **Nginx:** el `add_header` del sitio se suma a la política del instalador y lo bloquea. Instale antes de agregar las cabeceras, o excluya `instalar.php` con un `location = /instalar.php { … }` sin `add_header`.
- **Clave de firma separada de la clave de licencia.**
  - Las respuestas del panel se firman con Ed25519 (`licencias/datos/firma.php`, privada).
  - Al publicar una actualización, el panel escribe su clave pública en `lib/licencia_pub.php` del ZIP. Desde entonces la instalación rechaza toda respuesta que no venga firmada por el panel, aunque se conozca la clave de licencia. Para un paquete armado a mano, copie la clave que muestra el panel («Cómo conectar una instalación») en `marca/licencia_pub.txt` antes de `empaquetar.py`.
- **Doble factor fuerte para coordinadores** (Configuración → Seguridad → «Coordinadores: solo con app de códigos o passkey»):
  - el coordinador sin app ni passkey tiene 7 días; después no entra hasta que el coordinador principal le restablezca la verificación;
  - emergencia: `'dos_fuerte_off' => true` en `config.local.php`.
- **Aviso de equipo nuevo**: cuando una cuenta entra desde un equipo o una red que no había usado, el aviso lo destaca y queda en la bitácora. Si es un coordinador, también se avisa al coordinador principal.

## Proxies de confianza (1.6.72, auditoría §3)

- Por defecto el sistema usa la IP de la conexión (`REMOTE_ADDR`) y no cree en encabezados `X-Forwarded-*` ni `CF-Connecting-IP`.
- Si el sistema está detrás de un proxy (Nginx del mismo servidor, balanceador o Cloudflare), active `confiar_proxy` en `config.local.php` (o `RCC_CONFIAR_PROXY=1`).
  - Sin más datos se confía solo en la red local/privada (127.0.0.0/8, 10/8, 172.16/12, 192.168/16, fc00::/7) y en los rangos oficiales de Cloudflare.
  - Para limitarlo a sus proxies, defina `proxies_confianza` con IPs o rangos separados por coma (ej. `'proxies_confianza' => '10.0.0.5, 10.0.1.0/24'`).
- La IP real se toma de `X-Forwarded-For` de derecha a izquierda (la primera que no es de un proxy de confianza); `CF-Connecting-IP` solo si la conexión viene de Cloudflare.
- `X-Forwarded-Proto` y `X-Forwarded-Host` solo se aceptan desde un proxy de confianza (antes cualquiera podía enviarlos).
- **Configure `url_publica`** (ej. `https://rastreo.suempresa.com/`): los enlaces de los correos, del bot y de la API se arman con ella y no con el `Host` que envía el navegador.
- Panel de licencias: `X-Forwarded-Host` / `-Proto` solo desde el mismo servidor, la red privada o Cloudflare (afecta las passkeys y los enlaces).
- Prueba: `zsh pruebas/v1672_proxies.sh` (9 casos).


## Claves maestras y respaldos (1.7.4, auditoría externa)
- **Sistema:** los secretos (tokens, claves SMTP) y los respaldos se cifran con AES-256-GCM usando la clave maestra `datos/.clave_maestra`. Para sacarla de la carpeta de datos defina la variable de entorno **`RCC_CLAVE_MAESTRA`** en el servidor (PHP-FPM: `env[RCC_CLAVE_MAESTRA]=...` en el pool). Si ya hay secretos guardados, use el **mismo valor** que hoy está en el archivo; si no, esos secretos y los respaldos cifrados no se podrán leer.
- **Panel de licencias:** la llave está en `datos/clave.php`. Puede moverse a la variable **`RCC_LIC_LLAVE`** (base64 de 32 bytes, el mismo contenido del archivo sin el prefijo `<?php exit; ?>`).
- **Copia de las llaves:** guarde una copia de `datos/.clave_maestra` y `licencias/datos/clave.php` **fuera del servidor y separada de los respaldos** (por ejemplo, un gestor de contraseñas). Un respaldo sin su llave no se puede restaurar; una llave junto al respaldo lo deja sin protección.
- **Prueba de recuperación:** una vez al mes restaure un respaldo en un servidor de pruebas con la llave guardada.
- La clave de licencia de cada instalación viaja en el cuerpo POST y en el encabezado `X-Licencia`, nunca en la dirección: no aparece en los registros de acceso del panel.
- El ZIP del panel incluye `.htaccess` (raíz y `datos/`); además el panel recrea `datos/.htaccess` si falta y todos sus datos llevan el prefijo `<?php exit; ?>`.
- Mercado Pago: el aviso de pago exige la firma `x-signature` (clave secreta obligatoria) con menos de 30 minutos de antigüedad; además se consulta el pago en la API, se compara monto y moneda y no se registra dos veces.

## 1.8.x · Agregado después de la auditoría externa

- **Nginx**: además de las reglas de la sección 2, `datos/versiones/` (puntos de regreso de actualizaciones) y `datos/respaldos/` quedan bajo `location ^~ /datos/ { deny all; }`.
- **Respaldos fuera del VPS**: configure almacenamiento S3/R2/Wasabi (Integraciones → Almacenamiento); cada respaldo diario se copia cifrado y cada semana se prueba la restauración (Centro de seguridad).
- **Integridad**: la tarea programada revisa a diario las huellas SHA-256 de los archivos de código y avisa si cambian. Si edita un archivo a propósito, el aviso es esperado.
- **Notificaciones push**: el servidor solo llama a FCM, Mozilla, Apple y Windows, con formato de dirección estricto (sin `@`, `\`, puerto). No requiere abrir puertos de entrada.
- **Tareas del dueño todavía abiertas**: revocar el token del bot de Telegram compartido en un chat; SSH solo con llave, firewall (80/443/SSH), fail2ban, actualizaciones automáticas, MySQL sin acceso desde internet; SPF/DKIM/DMARC.

## 1.9.15 · Paso a paso para su VPS (aaPanel) — tareas del dueño

Su servidor usa **aaPanel** (la ruta del sitio es `/www/wwwroot/app.custodiapp.tech`). Haga los pasos en orden y marque cada uno. Antes de empezar, **haga una instantánea (snapshot) del VPS** en el panel de su proveedor: si algo sale mal, vuelve al estado anterior en minutos.

### Paso 1 · Revocar el token del bot de Telegram (5 min, urgente)
El token se compartió en un chat: cualquiera que lo tenga puede escribir como su bot.
1. En Telegram abra **@BotFather** → `/mybots` → elija el bot → **API Token** → **Revoke current token**.
2. Copie el token nuevo.
3. En Custodiapp: **Integraciones → Telegram** → pegue el token nuevo → Guardar y probar. Si usa el bot de consultas, también en **Integraciones → Bot de consultas**.
4. Panel de licencias: si el bot de avisos del panel es el mismo, cámbielo también allí.

### Paso 2 · Acceso SSH solo con llave (15 min)
En su Mac (Terminal):
```
ssh-keygen -t ed25519 -C "erick-mac"          # Enter en todo (o ponga una frase)
ssh-copy-id -i ~/.ssh/id_ed25519.pub root@IP_DEL_VPS
ssh root@IP_DEL_VPS                            # debe entrar SIN pedir la clave
```
Solo si entró sin clave, en el VPS:
```
sudo sed -i 's/^#\?PasswordAuthentication .*/PasswordAuthentication no/; s/^#\?PermitRootLogin .*/PermitRootLogin prohibit-password/' /etc/ssh/sshd_config
sudo sshd -t && sudo systemctl reload ssh
```
**No cierre esa sesión** hasta comprobar en otra ventana que `ssh root@IP_DEL_VPS` sigue entrando con la llave.

### Paso 3 · Firewall (10 min)
En aaPanel: **Security → Firewall**. Deje abiertos solo **22 (SSH), 80, 443** y el **puerto del propio aaPanel** (anótelo antes; está en la dirección con la que entra a aaPanel). Cierre el **3306 (MySQL)**, el **888 (phpMyAdmin)** y cualquier otro.
Compruebe desde su Mac: `nc -vz IP_DEL_VPS 3306` debe decir *refused* o *timed out*.

### Paso 4 · MySQL solo para el propio servidor (5 min)
aaPanel → **Databases → MySQL → Settings (my.cnf)**: confirme `bind-address = 127.0.0.1` (agréguelo bajo `[mysqld]` si no está) y reinicie MySQL. En el VPS: `ss -tlnp | grep 3306` debe mostrar `127.0.0.1:3306`, no `0.0.0.0:3306`.

### Paso 5 · fail2ban y actualizaciones automáticas (10 min)
```
sudo apt update && sudo apt install -y fail2ban unattended-upgrades
sudo systemctl enable --now fail2ban
sudo dpkg-reconfigure -plow unattended-upgrades   # elija «Sí»
```
En aaPanel active además **Security → SSH → anti-intrusión** (o «Fail2ban» en la tienda de aaPanel) y la **verificación en dos pasos** del propio aaPanel (Settings → Google Authenticator).

### Paso 6 · Correo que no caiga en spam: SPF, DKIM y DMARC (20 min)
En el DNS de `custodiapp.tech` (donde compró el dominio o en Cloudflare). Los valores exactos los da su proveedor de correo (el que configuró en Integraciones → Correo):
- **SPF** (registro TXT en `@`): `v=spf1 include:<el de su proveedor> ~all`
- **DKIM**: el registro TXT que le muestra su proveedor de correo (nombre tipo `selector._domainkey`).
- **DMARC** (TXT en `_dmarc`): `v=DMARC1; p=quarantine; rua=mailto:su-correo@custodiapp.tech`
Compruebe en https://www.mail-tester.com enviando un correo de prueba desde Custodiapp (debe dar 9/10 o más).

### Paso 7 · Respaldos fuera del VPS (15 min)
**Integraciones → Almacenamiento**: configure un depósito S3 / Cloudflare R2 / Wasabi. Desde entonces cada respaldo diario se copia cifrado fuera del servidor y el Centro de seguridad prueba la restauración cada semana. Guarde aparte (gestor de contraseñas) `datos/.clave_maestra`: sin ella los respaldos no se abren.

### Paso 8 · Comprobar
En Custodiapp: **Más → Centro de seguridad → Revisar ahora**. Todo en verde. Y en el panel: **Limpieza, optimización y uso → Revisión de seguridad**.

### Si usa nginx en aaPanel
aaPanel → **Website → su sitio → Config**: pegue las reglas y cabeceras de la sección 2 (la línea de la CSP ya incluye `https://us1.locationiq.com`, necesario si usa LocationIQ para las direcciones).
