# Custodiapp 2 · Guía de construcción en TypeScript (para la IA que la desarrolla)

> Escrita el 10-nov-2026 a partir del sistema actual (PHP 1.6.84). **Actualizada el 14-nov-2026 con la versión PHP 1.8.8** (secciones 4, 5.2, 6, 10 y 11). Léala completa antes de escribir código: aquí está **todo** lo que el sistema hace hoy; no tiene que adivinar nada.
> Dueño del producto: el propietario de Custodiapp. Usted (la IA) trabaja para él, en español.

---

## 0. Qué se va a hacer y qué NO

- **Se construye un producto nuevo, «Custodiapp 2», desde cero, en TypeScript**, para **clientes nuevos**.
- **La versión PHP actual (carpetas `servidor/`, `app/`, `licencias/`) NO se toca.** Sigue atendiendo a los clientes de hoy y la mantiene otro agente. Úsela solo como **referencia de lo que el sistema debe hacer**, no como modelo de código.
- La carpeta `ts/` es un intento anterior en alfa (Node + Next.js con la misma base documental). **No la continúe**: puede leerla para ideas, pero Custodiapp 2 va en un repositorio/monorepo nuevo, con base de datos relacional.
- Objetivo de calidad: **cero errores conocidos al salir**. Eso se logra con tipos estrictos, pruebas automáticas en cada cambio, revisión de seguridad y entregas pequeñas; no con prisa.
- Más adelante (fase 8) se hará un **importador** para pasar clientes de la versión PHP a Custodiapp 2. Diseñe pensando en eso, pero no es prioridad.

## 1. Reglas de trabajo (obligatorias, las mismas del proyecto actual)

1. **Bitácora**: todo cambio se anota en `docs/BITACORA.md` del repositorio nuevo (qué, archivos, problemas, pendientes), en la misma tanda.
2. **Versión nueva en cada entrega** (SemVer, empezando en `2.0.0-alfa.1`), con nota de cambios (`CHANGELOG.md`) y paquete/etiqueta de Git.
3. **Tres idiomas**: español (base), inglés y portugués. Ningún texto visible sin traducción; la prueba de CI falla si falta una clave.
4. **Interfaz compacta**: el dueño pide expresamente que no se abuse de espacios ni tamaños. Respete tamaños de letra 12–15 px en listas, botones de 32–36 px de alto en escritorio, márgenes de 8–16 px. Cuando dude, más compacto.
5. **No pida confirmación para avanzar en el plan**; sí avise y pregunte antes de algo irreversible o que afecte a producción.
6. **Seguridad**: nunca escriba credenciales en el chat ni en el repositorio; nunca use datos reales de producción para pruebas; no modifique servidores sin documentar el impacto antes.
7. **Mostrar cada versión**: al terminar una entrega, resuma qué cambió, cómo se probó y qué falta.
8. Escriba código, comentarios de negocio y documentación en **español**; nombres técnicos (variables, tablas) en **inglés**, consistentes.

## 2. Tecnología (decidida; no la cambie sin consultar)

| Capa | Elección | Motivo |
|---|---|---|
| Lenguaje | **TypeScript 5.x** con `strict: true`, `noUncheckedIndexedAccess` | Errores de tipos antes de producción |
| Entorno | **Node.js 22 LTS** | Soporte largo |
| Monorepo | **pnpm + Turborepo** | `apps/api`, `apps/web`, `packages/shared`, `packages/ui` |
| Backend | **NestJS 11** con adaptador **Fastify** | Estructura por módulos, inyección de dependencias, WebSockets |
| Validación | **Zod** en `packages/shared` (mismos esquemas en servidor y cliente) + OpenAPI generado | Un solo contrato |
| Base de datos | **PostgreSQL 16 + PostGIS** | Relacional, geoespacial, JSONB cuando haga falta |
| ORM / migraciones | **Drizzle ORM** (migraciones SQL versionadas) | SQL explícito y tipado |
| Caché, límites, colas | **Redis 7** + **BullMQ** | Correos, bots, informes y purgas en cola |
| Tiempo real | **Socket.IO** (gateway NestJS, adaptador Redis) | GPS, alertas, chats y tableros en vivo |
| Frontend | **Next.js 16 (App Router) + React 19** | |
| Estilos | **Tailwind CSS 4 + shadcn/ui** (Radix) | Componentes accesibles y temas |
| Datos en cliente | **TanStack Query** + **Zustand** | Caché y estado |
| Sin conexión | PWA con **Serwist** (service worker) + **Dexie** (IndexedDB) con cola de salida | Debe funcionar sin señal |
| Mapas | **MapLibre GL** (o Leaflet) + rutas **OSRM** | Igual que hoy, ruta real por carretera |
| i18n | **next-intl** (web) y archivos JSON compartidos para correos/bots | |
| Móvil | **Capacitor 8** envolviendo la misma web (Android/iOS) | Una sola base de código |
| Escritorio | PWA instalable (Windows/Mac); Electron solo si se pide | |
| Correo | **Nodemailer** + plantillas **React Email** | |
| Bots | **grammY** (Telegram, webhook), **WhatsApp Cloud API** (Meta), SMS por proveedor configurable | |
| Archivos | Almacén compatible con **S3** (S3, R2, MinIO); disco local solo en desarrollo | |
| Pruebas | **Vitest** (unidad), **Supertest** (API), **Playwright** (extremo a extremo, 3 tamaños de pantalla), **k6** (carga) | |
| Observabilidad | **pino** (logs JSON), **OpenTelemetry**, métricas **Prometheus**, **Sentry** (errores), Grafana/Loki | |
| Infraestructura | **Docker Compose**, **Caddy** (HTTPS automático), **GitHub Actions** (CI/CD) | |
| Entornos | `desarrollo`, `pruebas` (staging) y `producción`, con variables de entorno, nunca secretos en el código | |

## 3. Arquitectura

- **Multiempresa desde el primer día**: tabla `tenants`; toda tabla de negocio lleva `tenant_id`; **Row Level Security** de PostgreSQL además del filtro en código. Un mismo despliegue sirve a muchas empresas; para un cliente grande se puede desplegar aparte con el mismo código.
- **API REST** versionada (`/api/v1/...`) documentada con OpenAPI, más **WebSocket** para eventos en vivo. Nada de rutas `?r=`.
- **Módulos NestJS** (uno por carpeta, con su controlador, servicio, esquemas Zod y pruebas): `auth`, `tenants`, `users`, `catalog` (clientes, destinatarios, choferes, custodios, camiones, rutas y puntos), `services`, `reports`, `deliveries`, `incidents` (novedades, pánico, avisos de vía), `gps`, `realtime`, `messaging` (chats), `shifts` (minutas, bitácora, asistencia), `notifications` (correo, Telegram, WhatsApp, SMS), `analytics` (estadísticas, Excel, PDF), `files`, `audit`, `billing` (planes y licencias), `admin` (configuración, respaldos, monitoreo), `public-tracking` (enlace público).
- **Sincronización sin conexión**: el cliente guarda operaciones en una cola (Dexie) con `id` generado en el cliente (UUID v7) para que reintentar no duplique. El servidor aplica cada operación de forma idempotente. Conflictos: marca de tiempo por campo (como la 1.6.74 actual) y aviso al usuario cuando su cambio se rechaza. Descarga inicial limitada (servicios activos + últimos 60 días; lo viejo bajo demanda, como la 1.6.82).
- **Tiempo real**: el servidor emite por sala (`tenant:<id>`, `service:<id>`) los cambios de servicios, reportes, GPS y alertas. Si el WebSocket cae, el cliente vuelve a consultar cada pocos segundos.
- **Trabajos en cola** (BullMQ): envío de correos y mensajes con reintentos, imágenes de ruta para correos, informes PDF/Excel, purga de GPS, respaldos, revisión de monitoreo.

## 4. Modelo de datos (relacional; reemplaza la tabla única `docs` de la versión PHP)

Tablas mínimas (todas con `tenant_id`, `created_at`, `updated_at`, `deleted_at` cuando aplique, y `version` para concurrencia optimista):

- `tenants`, `plans`, `tenant_features` (funciones activables por plan: GPS, Monitoreo en vivo, Modo TV, Analítica, Excel, PDF, WhatsApp…), `branding` (nombre, logo, colores, **fondo del ícono de la app**).
- `users` (rol: `admin` —**en pantalla se llama «Coordinador»**; el único «Administrador» del producto es el dueño en el panel de licencias—, `operator`, `custodian`, `driver`, `recipient` [antes «visitante»]), `sessions` (token opaco con hash), `passkeys`, `totp_secrets` (cifrados), `trusted_devices`, `invitations` (código de un solo uso con vencimiento), `login_codes`.
- `clients`, `recipients` (destinatarios y sus canales), `drivers`, `custodians`, `trucks`, `routes`, `points` (con geometría PostGIS).
- `services` (guía, cliente, origen, destino, paradas, placa, precintos, chofer, custodio, frecuencia de reporte, estado: `scheduled` → `in_route` → `delivered`, más `stopped`/`incident`), `service_stops`.
- `reports` (fecha y hora **editables**, ubicación, nivel `ok`/`caution`/`critical`, texto, autor), `report_media` (fotos y notas de voz), `deliveries` (firma, fotos, recibido por), `approvals` (reportes de custodio que el operador aprueba), `incidents`, `panic_events`.
- `gps_devices` (protocolo, clave con hash, intervalo, asignación a camión/chofer/custodio), `gps_positions` (**particionada por mes**, índice por dispositivo y tiempo; purga automática configurable).
- `chats`, `messages`, `shift_minutes` (minutas de turno), `logbook`, `attendance`.
- `notifications_outbox` (cola con estado y reintentos), `bot_links` (chat de Telegram/WhatsApp vinculado a usuario), `api_keys`, `webhooks`.
- `audit_log` **encadenado con SHA-256** (cada fila guarda el hash de la anterior; se puede verificar que nadie lo alteró), con rol, antes y después.
- `consents` (aceptación de tratamiento de datos, con versión), `settings`.
- **Agregadas en PHP 1.7.8–1.8.7 (llévelas también):** `broadcast_lists`, `broadcast_contacts` (nombre, correo, telegram, `unsubscribed`, token de baja de 128 bits), `broadcast_campaigns` (asunto, título, cuerpo, botón, lista, canal correo/telegram/ambos, estado borrador/enviando/enviada, contadores), `broadcast_sends` (una fila por destinatario y canal, estado y error); `push_subscriptions` (usuario, endpoint, p256dh, auth, agente) y `push_sends` (historial); `update_restore_points` (archivos reemplazados por cada actualización, para deshacer); `security_events` (o vistas sobre `audit_log`) para el Centro de seguridad.

## 5. Funciones que debe tener (paridad con la versión PHP)

La especificación detallada está en `docs/MANUAL.md` (secciones 7 a 17) y en `docs/BITACORA.md` (decisiones y errores ya resueltos). Lista de control:

**Ingreso y seguridad**
- Ingreso **sin contraseña**: código de 6 dígitos por correo, Telegram, WhatsApp o SMS; **passkeys** (huella/rostro/PIN); app de códigos (TOTP). Pedir registrar un segundo método.
- **No revelar si un usuario existe** (respuesta señuelo con la misma forma y demora). Máximo 3 códigos cada 15 minutos.
- Custodios y choferes entran con su **cédula** y siempre con código; no ven pantallas intermedias.
- Activación de cuentas nuevas con **código de invitación**.
- Límite de intentos por usuario e IP, captcha configurable, sesiones con vencimiento, cierre de sesiones remoto, equipos de confianza.
- Permisos por rol aplicados **en el servidor** y probados para que nadie vea datos de otra empresa o de otro servicio (pruebas IDOR).
- Proxies de confianza configurables para leer la IP real.

**Operación**
- Itinerario (servicios programados), En ruta, Entregados (lista y tabla con barra de avance), Reportes en ruta (aprobación), Monitoreo en vivo, Mapa de GPS, Modo TV.
- Crear/editar servicio; reportes con foto y nota de voz; avisos de vía; registrar entrega (botón **verde**); botón de pánico.
- **Contador de reporte atrasado** que se reinicia al enviar un reporte.
- Identificar servicios con **la misma ruta** (insignia «Misma ruta ×N» junto a la ruta) y color por servicio.
- Detalle del servicio: «Ubicación actual» arriba; luego en fila: **Ingresar reporte** primero, **Ver en el mapa** al lado, **Aviso en la vía**; Registrar entrega junto a Ver en el mapa; el resto debajo.
- «Ver en el mapa»: GPS del chofer y del custodio, o la última ubicación reportada; ruta trazada de origen a destino y en qué parte va. Al seleccionar un servicio o punto el mapa hace zoom.
- Aviso de **inicio y cierre de turno** con envío de minuta para el operador.
- Panel de custodios y choferes: en celular los botones van **uno encima del otro**; entregados compactos.

**Comunicación**
- Correos de inicio, reporte y entrega con el diseño de la empresa e **imagen del mapa con la ruta real** (OSRM) ajustada para que se vea toda la ruta.
- Telegram con botones dentro del mensaje que **editan el mismo mensaje**; webhook automático con HTTPS. WhatsApp con botones y listas. SMS.
- Enlace público de seguimiento por servicio. Darse de baja de correos.

