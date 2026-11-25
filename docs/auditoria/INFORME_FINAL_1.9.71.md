# Informe final de auditoría, corrección y liberación — Custodiapp 1.9.71

Responde a la «Misión final: auditoría, corrección integral y liberación».

- **Rama de trabajo:** `claude/pdf-carta-1.9.9`.
- **Copia íntegra de la base:** commit `5e3a5c5` (1.9.69) y su zip `Custodiapp-v1.9.69.zip`. No se tocó producción.
- **Regla seguida:** solo se marca corregido lo que tiene una prueba reproducible que pasó. Cuando se pudo, la misma prueba se corrió contra el código anterior para demostrar que el problema existía.

## 1. Informe ejecutivo

### 1. CORREGIDO Y VERIFICADO

| Hallazgo | Corrección | Evidencia |
|---|---|---|
| **AUTH-06** logout durante la rotación dejaba un sucesor vivo | La familia se busca y se bloquea dentro de la transacción que la revoca; reintento ante interbloqueo | `v1971_concurrencia` (15 rondas simultáneas), SQLite y MariaDB. Con 1.9.70 quedaban tokens vivos en ambos motores |
| **GPS-07** odómetro: lectura vieja o telemetría no aceptada cambiaban datos oficiales | Se ignora la lectura medida antes de la validada (se audita); el kilometraje solo cambia si la telemetría se aceptó (`rowCount`); si no, se deshace todo | `v1971_concurrencia` (5 comprobaciones), ambos motores; fallaba con 1.9.70 |
| **GPS-08** orden de bloqueos y reintentos | Orden único equipo → anomalía → camión; auditoría después del commit; `db_reintentar()` con hasta 4 intentos (MySQL 1213/1205, SQLite «locked»), registra y no reintenta para siempre | `v1971_concurrencia` y `v1969_odo_concurrencia` con MariaDB: aprobación y 5 lecturas a la vez durante 10 rondas, sin errores y con datos coherentes |
| **Nuevo: ajustes con carrera** (causa del fallo intermitente desde 1.9.68): dos peticiones creaban el mismo ajuste y una daba error 500 | `ajuste_guardar()` atómico (upsert) | Error «UNIQUE constraint failed: ajustes.clave» reproducido con 1.9.70 y desaparecido en 1.9.71 |
| **Nuevo: límite de intentos evadible con pedidos simultáneos** | Leer y sumar en una transacción con bloqueo | 40 pedidos de ingreso con límite 30: con 1.9.69 pasaban 40/40 (SQLite) y 35/40 (MariaDB); con 1.9.71 pasan exactamente 30 en ambos |
| **Nuevo: S3 con puerto propio** (MinIO, R2): las fotos en modo S3 daban 403 | El Host firmado incluye el puerto | `v1971_s3_real` contra un S3 real con firma verificada (moto 5.0.28 + IAM): con 1.9.69 da 403, con 1.9.71 la foto se lee idéntica |
| **Nuevo: la clave `k=` del GPS y los tokens de seguimiento en el log de Apache** de la imagen Docker | El log de accesos va sin la consulta de la dirección | `evidencias/1.9.71_staging_nginx_docker.txt`: antes la clave aparecía en `docker logs`; ahora 0 apariciones (también en Nginx) |
| **Nuevo: Dockerfile duplicado** (`docker/Dockerfile` distinto del que usa Compose) | Queda uno solo, el de la raíz | Imagen reconstruida y comprobada |
| **Nuevo: `generar_env.sh` terminaba con código de error** sin clave nueva | Termina en 0 | Comprobado; el script de actualización lo usa |
| **BAK-04** respaldo de datos en memoria (1.9.70) | Formato `RCCENC2` por bloques autenticados, con protección contra reordenamiento y truncamiento, restauración en una sola transacción y lectura de los formatos anteriores | `v1970_respaldo_datos` (10/10): 40.000 documentos con 16 MB; 1.9.69 se quedaba sin memoria |
| **BAK-03** copia externa (1.9.69), ahora contra S3 real | Streaming, Content-MD5, ETag, estados y reintentos | `v1971_s3_real` (8/8): sube y baja datos y archivos idénticos, firma incorrecta = fallido 403, bucket inexistente = fallido 404, recuperación desde el bucket |
| **Docker / Nginx / HTTPS** | `docker/nginx/custodiapp.conf` (HTTPS, redirección, cabeceras, rutas bloqueadas, límite de peticiones, log sin secretos); healthcheck en Compose | Staging Docker + MariaDB + Nginx 1.27: instalación desde cero por HTTPS y `verificar_vps.sh` con 22/22 |
| **Actualización desde 1.9.69 y rollback** | Migraciones solo aditivas y `cli/migrar.php` | `herramientas/prueba_actualizacion_docker.sh` (10/10, MariaDB): sesión y datos intactos, migraciones aplicadas, respaldos viejos abren y restauran, rollback a 1.9.69 funciona |
| **Base de datos** | Índices `auditoria (accion, t)` y `sesiones_revocadas (t)`; `cli/migrar.php` idempotente; SQL de reversión documentado | `v1971_migrar` (4/4) en SQLite y MariaDB; `MIGRACIONES.md` |
| **CORS** | Se permiten `X-RCC-App`, `X-RCC-Rota` y `X-RCC-Clave` y se expone `X-RCC-Token` (apps en otro origen) | Revisión del código |
| **Instalador** | El mensaje final ya no habla de «la clave que definió» (el ingreso es por código) | Revisión del texto en staging |
| **Dependencias** | — | `npm audit` en escritorio y móvil: 0 vulnerabilidades. Leaflet y SheetJS locales con SRI (`v1968_infra`) |
| **Análisis estático** | — | 57 archivos PHP sin errores de sintaxis (`php -l`); JS sin errores (`node --check`); sin `var_dump` ni `display_errors` en el código |

