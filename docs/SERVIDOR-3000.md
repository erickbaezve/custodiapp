# Custodiapp con 3.000 conectados a la vez: servidor recomendado

Guía para dimensionar el servidor cuando hay **hasta 3.000 equipos, servicios y usuarios activos al mismo tiempo**: teléfonos de custodios y choferes enviando GPS, pantallas de la sala abiertas, visitantes siguiendo sus servicios, equipos GPS, bots y la API. Versión 1.9.46.

> **Importante:** estas cifras son un cálculo a partir de cómo trabaja el sistema y de las pruebas de carga anteriores (1.6.70 y 1.6.82, con 3.000 servicios y 30.000 reportes). **No se ha probado todavía con 3.000 personas conectadas de verdad.** Antes de ponerlo a trabajar con esa carga, haga la prueba de carga del punto 7 en el servidor real.

## 1. Qué carga genera cada cosa

| Qué | Cada cuánto llama al servidor | Con 3.000 activos |
| --- | --- | --- |
| Pantalla abierta (cualquier rol): sincronización | cada 20 s (y al instante tras un cambio) | ~150 peticiones/s, livianas si no hay cambios |
| Pantalla abierta con **tiempo real** («espera») | mantiene una petición abierta hasta 15 s | **1 proceso de PHP ocupado por pantalla** mientras espera |
| Teléfono de custodio/chofer: GPS | según la frecuencia del panel (1 a 60 min; recomendado 5) | 3.000 / 300 s = **10 peticiones/s** (con 1 min: 50/s) |
| Equipos GPS (Traccar, OwnTracks, webhook) | según el equipo (30 s a 2 min) | 25 a 100 peticiones/s |
| Fotos de reportes | al enviar un reporte | ráfagas; cada foto 200–800 KB |
| Cron | cada 5 min (recomendado cada minuto con mucha carga) | correos, avisos, limpieza, Telegram |

**La clave es el tiempo real.** Con 3.000 pantallas en «espera», harían falta 3.000 procesos de PHP a la vez, que ningún servidor único soporta. Desde la 1.9.46:

- La «espera» consulta el último cambio en **caché**: una consulta por segundo para todo el servidor, no una por pantalla. Use la extensión **APCu** para que la caché quede en memoria.
- En **Integraciones → Servidor y recursos → «Capacidad: tiempo real»** puede dejar el tiempo real **solo para la sala** (coordinadores y operadores). Custodios, choferes y visitantes reciben los cambios cada 20 s y no ocupan procesos. **Con más de 300 personas conectadas a la vez, déjelo solo para la sala.**

## 2. Servidor recomendado para 3.000

| Componente | Recomendado | Notas |
| --- | --- | --- |
| Servidor de la aplicación | **VPS 8 vCPU · 16 GB RAM · NVMe 160 GB** | Ejemplos: Hetzner CCX33, DigitalOcean 16 GB CPU-Optimized, AWS c6i.2xlarge, Google c2-standard-8 |
| Base de datos | **MySQL 8 / MariaDB 10.11** en el mismo VPS, o mejor en uno aparte (4 vCPU · 8 GB) | Nunca SQLite en producción con esta carga |
| Fotos | **Almacenamiento S3 compatible** (Cloudflare R2, Backblaze B2, AWS S3, Wasabi) | El sistema ya lo soporta (Integraciones → Almacenamiento) |
| Red | 1 Gbps; tráfico estimado 1–3 TB/mes | Cloudflare delante (gratis): oculta la IP, protege de ataques y guarda en caché los archivos de la app |
| Servidor web | **Nginx + PHP-FPM 8.3** (o LiteSpeed) | Con Nginx, copie las reglas de `HARDENING.md` (no lee `.htaccess`) |
| Copias | Respaldo diario a S3 + copia semanal fuera del proveedor | Ver `RESPALDOS.md` |
| GPS por TCP (Teltonika, Concox) | Traccar en su propio VPS pequeño (2 vCPU · 4 GB) | Reenvía al sistema por webhook |

Para **1.000 conectados**: 4 vCPU · 8 GB con la base en el mismo VPS. Para **más de 5.000**: separe la base de datos, use 2 servidores de aplicación detrás de un balanceador (las sesiones están en la base, no en archivos) y Redis o APCu.

## 3. Ajustes para el VPS de 8 vCPU · 16 GB

