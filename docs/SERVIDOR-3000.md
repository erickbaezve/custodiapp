# Custodiapp con 3.000 servicios al mes: servidor, correo y almacenamiento

Guía para la carga real de una empresa grande: **3.000 servicios al mes** (unos 100 al día, con picos), **hasta 100 personas conectadas a la vez** (sala, custodios, choferes y visitantes) y **20 o más destinatarios por servicio** que reciben los reportes por correo. Versión 1.9.46.

> Estas cifras salen de cómo trabaja el sistema y de las pruebas de carga anteriores (1.6.70 y 1.6.82: 3.000 servicios y 30.000 reportes). Antes de salir, haga la prueba del punto 7 en el servidor real.

## 1. Dónde está la carga

| Qué | Cálculo | Al mes | Por día (pico) |
| --- | --- | --- | --- |
| Servicios | 3.000 | 3.000 | ~100 (150) |
| Reportes | ~10 por servicio (salida, en ruta, novedades, entrega) | ~30.000 | ~1.000 |
| **Correos entregados** | cada reporte aprobado va a ~20 destinatarios (copia oculta: 1 envío, 20 entregas) | **~600.000 entregas** (30.000 envíos) | **~20.000 entregas** (~1.000 envíos) |
| Fotos | ~2 fotos por reporte × ~300 KB (ya comprimidas) | **~18 GB** | ~600 MB |
| GPS de teléfonos | ~60 teléfonos en ruta a la vez × 1 posición cada 5 min | ~0,2 peticiones/s | — |
| Pantallas conectadas | hasta 100 a la vez, sincronizan cada 20 s | ~5 peticiones/s | — |

**Lo que más pesa es el correo y luego el almacenamiento de fotos**, no las conexiones.

## 2. Correo: lo más importante

- **No use el SMTP del hosting** (cPanel, Hostinger, etc.): suelen limitar a 100–500 correos por hora y por día, y con 20.000 entregas diarias los bloquean o los marcan como spam.
- Use un **proveedor de envío** con un plan para ~600.000 entregas al mes (los proveedores cuentan cada destinatario):
  - **Amazon SES**: el más económico a este volumen. Se conecta por SMTP (`email-smtp.<región>.amazonaws.com`, puerto 587) en *Integraciones → Correo de salida*.
  - **Brevo** o **Resend**: ya integrados por API (puerto 443, funciona aunque el hosting bloquee SMTP); elija un plan de ese volumen.
- **SPF, DKIM y DMARC** en el dominio del remitente. Sin ellos, Gmail y Outlook mandan los reportes a spam. Pida al proveedor su guía y verifique con mail-tester.com.
- **Remitente propio** (por ejemplo `reportes@su-empresa.com`), no una cuenta de Gmail.
- **Cron cada minuto**: la cola envía hasta 20 correos por pasada (cada uno con sus 20 destinatarios en copia oculta) y también al sincronizar las pantallas de la sala. Cada 5 minutos alcanza, pero cada minuto evita esperas en las horas pico.
- Destinatarios que rebotan (dirección inexistente): revise los rechazos en el panel del proveedor y quítelos del destinatario; muchos rebotes bajan la reputación del dominio.

## 3. Almacenamiento de fotos

- ~18 GB al mes ≈ **220 GB al año**.
- Recomendado: **almacenamiento S3 compatible** (Cloudflare R2, Backblaze B2, Wasabi, AWS S3) en *Integraciones → Almacenamiento*. El costo a este volumen es bajo y el disco del VPS no se llena.
- **Más barato: copia nocturna en Google Drive** (1.9.48, *Integraciones → Copia en Google Drive*): cada noche las fotos y los correos se copian a su Drive por guía y, con «liberar del servidor las fotos con más de 90 días», el VPS solo guarda los últimos 3 meses (~55 GB) y las viejas se abren desde Drive. Necesita una cuenta con espacio (Google One 2 TB o Workspace).
- Sin S3 ni Drive: VPS con **disco de 300 GB o más** y la limpieza de *Más → Limpieza, optimización y uso* (comprimir fotos viejas). Vigile el disco en *Servidor y recursos*.

## 4. Servidor recomendado

