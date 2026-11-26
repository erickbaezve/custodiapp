# Auditoría de seguridad — Custodiapp (v119)

| Área | Estado | Detalle |
|---|---|---|
| Inyección SQL | Correcto | PDO con consultas preparadas (`ATTR_EMULATE_PREPARES=false`); lo interpolado son constantes internas o listas de `?`. Probado con `' OR 1=1--` en el ingreso. |
| XSS | Correcto | Todo dato de usuario pasa por `esc()` / `htmlspecialchars(ENT_QUOTES)`; CSP sin `unsafe-inline` en scripts (los atributos `onclick` inyectados no ejecutan). |
| CSRF | Correcto | La sesión viaja en el encabezado `Authorization` (no en cookie); la cookie `rcc_tok` (HttpOnly, SameSite=Strict, Secure) solo sirve para fotos por GET. CORS con lista blanca. |
| Contraseñas | Correcto | `password_hash`/`password_verify`/`password_needs_rehash`; mínimo 10 caracteres con mayúscula, minúscula y número; bloqueo por intentos; espera ante fallo. |
| 2FA | Correcto | TOTP (RFC 6238, sin reutilización de códigos), SMS o correo; intentos limitados. |
| Sesiones | Correcto | Token aleatorio de 256 bits, guardado con SHA-256; token nuevo en cada ingreso; sesión única; se cierran las demás al cambiar la clave. |
| Entradas | Correcto | Identificadores validados por expresión regular, correos con `filter_var`, límites de tamaño (30 MB solicitud, 12 MB foto). |
| Archivos | Correcto | Tipo real por contenido (`getimagesizefromstring` / firmas de audio), SVG rechazado, nombre aleatorio, almacenado en `datos/` (bloqueado) o S3. |
| PHP | Correcto | `display_errors=0` en la API; el panel «Seguridad» avisa de `expose_php`/`disable_functions` (solo se cambian en php.ini del hosting). |
| HTTPS y cabeceras | Correcto | Redirección a HTTPS, HSTS, nosniff, `X-Frame-Options: DENY`, `Referrer-Policy`, CSP, Permissions-Policy, COOP/CORP. |

## Auditoría 1.9.66 (24-nov-2026)
Corregido y probado: BAK-01, GPS-02, GPS-03, AUTH-03, AUTH-04, INF-01. Pendiente: GPS-01 (Keystore/Keychain en las apps), BAK-02 (respaldo de fotos), DEP-01 (Leaflet con SRI o servido localmente), rotación del token, pruebas de carga y del servidor real. Detalle con archivo y línea en `docs/auditoria/HALLAZGOS_SEGURIDAD.md`.

## Corregido en v119
1. **`cron.php` por web:** si no existía `RCC_CRON_CLAVE`, la clave `-` se aceptaba. Ahora exige una clave de 16+ caracteres; sin ella solo corre por línea de comandos.
2. **Cambio de clave:** sin límite de intentos al verificar la clave actual → ahora 6 intentos / 15 min.
3. **SSRF en pasarelas SMS/WhatsApp:** se rechazan destinos `127.x`, `169.254.x` (metadatos de la nube), `::1` y esquemas distintos de http/https.
4. **Cierre de sesión:** la cookie se borra con las mismas banderas (HttpOnly, SameSite, Secure).
5. **Página pública de baja:** política de seguridad propia y mínima.
6. **Ajustes de PHP:** se recomienda en el hosting (cPanel → Seleccionar versión de PHP → Opciones): `display_errors=Off`, `log_errors=On`, `allow_url_include=Off`. No se incluye `.user.ini` en el paquete porque muchos hostings lo administran ellos y bloquean su escritura.