| Dónde | Ajuste | Valor |
| --- | --- | --- |
| PHP-FPM (`www.conf`) | `pm` | `static` |
| PHP-FPM | `pm.max_children` | `160` (≈60 MB cada uno ≈ 9,6 GB). Si la base está en el mismo VPS, `110` |
| PHP-FPM | `pm.max_requests` | `1000` |
| PHP-FPM | `request_terminate_timeout` | `120s` |
| PHP (`php.ini`) | `memory_limit` | `256M` |
| PHP | `max_execution_time` | `120` |
| PHP | `upload_max_filesize` / `post_max_size` | `16M` / `20M` |
| PHP | `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.max_accelerated_files=20000`, `opcache.validate_timestamps=1`, `opcache.revalidate_freq=60` | |
| PHP | extensión **`apcu`** con `apc.enabled=1`, `apc.shm_size=64M` | Caché del tiempo real |
| MySQL (`my.cnf`) | `innodb_buffer_pool_size` | `8G` (base aparte: 70 % de su RAM) |
| MySQL | `max_connections` | `300` |
| MySQL | `innodb_log_file_size` / `innodb_redo_log_capacity` | `1G` |
| MySQL | `innodb_flush_log_at_trx_commit` | `2` (más rápido; puede perder hasta 1 s de datos si se corta la luz) |
| MySQL | `table_open_cache` / `thread_cache_size` | `4000` / `100` |
| Nginx | `worker_processes auto`, `worker_connections 4096`, `keepalive_timeout 30`, HTTP/2, gzip o brotli | |
| Nginx | `client_max_body_size 20m`; `fastcgi_read_timeout 120s` | |
| Sistema | `ulimit -n 65535`; zona horaria del servidor = la de la empresa | |
| Cron | `* * * * * php /ruta/cron.php` (cada minuto) | Con mucha carga, cada minuto en vez de cada 5 |

En **Integraciones → Servidor y recursos** el sistema muestra el uso real de CPU, memoria y disco y compara con los requisitos.

## 4. Ajustes dentro del sistema

1. **Tiempo real solo para la sala** (Servidor y recursos → Capacidad) con más de 300 conectados.
2. **Frecuencia del GPS de los teléfonos: 5 minutos** (Mapa de GPS → frecuencia para todos). 1 minuto solo para servicios de alto riesgo.
3. **Fotos en S3** y compresión activada (ya comprime al subir).
4. **Purga del historial GPS** (automática en el cron) y **compactar la base** una vez al mes (Más → Limpieza, optimización y uso).
5. Correos por **API** (Brevo, SendGrid, Mailgun) en vez de SMTP del hosting, con SPF, DKIM y DMARC.

## 5. Vigilancia

- Monitoreo del sistema (Centro de seguridad): servidor sin conexión, cron detenido, disco casi lleno, GPS sin señal.
- Externo y gratis: UptimeRobot o Better Stack contra `https://SU-DOMINIO/api/index.php?r=estado` cada minuto.
- Registros de Nginx y PHP-FPM: avise si aparece `server reached pm.max_children`; significa que faltan procesos (suba `pm.max_children` o apague el tiempo real para custodios y visitantes).

## 6. Seguridad (no cambia con la escala)

Todo lo de las auditorías sigue activo: HTTPS, cabeceras, límites de intentos, doble factor de coordinadores, claves cifradas, bitácora encadenada, IDOR y concurrencia probados. Con Nginx, copie las reglas de `HARDENING.md` y compruébelas en **Más herramientas → Revisión de seguridad**.

## 7. Prueba de carga antes de salir

En un servidor **de pruebas** igual al de producción (nunca en producción con datos reales):

1. `php pruebas/carga_generar.php <carpeta srv> 3000 10` → 3.000 servicios con 10 reportes cada uno.
2. `node pruebas/carga_medir.js` → tiempos de sincronización, API, bot y memoria.
3. Con una herramienta de carga (k6, Locust o JMeter), simule 3.000 sesiones: sincronización cada 20 s, GPS cada 5 min y 300 pantallas de sala con tiempo real. Meta: el 95 % de las peticiones por debajo de 800 ms y ningún error 502/504.
4. Si falla: suba `pm.max_children` (si hay RAM), mueva la base a otro servidor o apague el tiempo real para custodios y visitantes.
