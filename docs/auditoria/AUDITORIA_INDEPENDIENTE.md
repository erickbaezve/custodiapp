# Auditoría independiente — Custodiapp 1.9.63 (correcciones en 1.9.66)

Se trabajó sobre el código real del repositorio (rama `claude/pdf-carta-1.9.9`). Lo de 1.9.63 queda en el historial de git y en `main` (fusionado el 24-nov); nada se borró.

## 1. Inventario de la arquitectura
| Componente | Tecnología | Dónde | Entrada |
|---|---|---|---|
| Backend | PHP 8 + PDO (SQLite o MySQL/MariaDB) | `servidor/api/index.php` (48 acciones), `servidor/api/extra.php` (53 acciones), `servidor/lib/` (43 bibliotecas) | `api/index.php?r=<acción>` |
| Almacén de datos | Tabla `docs` (documentos JSON por ruta `colección/id`), `usuarios`, `sesiones`, `ops`, `correos`, `gps_dispositivos`, `gps_posiciones`, `ajustes`, `auditoria` | `servidor/lib/db.php`, `docs.php` | — |
| Frontend web | Una sola página (`app/rastreo.html`, ~7 000 líneas) compilada a `servidor/app.js`/`app.css` | `herramientas/construir_app.py` | `index.html` |
| Capa sin conexión | IndexedDB + cola de operaciones + sincronización por cursor | `servidor/rcc-offline.js` | `sync` |
| Apps Android/iOS | Capacitor 8.6 + plugin propio `rcc-gps` (Java / Swift) | `movil/` | — |
| Escritorio | Electron 45 | `escritorio/` | — |
| Panel de licencias | PHP independiente, datos en archivos `.php` con salida inmediata, firmas Ed25519 | `licencias/` | `index.php`, `api.php` |
| Rastreo GPS | OwnTracks, Traccar (forward y Client), OsmAnd, webhook, SMS, app propia | `servidor/lib/gps.php` | `api/gps.php` |
| Mensajería | Telegram (bot y sala), WhatsApp (varios proveedores), correo SMTP/API | `servidor/lib/tg_*.php`, `bot.php`, `correo*.php`, `mensajeria.php` | webhooks |
| Respaldos | AES-256-GCM, clave derivada de la clave maestra, copia S3 | `servidor/lib/respaldo.php`, `almacen.php` | `respaldo_*` |
| Despliegue | Docker (Apache + PHP) y VPS clásico (aaPanel / Nginx / Apache) | `Dockerfile`, `docker/`, `docs/HARDENING.md` | `instalar.php` |

## 2. Autenticación (revisado)
Ingreso en dos pasos (usuario → código por correo/Telegram/SMS/WhatsApp, TOTP o passkey; sin clave para la mayoría), captcha y límite por IP en `login_paso`, sesión por token aleatorio de 256 bits guardado como SHA-256 en `sesiones`, cookie de fotos HttpOnly+SameSite=Strict, CSRF cubierto porque las API exigen el token en un encabezado, sesión única por usuario, caducidad por 90 días sin uso en el teléfono, cierre de sesiones al desactivar o cambiar de usuario, doble factor obligatorio para coordinadores. Hallazgos: AUTH-01 a AUTH-04.

## 3. Permisos e IDOR (revisado)
Todo acceso a documentos pasa por `puede_leer` / `puede_escribir` / `proteger_perfil` (`servidor/lib/docs.php`) en la sincronización y en las acciones de la API; el frontend solo avisa. Matriz en `MATRIZ_PERMISOS.md`. No se encontró un camino que salte esas funciones en las acciones revisadas (`sync`, `foto`, `nav_ruta`, `reportes_servicio`, `aprobar_convoy`, `cambio_operador`, Telegram). Pendiente: una prueba IDOR única que recorra todos los recursos con cada rol.

## 4. API y sincronización (revisado)
Consultas preparadas en todo el backend (`q()` con parámetros); identificadores filtrados con expresiones regulares; tamaño máximo por operación (2 MB) y por petición (30 MB); idempotencia por `op_id` único en `ops` (probado con 8 envíos simultáneos en `v1915_duplicados_gps.js`); control de conflictos por campo con `_c` (fecha y autor del último cambio) que rechaza sobrescribir un cambio ajeno más reciente sin descartar la operación (`api/index.php`, sección «sin sobrescritura silenciosa»).

## 5. GPS y telemetría
Hallazgos GPS-01 a GPS-04 (ver `HALLAZGOS_SEGURIDAD.md`). Cada equipo tiene su clave (SHA-256 en la base) y se puede rotar y desactivar; las autenticaciones rechazadas quedan en la auditoría (`gps_rechazado`).

## 6. Dependencias (`npm audit`, 24-nov-2026)
| Paquete | Resultado | Decisión |
|---|---|---|
| `movil` (Capacitor 8.6, background-geolocation 1.3.1) | 0 vulnerabilidades | — |
| `escritorio` (Electron 45.2.3, electron-builder 26.18.0) | 6 moderadas, todas por `minimatch` (DoS por expresiones) dentro de electron-builder | Solo se usa al **empaquetar** en el equipo del desarrollador; no va dentro de la app. La «solución» de npm es bajar a electron-builder 24 (cambio mayor): no se aplica. Se revisa cuando electron-builder publique un arreglo. |
| Frontend web | Leaflet 1.9.4 desde cdnjs **sin** integridad (SRI) | Hallazgo nuevo DEP-01: la CSP limita los scripts a cdnjs, pero si cdnjs sirviera otro archivo se ejecutaría. Pendiente: agregar `integrity` con el hash del archivo publicado (hay que calcularlo con el archivo real de cdnjs; un hash equivocado deja sin mapa a todos) o servir Leaflet desde el propio servidor. |
| Backend PHP | Sin dependencias de terceros (solo extensiones de PHP) | — |

## 7. Clasificación de los hallazgos
Ver `HALLAZGOS_SEGURIDAD.md` (estado, evidencia con archivo y línea, severidad, solución y prueba de cada uno) y `PLAN_REMEDIACION.md` (P0 a P3).
