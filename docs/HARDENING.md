# Hardening de Custodiapp en un VPS (Hostinger, Ubuntu)

Estado de la aplicación (v91) y lo que debe hacer usted en el servidor. Marque cada punto.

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
location ~ ^/(lib|datos|herramientas|\.git)(/|$) { deny all; return 404; }
location ~ ^/(config\.local\.php|config\.ejemplo\.php|cron\.php)$ { deny all; return 404; }
location ~ /\. { deny all; }
location ~* \.(sqlite|sqlite-wal|sqlite-shm|sql|bak|log|zip|ini|lock|md)$ { deny all; }
location ~ ^/blob/([a-f0-9]{32})$ { rewrite ^ /api/index.php?r=foto&id=$1 last; }
server_tokens off;
client_max_body_size 16m;
```
Cabeceras de seguridad en nginx (el `.htaccess` no las aplica). Desde la v96 la política **ya no usa `unsafe-inline` en scripts**:

```
add_header Content-Security-Policy "default-src 'self'; script-src 'self' https://cdnjs.cloudflare.com https://www.google.com https://www.gstatic.com; style-src 'self' https://fonts.googleapis.com https://cdnjs.cloudflare.com; style-src-attr 'unsafe-inline'; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob: https:; media-src 'self' blob: data:; connect-src 'self' https://nominatim.openstreetmap.org; frame-src https://www.google.com; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; upgrade-insecure-requests" always;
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

## 8. Pendiente (no se hizo por riesgo de romper la app)
- Quitar `unsafe-inline` de la CSP: requiere separar los scripts en línea del archivo único; se hará por fases.
- Separar la clave de firma de la licencia de la clave de la licencia.