## Pendiente / recomendado
- **Librerías de cdnjs sin SRI** (Leaflet 1.9.4, SheetJS 0.18.5): **resuelto en 1.9.68.** Ahora se sirven desde `servidor/vendor/`, con versión fija y `integrity` (SHA-384), y cdnjs salió de la política de seguridad (CSP). SheetJS 0.18.5 tiene avisos al *leer* archivos; la app solo lo usa para escribir Excel.
- **php.ini del hosting:** `expose_php=Off` y `disable_functions=exec,shell_exec,system,passthru,popen,proc_open` (el sistema no usa ninguna).
- **Baja de correo:** cualquiera puede darse de baja con un correo ajeno (abuso limitado a 20 intentos/10 min por IP). Opción futura: enlace firmado en el correo.
- **Composer:** el proyecto no usa dependencias de Composer (`composer audit` no aplica). Mantener PHP ≥ 8.2 con soporte.
- Cualquier usuario con sesión puede pedir una foto por su ID de 128 bits (no adivinable); si se desea, restringir por servicio.

## Auditoría interna 1.8.7 (14-nov-2026) — lo agregado en 1.7.8 a 1.8.6

Alcance: Centro de seguridad, Difusión (sistema y panel), listas automáticas, notificaciones push, respaldos externos, deshacer actualización, prueba de código en el instalador.

**Corregido:**
- SSRF en suscripciones push: `https://malo.com\@fcm.googleapis.com/` engañaba a `parse_url`. Ahora el formato es estricto y se compara el host escrito con el leído.
- Falsa alarma crítica diaria de integridad al borrarse el instalador.
- Nombre del remitente de los correos entre comillas.

**Verificado con ataques automáticos** (`pruebas/v187_*`, 30 comprobaciones dentro de las 197 de `herramientas/pruebas_todas.py`):
- **Permisos:** las 15 acciones de coordinador responden 403/401 a otros roles y sin sesión. Los cambios de datos rechazan GET.
- **SSRF:** 10 direcciones trampa rechazadas.
- **XSS:** el HTML inyectado en campañas y en el panel no se ejecuta; los botones `javascript:` y `data:` se rechazan.
- **Tokens y comodines:** la baja pública rechaza tokens trampa y los comodines SQL al cerrar sesiones no borran nada.
- **Correo y archivos:** no hay inyección de cabeceras de correo y el zip trampa al deshacer no sale del sistema.
- **Panel:** sin sesión no se crean listas ni campañas.

**Limitaciones conocidas:** «solo cámara» y el GPS del sello dependen del teléfono (se pueden falsificar con conocimientos técnicos).

## Auditoría 1.9.87 (método «buscar → explotar → confirmar»)

- **Prueba permanente** `pruebas/v1987_seguridad.js`: recorre todas las rutas de la API (las lee del código) y las llama sin sesión y como custodio, visitante y cliente; prueba la sincronización con un servicio ajeno (leer y escribir) y la subida de rol por el perfil.
- **Rutas públicas a propósito** (sin sesión): `login_paso`, `login`, `login_escolta`, `activar`, `contacto`, `gps` (equipos GPS, con su clave), `telegram` y `sms_entrante` (webhooks con firma), `difusion_baja` (enlace de baja). Toda ruta nueva sin sesión debe agregarse a esa lista y justificarse.
- **Fotos**: `foto_subir` quita siempre los metadatos (EXIF/XMP/tEXt: ubicación GPS del teléfono, modelo, fecha) y aplica la orientación.
- **Claves**: `python3 herramientas/buscar_secretos.py` (también lo corre `empaquetar.py`) busca tokens de Telegram, Resend, Brevo, Mercado Pago, AWS, Google y claves privadas en el código.
- **Pendiente propuesto**: cifrado de cédulas y teléfonos dentro de la base de datos (los respaldos ya van cifrados con AES-256-GCM).

### Cifrado de cédulas y teléfonos (propuesta, no implementada — 1.9.89)

Los respaldos ya se cifran (AES-256-GCM) y la base de datos no es accesible desde afuera. Cifrar estos campos dentro de la base obligaría a cambiar: el ingreso de custodios y choferes por cédula, la búsqueda por teléfono en Telegram y WhatsApp, la validación de cédulas únicas y los buscadores de la app. Se deja para decidirlo con el dueño.