**GPS**
- Recepción de OwnTracks, Traccar Client, GPSLogger, Traccar servidor, Teltonika/Concox (pasarela) y webhook genérico; clave por equipo.
- **Límite correcto**: no bloquear a un equipo válido que envía seguido (descartar el exceso sin error); bloquear solo claves equivocadas repetidas (lección de la 1.6.83).
- Un punto guardado por intervalo configurado; posición en vivo del servicio; purga automática.

**Administración**
- Usuarios, catálogos, configuración de marca y país, integraciones, plantillas de interfaz (clara/oscura y estilos), preferencia de menú (arriba, lateral, abajo).
- Estadísticas con calendario, filtros, Excel e informe PDF.
- Respaldos diarios cifrados **también fuera del servidor**, restauración probada, monitoreo con alertas (servidor sin señal, cron detenido, disco, GPS).
- Planes y licencias por empresa (reemplaza el panel de licencias actual dentro del mismo producto, con rol `superadmin`).
- Privacidad: consentimiento con versión, descarga y supresión de datos, términos.

### 5.1 Agregado entre la 1.6.85 y la 1.7.0 (también debe estar en Custodiapp 2)

**Plantillas y marca**
- Plantilla «Moderna» (menú lateral con nombres, encabezado claro, indicadores con ícono, franja de color por estado, tablas con filas alternas). La **elige el administrador para toda la empresa** (o «cada equipo elige») y se aplica a todos los roles, a la pantalla de ingreso, a la página pública de seguimiento y a los **correos** (con sus colores si no hay colores propios).
- La plantilla respeta los **colores de Personalización** (acento y color de barra de la empresa). Nunca texto claro sobre fondo claro: haga una prueba automática de contraste (todas las letras e íconos ≥ 3:1) en modo claro y oscuro, en cada versión.
- **Dos logos** del proveedor: para fondo oscuro y para fondo claro; cada pantalla y correo usa el que corresponde a su fondo.
- Interruptor para mostrar u ocultar «Tengo un código de invitación» en el ingreso.

**Planes y licencias (30 funciones, 4 planes escalonados; redistribuidos en 1.9.0)**
- Básico (9): correo, fotos, panel de custodios, Excel, dashboard, minutas, enlace público, cumplido, detalle de carga.
- Profesional (19): + Telegram, WhatsApp, chat, notificaciones push, analítica, informes PDF, monitoreo en vivo, panel de destinatarios, archivo mensual, Centro de seguridad.
- Empresarial (24): + GPS, mapa de GPS, SMS, entrega pactada, difusión.
- Total (30): + modo TV, plantilla Moderna, alertas de GPS, bot de consultas, API externa, auditoría verificable.
- **Toda función de la licencia se cumple en el servidor** (no basta con ocultar el botón): la API responde 402 si el plan no la incluye; la baja de push y de difusión siempre se permite. Una licencia guardada antes de existir una función la conserva activa hasta que se edite la ficha del cliente.
- «Mi membresía» muestra **todas** las funciones con ✓/✕.
- Panel de licencias (superadministrador): métricas del negocio (ingreso mensual recurrente, proyección anual, promedio por cliente, tasa de bloqueo, en prueba, instalaciones desactualizadas, ingreso por plan); prueba gratis de 14 días; versión instalada de cada cliente con aviso «Desactualizada»; exportar/importar clientes CSV (celdas que empiezan con = + - @ neutralizadas); ficha del cliente con pestañas; lista de clientes con clave oculta y botón copiar; mensajes de contacto en lista con ventana de detalle; **actualizaciones por grupos** (piloto primero, luego liberar; los demás no la ven ni la descargan).
- **Pago en línea con Mercado Pago** (Checkout Pro): el cliente paga 1/3/6/12 meses desde Mi membresía; el webhook verifica la firma `x-signature`, consulta el pago en la API (fuente de verdad), exige estado «approved», cobro pendiente con el mismo monto y moneda, y no registra dos veces el mismo pago; luego renueva, emite factura y avisa. Token y clave del webhook cifrados.

**GPS del custodio y del chofer**
- Se identifica **al iniciar sesión**: el teléfono se registra solo como equipo GPS asignado a esa persona (clave nueva en cada registro; la vieja deja de servir).
- Tres formas de enviar: (1) app web instalada desde el navegador: solo con la app abierta (botón «Mantener GPS activo» = Wake Lock); (2) app compilada con **servicio nativo propio**: Android servicio en primer plano que envía directo al servidor, sigue con la app cerrada, se reanuda al reiniciar el teléfono, botón de optimización de batería; iPhone ubicación en segundo plano + cambios significativos; (3) **SMS firmado sin internet** (HMAC con clave estable por persona, anti-repetición por hora, recibido por app pasarela Android o número virtual tipo Twilio).
- Sin señal: cola local de hasta 500 puntos enviada en orden.
- Una persona puede tener **varios GPS** (la app y Traccar): el mapa muestra todos y la ubicación usa la señal más reciente.
- Límite de envíos: **no bloquear** a un equipo válido que envía seguido (aceptar y descartar el exceso); bloquear solo claves equivocadas repetidas.
- En el mapa aparece «Teléfono · nombre»; las posiciones por SMS se marcan «SMS».

**Sesión e ingreso**
- En las apps de Android/iPhone (compilada o instalada en la pantalla de inicio) la sesión **no caduca**; solo se cierra al salir, desde «Sesiones» o al desactivar al usuario. En el navegador, 30 días renovables.
- Custodios y choferes entran con su cédula **sin ver nunca** un formulario de tipo de documento; si hay error vuelven a la pantalla normal.

**Operación y pantallas**
- Guía automática: **ABR-AAMMDD-NNN** (abreviatura del cliente, editable en su ficha; consecutivo del día para todos los clientes; la guía escrita a mano se respeta).
- Pánico: se registra solo como novedad crítica; la alerta del operador abre **el servicio** (no una lista de aprobación).
- Detalle del servicio: «Ubicación actual» debajo de guía y precintos. En el celular: Ingresar reporte (línea), Registrar entrega verde (línea), Ver en el mapa + Aviso de vía (misma línea), Editar + Duplicar, Informe PDF (línea).
- Entregados: todas las vistas muestran todos los servicios juntos; el mes se elige con el filtro.
- Monitoreo: botones de vista a la derecha del título; rutas abreviadas alineadas (letra de ancho fijo).
- Usuarios en vista de lista en el celular: lista compacta real (filas con línea divisoria), distinta de las vistas de tarjetas.
- Modo TV en el celular: pantalla completa y Salir juntos arriba a la derecha; hora pequeña.
- «Requieren atención» del Dashboard: guía y precinto, **sin placa**.
- **Centro de seguridad** (1.7.8, solo admin): salud del servidor en tarjetas de colores, actividad sospechosa de 7 días (por IP y usuarios con 3+ IP), sesiones abiertas con cierre individual (id = 12 caracteres de la huella, nunca el token), integridad de archivos con manifiesto SHA-256 generado al empaquetar + revisión diaria con aviso, y errores con número de incidente E-AAMMDD-XXXX visible al usuario y buscable en el Centro.

### 5.2 Agregado en la versión PHP 1.7.8 a 1.9.0 (paridad obligatoria)

**1.9.99 — corregir reportes pendientes**: `propuesta_editar` (path, cambios): el custodio o chofer solo los suyos; coordinador y operador cualquiera; solo mientras `rev = pendiente`; campos permitidos: ubicacion, coords (lat,lon), novedadTipo, novedad, estado (cargue/ruta/detenido/novedad/entregado/programado), recibeNombre, recibeDoc; deja `editado` y `editadoPor`. `propuesta_resolver` acepta `cambios` y los aplica antes de aprobar. `reporte_sala` acepta `fotos` (ids ya subidos, máx. 8) y `parada` ({a: llego|salio, i, n}) como el reporte del custodio (1.9.100). **1.9.101 — `servicio_cerrar`** (servicioId, tipo suspendido|cancelado, motivo): publica el último reporte como novedad («Servicio suspendido/cancelado») y deja el servicio en estado entregado con `cierre`, `cierreMotivo`, `cierreEn`, `cierrePor`; las listas lo muestran como Suspendido/Cancelado.
**1.9.103 — passkeys dentro de la app Android**: `GET /.well-known/assetlinks.json` (ruta `?r=assetlinks`) publica el paquete `com.custodiapp.campo` con las huellas SHA-256 del certificado de la app y los permisos `handle_all_urls` y `get_login_creds`. `wa_origen_ok` acepta, además del origen web, `android:apk-key-hash:<base64url del SHA-256 del certificado>` solo para esas huellas (lista fija en `lib/app_firma.php` más `android_huellas` en la configuración). La app usa Credential Manager con las mismas opciones de `login` (passkey como segundo paso o `pk_directo`) y de `dos_pasos` (`passkey_opciones` y `passkey_registrar`); al entrar a la sala, si la cuenta no tiene passkey, se le pide registrarla.
**1.9.108 — sala completa en la app y fichas**: correo de código con el código una sola vez (seleccionable); «Nuevo reporte» universal (elegir servicio); ficha PDF común `fichaDocHtml` para custodio/chofer/camión; camión con `foto`; operador con permisos `crearSrv/eliminar/aprobar/registros/flota` también en la app (ocultar lo que no puede); Usuarios del coordinador con `usuario_crear/editar/desactivar/dos_reset` (al editar, reenviar los campos que no se muestran: el servidor los reemplaza); destinatarios con `clientes[]` y canales `mail/tg/wa/sms`; rutas usadas = pares origen→destino de los servicios (sin ejemplos); firma con pie (quién · rol, fecha y hora, ubicación).
**App 1.5.40 — editar listas en pantalla completa y menú de la sala en grupos**: Clientes, Destinatarios, Rutas, Puntos y Ciudades se editan en una pantalla completa (no en una ventanita) con tarjetas por sección, ícono en cada campo, teclado según el dato (correo, teléfono, números), el error debajo del campo que falla (`catalogoError`: correo válido en destinatarios; nombre en clientes, ciudades y puntos; coordenadas en puntos; salida y destino distintos en rutas), «Guardar» flotante y confirmación «¿Eliminar …?» antes de borrar; la lista muestra los canales activos del destinatario y cuántos destinatarios tiene cada cliente. El menú lateral de la sala va en grupos (Operación, Registros, Administración) y las preferencias quedan plegadas. Los datos que se guardan no cambian. **Todo teléfono de un formulario lleva indicativo**: selector de país delante del número (misma lista que la web, por defecto el país de la empresa) y se guarda «+58 4141234567»; un número viejo sin indicativo se completa al abrir el formulario. Telegram siempre «@usuario» (un número de chat queda sin @). Tipo de documento en lista (TIPOS_DOC). Listas largas de elección (destinatarios de un cliente, clientes de un destinatario) con buscador y los elegidos primero. Rutas habituales con mapa de la ruta por carretera y km y horas calculados (OSRM distance/duration); ciudades con `codigo` de 3 letras.

**1.9.107 — revisión única y estado compartido**: `propuesta_tomar` (POST `path`) da el turno de revisión (clave única en `ajustes` `apr:<sha1>`, `hora|uid`, vence en 2 min); `tgs_aprobar`/`tgs_rechazar` lo toman también; la sincronización rechaza cambiar `rev` de un reporte ya revisado o en revisión por otro. Al llegar «En el punto de salida, esperando la carga» el servidor escribe `servicios/<id>.enSalida = {t, por, uid}` y el botón principal se decide con ese dato (no con los reportes propios). La app guarda la ruta de `nav_ruta` (salida→entrega) y los mosaicos del corredor antes de salir.

**1.9.106 — paradas y documentos**: la acción de parada prioriza la parada activa (`llego` sin `salio`), aunque esté fuera de orden; las anteriores sin `llego` cuando ya hay una posterior marcada son «saltadas» (no se piden). `enlace_servicio` (POST `servicioId`) devuelve `tokenPublico` y lo crea si falta, para quien puede leer el servicio. Las horas de `paradasEst` se guardan en milisegundos: muéstrelas como fecha.

**1.9.105 — passkey del custodio y seguridad de la app**: `login_escolta` acepta `pk_directo` (sin captcha ni código: pide la passkey del usuario escolta de esa cédula y la verifica con huella/PIN obligatoria, `userVerification: required`); `dos_pasos` para el rol escolta solo lista, registra (`passkey_opciones`, `passkey_registrar`) y quita passkeys. `config/general.seguridad.pkCampo` (por omisión verdadero: la app pide registrar la passkey al custodio o chofer) y `seguridad.bloqueoApp` (la app pide huella/PIN al abrir y tras 5 min). App: paradas ordenadas por su posición sobre la línea de la ruta origen→destino (o por distancia al origen) y ruta por carretera que pasa por ellas (OSRM).

**1.9.104 — etiquetas y fallos de la app**: «Imprimir etiquetas» genera un PDF con páginas de 283,46 × 425,2 pt (10 × 15 cm), una por bulto («n / N», por omisión `bultos`): empresa, guía con Code 128, DESDE (origen y `origenDir`), PARA (destino y `destDir`), cliente, precintos, carga, peso, placa, salida y QR de `seguimiento.html?t=`. `POST app_fallo` (con sesión, máx. 20/h) guarda en la bitácora un resumen en `detalle` (255) y la pila en `despues` (4000), nivel «aviso». `fcm_leer_google_services` acepta la app nativa `com.custodiapp.campo` (`appIdNativa`, `apiKeyNativa`) además de la anterior; la app nativa arranca Firebase con esos datos (sin google-services.json en el APK).