| Componente | Recomendado para 3.000 servicios/mes y 100 conectados |
| --- | --- |
| VPS | **4 vCPU · 8 GB RAM · SSD/NVMe 80 GB** (300 GB si las fotos quedan en el servidor) |
| Software | PHP 8.3 con OPcache y **APCu**, **MySQL 8 / MariaDB 10.11** en el mismo VPS (nunca SQLite en producción) |
| Red | HTTPS + **Cloudflare** delante; tráfico ~300–600 GB/mes |
| Copias | Respaldo diario a S3 + restauración de prueba cada mes (`RESPALDOS.md`) |
| GPS por TCP (Teltonika, Concox) | Traccar en un VPS pequeño aparte (2 vCPU · 2–4 GB) |

Con **2 vCPU · 8 GB** (MANUAL §3.1) también funciona si deja el **tiempo real solo para la sala** (punto 5).

## 5. Tiempo real y procesos del servidor

Cada pantalla con «tiempo real» deja una petición esperando hasta 15 s y **ocupa un proceso de PHP mientras espera**. Con 100 conectados y tiempo real para todos, harían falta ~100 procesos.

- En **Integraciones → Servidor y recursos → «Capacidad: tiempo real»**, deje el tiempo real **solo para la sala** (coordinadores y operadores): custodios, choferes y visitantes ven los cambios cada 20 s y no ocupan procesos. Recomendado con 30 o más personas conectadas a la vez.
- Desde la 1.9.46 el servidor pregunta por el último cambio una sola vez por segundo para todas las pantallas (caché en APCu o en un archivo), no una por pantalla.

## 6. Ajustes del VPS de 4 vCPU · 8 GB

| Dónde | Ajuste | Valor |
| --- | --- | --- |
| PHP-FPM (`www.conf`) | `pm` / `pm.max_children` | `dynamic` / `40` (≈50 MB c/u ≈ 2 GB). Si deja tiempo real para todos: `120` y 16 GB de RAM |
| PHP-FPM | `pm.start_servers` / `pm.min_spare_servers` / `pm.max_spare_servers` | `8` / `4` / `12` |
| PHP-FPM | `request_terminate_timeout` / `pm.max_requests` | `120s` / `1000` |
| PHP (`php.ini`) | `memory_limit` · `max_execution_time` | `256M` · `120` |
| PHP | `upload_max_filesize` / `post_max_size` | `16M` / `20M` |
| PHP | `opcache.enable=1`, `opcache.memory_consumption=192`, `opcache.max_accelerated_files=20000` | |
| PHP | extensión `apcu` con `apc.enabled=1`, `apc.shm_size=32M` | |
| MySQL (`my.cnf`) | `innodb_buffer_pool_size` | `3G` |
| MySQL | `max_connections` | `100` |
| MySQL | `innodb_redo_log_capacity` (o `innodb_log_file_size`) | `512M` |
| Nginx | HTTP/2, gzip o brotli, `client_max_body_size 20m`, `fastcgi_read_timeout 120s` | |
| Cron | `* * * * * php /ruta/cron.php` | cada minuto |

Con Nginx, copie las reglas de `HARDENING.md` (Nginx no lee `.htaccess`) y compruébelas en **Más herramientas → Revisión de seguridad**.

## 7. Vigilancia y prueba antes de salir

- **Centro de seguridad**: avisa si el servidor se cae, el cron se detiene, el disco se llena o un GPS deja de reportar.
- Externo y gratis: UptimeRobot contra `https://SU-DOMINIO/api/index.php?r=estado` cada minuto.
- En los registros de PHP-FPM, `server reached pm.max_children` significa que faltan procesos: suba `pm.max_children` o deje el tiempo real solo para la sala.
- **Prueba de carga** en un servidor de pruebas igual al real (nunca en producción): `php pruebas/carga_generar.php <carpeta srv> 3000 10` y `node pruebas/carga_medir.js`; luego 100 sesiones simultáneas con k6 o Locust (sincronización cada 20 s, 15 en tiempo real). Meta: el 95 % de las peticiones por debajo de 800 ms y ningún error 502/504.
- **Prueba de correo**: aprobar un reporte con 20 destinatarios y revisar que llegue a la bandeja de entrada (no a spam) en Gmail y Outlook.

## 8. Para una empresa más grande (más de 300 conectados o 10.000 servicios/mes)

8 vCPU · 16 GB, base de datos en otro servidor, tiempo real solo para la sala, fotos en S3 y correo con un plan de mayor volumen.