### 2. CORREGIDO PERO PENDIENTE DE VALIDACIÓN EXTERNA

| Tema | Qué falta y por qué |
|---|---|
| **GPS-01** credenciales en el teléfono (Android Keystore e iOS Keychain) | Android: `RccSecreto.java` compila contra Android 14 real y su migración pasa 11/11 en la JVM. **Falta compilar el APK e instalarlo en un teléfono**: las librerías de Google se bajan de dl.google.com, bloqueado aquí. iOS: requiere macOS y Xcode. **No se entregan apps compiladas.** |
| **VPS real** | Todo se validó en un staging equivalente, sin el firewall, el certificado ni la red del VPS. Hay que correr `verificar_vps.sh` allí y desde una red externa |
| **S3 de producción** | Probado contra un S3 real de pruebas con firma verificada. Con el bucket de producción hay que crear un respaldo y ver «completada y verificada» |

### 3. PENDIENTE POR LIMITACIONES TÉCNICAS O DE ACCESO

- **Aplicaciones Android e iOS compiladas, y pruebas en dispositivos o simuladores.** En este entorno no hay Android SDK (dl.google.com bloqueado), ni macOS, ni emuladores. Las instrucciones para compilar y publicar están en `docs/APPS-NATIVAS.md`.
- **Instalador en tres idiomas.** El instalador solo está en español: no carga el sistema de idiomas. Es un pendiente de traducción, no de seguridad.
- **Retiro definitivo de `k=`.** Depende de que los equipos GPS que la usan se reconfiguren. La lista de equipos muestra cuáles.
- **Pruebas de carga sostenida en el VPS** (horas de tráfico real): no hay acceso al VPS.

### 4. BLOQUEANTE PARA PRODUCCIÓN

No queda ninguna vulnerabilidad crítica ni alta conocida en el servidor, ni problemas de integridad de datos o de recuperación.

**Para el servidor (web, API, panel y respaldos), 1.9.71 queda como candidata a producción**, condicionada a:
1. La validación en el VPS: `verificar_vps.sh` sin fallas y el criterio de éxito de `ACTUALIZACION_Y_ROLLBACK_1.9.71.md` §3.
2. Un respaldo real con «copia externa completada y verificada».

**Las apps del teléfono con la protección de credenciales NO están liberadas** hasta compilarlas y probarlas en dispositivos (categoría 2). Las apps ya instaladas siguen funcionando con el servidor 1.9.71: el servidor acepta la clave como antes.

## 2. Auditoría de seguridad (fase 3): qué se revisó y resultado