**Nombres**
- Los administradores de cada empresa se llaman **«Coordinador / Coordinadores»** en todas las pantallas, correos, mensajes y el instalador (en/pt: *Coordinator* / *Coordenador*). «Superadministrador» es solo el dueño en el panel de licencias. No cambie la palabra en «administrador de archivos», «administrador del servidor» ni «administrador de Microsoft 365».

**Centro de seguridad** (solo coordinador)
- Tarjetas verde/amarillo/rojo: base de datos, versión del motor, disco libre, RAM, carga de CPU, última tarea programada (cron), último respaldo, correos atascados, licencia, HTTPS, integridad de archivos, bitácora sellada, **copia de respaldo fuera del servidor** y **prueba de restauración**.
- Actividad sospechosa de 7 días: conteo por tipo (código incorrecto, captcha, custodio rechazado, sesión rechazada, GPS/SMS rechazado), IP con 3+ intentos, usuarios que entraron desde 3+ IP, eventos críticos.
- Sesiones abiertas (usuario, equipo, IP, último uso) con «Cerrar» por sesión; la propia se marca y no se puede cerrar desde ahí. El id que viaja al navegador son los 12 primeros caracteres del hash del token, nunca el token.
- Integridad: manifiesto SHA-256 de los archivos de código generado al empaquetar; revisión diaria con aviso crítico (máx. 1 cada 12 h); el hash del manifiesto se fija la primera vez por versión. `instalar.php` y `config.ejemplo.php` son opcionales (el instalador se borra solo).
- Errores con **número de incidente** `E-AAMMDD-XXXX`: el usuario lo ve en el mensaje; queda en la bitácora y en el log con archivo:línea; el Centro lista los últimos 30.
- Tabla de **compatibilidad del servidor** contra la matriz (`docs/COMPATIBILIDAD.md`).

**Difusión por correo y Telegram** (solo coordinador; también en el panel de licencias para que el dueño escriba a sus clientes)
- Listas **automáticas** que se llenan solas desde los registros: Destinatarios de reportes, Custodios (activos), Choferes (activos), Clientes (correo de la ficha + contactos guardados del cliente). No se editan a mano; quien se borra del sistema sale; quien se dio de baja sigue de baja. Panel de licencias: «Todos los clientes».
- Listas propias: se crean con nombre y se llenan **eligiendo con casillas de la base de datos** (pestañas por tipo, buscador, «marcar todos los visibles») o pegando líneas (`nombre, correo, @telegram/teléfono`, columnas de Excel). Sin duplicados.
- Campaña con **formato ya definido** (plantilla con la marca de la empresa): asunto, título, mensaje (`**negrita**`, `{nombre}`, enlaces https automáticos), botón opcional (solo `https://`), lista y canal. Vista previa de correo (iframe aislado) y de Telegram, envío de prueba, confirmación para enviar, envío por tandas con barra de avance (lo continúa el cron), duplicar, borrar.
- Cada persona recibe su propio mensaje (nunca CC/BCC masivo) con **enlace de baja de un clic** (página pública en 3 idiomas).

**Notificaciones push a custodios y choferes** (coordinador y operador)
- Web Push estándar: VAPID ES256 + cifrado aes128gcm (RFC 8291/8292). El teléfono se suscribe solo al aceptar «Permitir notificaciones». Envío a todos, solo custodios, solo choferes o personas elegidas; historial con entregadas/total. Suscripción vencida (404/410) se borra.
- Solo se aceptan endpoints de FCM, Mozilla, Apple y Windows con **formato estricto** (sin `@`, `\`, `#`, puerto ni credenciales) y el host escrito igual al que lee el parser (lección 11).
- iPhone: solo desde iOS 16.4 con la app en la pantalla de inicio. Apps nativas: requieren Firebase (pendiente).

**Fotos y firma de custodios y choferes**
- Fotos **solo de la cámara** (`capture="environment"`) y se rechaza un archivo con fecha de más de 3 minutos (galería).
- Cada foto lleva **sellada** una franja: nombre · Custodio/Chofer, fecha y hora de la empresa, latitud/longitud ± precisión (o «Ubicación no disponible (GPS apagado)»).
- La **firma de entrega** se dibuja en un recuadro que con el teléfono vertical aparece **girado 90° (apaisado)** para firmar a lo ancho; se recorta el blanco; al subirla se le agrega debajo (sin taparla) «Firma tomada por: nombre · rol», fecha/hora y ubicación.

**Sesiones (1.9.0)**: en el Centro de seguridad, «Cerrar todas las demás sesiones» borra todas las sesiones abiertas menos la del coordinador que lo pide (queda en la bitácora de seguridad).

**Bot de Telegram propio de cada empresa (1.9.0)**: cada empresa usa su propio bot (token en el instalador o Integraciones). Al guardar el token y cada vez que cambian los datos de la empresa (cron, con huella para no repetir), el servidor llama `setMyName` (64), `setMyShortDescription` (120), `setMyDescription` (512, con teléfono, WhatsApp, correo y web), `deleteMyCommands` y `setChatMenuButton` por defecto. El menú del bot usa el nombre de la empresa.

**Notificaciones push (1.9.0)**: listas propias de custodios/choferes (tabla `push_listas`: id, nombre, ids JSON); solo se guardan ids de custodios/choferes activos; se envía a una lista o a una sola persona.

**Plantilla «Moderna» (1.9.0)**: antes se llamaba «Centro de mando» (valor interno `moderna`).

**Bot de Telegram**: solo botones dentro de los mensajes (inline); al primer contacto se retira el teclado fijo antiguo («1 2 3 4 5 Menú») con `remove_keyboard` y se borra ese mensaje.

**Plantilla «Moderna»**: logo blanco sobre encabezado blanco → el logo va sobre una placa oscura si no hay «logo para fondo claro»; con colores de Personalización (combinaciones listas) el encabezado toma el color de barra. Botón Pánico siempre rojo con texto blanco.

**Nuevo servicio**: al elegir el cliente se marcan solos sus destinatarios; si se cambia de cliente se quitan los agregados por el anterior (no los manuales).

**Mapa de GPS (lista)**: nombre arriba; «Guía · origen → destino» abajo en 12 px con «…». Los controles del mapa nunca pasan sobre la barra superior.

**Instalador**: el bloque del primer usuario se llama «Coordinador»; la app de códigos (TOTP) se comprueba al escribir los 6 dígitos o con «Probar código de la app» y **queda guardada** (no se vuelve a pedir el código al final, que ya habría vencido). La prueba de Telegram distingue: webhook activo en otro servidor (token válido, lo explica), sin mensajes en 24 h (pide /start), toques de botón, número de chat (ID).

**Actualizaciones**: antes de instalar se guarda un **punto de regreso** con los archivos que se reemplazan (2 últimos). Si falla a la mitad, se revierte solo. Botón **«Deshacer actualización»** (pide código de confirmación; no toca datos).

**Respaldos**: diario y cifrado (AES-256-GCM); copia automática a almacenamiento S3/R2/Wasabi si está configurado; **prueba de restauración semanal** sin tocar la base (descifra, cuenta registros/servicios/usuarios, alerta crítica si falla).

**Restauración completa (1.9.72)**: restaurar repone documentos, usuarios **con su app de códigos**, ajustes y chats de Telegram en UNA transacción. Lo que es estado propio del servidor no vuelve atrás: ancla de auditoría, migraciones, licencia, desplazamiento del bot, estado de respaldos e integraciones, contadores y códigos de un solo uso. Lista blanca explícita en `RESP_AJ_LOCAL` / `RESP_AJ_LOCAL_PREF`. En MySQL cree las tablas ANTES de abrir la transacción (un CREATE TABLE confirma la transacción abierta).

**Rotación de la clave con diario (1.9.72)**: diario en disco, servicio en «mantenimiento» (503) mientras exista, todo preparado aparte y verificado, UN punto de confirmación (la transacción de la base con una marca del id del diario), después solo renombres repetibles. `recuperar` deshace o termina según la marca. También vuelve a cifrar los secretos de ADENTRO de los respaldos.

**Paradas por GPS (1.9.72)**: marca por servicio de la última posición evaluada (común a todos sus equipos); se ignoran posiciones más viejas que la marca o anteriores al inicio de la ruta; la salida debe ser posterior a la llegada; se escribe sobre el servicio releído con bloqueo y solo el campo que cambia, marcado como escrito por el GPS para que una app con datos viejos no lo pise.

**Reportes (1.9.72)**: el enlace de mapa de un reporte sale solo con coordenadas adjuntas (nunca buscando el texto de la ubicación). En el reporte del coordinador u operador la ubicación del GPS no se adjunta sola: se toca «Ubicación del GPS». Las tarjetas del chofer y los custodios en el correo llevan solo iconos (llamar, WhatsApp, Telegram), solo los canales que la persona tiene, en una columna. Cuide que cada botón tenga un atributo `data-*` propio: dos funciones con el mismo atributo dejaron «Editar reporte» sin funcionar desde 1.9.18.

**Diseño de documentos (1.9.73)**: el coordinador elige el diseño de cada documento (correo de novedad, correo de cumplido, PDF, link público): clásico o plantillas A (compacto), B (línea de tiempo) y C (ejecutivo), y qué mostrar (mapa de rutas, equipo, botones de contacto, paradas). Un solo modelo de datos alimenta todas las plantillas. Los correos, en tablas con estilos en línea, apilados en el celular. Todos llevan logo, guía con código de barras, colores por gravedad (normal, precaución, crítica, inicio, entregado) y datos de la empresa al pie. El mapa muestra la ruta planificada punteada y el recorrido real (GPS de todos los equipos del servicio, o los reportes con ubicación). El PDF del cumplido trae QR de verificación. El link público se adapta a 1, 2 o 3 columnas.
**Diseño de documentos (1.9.74)**: pantalla propia «Diseño de correos y documentos» con Clásico/A/B/C para correo de novedad, correo de cumplido, PDF del reporte (`docs.pdfr`) y PDF del cumplido (`docs.pdfc`); link público Clásico/A. «Ver ejemplo» con datos de demostración que no se guardan y «Enviar un correo de prueba» (`docs_ejemplo`, `docs_prueba`, solo coordinador). El **cumplido** (correo y PDF) lleva chofer y custodios con documento, vehículo y placa después de los datos del cliente y antes del mapa (con él cobran); en los correos de novedad las cédulas siguen la opción «ocultar». Equipo en 2 columnas en PC. Llegada estimada y avance: horas/km de la ruta del catálogo o estimación (línea recta × 1,3, 50 km/h + 30 min). Link público: selector ES/EN/PT, «Descargar reporte/cumplido (PDF)» (`?imprimir=`), firma y foto al entregar, km planificados/recorridos y modo `?ejemplo=`. PDF de trazabilidad GPS con el mismo formato.
**1.9.75**: la pantalla de diseño trabaja con borrador y botón Guardar; miniaturas por diseño; «Ver ejemplo» en ventana emergente. Link público: ruta planificada por carretera (OSRM), datos del servicio primero, «En vivo» solo con posición de menos de 15 min. Llegada estimada: con posición = ahora + km que faltan a 50 km/h (nunca antes de lo planificado); sin posición solo si no está vencida.
**1.9.77**: códigos por motivo (`cod_motivo`: ingreso, metodo, actualizar, deshacer, restaurar, restaurar_archivos, borrar_fotos, restablecer, contacto, dos_pasos, suprimir, telegram) en es/en/pt; plantilla de correo del sistema nueva; diseños D/E (correos y PDF) y B/C del link público; pantalla de diseño en acordeón.
**1.9.78**: modo claro y oscuro. `correo_modo_oscuro($html)` (servidor/lib/correo_oscuro.php) se aplica a todo correo en `correo_transporte`: recorre los estilos en línea, a cada fondo claro, texto oscuro o borde le pone una clase `dkbN/dktN/dkdN` y genera el equivalente oscuro dentro de `@media (prefers-color-scheme:dark)` (color-scheme «light dark»). Fondos medios u oscuros (botones, franjas) y su texto no cambian; las imágenes no reciben fondo; `.bw` (código de barras) sigue blanco; `img.lg` (logo) con fondo blanco; iconos `-k.png` se invierten. Link público: clásico con @media en el CSS; A/B ponen `body.n-oscuro` según `matchMedia` y usan la paleta de niveles `NCD`; C siempre oscuro. Panel: «Ver ejemplo» del correo con Claro/Oscuro (en oscuro reemplaza la @media por `@media all`). PDFs siempre claros.
**1.9.79**: todos los correos con la misma plantilla (contacto, pago reportado, panel de licencias: `lic_correo_html($d,$titulo,$cuerpo,$pie,$ancho,$o)` con `tono`, `etiqueta`, `filas`, `codigo`, `vence`; `lic_mail` aplica el modo oscuro con `licencias/lic_oscuro.php`, copia de `correo_oscuro.php`). Aviso de actualización: si `av_version_disco()` ≠ `RCC_VERSION` (la petición corre código viejo) se guarda en `av_crit_pend` y lo envía `sync` con `aviso_critico_pendiente()`.
**1.9.80**: correos editables. `servidor/lib/correos_editables.php`: catálogo `ce_catalogo()` (24 correos: reporte, cumplido, panico, inicio, equipo_nuevo, coord_equipo, ataque, critico, 13 `cod_*`, respaldo, prueba_salida, difusion; textos originales sacados de `av_t`/`cod_motivo`), `ce_txt($clave,$campo,$L,$def,$vars)`, `ce_activo`, `ce_copias` (≤5, en copia oculta), `ce_enviar`, `ce_html` (texto plano → párrafos escapados), `ce_vista` (vista previa con borrador). Guardado en `config/general.correosTx` (¡`config/general.correos` es otra cosa!) y `correosDis` {dis: tarjetas|franja|minimal, color}. `correo_plantilla` aplica el diseño y el color. API: `correos_catalogo`, `correos_vista`, `correos_prueba` (solo coordinador). Códigos y pánico no se apagan; códigos sin copias. Licencias: `lic_ce_cat`, `lic_ce`, `lic_ce_on`, `lic_ce_cc`, `lic_mail_ce`, página `?correos=1`, acción `correos_tx`, vista `?correos=1&vista=clave`.
**1.9.81**: PDF del reporte y del cumplido: `pdfNuevoHtml` deja el diseño A como estaba y para B–E llama a `pdfVariante(V, partes)`, que arma una composición propia (B línea de tiempo, C ejecutivo/constancia con Georgia, D tarjetas, E minimalista). La prueba `v1981_pdf_disenos.js` exige que ningún par de diseños comparta más del 60 % de sus estilos.
**1.9.82**: fotos del reporte en el correo: `correo_foto_url($id)` = `api/index.php?r=pub_img&id=…&f=HMAC(clave maestra)`; `correo_incrustar` las convierte en `cid:` (SMTP/mail) y Resend las manda como adjuntos con `content_id`; con Brevo se cargan del servidor con la firma. `crep_armar` adjunta las fotos guardadas si la app mandó la lista vacía; galería `crep_galeria` en todas las plantillas; cumplido con firma y foto aunque no estén en `pubImgs`; `crep_fuente` agrega «Reportó: nombre»; `ct_nom($M)` respeta «solo el logo» (también `pdfNuevoHtml` y el link público con `d.cabecera`). Link público: `nUni()` une etapas, reportes y dudas en una tarjeta; máximo dos columnas.
**1.9.83**: paradas marcadas a mano: el reporte lleva `parada {i, a: llego|salio, n}` (tipos «Parada …»/«Reanuda la marcha»); `extraServicio` escribe `paradasEst[i] = {llego, salio, por, porS, manual}` y copia las coordenadas del reporte a `paradasP[i].coords` si no tenía; `i = -1` agrega una parada extra. El primer reporte solo es «salió» si no es de antes de salir (`crep_antes_salida`). La cola sin conexión retiene los cambios que referencian una foto que aún no subió. Todo documento del servicio (correo, PDF, cumplido) muestra quién reportó (nombre real del custodio + quién aprobó) y «Sala de control a cargo» = nombres únicos de `porNombre` (reportes de la sala) y `aprobadoNombre`.
**1.9.84**: un solo botón «Paradas»; el formulario ofrece por cada parada la acción que falta (`llego|i` o `salio|i`), las completas deshabilitadas y `llego|-1` (no programada); elegir llena tipo, estado y ubicación. En el correo el reenvío va dentro del bloque de la novedad; «Reportó» siempre; la sala a cargo une «Nombre (Telegram)» con «Nombre (Rol)».
**1.9.85**: el botón de paradas dice la acción que toca («Registrar parada» o «Reanudar marcha») y el formulario en modo parada oculta ubicación, estado y tipo (se derivan de la parada); la ubicación solo para una parada no programada.
**1.9.86**: los PDF nuevos listan las fotos de todos los reportes (fecha · lugar · quién); la copia local de una foto se borra al subirla para que se vea la sellada; el correo adjunta las fotos guardadas en el servidor.
**1.9.87**: auditoría de todas las rutas sin sesión y por rol (prueba que recorre los `case` de la API); fotos siempre sin EXIF/XMP con la orientación aplicada; búsqueda de claves antes de empaquetar.
**1.9.88**: paradas del servicio con ubicación (no hora); «en el punto de salida» se muestra como «llegó al punto de salida y espera la carga» con quién y dónde, sin renombrar el tipo de evento.
**1.9.98**: una novedad antes de iniciar (programado o en cargue, sin «Inicio de ruta» ni estado «ruta») no cambia el servicio fuera del itinerario: queda programado, o en cargue si la novedad es de cargue; el reporte conserva su estado. Misma regla en el cliente y en el servidor. Lección: el captcha de Google en una vista web embebida debe ir a pantalla completa.

**1.9.97**: los reportes de un convoy se avisan a la sala una sola vez (el primero del grupo) con «Aprobar todo el convoy»; aprobar es idempotente (reclamo atómico). Lección: una opción que multiplica envíos debe empezar apagada.

**1.9.96 (aprobar desde la app)**: `r=propuesta_resolver {path, aprobar, motivo}` para coordinador u operador con permiso «aprobar»; reutiliza la aprobación del servidor de Telegram (copia al servicio, correo, aviso). Lección: un solo camino de aprobación en el servidor para web móvil, Telegram, WhatsApp y apps; nunca repetir la lógica en cada cliente.

**1.9.96**: orden de reportes del custodio o chofer: primero «En el punto de salida, esperando la carga» (estado cargue), después «Inicio de ruta», luego los normales; si la sala rechaza el aviso de salida, se vuelve a pedir. La sala no tiene ese paso previo. Lección: la regla vive en un solo lugar (`repToca`) y se usa en cada puerta de entrada al formulario.

**1.9.95**: lista «En Ruta» con los servicios que tienen reportes por aprobar primero (por antigüedad del pendiente) y la marca «Por aprobar».
**1.9.94**: solicitudes de cambio de ficha del custodio/chofer en `fichacambios/<uid>` (solo por `r=ficha_*`; whitelist por tipo; aprobar copia a la ficha + `fichas_propagar` + invitación); `chofer_ocupado` (un chofer, un servicio sin entregar); paradas plegables, salida/entrega como ubicación, destinatarios en ruta, `presentes` en «punto de salida».
**1.9.93**: capas de pantalla completa fuera de las ventanas con `backdrop-filter`; app nativa Android de campo (Compose, Material 3 Expressive) con la misma API.
**1.9.92**: paradas elegidas en un mapa con la ruta trazada (agregar, mover, quitar, ordenar por recorrido); miniatura inmediata de fotos con la original como respaldo; destinatarios compactos con ventana de edición.
**1.9.91**: sello de fotos con la calidad configurada (no 85 %), tabla de calidad única `foto_calidad()`, subida de 3 fotos en paralelo.
**1.9.90**: cola de correos: primero el correo (un envío con copia oculta para todos), Telegram después de responder; fotos de Telegram en álbum con `file_id` reutilizado; reintentos con espera creciente y prioridad para los correos de la sincronización; la app no reenvía fotos ya subidas.
**1.9.89**: paradas por el bot de Telegram (mismas opciones que la app) y la marca de parada aplicada también en el servidor al aprobar/publicar (`tgs_parada_marcar`); diagnóstico «Probar mapa de las fotos».

**Iconos**: favicon (.ico + PNG 192) también en la página pública de seguimiento; ícono de iPhone 180 px sin transparencia; ícono «maskable» con 10 % de margen; favicon por defecto en el panel.

### 5.3 Agregado en la versión PHP 1.9.1 a 1.9.11 (paridad obligatoria)

**Usuarios y formularios**
- «Editar» un usuario (operador, coordinador, visitante) abre siempre el formulario de edición del mismo usuario; nunca uno de alta. Si es visitante, su destinatario (mismo correo) se actualiza con los mismos datos. (Error de la 1.9.0: el visitante abría «Agregar destinatario» y al guardar se creaba otro usuario.)
- **Orden único de campos** en todo formulario de personas (operador, coordinador, visitante, destinatario, custodio, chofer, edición): Nombre · Usuario · Documento · Correo · Teléfono · Telegram · (cargo, empresa, horario). Es memoria muscular del operador: no lo cambie.
- En el celular, vista de lista/cuadrícula/tarjetas de Custodios, Choferes y Clientes: teléfono, correo y GPS alineados con el nombre y el documento.
- Centro de seguridad: «Cerrar todas las demás sesiones» (todas menos la del coordinador que lo pide; queda en la bitácora de seguridad).

**Planes y licencia (31 funciones)**: Básico 9 · Profesional 19 · Empresarial 25 · Total 31 (cada uno incluye el anterior). Toda función se cumple **en el servidor** (402 si el plan no la incluye), no solo ocultando el botón; la baja de push y de difusión siempre se permite. Funciones nuevas: `push`, `difusion`, `centro_seguridad`, `wa_crm`. Una licencia guardada antes de existir una función la conserva activa hasta editar la ficha. La plantilla «Moderna» se muestra como **beta**.

**Planes y licencia (1.9.67: 41 funciones)**: Básico 11 (+manifiesto, escáner) · Profesional 24 (+navegación, convoy, portal del cliente) · Empresarial 34 (+geocercas, recorrido, flota, permisos por operador) · Total 41 (+telemetría). Cada plan lleva en el panel «para quién es» y «por qué vale su precio». Una función que la licencia **no nombra** queda activa (clientes de antes); sin la función, la app la oculta y el servidor la rechaza (navegación y convoy con 402; el visitante no crea solicitudes; sin «permisos» el operador tiene todos; sin «telemetría» no hay alertas de telemetría).

**Auditoría 1.9.68 (paridad obligatoria)**
- **Odómetro.** Guarde por separado la última lectura **validada** y la **pendiente**. Una sospechosa nunca es la referencia de la siguiente. Registre cada episodio (equipo, anterior, recibido, hora de medición, cantidad, motivo, estado, quién resolvió). El coordinador aprueba o rechaza, y solo una validada toca el kilometraje.
- **Posición GPS.** Avance con un UPDATE condicional por hora (`WHERE ultimo < ?`) y `rowCount`. Nunca decida con lo leído antes de la petición. La telemetría y el servicio se tocan solo si se aceptó el punto.
- **Sensores.** Rangos por sensor y unidad, configurables. El tope de odómetro por desconexión: 150 km/h hasta 10 h; después 62,5 km/h.
- **Respaldo de archivos.** Cifrado por bloques, SHA-256 por archivo, registro final. Restaurar comprueba todo antes de escribir. El respaldo de datos lleva la tabla de archivos.
- **Sesiones.** Tope absoluto (180 días teléfono, 90 navegador), 30 días sin uso, rotación cada 7 días con 3 días de gracia, sucesor revocable. El cliente pide la rotación con un encabezado y guarda el token nuevo.
- **Ingreso.** Un usuario inexistente recibe una lista de métodos estable y verosímil.
- **Clave GPS.** Por encabezado; la que va en la URL solo por compatibilidad, anotada y que se pueda apagar.
- **Librerías.** Locales, con versión en la ruta y SRI.
- **Sesiones (1.9.69).** Rote con un UPDATE condicional (`sucesor IS NULL`) en una transacción. Use una familia por cadena de tokens. Revoque la familia entera al cerrar sesión, y guarde marcas de revocados para registrar si los reutilizan.
- **Odómetro (1.9.69).** Apruebe en una transacción con estado condicional y compare-and-swap. Lea, calcule y escriba la telemetría dentro de una transacción.
- **Copia externa (1.9.69).** Suba por streaming con Content-MD5, use estados separados (local, externo, verificado y restauración) y reintentos idempotentes.
- **Respaldo de datos (1.9.70).** Por bloques: una línea JSON por registro, bloques comprimidos y cifrados, y un registro final con el hash de todas las líneas. Se restaura por partes en una transacción. El mapa de cada función está en `docs/flujos/flujos.html`: úselo como lista de paridad.
- **Rotación de la clave maestra (1.9.69).** Por consola. Descifre todo con la clave vieja y compruebe antes de tocar nada. Respaldo con la vieja. Vuelva a cifrar base, configuración y respaldos con la nueva, verifique y reemplace en una transacción. No deje la clave vieja en el disco.

**CRM de WhatsApp** (coordinador y operador; API oficial de Meta, nunca WhatsApp Web)
- El mismo webhook firmado (`X-Hub-Signature-256`) guarda cada mensaje entrante (texto, botones, ubicación, contacto, archivos como texto con ícono) sin duplicar por `wamid`, y los estados enviado → entregado → leído (nunca retroceden; fallido aparte).
- Bandeja con filtros (abiertos, sin leer, mis chats, cerrados, etiquetas) y búsqueda; ficha con nombre, hasta 8 etiquetas, asignado (solo coordinador/operador) y nota interna; cerrar/reabrir (se reabre sola si el contacto escribe); reconoce custodios, choferes, clientes y destinatarios por los últimos 9 dígitos.
- Texto libre solo dentro de las 24 h desde el último mensaje del contacto; fuera de esa ventana o a un número nuevo, **plantilla aprobada** (nombre `[a-z0-9_]`, idioma, hasta 10 parámetros). Las respuestas del bot también quedan en la conversación. Actualización cada 8 s; en el celular, lista o chat con «←».

**Correo de entrega**: debajo del mapa, la **firma de quien recibe** (nombre y documento, fecha y hora, ubicación con coordenadas y quién la tomó) y la **foto de la entrega**; se publican con el enlace del servicio (solo ids incluidos en su lista pública).

**PDF** (cumplido, informes, fichas): cada imagen se carga como en pantalla y se reduce a 1400 px con canvas antes de armar el documento; si falla, se intenta descargar.

**Sesiones de custodios y choferes**: no vencen en ningún equipo (app nativa ni navegador); se cierran al salir, desde Sesiones, al desactivar el usuario o tras 90 días sin uso. Sin datos en la vía no podrían volver a entrar.

**App nativa de Android** (Capacitor 8, compileSdk 36, **Java 21**; plugin propio `rcc-gps`)
- **GPS solo con servicio en curso** (no programado, no entregado). Toma un punto cada 30 s (recorrido y alertas); la sala ve la posición en vivo renovada cada 15 min. Al recibir un punto, el servidor responde `X-RCC-Detener: 1` si la persona ya no tiene servicio activo y el teléfono apaga GPS y SMS aunque la app esté cerrada.
- **SMS automático sin señal**: sin internet validado, durante un servicio, un SMS firmado (`CU1 equipo lat lon hora firma`, HMAC-SHA256 con clave por persona) cada **30 min**, solo si el corte dura 30 min o más, máximo 48 por corte. Requiere `SEND_SMS`; en Android 13+ ese permiso está **restringido** en apps instaladas fuera de Play Store (Ajustes de la app → ⋮ → «Permitir ajustes restringidos»). Google Play no acepta la app con ese permiso: para la tienda, compilar sin él. En iPhone no existe envío automático de SMS.
- **Notificación fija** (lo que se ve con la app cerrada): «la sala ve su ubicación cada 15 minutos; sin señal, SMS cada 30 minutos»; sin señal muestra la hora del último SMS. En el idioma del teléfono (es/en/pt).
- **Permisos al iniciar**: ubicación, notificaciones y SMS de una vez; si falta alguno (incluida ubicación «Permitir siempre» y batería sin restricciones), la app muestra los pasos y «Abrir ajustes de la app».
- En la app nativa no hay botones «Mantener GPS activo» ni «Enviar ubicación por SMS» (todo es automático); en la app web sí, porque el navegador no puede hacerlo solo. Sin servicio en curso no se muestra ningún aviso de GPS.

**Notificaciones push en la app nativa (Firebase Cloud Messaging, API HTTP v1)**
- La vista web de Android no admite Web Push: en la app nativa se usa FCM. Cada empresa configura su propio proyecto de Firebase en Integraciones subiendo `google-services.json` (datos públicos: proyecto, remitente, appId, apiKey del cliente con el paquete de la app) y la **clave de la cuenta de servicio** (secreto cifrado; nunca vuelve al navegador). Botón «Probar conexión con Google».
- **Un solo APK para todas las empresas**: la app pide al servidor los datos públicos de Firebase y lo inicializa en tiempo de ejecución (`FirebaseOptions`); sin `google-services.json` dentro del APK.
- El servidor firma un JWT RS256 y lo cambia por un token de acceso **siempre** en `oauth2.googleapis.com` (nunca el `token_uri` del archivo subido: SSRF); guarda el token cifrado ~55 min. Mensajes de **datos** con prioridad alta (la app los muestra aunque esté cerrada); token `UNREGISTERED`/404 → se borra el teléfono.



- **Seguridad**: cumplir OWASP ASVS nivel 2. Cookies `HttpOnly`, `Secure`, `SameSite=Lax`; protección CSRF; cabeceras (CSP estricta, HSTS); consultas siempre parametrizadas (Drizzle); escape de salida (React); secretos cifrados en la base; dependencias revisadas en CI (`pnpm audit`, Dependabot, CodeQL).
- **Rendimiento**: p95 de la API < 300 ms con 10.000 servicios al mes y 50 usuarios conectados en un VPS de 2 vCPU / 8 GB. Probarlo con k6 antes de cada versión mayor.
- **Disponibilidad**: reinicio automático (Docker `restart: unless-stopped`), comprobación de salud `/health`, respaldo diario fuera del VPS, plan de recuperación escrito y probado.
- **Accesibilidad**: WCAG 2.2 AA (contraste, teclado, etiquetas).
- **Pantallas**: celular (375 px), tableta (768 px) y computador (1366 px), modo claro y oscuro. Playwright toma capturas de las tres en cada versión.
- **Pruebas antes de cada versión**: como en la versión PHP (`herramientas/pruebas_todas.py`, 197 comprobaciones incluidas 30 de ataque), el empaquetado debe **negarse** a salir si las pruebas no pasaron en esa versión y si el código no está minificado.
- **Instalable** desde el navegador en Android, iPhone, Windows y Mac (manifiesto con `start_url`, `scope`, `id` e íconos con fondo).


**Documentos PDF (1.9.9)**
- El informe de servicio y el cumplido de entrega se descargan en **hoja carta** (612 × 792 pt), siempre en modo claro, con todo el texto dentro del margen, sin importar el dispositivo ni el tema de quien los descarga.
- El logo conserva su proporción (alto y ancho máximos, sin recortar). Las páginas se cortan entre filas o cuadros, nunca a mitad de una línea de texto.
- En Custodiapp 2 genere el PDF en el servidor (p. ej. Playwright/Chromium con `page.pdf({format:"Letter"})`) a partir de una plantilla propia; no lo arme con los estilos de la pantalla del usuario.

**GPS del teléfono: frecuencia desde el panel (1.9.10)**
- Cada teléfono (app nativa) tiene su frecuencia de GPS (1–60 min, 5 por defecto) y de SMS sin señal (10–240 min, 30 por defecto). La cambian el coordinador y el operador desde el Mapa de GPS, para uno o para todos (y queda como valor de la empresa). Se audita.
- El teléfono la recibe en cada respuesta del receptor de posiciones (`X-RCC-Cfg: seg=…;sms=…`) y al registrarse. La posición en vivo del servicio se renueva al ritmo del teléfono (no cada 15 min).
- El servicio nativo no usa distancia mínima y tiene un latido propio: con el vehículo detenido igual envía; sin datos ni wifi manda el SMS (solo Android; iPhone no lo permite).

**Nombre de la ubicación del reporte (1.9.11)**
- A 200 m o menos de un punto de referencia del catálogo (o del centro de una ciudad del catálogo) la ubicación es el nombre exacto del punto.
- Más lejos: dirección exacta por geocodificación inversa (calle, sector, pueblo o ciudad; en zona rural, «municipio X»), sin «cerca de», y el punto más cercano como referencia si está a menos de 5 km. Menos de 1 km se muestra en metros.

**Listas y avisos (1.9.13)**
- Toda vista de lista de servicios (En Ruta, Entregados, Itinerario en sus tres tamaños) muestra fecha **y hora**, en celular y computador.
- El aviso del GPS del custodio nombra a la sala de control de la empresa y dice cada cuánto recibe la ubicación; en la web, que no cierre la app.

**Permisos del GPS en segundo plano (1.9.14)**
- Al abrir la app nativa, el custodio o chofer ve una ventana con lo que falta para el GPS en segundo plano (Android: ubicación, «Permitir todo el tiempo», batería sin restricciones; iPhone: «Siempre», ubicación exacta), con un botón por paso. Obligatoria con un servicio en curso.
- La compilación de iPhone debe declarar `UIBackgroundModes: location` y el texto de «Siempre»; sin eso iOS corta el GPS.

**Robustez (1.9.15)**
- Sincronización: un error pasajero de la base (bloqueo, deadlock, espera) se reintenta en el servidor y, si persiste, se responde «reintentar»; el cliente conserva el cambio. Nunca marcar como rechazado algo que no se procesó. Duplicados simultáneos (mismo id) = éxito duplicado, sin alertas.
- GPS: el equipo recuerda su servicio en curso; nada de recorrer todos los servicios por posición (en Custodiapp 2: tabla `servicio_activo_por_persona` o índice).
- Excel: logo, empresa y RIF, franja CONFIDENCIAL en cada hoja, «Generado el … por nombre (rol)» y autor en las propiedades.
- Sesiones: duración en el navegador configurable y cierre por inactividad (no a custodios ni choferes).
- Geocodificación: caché, una consulta por segundo y proveedor configurable.
- CI: todas las pruebas y un barrido de pantallas por rol, tamaño y tema en cada subida.

**Formularios y apps (1.9.20)**
- El reporte normal es un solo bloque (ubicación con botón del GPS, estado, evento y detalle); lo opcional, cerrado. La entrega va en el orden real: quién recibe, firma y fotos, ubicación.
- Nuevo servicio en el orden de la salida; destinatarios al final con resumen.
- El chat de la sala lista a todos los custodios y choferes con acceso a la app, con buscador por nombre, documento, placa y guía.
- Apps nativas: el servidor se pide una vez, se valida (versión e instalado) y no se puede cambiar.

**Guía con código de barras en bloque (1.9.41)**
- En el detalle, número de guía y código de barras forman un solo bloque; los precintos llevan su rótulo.
- Servicio con hasta 2 choferes y 2 custodios; panel del custodio/chofer con botones según el momento (antes del origen: navegar a la salida y «ya estoy en el punto de salida»; en ruta: navegar al destino, reporte, entrega).
- Un solo diseño para enlace público, correo y PDF: cabecera blanca, guía como rótulo con código de barras (en el correo, hecho con tabla). «Ver en el mapa» con los puntos exactos. Estado «En cargue» (en el punto de salida esperando la carga). Cambio de operador con aviso al cliente (reporte), custodio y chofer.
- Asistente de WhatsApp por rol con cualquier proveedor (menús de texto numerados; custodio/chofer y sala) y en Telegram navegar, verificar precinto y geocercas; geocercas también en el servidor con aviso a la sala.
- Geocercas (zonas de riesgo y prohibidas con radio, alertas), escáner de guía/precinto (BarcodeDetector o a mano; precinto distinto = novedad a la sala) y reproducción animada del recorrido.
- Mapa del recorrido en los correos: ruta entre los puntos exactos del servicio; si no hay, entre ciudades.
- Servicio con **punto exacto de salida y de entrega** (dirección + lat/lon; buscar con geocodificación y elegir entre resultados, marcar en el mapa con dirección inversa, o la ubicación del equipo). Sin punto exacto se usa el centro de la ciudad.
- Navegación del custodio/chofer: ruta más corta por OSRM (servidor público o propio) pedida por el servidor (permiso del asignado), pantalla completa fuera del ciclo de render, próximo giro, llegada, pasos, voz, recálculo al desviarse (>70 m dos veces, cada 20 s como mucho), atajos a Google Maps/Waze.
- Menú «Más» del celular = todo lo del menú de usuario que no está en la barra, con icono y agrupado (Operación, Comunicación, Registros, Administración, Ayuda) y las mismas reglas de rol y plan. Genere ambos menús desde una sola lista para que no se separen.
- Modo TV: 3 vistas (Tarjetas con columnas automáticas, Grande para ver de lejos solo en pantallas anchas, Lista). Tarjeta: estado + guía / empresa / ruta abreviada y completa / salida o ubicación / personal o reporte; color por estado.
- Listas (En Ruta, Entregados, Monitoreo): ruta en grande siempre abreviada (código de la ciudad o uno automático de 3 letras sin «de/del/la»; que no choquen ciudades parecidas) y nombres completos una sola vez. Mediana: guía · fecha · estado / empresa + ruta corta / precintos a la izquierda / ubicación. Lista angosta: guía · estado / empresa completa · precinto / fecha · ruta corta; ancha en 2 líneas con columna de guía fija.

**Telegram con cuenta normal (1.9.44)**
- Cliente de TelegramApiServer (MTProto): inicio de sesión por pasos, webhook con secreto + sincronización periódica, bandeja de personas, grupos y canales, envío y primer contacto con tope diario y espera. Id de chat estilo Bot API.

**PDF desde el iPhone (1.9.40)**
- Antes de rasterizar el documento: esperar `decode()` de cada imagen, fijar tamaños en píxeles del logo y convertir los SVG en línea (código de barras) a PNG: Safari no pinta `<svg>` dentro de foreignObject.

**WuzAPI, Evolution API y Baileys API (1.9.39)**
- Capa de pasarelas de WhatsApp: una interfaz (texto, ubicación, imagen, conectar, estado, webhook → formato de Meta) y un adaptador por servidor (OpenWA, WuzAPI, Evolution v2, Baileys API). El CRM y el bot solo conocen el formato de Meta. Webhook común con secreto en la dirección.

**OpenWA y ajustes (1.9.38)**
- WhatsApp por OpenWA (servidor propio, no oficial): sesión con QR, webhook HMAC, texto + ubicación + imagen. Código de barras Code 128 de la guía. Cédulas únicas por colección validadas en el servidor. GPS del teléfono: chofer o custodio según su ficha.

**Coordinador y operador en el mismo Telegram (1.9.37)**
- Un chat puede tener vinculados varios usuarios de la sala; el rol elegido decide con qué usuario se actúa.

**Fotos selladas en todo el sistema (1.9.36)**
- El sello lo pone el servidor al subir (reportes y servicios), con los datos de la sesión y los que envía el cliente (servicio, coordenadas, hora de la toma, evento, canal), y un mini mapa (mosaicos OSM con caché). Mismo formato en app, web y Telegram.

**Lo de la app, también en Telegram (1.9.35)**
- Aviso al autor cuando la sala aprueba o no (desde la app vía sync, o desde Telegram). Sala: programados, entregados hoy, historial, vencimientos, GPS, resumen. Custodio/chofer: mi servicio, mis reportes, contacto. Vínculo de la sala con código por correo.

**Telegram: lugar con nombre y fotos selladas (1.9.34)**
- El servidor nombra puntos GPS como la app (catálogo ≤200 m, dirección OSM/LocationIQ con caché, punto cercano ≤5 km) y sella las fotos de Telegram con los datos del reporte (fuente TTF incluida).

**Dos custodios en todo (1.9.33)**
- Un servicio puede tener custodio y custodio 2: toda salida (compartir, Telegram, correo, PDF, enlace público, Excel, buscadores, estadísticas, pánico, API) usa la lista de custodios, no solo el primero.

**Telegram con botones (1.9.32)**
- La respuesta a un botón edita el mensaje tocado; cada paso tiene Atrás/Cancelar; respuestas rápidas por evento; cola de aprobación en una tarjeta «1 de N»; motivos de rechazo en botones.

**El bot según el rol (1.9.31)**
- Un Telegram puede tener varios roles (sala vinculada, custodio, chofer, visitante). Con uno, menú directo; con varios, selector y «Cambiar de rol». El rol elegido decide menú, comandos (setMyCommands por chat) y qué flujo atiende (reporte como chofer = solo sus servicios de chofer).

**Alertas por Telegram (1.9.30)**
- /panico en el bot (custodio o chofer, sin datos): misma función del servidor que el pánico de la app (`panico_alertar`), con la última ubicación de Telegram; a la sala vinculada le llegan el pánico y cada novedad crítica.
- El correo del reporte que arma el servidor incluye el historial completo del servicio.

**Todo por Telegram (1.9.29)**
- Ubicación en tiempo real de Telegram = un GPS más de la persona (equipo `tg-<id>`, protocolo `telegram`), por `edited_message`. Mostrar todos los GPS de cada persona, no solo el más reciente.
- Sala por Telegram para coordinadores y operadores: vínculo con código de un solo uso guardado en el servidor (no en el perfil editable), menú (por aprobar, enviar reporte, en curso, novedades, búsqueda), aprobar/rechazar con las mismas reglas que la app, correo al cliente desde el servidor y aviso inmediato de cada reporte por aprobar.
- Mensajes del bot en HTML de Telegram (parse_mode HTML) con respaldo en texto simple; escapar siempre lo que escribe la gente; tarjetas, pasos numerados y resumen antes de enviar.

**Una persona, un registro (1.9.28)**
- Habilitar o editar un custodio o chofer en Usuarios actualiza su ficha (nombre, documento, teléfono, correo, Telegram) y la propaga a sus servicios y al GPS.
- Eliminar la ficha en Custodios o Choferes elimina también su usuario, sus sesiones, su perfil, su invitación y sus chats (y viceversa).

**Reportes por Telegram (1.9.26)**
- Conversación guiada del bot (servicio, ubicación, evento, detalle, fotos; entrega con quién recibe y foto del documento firmado), que termina en la misma cola de aprobación que la app.

**Paradas programadas (1.9.25)**
- Cada parada con nombre, coordenadas, hora estimada y minutos permitidos; el servidor marca llegada (≤ 300 m) y salida (> 500 m) con cada posición GPS.

**Licencia vitalicia (1.9.24)**
- Clave firmada (Ed25519) por el panel con empresa, dominio y funciones apagadas; la instalación la verifica sin red con la clave pública fija. Nunca la pase a mayúsculas.

**Seguridad (1.9.19)**
- Opción para exigir a los coordinadores app de códigos o passkey, con plazo de 7 días, bloqueo después y salida de emergencia en la configuración del servidor. No permitir quitar el último método fuerte.
- Aviso de ingreso desde un equipo o una red nueva (huella del equipo y prefijo de la IP), con copia al coordinador principal si quien entra es coordinador.
- Licencias: la clave pública del panel viaja en el paquete; la instalación no acepta firmas simétricas cuando la tiene.
- Ningún script en línea en ninguna página (nonce donde haga falta; nada de `onclick`).

**Fichas por id y reglas de inicio (1.9.18)**
- Custodio, chofer y camión se referencian por id en el servicio (en Custodiapp 2: claves foráneas). Si se guarda una copia en el servicio, el cambio de la ficha debe propagarse a todos los servicios, también a los entregados, y al nombre del GPS. Solo se copian los campos que cambiaron.
- Un servicio no puede iniciar la ruta si el custodio, el custodio 2, el chofer o el camión tienen vencido un documento (licencia, SOAT, tecnomecánica, porte de arma si es armado, certificado médico). Lo valida el servidor.
- «Guardar todo» en los formularios por módulos, además del botón de cada módulo.
- Habilitar custodio o chofer con un buscador (nombre, documento o placa), no con una lista.
- GPS: el servicio considera los equipos del custodio, del custodio 2, del chofer y del camión. El reporte usa el más reciente, y en la revisión se puede elegir cualquiera; el reporte guarda de quién es la posición.
- Rutas habituales, ciudades (también las predefinidas, que se ocultan) y puntos: editar y eliminar. El nombre corregido llega a las rutas y a los servicios. La ciudad nueva se geocodifica con nombre, estado o referencia y país.
- Telegram con webhook: registre siempre `secret_token` y anote los rechazos propios. Si Telegram informa 403 y hubo rechazos propios, vuelva a registrar el webhook con la clave vigente. Si no los hubo, es el cortafuegos.
## 7. Fases (cada una termina con versión, bitácora y demostración)

| Fase | Contenido | Se da por terminada cuando |
|---|---|---|
| 0 · Base | Monorepo, CI (lint, tipos, pruebas, auditoría), Docker Compose, entornos, OpenAPI, i18n, diseño base compacto | CI en verde; `docker compose up` levanta todo |
| 1 · Acceso | Empresas, usuarios, roles, ingreso sin contraseña, passkeys, TOTP, invitaciones, auditoría encadenada, límites | Pruebas de seguridad e IDOR pasan |
| 2 · Operación | Catálogos, servicios, reportes, fotos, entregas, aprobaciones, pánico, atrasados, sin conexión | Playwright recorre crear → reportar → entregar sin señal y al volver la señal |
| 3 · En vivo | GPS (todos los protocolos), WebSocket, mapa, Monitoreo, Modo TV, Dashboard | Prueba de carga de GPS (1 posición/5 s × 200 equipos) sin errores |
| 4 · Comunicación | Correos con mapa, Telegram, WhatsApp, SMS, enlace público, chats, minutas, turnos | Pruebas con cuentas de prueba de cada canal |
| 5 · Administración | Configuración, marca, plantillas, estadísticas, Excel/PDF, respaldos, monitoreo, privacidad | Restauración de respaldo probada |
| 6 · Planes | Planes, funciones por plan, cobros y avisos (pasarela de pagos con webhooks idempotentes) | Pruebas de cobro en modo de prueba del proveedor |
| 7 · Apps | Capacitor Android/iOS, firma, fichas de tienda | Instalación en teléfonos reales |
| 8 · Importador | Pasar una empresa de la versión PHP (tabla `docs`) a Custodiapp 2 sin pérdida | Importación de una copia de prueba coincide 100 % en conteos |

## 8. Definición de «terminado» para cada entrega

- Tipos sin errores, lint sin avisos, pruebas en verde, cobertura ≥ 80 % en módulos de negocio.
- Sin textos sin traducir; capturas de celular/tableta/computador revisadas.
- `docs/BITACORA.md` y `CHANGELOG.md` actualizados; versión subida; paquete o etiqueta creada.
- Nada de secretos en el código; `.env.example` al día.

## 9. Primeros pasos para usted

1. Leer `docs/MANUAL.md`, `docs/ARQUITECTURA.md`, `docs/SEGURIDAD.md`, `docs/HARDENING.md`, `docs/BOT.md` y las últimas 30 entradas de `docs/BITACORA.md` de la versión PHP.
2. Crear el monorepo de la fase 0 en una carpeta o repositorio nuevo (`custodiapp2/`) y su `docs/BITACORA.md`.
3. Proponer al dueño, en una página, el esquema de base de datos y la lista de pantallas antes de empezar la fase 1.

## 10. Lecciones de la versión PHP (no las repita)
1. Nunca un comentario de línea (`//`) a mitad de una línea de código: dos veces dejó sin funcionar el manifiesto de la app y el guardado de la licencia, y una vez rompió el panel. Use linters y pruebas que fallen ante esto.
2. Las reglas de estilo con `!important` y especificidad alta se pisan entre sí: en Custodiapp 2 use un sistema de diseño con tokens (variables) por tema y componente, sin sobrescrituras.
3. Toda función nueva visible debe pasar: traducción en 3 idiomas, captura en celular/tableta/computador, claro y oscuro, y prueba de contraste.
4. Lo que el dueño no pidió explícitamente se propone y se espera su visto bueno; «continúa con todo» no autoriza ideas propias.
5. Pruebas de concurrencia en un servidor que atienda varias peticiones a la vez (el servidor PHP de pruebas atendía una sola y daba falsos «tardando»).
6. **Revise la palabra «administrador»**: el dueño la reservó para sí; los de cada empresa son «coordinadores».
7. **Probar con datos limpios**: la primera corrida automática encontró una prueba que limpiaba una tabla antes de que existiera. Las pruebas deben armar su servidor desde cero.
8. **Pruebas honestas**: nunca una comprobación fija en `true` ni «leer el código» en vez de ejecutarlo; ambas se colaron y se corrigieron en 1.8.6.
9. **Herramientas de compilación en carpetas temporales se pierden**: la 1.8.3 salió sin minificar porque se borró `terser`. El empaquetado debe fallar si falta un paso.
10. **Sesión al abrir con datos guardados**: una carrera entre «sesión lista» y «la pantalla pregunta si está lista» dejaba la app en «Esto está tardando». Resuelva la sesión con una promesa que ya resuelta responda de inmediato.
11. **SSRF por diferencia entre lectores de URL**: `https://malo.com\@fcm.googleapis.com/` engañaba a `parse_url`. Valide con una expresión estricta y compare el host escrito con el que lee el parser; sin redirecciones; lista blanca de hosts.
12. **Alarmas que no lo son**: un archivo que se borra a propósito (instalador) no puede disparar un aviso crítico diario. Defina qué es opcional.
13. **Reglas generales de estilo pisan las específicas** (el Pánico salía blanco en una plantilla). Con tokens por componente no pasa.
14. **Permisos del servidor del dueño**: la carpeta del panel pertenece a otro usuario y PHP (`www`) no puede crear archivos nuevos. Las funciones nuevas del panel van en archivos existentes o el actualizador debe saltar los nuevos y avisar.
15. **No repita el mismo dato en una tarjeta** (la ruta salía dos veces en grande y en pequeño) y no deje que un dato largo (precintos) defina el ancho de una columna compartida: la empresa quedaba en «Acei…». Pruebe con datos largos reales en 390 px.
16. **Fije la intercalación (collation) en cada tabla nueva**: una tabla creada sin `COLLATE` tomó la del servidor (MySQL 8: `utf8mb4_0900_ai_ci`) y todo cruce con las demás (`utf8mb4_unicode_ci`) dio el error 1267. En TypeScript use migraciones con la intercalación explícita y pruebe contra MySQL real, no solo SQLite.
17. **No ofrezca vistas que se ven iguales**: el modo TV tenía «Compacta» y «Normal» casi idénticas. Cada vista debe tener un uso distinto y desaparecer donde no aporte (Grande en el celular).
20. **Nunca redibuje el campo donde la persona escribe** (cierra el teclado del teléfono). No dependa de medir el teclado (en la app de Android la pantalla se achica con él). Use un framework que actualice el DOM sin reemplazar el campo con foco, y pruebe en un teléfono táctil real.
18. **Ids que solo difieren en mayúsculas** (`navx` y `navX`) chocan en páginas sin doctype (modo quirks). Use nombres distintos y siempre `<!doctype html>`.
19. **Pantallas con mapa que se actualizan solas** (navegación): créelas fuera del render general para que el mapa no se destruya en cada actualización de datos.
21. **Editar en una ventanita no sirve en el teléfono**: el formulario de clientes y destinatarios en un diálogo dejaba los campos apretados, sin ayudas y con «Eliminar» sin confirmación al lado de «Guardar». Toda ficha se edita en pantalla completa, por secciones, con el error en el campo y confirmación para borrar.

## 11. Estado al 30-nov-2026 (versión PHP 1.9.108)

- Hecho y probado: todo lo de las secciones 5, 5.1 y 5.2. Detalle versión por versión en `docs/BITACORA.md` y `docs/seguimiento/versiones.html`.
- Pendiente del dueño (no es código): revocar el token del bot de Telegram que se compartió en un chat; endurecer el VPS (llave SSH, firewall, fail2ban, MySQL cerrado); reglas de Nginx si se usa; SPF/DKIM/DMARC; almacenamiento S3 para respaldos; correr las pruebas en el VPS con MySQL.
- Pendiente de probar en dispositivos reales: coordenadas en sellos, push en el teléfono, retiro del teclado de Telegram, apps nativas compiladas, Mercado Pago con credenciales TEST-.
- Propuestas no pedidas (no las construya sin visto bueno): renombrar «Superadministrador» a «Administrador» en el panel. (Firebase ya fue aprobado y hecho en 1.9.7.)
- Pendiente de probar en real (1.9.x): cumplido con fotos, correo de entrega con firma y foto, CRM con el número real, Firebase real, APK en teléfono (permisos, SMS en modo avión, apagado al entregar). App de iPhone: requiere Xcode y cuenta de Apple Developer.
15. **Códigos que vencen**: un TOTP dura ~30–90 s. Si se comprueba en un paso, guarde que quedó comprobado; no lo vuelva a pedir al final del formulario.
16. **Telegram con webhook** no entrega `getUpdates` (409) y no guarda mensajes de más de 24 h: un diagnóstico debe distinguir esos casos en vez de decir «no inició el bot».
17. **Ocultar no es desactivar**: funciones apagadas en la licencia seguían respondiendo en la API. Toda función licenciable se valida en el servidor.
18. **Un botón «Editar» que abre un alta** crea duplicados: la edición debe ir siempre al mismo registro.
19. **Web Push no existe dentro de la vista web de Android**: para la app nativa use FCM desde el principio.
20. **Android restringe SMS y accesibilidad** en apps instaladas fuera de la tienda: explique el paso «Permitir ajustes restringidos» dentro de la app.
21. **Capacitor 8 exige Java 21** y compileSdk 36; con Java 17 falla con «invalid source release: 21».
22. **Nombres de métodos del plugin**: un `@PluginMethod` no puede llamarse igual que un `@PermissionCallback` existente (la compilación falla).
23. **Un documento no puede depender de la pantalla de quien lo descarga**: el PDF se armaba con los estilos calculados en la pantalla; en el teléfono entraban las reglas de pantallas angostas y en modo oscuro los colores del tema, y la tabla se salía del margen. Además Safari dibuja la primera vez un SVG con `foreignObject` sin sus imágenes (logo y firma en blanco). Plantilla propia, ancho fijo de la hoja y tema claro fijo.
24. **Un rastreador no puede depender de que el teléfono se mueva**: el GPS nativo pedía posiciones con distancia mínima de 30 m y todo (envío y SMS) colgaba de la llegada de una posición nueva; con el camión detenido no salía nada. Latido propio con alarma permitida en reposo, sin distancia mínima, y la frecuencia la manda el servidor.
25. **Un dato, un formato**: el panel de licencias guardaba en la misma lista los intentos de ingreso y los límites de consultas de la API, con formatos distintos; el filtro de uno daba avisos y borraba los otros. En Custodiapp 2, una tabla por cosa (o al menos un tipo por colección) y límites en Redis o en su propia tabla.
26. **Un error pasajero no es un rechazo**: la versión PHP marcaba como «rechazado» cualquier error, incluso un bloqueo momentáneo de la base, y el cliente descartaba el reporte. Distinga errores definitivos (permiso, validación) de pasajeros (bloqueo, red) y deje que el cliente reintente estos.
27. **Copias sin vínculo envejecen**: el servicio guardaba el nombre del custodio y del chofer sin propagar los cambios de la ficha, y corregir un nombre no llegaba a los servicios ni al GPS. Use ids o propague por id.
28. **Toda lista de personas de un servicio debe contar a todas**: el custodio 2 no figuraba como activo y a su teléfono se le pedía apagar el GPS.
29. **Una clave secreta que cambia al reinstalar** deja huérfano al webhook (403 en cada mensaje). Guárdela en la base o vuelva a registrar el webhook al detectarlo.
30. **Una política que nadie puede cumplir te deja afuera**: toda exigencia nueva de seguridad necesita plazo, aviso, quien pueda restablecer y una salida de emergencia en el servidor.
31. **Dos cabeceras CSP se suman**: la del servidor web y la de PHP se aplican las dos; una política general sin nonce rompe la página que trae su propio nonce.
32. **Una lista que solo muestra «los activos» parece un buscador roto**: si el usuario busca a alguien que no está en la lista, cree que la búsqueda falla. Liste a todos los que se pueden contactar.
33. **Una vista web no descarga como un navegador**: en Android un enlace a un blob no hace nada y en Electron sin menú Edición no hay copiar/pegar en Mac. Pruebe descargas y portapapeles en cada plataforma.
34. **Lo fijo en la pantalla se mide, no se supone**: las barras pegadas con alturas fijas se montan cuando el encabezado crece (zona segura, dos líneas).
35. **No redibuje bajo los dedos**: en el teléfono, reemplazar el formulario mientras se escribe cierra el teclado. Con un framework (Custodiapp 2) esto no pasa si se actualiza por diferencias, nunca reemplazando el formulario entero.
36. **Una pantalla de ingreso no se recrea**: si ya está abierta, un nuevo «sesión vencida» no debe reiniciarla (la persona puede estar escribiendo el código).
37. **Pruebe ejecutando, no leyendo**: una prueba que busca texto en el código pasó mientras la descarga de actualizaciones estaba rota para todos. Las rutas críticas se prueban haciéndolas.
38. **Una persona, un id interno, en los dos sentidos**: la ficha (escoltas/conductores) y el acceso (invitación + usuario + perfil con `escoltaId`) son la misma persona. Crear, editar o eliminar en cualquiera de los dos paneles debe reflejarse en el otro y en sus servicios (1.9.28: `escolta_habilitar`/`usuario_editar` → ficha + `fichas_propagar`; borrar la ficha → `purgar_persona`).
39. **Lo que solo hace el cliente no existe sin el cliente**: el correo del reporte lo armaba la app; para aprobar desde Telegram (sin datos ni app abierta) el servidor necesita su propia versión. Toda acción que se pueda hacer por otro canal debe tener su lógica en el servidor.
40. **Una acción crítica, una sola función**: el pánico vivía dentro de la ruta de la API; para dispararlo desde otro canal (Telegram) se movió a una función de biblioteca que usan los dos. Así el aviso, la bitácora y los permisos no se duplican.
41. **Una identidad puede tener varios roles**: no asumir «primer rol que coincide». Reconocer todos, dejar elegir y recordar la elección; cada acción usa el rol elegido.
42. **En un bot, cada paso es una pantalla**: escribir cada paso como función (pedir X) permite «Atrás» sin duplicar textos, y editar el mensaje tocado evita que el chat se llene.
43. **Un campo que puede ser lista, siempre por una función**: con `escsDe(s)` y no con `s.escolta` suelto. Cuando se agregó el custodio 2 (1.9.18) se actualizaron unos lugares y quedaron decenas mostrando solo al primero.
44. **Las reglas de presentación también viven en el servidor**: nombrar un lugar o sellar una foto lo hacía solo la app; los canales sin app (Telegram) necesitan la misma regla del lado del servidor, con la misma salida.
45. **Un evento, todos los canales**: aprobar un reporte puede ocurrir en la app o en Telegram; el aviso al autor debe salir del servidor al detectar el cambio de estado (sync), no del canal donde se tocó el botón.
46. **Lo que identifica a una persona, del servidor**: en el sello, quién envía la foto sale de la sesión, no de lo que manda el teléfono; el cliente solo aporta el contexto (servicio, ubicación, hora de la toma).
47. **Una persona puede tener varias cuentas**: el vínculo canal ↔ usuario debe ser muchos-a-uno del lado del canal (un Telegram, varios usuarios), no uno-a-uno.
48. **Dos sesiones sobre el mismo repositorio**: si otra sesión publica en la rama principal, se une enseguida a la rama de trabajo (código automático; documentos y generados se conservan y se regeneran) para no perder ni duplicar trabajo.
49. **Un proveedor externo, un adaptador**: cuando hay varias pasarelas para lo mismo (WhatsApp), defina una interfaz interna y un formato canónico de entrada (aquí el de Meta) y convierta en el borde; así sumar una pasarela no toca el CRM ni el bot.
50. **Probar el PDF en el navegador del cliente**: lo que sale bien en Chrome puede fallar en Safari del iPhone; el PDF debe dibujarse solo con imágenes ya decodificadas y tamaños explícitos.
51. **Barras fijas de alto variable**: un aviso fijo abajo debe publicar su alto real (variable CSS) para que la página y la navegación le dejen espacio; un valor fijo falla cuando el texto ocupa 2 líneas en el celular.
52. **Cada paquete se reconoce a sí mismo**: el publicador y el instalador deben comprobar que el ZIP es del producto correcto (archivos que lo identifican y versión) antes de copiar nada; un paquete equivocado puede reemplazar la página de inicio y la configuración del servidor web.
53. **Cuentas de usuario de mensajería**: escribir primero desde una cuenta personal exige topes y esperas en el servidor (no en la pantalla); el proveedor castiga el envío masivo a desconocidos.
54. **Tiempo real a escala**: una espera larga por pantalla no escala a miles; use caché del último cambio (una consulta por segundo para todos), WebSocket/SSE con un servidor dedicado, o tiempo real solo para los roles que lo necesitan.
55. **Almacén frío barato**: guarde lo reciente en el servidor y archive lo viejo en un almacenamiento del cliente (Drive con permiso «drive.file»), comprobando la huella antes de borrar el original y leyendo bajo demanda.
56. **Sobre fondo blanco, no enmarque en negro** (1.9.55): un bloque blanco con borde y franja negra se lee como dos piezas; el código de barras necesita fondo blanco, pero el número va en negro sobre ese mismo blanco. En modo oscuro el bloque blanco ya resalta solo. Lo que identifica el servicio (siglas de la ruta y cliente) va en una sola fila para ahorrar alto en el celular.
57. **El título y la lista, de la misma función** (1.9.57): el rótulo «Chofer y custodios» se calculaba aparte de quién se mostraba y mentía cuando se excluía a la persona que mira. Calcule la lista (sin el propio usuario) una vez y derive el título de ella.
58. **Una plantilla, en el servidor** (1.9.58): el correo del reporte vivía en la app y el servidor tenía otro para los canales sin app (Telegram); el cliente recibía dos diseños. En Custodiapp 2 la plantilla debe ser una función del servidor y la app solo envía datos (y referencias a imágenes ya subidas, validadas por el servidor).
59. **Agrupar sin fusionar** (1.9.59): el convoy es solo una etiqueta común (`convoy`) en servicios independientes; cada camión conserva su guía, precintos, reportes y entrega. Un «reporte para todos» crea un reporte por servicio con un mismo `convoyGrupo`, así nada del modelo existente cambia.
60. **Autocompletar respetando al proveedor** (1.9.60): el Nominatim público prohíbe autocompletar; las sugerencias salen primero de datos propios (catálogo y direcciones usadas) y solo se consulta un proveedor externo que lo permita (LocationIQ). Las sugerencias se pintan sin redibujar el formulario.
61. **El cliente escribe solo lo suyo, y solo una vez** (1.9.61): una solicitud del portal la crea el cliente (dueño = su uid, de sus empresas, en estado pendiente) y después solo la cambia la sala. Valide estas tres cosas en el servidor, no en la pantalla.
62. **Permisos: la pantalla avisa, el servidor decide** (1.9.62): cada permiso se revisa en el servidor en todos los caminos (sincronización, API, Telegram); la app solo evita que la persona intente algo que será rechazado. Lo que no está marcado se permite, para no romper cuentas existentes.
63. **Telemetría: un traductor por proveedor** (1.9.63): cada plataforma nombra distinto los mismos datos (ignition/ign, fuel/fuelLevel, totalDistance en metros, battery en voltios). Normalice a un formato propio en un solo lugar y pruebe con ejemplos de cada proveedor.
64. **Cada función nueva entra al plan el mismo día** (1.9.67): diez funciones (1.9.51–1.9.66) quedaron fuera del panel de licencias y todos los clientes las tenían gratis. Al crear una función, agréguela a la lista de funciones, a un grupo y a un plan, y apáguela en la app y en el servidor. Revise también que los mapas de «vista → función» no tengan valores equivocados (la vista de solicitudes tenía un ícono SVG en lugar del nombre de la función).
65. **Valide el despliegue de verdad** (1.9.68): el `docker-compose.yml` de 1.9.66 pasó la revisión de código y no arrancaba (YAML inválido por un «: » sin comillas). Levante el stack desde cero en cada entrega, pida por HTTP las rutas sensibles a un servidor web real y restaure un respaldo en otra instalación. Y una prueba de concurrencia debe fallar con el código viejo: si no falla, no prueba nada.
66. **Pruebe el código nativo aunque no haya teléfono** (1.9.69): compile contra las clases reales de la plataforma (en Android, `android-all` de Robolectric) y ejecute la lógica de seguridad en la JVM con el almacén de llaves simulado. No reemplaza el teléfono, pero detecta errores de tipos y de migración antes de compilar la app.
67. **«Leer y después escribir» siempre es una carrera** (1.9.69): la rotación de sesiones, la aprobación de odómetros y la telemetría leían, decidían y escribían en pasos separados. Con 10 pedidos a la vez se crearon hasta 4 sesiones sucesoras. La decisión debe estar dentro de la escritura (UPDATE condicional y rowCount) o de una transacción con bloqueo. En SQLite, PDO no ve un BEGIN hecho con exec(): use helpers propios.
68. **Pruebe contra el motor de producción** (1.9.71): con SQLite, la revocación durante una rotación, el «leer y después insertar» de los ajustes y el límite de intentos fallaban de forma distinta que con MariaDB. Use MariaDB o MySQL reales en las pruebas de concurrencia, un S3 real con firma verificada (no un simulador que acepte cualquier firma) y revise los logs del servidor web buscando secretos.
69. **Un atributo por acción y pruebas que hagan clic** (1.9.72): «Editar reporte» y «Editar ruta» usaban el mismo `data-redit`, y «quitar foto» el mismo `data-fdel` que «eliminar servicio». El primer manejador cortaba y el botón no hacía nada. Las pruebas de interfaz deben hacer clic de verdad, no solo revisar que el botón existe. Y toda operación de varios pasos sobre archivos y base (rotar claves, restaurar) necesita un punto de confirmación único y una recuperación probada cortando el proceso.
70. **Diseñe primero y deje elegir** (1.9.73): las propuestas se aprobaron en un lienzo antes de programarlas, y el diseño anterior quedó como opción «Clásico». Las pruebas que verificaban el diseño viejo ahora lo eligen de forma explícita. Revise los correos con capturas en el ancho de un celular: lo que se ve bien en el escritorio se puede aplastar. Y no traduzca dos veces: un texto ya traducido no debe volver a buscarse en la tabla.
71. **Compare contra la propuesta antes de entregar** (1.9.74): la 1.9.73 se entregó «parecida» a la propuesta y el dueño tuvo que pedirlo de nuevo. Capture cada documento (celular y PC) y compárelo lado a lado con el diseño aprobado; los datos que pide el diseño (llegada estimada, km) deben existir en el modelo antes de maquetar.
72. **El cumplido es un documento de pago** (1.9.74): el chofer y los custodios cobran con él, así que lleva sus documentos aunque los correos de novedad los oculten; el link público, en cambio, nunca expone cédulas ni teléfonos.
73. **Configuración con «Guardar»** (1.9.75): el dueño esperaba un botón Guardar; elegir y guardar al instante confundía. Use borrador + Guardar/Descartar y avise «Hay cambios sin guardar».
74. **Nunca una hora estimada vencida** (1.9.75): recalcule la llegada con la posición actual; sin posición, oculte la hora si ya pasó. «En vivo» solo con posición reciente.
75. **Rutas por carretera en todos los mapas** (1.9.75): una línea recta entre origen y destino parece un error; pida la geometría a OSRM y deje la recta solo como respaldo.
76. **Pruebe los envíos de verdad** (1.9.75): el «correo de prueba» falló en producción porque la prueba no llegaba a llamar a `enviar_correo`; separe la lógica en una función con el transporte inyectable y pruébela.
77. **Revise el diseño con una máquina, no solo a ojo** (1.9.76): un recorrido que renderiza todas las vistas en 375/768/1024/1366/1920 y mide desbordes, recortes y tamaños de toque encuentra lo que se escapa en las capturas. Evite reglas CSS con `!important` apiladas por ancho: la de 700 px le ganaba a la nueva de 480 px.
78. **Nunca deje un campo vacío en una ruta** (1.9.76): si la ciudad no tiene abreviatura, muestre el nombre; «→» solo parece un error.
79. **Cada código dice para qué es** (1.9.77): un mismo «Código de acceso» para ingresar, actualizar o restaurar confunde y facilita el engaño. Pase el motivo hasta el envío (correo, SMS, Telegram) y marque en rojo las acciones que borran o reemplazan datos.
80. **Modo oscuro de correos a partir de sus propios colores** (1.9.78): no mantenga dos plantillas (clara y oscura). Genere las reglas oscuras recorriendo los colores en línea del correo final y decida por luminosidad; compruebe el contraste WCAG (≥ 4.5) en una prueba. Deje en blanco lo que debe leerse con máquina (código de barras) o lo que trae tinta oscura (firma, logo).
81. **Lo que se envía durante una actualización usa el código viejo** (1.9.79): la petición que instala la versión nueva ya tiene cargadas las funciones anteriores. Todo aviso posterior a la actualización debe quedar pendiente y enviarse en la siguiente petición.
82. **Textos editables sin riesgo** (1.9.80): guarde solo texto plano con largo máximo, reemplace variables con una lista blanca, escape todo al armar el correo y deje los textos originales como valor por omisión (campo vacío = original). Nunca permita apagar o copiar los códigos de verificación. Revise antes el nombre de la clave en la configuración: `correos` ya existía con otro significado.
83. **Un diseño distinto es otra composición, no otro color** (1.9.81): si dos opciones del selector solo cambian la cabecera, el usuario las ve iguales. Mida la diferencia en una prueba (por ejemplo, estilos compartidos entre diseños).
84. **No confíe en que el cliente adjunte los archivos** (1.9.82): si la app manda la lista de adjuntos vacía (no pudo bajar la foto), el servidor debe usar los archivos que ya tiene. Las imágenes dentro del correo, con enlace firmado o incrustadas, no solo como adjunto.
93. **Una regla de negocio, un solo lugar** (1.9.89): la marca de la parada vivía solo en la app (`extraServicio`); lo aprobado por Telegram no la anotaba. En TypeScript ponga estas reglas en el servidor y que todos los canales (app, bot, API) pasen por ahí.
94. **Lo lento, después de responder** (1.9.90): el reporte esperaba a Telegram (una llamada por destinatario y por foto) antes de mandar el correo, y todo dentro de la petición del teléfono. En TypeScript use una cola de trabajos (BullMQ o similar): responda en cuanto el reporte quede guardado, mande primero el canal más rápido, suba cada archivo una sola vez (reutilice el `file_id` de Telegram) y dé a los reintentos una espera creciente para que un envío roto no frene a los nuevos.
95. **Cada recompresión decide el peso final** (1.9.91): el teléfono comprimía bien, pero el paso siguiente (el sello) volvía a guardar con más calidad y la foto crecía. Use una sola configuración de tamaño y calidad para todos los pasos que tocan la imagen (con sharp: `resize` + `jpeg({quality})` una sola vez, sello incluido).
96. **Nunca descartar en silencio lo que eligió el usuario** (1.9.92): si una foto no se podía reducir en el navegador, se perdía sin aviso. Muestre la miniatura al instante, use el original como respaldo y avise solo cuando de verdad no se puede leer. Y en un archivo de 1,6 MB con funciones globales, dos `function ceHtml` se pisan sin error: en TypeScript use módulos.
97. **`backdrop-filter`, `transform` o `filter` en un ancestro rompen `position: fixed`** (1.9.93): el hijo queda fijo a ese ancestro, no a la pantalla. Monte las capas de pantalla completa en un portal (React `createPortal` al `body`), nunca dentro de una ventana modal con desenfoque. Pruébelo con el formulario desplazado.
98. **El usuario de campo pide; la sala aprueba** (1.9.94): un custodio no escribe su ficha directamente. Guarde una solicitud con los campos permitidos (lista blanca por tipo, sin identidad), muestre «antes → ahora» y aplique en el servidor dentro de una transacción. Las reglas de escritura del cliente no deben permitir ni al operador escribir la solicitud: se resuelve solo por la ruta.
99. **Las reglas de negocio de asignación van en el servidor** (1.9.94): «un chofer, un camión» se valida al escribir el servicio. El formulario solo avisa antes. Compare por id y por cédula, y revise solo cuando cambia la asignación, para no bloquear datos viejos.
100. **No redibuje al cambiar el alto de la ventana mientras se escribe** (1.9.94): en el celular el teclado cambia el alto. Si eso redibuja la vista, el campo pierde el foco y el teclado se cierra.
101. **Lo que espera una decisión va primero** (1.9.95): en una lista operativa, ordene por «necesita acción» antes que por fecha. Marque por qué está arriba; si no, el orden parece arbitrario.
92. **Audite por enumeración, no por memoria** (1.9.87): una prueba que lee la lista de rutas del código y llama a cada una sin sesión y con cada rol encuentra la ruta olvidada que la revisión manual no ve (así aparecieron `primer_admin` y `telegram_estado`). Quite siempre los metadatos de las fotos (EXIF trae la ubicación del teléfono).
91. **Una foto procesada en el servidor reemplaza la copia local** (1.9.86): si el servidor modifica el archivo (sello, compresión), borre la copia en caché al confirmarse la subida; si no, quien la subió ve una versión distinta a la de todos.
90. **El formulario no pregunta lo que ya sabe** (1.9.85): si se abre desde una acción concreta (parada), oculte los campos que esa acción determina y cambie el texto del botón de enviar a la acción.
89. **Un botón por acción, la elección en el formulario** (1.9.84): no ponga en el botón el texto variable (nombre de la parada): se corta en el celular. Un botón corto («Paradas») y una lista en el formulario con el estado de cada elemento.
88. **Códigos de barras en correos: imagen, no celdas estiradas** (1.9.83): las barras de tabla con ancho en % se redondean a píxeles y el código no se lee; genere un PNG con módulos enteros (p. ej. 4 px) y zona de silencio de 10 módulos, y deje que el cliente lo escale (width 100%). Pruebe la lectura con un decodificador (zbar).
87. **«Descargar» nunca imprime** (1.9.83): genere el PDF en el navegador y bájelo con Blob + `<a download>`; si la app nativa tiene su propia descarga úsela, pero el respaldo es la descarga, no `window.print()`. Comparta un solo generador entre el panel, el link público y el panel de licencias.
86. **Versione las imágenes de los correos** (1.9.83): los programas de correo y el proxy de Gmail guardan una imagen por su dirección; si cambia un ícono con el mismo nombre, siguen mostrando el viejo. Agregue `?v=<versión>` a la dirección.
85. **Un reporte nunca debe llegar antes que sus archivos** (1.9.83): en una cola sin conexión, retenga las operaciones que referencian un archivo pendiente (y las siguientes del mismo documento). Y no infiera «la carga salió» de «es el primer reporte»: use el estado/tipo del reporte.
102. **La configuración local es de cada usuario, no del teléfono**: el bloqueo con huella se guardaba para el teléfono; al cambiar de usuario (custodio → coordinador) se pedía la huella del otro. Todo ajuste de seguridad local se borra al cerrar sesión o se guarda por usuario.
103. **El servidor instalado puede ser más viejo que la app**: una ruta nueva responde 404 en servidores viejos; la app debe explicar «actualice el servidor a la versión X», no mostrar «Error 404».
104. **Una passkey de la app no es la de la web**: Android firma con el origen `android:apk-key-hash:…` (no con `https://dominio`) y solo la deja usar si el dominio publica `/.well-known/assetlinks.json` con el paquete y la huella del certificado. Cambiar la llave con que se firma la app rompe las passkeys de la app (y la instalación encima): use siempre la misma llave de firma.
105. **Una vista elegida vale para toda lista**: «Lista» y «Compacta» cambiaban los servicios activos pero los entregados seguían en tarjetas; el selector de vista debe aplicar a cada lista de la pantalla (y la acción principal pasa a un ícono). App 1.5.32.
106. **El código de verificación va en casillas**: un campo único de 6 números se escribe mal y no se ve cuántos faltan; use 6 casillas sobre un solo campo oculto (pegar sigue funcionando), envíe solo al completar y, si falla, vacíe y marque el error. App 1.5.32.
107. **Un estado puede llegar de otro actor y fuera de orden**: la sala marcó la parada 4 sin la 3 y la app seguía pidiendo «Llegué» a la 3 sin ofrecer «Reanudar». Derive la acción de lo que está abierto (parada activa) antes que del orden. App 1.5.35.
108. **Un mismo campo, un solo formato**: las horas de paradas venían en milisegundos desde la web e ISO desde la app; la app mostraba el número. Normalice al leer (y al guardar). App 1.5.35.
109. **Un estado del servicio no se deduce de «mis» datos**: el botón principal dependía de los reportes de cada persona y el chofer y el custodio del mismo servicio veían botones distintos. Lo que es del servicio se guarda en el servicio. 1.9.107.
110. **Una acción irrepetible necesita un turno en el servidor**: aprobar desde la web (escritura directa) y desde la app o Telegram (servidor) podía hacerse dos veces y mandar dos correos. Tome el turno antes de empezar y rechace cambios de lo ya resuelto. 1.9.107.
111. **Un aviso no puede quedar debajo de la ventana que lo provoca**: el «chofer ocupado» existía pero el aviso salía detrás del formulario y parecía que «no hacía nada». Ponga el motivo también dentro del formulario.
112. **Al editar por API, mande todo lo que el servidor reemplaza**: `usuario_editar` reescribe documento, Telegram y cargo; una pantalla que solo muestra nombre y correo debe reenviar el resto o lo borra.