| Área | Cómo se revisó | Resultado |
|---|---|---|
| Autenticación, sesiones y tokens | Código y pruebas HTTP simultáneas (SQLite y MariaDB) | Corregidos AUTH-06 y el límite de intentos evadible. Ingreso por código o passkey, coordinadores con app o passkey obligatoria, señuelo para usuarios inexistentes, tope de sesiones, rotación atómica, revocación completa con marcas |
| Autorización por rol y por propietario (IDOR) | `docs.php` (reglas por colección y rol), permisos de operador, visitante limitado a sus empresas, endpoints solo para el coordinador | Sin hallazgos nuevos; las pruebas existentes de permisos por rol (`v1914`, `v1962_permisos`, `v1961_portal`) pasan |
| CSRF | API con token en el encabezado (no cookie); la cookie solo sirve para `<img>` de fotos, con HttpOnly, SameSite=Strict y Secure | Correcto |
| XSS | Búsqueda de valores sin `esc()` en la app y en la página pública | Sin hallazgos: los únicos valores sin escapar son constantes del código |
| SQL injection | Búsqueda de consultas armadas con variables | Todas usan marcadores `?` o constantes del código |
| SSRF | Peticiones del servidor a direcciones configurables | Los webhooks exigen https, IP pública y la fijan al enviar; push solo a servidores permitidos; S3, Telegram y licencias van a direcciones de la configuración |
| Path traversal y subida de archivos | Claves de fotos generadas por el servidor; restauración que solo escribe rutas válidas; imágenes revisadas y recomprimidas | Correcto |
| Cabeceras, CORS y cookies | `.htaccess`, `cabeceras_seguras()`, Nginx | CSP sin unsafe-inline en scripts, HSTS, nosniff, X-Frame-Options DENY, COOP/CORP; CORS ajustado |
| Rate limiting | Prueba simultánea | Corregido (atómico) |
| Logs y errores | Errores con código de incidente sin detalles al usuario | Corregido: secretos en el log de Apache |
| Credenciales y claves | `.dockerignore`, `generar_env.sh` y paquete | Sin secretos en el código ni en los paquetes; `.env` con permisos 600; clave maestra fuera del volumen opcional y rotable |
| Docker y SO | Compose (base no publicada, app solo en 127.0.0.1, reinicio, healthcheck) y permisos | `verificar_vps.sh` 22/22 en staging |
| Nginx y Apache | Configuración real probada | Rutas sensibles 403/404; HTTP → HTTPS 301 |

**Dentro de lo revisado no quedan vulnerabilidades críticas ni altas.**

Riesgos medios aceptados, con su mitigación:
1. **Token sin conexión en IndexedDB**, necesario para trabajar sin señal. Mitigado con tope de días, rotación y revocación.
2. **`k=` en la dirección** para equipos viejos. No queda en los logs; se puede apagar y está anotada por equipo.
3. **CORS con `http(s)://localhost`** para las apps nativas. Mitigado: la API usa token y la cookie es SameSite=Strict.

## 3. Pruebas (fases 7 y 8)

**Suite completa:** el resultado está en `RESULTADOS_PRUEBAS.md`, con la pasada adicional contra MariaDB real y S3 real.

**Además:**
- Actualización y rollback en Docker con MariaDB: 10/10.
- Staging con Nginx y HTTPS: 22/22.
- Análisis estático: sin errores.
- `npm audit`: 0.

**Limitación:** las pruebas de Android son de la clase de seguridad en la JVM (11/11), no del APK. Las de iOS no se pudieron hacer.

## 4. Documentos de la entrega

| Documento | Contenido |
|---|---|
| `ACTUALIZACION_Y_ROLLBACK_1.9.71.md` | Plan de despliegue, lista de comprobación, criterio de reversión y rollback |
| `MIGRACIONES.md` | Cambios de esquema y SQL de reversión |
| `docs/RESPALDOS.md` | Respaldos, cifrado, integridad, almacenamiento, restauración, clave maestra y recuperación ante desastres (unificado) |
| `docs/flujos/flujos.html` | Flujo de cada función |
| `evidencias/` | Todas las corridas de evidencia |
| `SHA256SUMS.txt` | Huellas de todos los paquetes entregados |
