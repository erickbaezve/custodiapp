# Custodiapp · Mapa técnico y auditoría de arquitectura (escrito para la 1.5)

Documento generado a partir del código real del repositorio (no de la documentación previa). Fecha: 06-nov-2026.
Alcance: servidor PHP (`servidor/`), interfaz (`app/rastreo.html`), panel de licencias (`licencias/`), herramientas de construcción y la versión TypeScript en alfa (`ts/`).

---

## 1. Resumen ejecutivo

- Custodiapp es una **aplicación de una sola página (SPA) sin framework** (ES5, un solo archivo fuente de 4.400 líneas que se minifica a `app.js`) con un **backend PHP monolítico** y una **base de datos “documental sobre SQL”**: casi todo el negocio vive en una sola tabla `docs (path, coll, data JSON, rev…)`.
- Funciona sin conexión: la app guarda operaciones en cola y las envía a `sync`, que las aplica una a una y devuelve los cambios desde la última revisión (`rev`).
- Fortalezas: instalación simple en hosting compartido, sincronización idempotente, permisos por rol aplicados en el servidor, 2FA, auditoría, respaldos, multi-idioma.
- Debilidades principales: (1) la documentación SQL no corresponde a lo que el backend crea, (2) varias consultas recorren toda la tabla `docs`, (3) la sincronización resuelve conflictos con “gana el último” sin avisar, (4) `index.php`/`app.js` concentran demasiadas responsabilidades, (5) la espera en tiempo real ocupa un proceso PHP por usuario, (6) el panel de licencias guarda todo en un archivo JSON sin bloqueo entre lectura y escritura.

Tamaño del código: `app/rastreo.html` 4.410 líneas · `servidor/api/index.php` 947 · `rcc-offline.js` 644 · `licencias/index.php` 577 · `licencias/seguridad.php` 341 · `servidor/api/extra.php` 284 · `lib/*.php` ≈ 1.400 en 16 archivos.

---

## 2. Módulos y dependencias

```
Navegador / app móvil (Capacitor) / escritorio (Electron)
 ├─ index.html ── app.js (SPA: vistas, estado `st`, render())   ← generado desde app/rastreo.html
 │                 ├─ rcc-offline.js   (shim: login, sync, cola offline, passkey, llamadas API)
 │                 ├─ rcc-i18n.js      (traduce el DOM a EN/PT con diccionario generado)
 │                 └─ sw.js            (caché del service worker, versión rcc-app-vNNN)
 └─ seguimiento.html/js  (página pública de seguimiento por enlace)

Servidor PHP (servidor/)
 ├─ api/index.php  ── enrutador por `?r=<acción>` (switch/case de 47 acciones) + sync + fotos + usuarios + respaldos
 ├─ api/extra.php  ── 20 acciones extra: GPS, 2FA/passkey, limpieza, sesiones, auditoría, privacidad, mensajería
 └─ lib/
     db.php (conexión PDO, esquema, migraciones)   auth.php (sesiones, usuarios, contacto)
     docs.php (documentos + permisos por rol)      seguridad.php (límites, reCAPTCHA, WebAuthn, URLs seguras)
     correo.php (cola SMTP)  telegram.php  mensajeria.php (SMS/WhatsApp, cola)
     gps.php  almacen.php (disco/S3/R2/Google)  respaldo.php  limpieza.php
     licencia.php (cliente de licencia)  config.php  ciudades.php  version.php
 ├─ cron.php (reintentos, respaldo, limpieza, licencia)   instalar.php (instalador web)
 └─ datos/ (SQLite o archivos, protegido con .htaccess)  config.local.php (secretos cifrados `enc:v1:`)

Panel de licencias (licencias/)  — aplicación PHP independiente
 ├─ index.php (panel del superadministrador)  api.php (consulta de licencia firmada Ed25519/HMAC)
 ├─ lib.php (almacén JSON `datos/`, estados, recordatorios)  seguridad.php  pago.php  contacto.php  descargar.php
 └─ datos/ (un archivo JSON con clientes, claves, pagos)

Herramientas: construir_app.py (compila y minifica) · gen_i18n.py · verificar_i18n.py · i18n_*.json/py
Otras plataformas: movil/ (Capacitor) · escritorio/ (Electron) · docker/ · ts/ (Node + Next.js, alfa 1)
```

Dependencias externas: PHP 8+, PDO (MySQL/MariaDB o SQLite), `gd` (compresión de fotos), `sodium` (Ed25519), SMTP, Telegram Bot API, pasarelas SMS/WhatsApp (Twilio/API o teléfono Android), Leaflet + teselas OpenStreetMap en el cliente.

---

## 3. Base de datos: real frente a documentada

### 3.1 Tablas reales (creadas por `lib/db.php` y `lib/telegram.php`)

| Tabla | Clave | Contenido | Relaciones (lógicas, sin FOREIGN KEY) |
|---|---|---|---|
| `usuarios` | `id` | cuentas (admin, operador, visitante, escolta): rol, usuario único, cédula, `clave_hash`, intentos, bloqueo, `totp` | `sesiones.usuario_id`, `docs.autor`, `fotos.autor`, `auditoria.usuario_id`, `ops.usuario_id`, `correos.autor` |
| `sesiones` | `token_hash` | sesiones (hash sha-256 del token), expiración, agente, IP, `visto` | → `usuarios` |
| `docs` | `path` | **documentos JSON**: servicios, reportes (`servicios/<id>/reportes/<id>`), clientes, escoltas, conductores, rutas, catálogo, perfiles, invitaciones, chats, bitácora, configuración… Campos: `coll`, `data`, `rev`, `actualizado`, `eliminado`, `autor` | referencias por id dentro del JSON (p. ej. `escolta.escId`, `conductor.conId`) |
| `contador` | `id=1` | contador global de revisiones (`rev`) | `docs.rev` |
| `ops` | `op_id` | operaciones de sincronización ya aplicadas (idempotencia) | → `usuarios` |
| `fotos` | `id` | metadatos de fotos y notas de voz (el archivo está en disco/S3) | → `usuarios`; se referencia desde JSON de `docs` |
| `correos` | `id` | cola de correo saliente | → `usuarios` |
| `mensajes_cola` | `id` | cola de SMS/WhatsApp | clave `servicio:evento` |
| `ajustes` | `clave` | configuración y secretos de 2FA/passkeys por usuario (`2fa_*:<uid>`) | — |
| `auditoria` | `id` | registro de seguridad (nivel aviso/crítico) | → `usuarios` |
| `gps_dispositivos` | `id` | equipos (IMEI/ID, clave, asignación persona/placa, última posición) | `servicio_id`, `asig_id` |
| `gps_posiciones` | `id` | recorrido (un punto cada N minutos por equipo) | `imei` |
| `telegram_chats` | `chat_id` | chats vinculados al bot | — |

### 3.2 Hallazgo: `database/schema_mysql.sql` NO corresponde al backend

El archivo documenta un esquema **relacional y multiempresa** de 19 tablas (`empresas`, `empresa_config`, `servicios`, `reportes`, `precintos`, `clientes`, `escoltas`, `conductores`, `propuestas`, `posiciones`…) con `empresa_id` en cada tabla. **Ninguna parte del código lo carga ni lo referencia.**

- Solo documentadas (15): `clientes, conductores, destinatarios, empresa_config, empresas, envios_correo, escoltas, posiciones, precintos, propuestas, reporte_ediciones, reportes, servicio_correos, servicios, tipos_novedad`.
- Solo reales (9): `ajustes, contador, correos, docs, gps_dispositivos, gps_posiciones, mensajes_cola, ops, telegram_chats`.
- Comunes con estructura distinta: `usuarios`, `sesiones`, `fotos`, `auditoria`.
- Consecuencia: quien instale ese `.sql` obtiene un sistema que no funciona; y el sistema real **no es multiempresa** (una instalación = una empresa).
- Acción recomendada: marcar el `.sql` como “diseño futuro” o eliminarlo, y generar la documentación del esquema desde `esquema_sql()`/`esquema_extra()`.

### 3.3 Documentación de API incompleta

`docs/API.md` no menciona 28 de las 57 acciones reales (entre ellas `usuario_editar`, `usuario_eliminar`, `dos_pasos`, `gps*`, `suprimir_datos`, `sesiones_*`, `mensajeria`, `limpieza_*`, `fotos_lista`, `optimizar`). Debe regenerarse desde la tabla de la sección 4.

### 3.4 Índices existentes y faltantes

Existentes: `docs(rev)`, `docs(coll)`, `gps_posiciones(imei,t)`, `mensajes_cola(estado,canal)`, `auditoria(t)`, `usuarios.usuario` UNIQUE, `gps_dispositivos.imei` UNIQUE.

Recomendados (sin riesgo, se pueden crear con `CREATE INDEX IF NOT EXISTS` en `esquema_columnas()`):

```sql
CREATE INDEX sesiones_usuario ON sesiones (usuario_id);   -- cerrar/contar sesiones por usuario
CREATE INDEX sesiones_expira  ON sesiones (expira);        -- limpieza y `sesiones_info`
CREATE INDEX docs_coll_elim   ON docs (coll, eliminado);   -- listados por colección
CREATE INDEX ops_t            ON ops (t);                  -- limpieza de operaciones antiguas
CREATE INDEX fotos_autor      ON fotos (autor);            -- permisos por foto
CREATE INDEX correos_estado   ON correos (estado, creado); -- cola de correo
CREATE INDEX correos_autor    ON correos (autor, creado);  -- límite “correos por hora”
CREATE INDEX usuarios_cedula  ON usuarios (cedula);        -- ingreso de custodio/chofer
CREATE INDEX mensajes_clave   ON mensajes_cola (clave);    -- estado de avisos por servicio
CREATE INDEX gps_disp_servicio ON gps_dispositivos (servicio_id);
```

### 3.5 Integridad y concurrencia

- Sin claves foráneas: las referencias son ids dentro de JSON o columnas sueltas. El borrado de usuarios (`purgar_usuario`/`purgar_persona`) las limpia a mano; un olvido deja huérfanos.
- `sync` aplica cada operación en una transacción; `rev` se incrementa con `UPDATE contador SET rev=rev+1` seguido de `SELECT`: en MySQL con InnoDB la fila `contador` serializa las escrituras (cuello de botella natural pero correcto). Con **SQLite** concurrente depende del bloqueo de archivo.
- `docs.data` es `LONGTEXT`: no se puede indexar ni consultar por campo sin escanear.

---

## 4. Endpoints de la API (57 acciones, `?r=<acción>`)

Autenticación por cabecera `Authorization: Bearer <token>`. Convención: ✔ = permitido; “sesión” = cualquier rol autenticado.

### Acceso público / dispositivos
| Acción | Método | Quién | Notas |
|---|---|---|---|
| `login`, `login_escolta`, `activar`, `olvido`, `restablecer` | POST | público (con límite por IP/usuario) | `login` incluye 2FA (correo, SMS, WhatsApp, Telegram, app TOTP, passkey) |
| `contacto` | POST | público | formulario de contacto (límite) |
| `gps` | GET/POST | equipo GPS con clave | OwnTracks, Traccar, Teltonika/Concox vía pasarela, webhook |
| `telegram` | POST | Telegram (secreto en cabecera) | webhook del bot |
| `seguridad_prueba` | GET | admin | verifica que `datos/` no se pueda descargar |

### Sesión (cualquier rol)
`logout`, `yo`, `espera` (tiempo real, hasta 15 s), `sync`, `foto_subir` (límite 240/10 min), `clave`, `contacto_cambiar`, `primer_admin`, `panico`, `consentimiento`, `mis_datos`, `dos_pasos` (info, probar, método, TOTP, passkey).

### Admin u operador
`foto` (lectura con permiso por foto), `escolta_habilitar`, `telegram_reenviar`, `telegram_estado`, `gps_dispositivos`, `gps_ruta` (no custodio/chofer), `wa_reenviar`, `sms_reenviar`.

### Solo administrador
`licencia`, `pago_reportar`, `usuario_crear`, `usuario_editar`, `usuario_clave`, `usuario_desactivar`, `usuario_eliminar`, `suprimir_datos` (pide clave), `sesiones_cerrar`, `sesiones_info`, `auditoria`, `correo_config`, `telegram_prueba`, `optimizar`, `uso_servidor`, `fotos_lista`, `foto_borrar`, `respaldo_lista|crear|descargar|restaurar`, `actualizar`, `act_estado`, `buscar_actualizacion`, `limpieza_cfg`, `limpieza_ejecutar`, `mensajeria`, `sistema_restablecer`.
Regla extra: sobre otros administradores (editar, quitar acceso, eliminar) solo actúa el **primer administrador** (`primer_admin_id()`).

---

## 5. Permisos por rol (documentos de `docs`, aplicados en `lib/docs.php`)

| Colección | Admin | Operador | Visitante | Custodio/chofer |
|---|---|---|---|---|
| `servicios` y `servicios/*/reportes` | lee/escribe todo | lee/escribe todo | lee solo servicios no entregados | solo los que tiene asignados (lee); escribe solo sus reportes por la vía de propuestas |
| `config`, `catalogo` | escribe | **lee**, no escribe | lee | lee |
| `perfiles` | todos | solo el propio (campos protegidos se conservan) | propio | propio |
| `invitaciones`, `aprobaciones` | todo | no escribe; lee la propia | — | — |
| `chatsadm` | todo | solo sus hilos con administradores | — | — |
| `chats` | todo | todo | — | solo los suyos |
| `propuestas`, `bitacora` | todo | todo | — | solo los propios |
| `directorio/admins` | escribe | solo lee | — | — |

Protecciones adicionales: `proteger_perfil()` impide que un usuario cambie su `rol`, `usuario`, `invitado`, `escoltaId`, `pinHash`, `horario` y —para sí mismo— correo, teléfono y Telegram (se cambian con clave en `contacto_cambiar`). Funciones por plan (`correo`, `chat`, `fotos`, `gps`, `alertas_gps`…) se aplican con `licencia_funcion()` en el servidor.

---

## 6. Flujos principales

### 6.1 Sincronización (sin conexión)
1. El cliente guarda cada cambio como operación `{id, k:set|update|delete|correo, path, data}` en una cola local (IndexedDB/localStorage).
2. `POST sync {cursor, ops}`: máx. 500 operaciones; cada una dentro de su transacción; se registra en `ops` (resultado `ok|rechazado|error`); si ya existe `op_id` responde `dup` (idempotencia).
3. Se valida `path`, tamaño (≤ 2 MB), permiso (`puede_escribir`), protección de perfil; se escribe con `doc_put` (incrementa `rev`).
4. La respuesta trae los documentos con `rev > cursor` (hasta 800; admin recibe el JSON tal cual; custodio recibe su conjunto completo).
5. `espera` mantiene una petición abierta hasta ~15 s para avisar de cambios casi en tiempo real.

**Resolución de conflictos (probada, sección 9):** `update` fusiona campos (a nivel de clave) ✔; si dos dispositivos cambian el mismo campo gana el último en llegar, **sin aviso** al que pierde; `set` reemplaza el documento completo (pierde campos agregados por otros); `set` sobre un documento borrado lo **resucita**; `update` sobre un borrado se rechaza con aviso.

### 6.2 Rastreo GPS
1. El equipo/aplicación envía a `?r=gps` (OwnTracks JSON, Traccar Client/OsmAnd por URL, Traccar-forward, webhook `{imei,lat,lon,t,speed}`).
2. `gps_leer()` normaliza; `gps_recibir()` valida rangos y la clave del dispositivo (`sha256('gps:'+clave)`); rechazos se auditan.
3. Siempre se actualiza `gps_dispositivos(ultimo,lat,lon,vel)`; el punto se guarda en `gps_posiciones` solo si pasó el intervalo (≈ 15 min por defecto) o hay evento.
4. `gps_actualizar_servicio()` copia la posición al documento del servicio en curso (como máximo cada 2 min) para que llegue a todos por `sync`; localiza el servicio por `servicio_id`, por placa o por persona asignada.
5. En la app: mapa Leaflet, estado por equipo (en línea ≤ 20 min / hace N min / sin señal), historial, PDF de trazabilidad y alertas.
6. `limpieza_auto` borra posiciones antiguas según la retención configurada.

### 6.3 Reportes y fotografías
1. El custodio crea un reporte (`servicios/<id>/reportes/<rid>`) o una propuesta; el operador/administrador aprueba y se envía por correo (cola `correos`, reintentos por `cron.php`/`sync`).
2. Las fotos suben con `foto_subir`: id de 32 hex generado en el cliente, tipo detectado por contenido (imágenes o notas de voz), compresión en servidor (GD) según calidad configurada, guardado en disco/S3/R2/Google y metadatos en `fotos`. Idempotente por id.
3. `foto` entrega el archivo con `Range` (iPhone) y caché privada de 1 año; a custodios/visitantes les verifica que la foto aparezca en un documento que pueden leer.
4. Los hitos de salida/entrega disparan avisos SMS/WhatsApp (`mensajes_cola`) y Telegram.

### 6.4 Panel de licencias
- Aplicación PHP independiente: el superadministrador gestiona clientes, claves, planes/funciones, vencimientos, pagos y actualizaciones.
- Cada instalación consulta `api.php?clave=…&dominio=…`; la respuesta va **firmada (Ed25519; HMAC por compatibilidad)**; la clave queda atada al dominio en la primera conexión.
- Estados: activa / vencida / suspendida / inválida; el cliente bloquea con 402 cuando corresponde y respeta una ventana de gracia.
- Almacenamiento: **un solo archivo JSON** (`datos/`), escrito con archivo temporal + `rename`.

---

## 7. Problemas técnicos que afectan rendimiento, seguridad y mantenimiento

Prioridad: **A** alta · **M** media · **B** baja.

| # | Pri. | Hallazgo | Dónde | Efecto | Recomendación |
|---|---|---|---|---|---|
| 1 | A | `servicios_de_escolta()` lee y decodifica **todos** los servicios en cada sync de un custodio | `docs.php` | crece linealmente con el histórico; 100 custodios × cada 20 s | columna indexada `docs.refs` (p. ej. `escolta:ID`) o tabla `servicio_personas(servicio_id, persona_id)` |
| 2 | A | Búsquedas `data LIKE '%…%'` (placa en GPS, permisos de foto, ajustes) | `gps.php`, `index.php` (`foto`) | escaneo completo por cada punto GPS / foto | mismas tablas de referencia; caché de placa→servicio |
| 3 | A | `espera` retiene un proceso PHP hasta 15 s por usuario conectado | `index.php` | con PHP-FPM de 20–50 procesos, 30 usuarios agotan el servidor | pasar a SSE/WebSocket en un proceso aparte o aumentar el intervalo; limitar a un `espera` por sesión |
| 4 | A | Conflictos “gana el último” sin aviso; `set` pierde campos ajenos | `sync` | pérdida silenciosa de datos entre dispositivos | enviar `baseRev` en cada operación; si `docs.rev > baseRev` y el campo cambió, devolver conflicto con el documento actual |
| 5 | M | Panel de licencias: leer-modificar-escribir sin bloqueo entre `lic_leer()` y `lic_guardar()` | `licencias/lib.php`, `api.php` | dos consultas simultáneas se pisan (p. ej. `ultimo_contacto`, pagos, intentos) | `flock` durante todo el ciclo, o SQLite |
| 6 | M | Documentación SQL y API desactualizadas | `database/`, `docs/API.md` | instalaciones erróneas, mantenimiento difícil | ver 3.2 y 3.3 |
| 7 | M | Sin FOREIGN KEY ni restricciones sobre referencias | esquema | huérfanos tras borrados | agregar claves foráneas donde sea posible (`sesiones→usuarios`, `fotos→usuarios`, `ops→usuarios`) o pruebas de integridad periódicas |
| 8 | M | `index.php` = 947 líneas con 47 acciones en un `switch` | API | difícil de probar y de revisar | un controlador por área (Auth, Sync, Usuarios, Fotos, Respaldo, GPS, Sistema) y servicios reutilizables |
| 9 | M | `app.js`: ≈ 800 KB, 4.400 líneas fuente, estado global `st`, render completo | cliente | lento en equipos modestos; difícil de probar | modularizar por vistas (ver sección 8); render parcial |
| 10 | M | `esquema_columnas()` ejecuta `ALTER TABLE` ignorando errores | `db.php` | migraciones no versionadas ni reversibles | tabla `migraciones` con número de versión y scripts |
| 11 | M | Sin pruebas automáticas en el repositorio (las de este trabajo viven fuera) | proyecto | regresiones | llevar `test/*.js` al repositorio y ejecutarlos en CI (PHPUnit + Playwright) |
| 12 | B | `LONGTEXT` JSON sin validación de esquema | `docs` | datos inconsistentes | validar contra esquema por colección en `sync` |
| 13 | B | Sesión en MySQL con `visto` actualizado en cada petición | `auth.php` | escrituras extra | actualizar `visto` como mucho cada 60 s |
| 14 | B | Servir el JS de ≈ 800 KB sin minificar si faltan `terser`/`clean-css` en la máquina de construcción | `construir_app.py` | descarga mayor (≈ 725 KB minificado) | fijar dependencias de construcción en CI |

Seguridad (revisión SAST previa, ya corregida): escalada de privilegios por `merge_update`, passkey con IP/http, XSS en baja, descarga de `datos/`, CORS, cookies, SSRF en URLs. Pendiente de **auditoría independiente**: ver sección 10.

---

## 8. Plan de modularización y migración controlada a TypeScript

Principio: **no romper instalaciones existentes**. El contrato (API, formato de `docs`, esquema, cola offline) se congela y se protege con pruebas antes de tocar nada.

**Fase 0 — Red de seguridad (1–2 semanas)**: llevar al repositorio las pruebas de API (`test/*.js`: 2FA, sync, permisos, conflictos, contacto) y de pantallas (Playwright en 4 anchos); script de CI; regenerar `API.md` y la documentación del esquema desde el código.

**Fase 1 — Backend PHP ordenado (2–3 semanas)**: separar `index.php` en `controladores/` + `servicios/` (el enrutador `?r=` sigue igual); migraciones versionadas; índices de la sección 3.4; columna/tabla de referencias para consultas 1 y 2; `baseRev` opcional en `sync` (compatible: si no viene, se comporta como hoy).

**Fase 2 — Cliente modular (3–4 semanas)**: dividir `rastreo.html` en módulos ES (`estado`, `api`, `vistas/<nombre>`, `componentes`, `i18n`, `mapas`) que `construir_app.py` (o Vite) empaqueta en un solo `app.js` igual que hoy. Sin cambio funcional.

**Fase 3 — TypeScript en el cliente (progresivo)**: `allowJs` + `checkJs`; tipos de las respuestas de la API (`Servicio`, `Reporte`, `Perfil`, `Op`) compartidos con el backend; convertir módulo por módulo (primero `api`, `estado`, luego vistas pequeñas: Usuarios, Dashboard, GPS).

**Fase 4 — Framework (opcional)**: React, Vue o Angular funcionan; recomendación: **Vue 3 o React + Vite**, migrando vistas aisladas (Usuarios, Dashboard) detrás del mismo `render()` y conservando el service worker y la cola offline. Angular solo si el equipo ya lo domina.

**Fase 5 — Backend TypeScript (`ts/backend`)**: ya existe en alfa con el mismo esquema y la misma API. Pasar a producción solo tras la fase 0 (pruebas de contrato) ejecutadas contra ambos backends; mantener PHP como opción de hosting compartido.

**Escalabilidad**: caché de lecturas (APCu/Redis), cola de trabajos para correo/SMS/GPS, tiempo real por SSE/WebSocket, réplica de lectura de MySQL, almacenamiento de fotos en S3/R2, CDN para estáticos, tabla de posiciones GPS particionada por mes.

---

## 9. Pruebas realizadas en esta auditoría

Servidor de pruebas PHP + SQLite, usuarios admin/operador/visitante.

**Conflictos de sincronización (`test/conf.js`)** — 9 de 10 comprobaciones pasan; la que falla es un hallazgo, no un error de la prueba:

| Prueba | Resultado |
|---|---|
| `update` de campos distintos desde dos dispositivos se fusiona | ✔ |
| Mismo campo: gana el último en llegar | ✔ (comportamiento; **sin aviso** al que pierde) |
| `set` con copia vieja conserva campos agregados por otro | ✘ **pérdida de datos** (hallazgo 4) |
| Reintento de la misma operación → `dup` | ✔ |
| `update` sobre registro borrado → rechazado con aviso | ✔ |
| `set` sobre registro borrado lo recrea | comportamiento a decidir (resurrección) |
| Lote con una operación inválida no aborta las demás | ✔ |
| Cursor incremental entrega solo cambios nuevos | ✔ |
| Registro > 2 MB rechazado; máximo 500 operaciones por lote | ✔ |

**Edición de usuarios (`test/ue.js`)**: cambio de usuario, duplicado (409), usuario inválido (400), el administrador se edita a sí mismo, acceso con el usuario nuevo: ✔.

No se pudo probar concurrencia real (varias peticiones simultáneas) porque el servidor de desarrollo de PHP atiende de una en una: debe hacerse contra Apache/Nginx + PHP-FPM + MySQL con una herramienta de carga (k6, wrk) simulando dispositivos offline que se reconectan a la vez.

Auditoría de traducciones: se recorrieron las pantallas en inglés y portugués y se corrigieron 8 textos con cantidades que mostraban «#» y otros 3 textos sin traducir.

---

## 10. Auditoría de penetración independiente

Sí es posible y recomendable antes de comercializar a gran escala. Alcance sugerido para un tercero:
1. Autenticación: fuerza bruta, bloqueo, 2FA (reutilización de códigos, passkeys), recuperación de clave, enumeración de usuarios.
2. Sesiones: fijación, robo de token, cierre remoto, expiración.
3. Autorización: IDOR en `sync`/`foto`/`usuario_*`, escalada horizontal y vertical entre roles.
4. Subida de archivos: tipos, tamaño, rutas, descompresión.
5. Inyección: SQL, XSS almacenado en nombres y reportes, cabeceras de correo, SSRF en enlaces.
6. Infraestructura: `datos/`, `config.local.php`, respaldos, cabeceras (CSP, HSTS), CORS.
7. Panel de licencias: firma, ataduras de dominio, descarga de actualizaciones, concurrencia.
8. GPS: suplantación de dispositivos, claves, límites de tasa.
Entregable esperado: informe con severidad (CVSS), pruebas de concepto y retest tras las correcciones.

---

## 11. Ya aplicado en la v174
- Índices de la sección 3.4 (migración automática `esquema_v` 5; se crean al primer arranque tras actualizar).
- Bloqueo `flock` en el panel de licencias (`lic_bloquear()` en `api.php` y en las acciones POST del panel) — hallazgo 5.
- `database/schema_mysql.sql` marcado como diseño futuro; `docs/API.md` con las acciones faltantes; pruebas en `pruebas/`.

## 12. Próximos pasos sugeridos (por orden)

1. Índices de 3.4 y corrección de documentación (SQL y `API.md`) — horas.
2. `baseRev` opcional en `sync` + aviso de conflicto en la app — 2–3 días.
3. Tabla de referencias para las consultas 1 y 2 — 2–3 días.
4. `flock` en el panel de licencias — horas.
5. Pruebas de carga con MySQL + PHP-FPM; decidir SSE/WebSocket para `espera`.
6. Dividir `index.php`; después modularizar `rastreo.html` y comenzar TypeScript.
7. Contratar la prueba de penetración independiente.

## 12. Agregado en 1.7.8 – 1.8.8

- **Bibliotecas nuevas:** `lib/centro.php` (Centro de seguridad, integridad, compatibilidad), `lib/difusion.php` (listas, campañas, envíos por tandas, baja), `lib/push.php` (Web Push sin librerías: VAPID ES256 + aes128gcm).
- **Funciones agregadas:**
  - `lib/respaldo.php`: copia externa y prueba de restauración.
  - `lib/licencia.php`: punto de regreso y deshacer actualización.
- **Tablas nuevas** (se crean al primer uso): `dif_listas`, `dif_contactos`, `dif_campanas`, `dif_envios`, `push_subs`, `push_envios`.
- **Archivos nuevos en `datos/`:** `datos/versiones/codigo-*.zip` (puntos de regreso) y `lib/integridad.json` (manifiesto SHA-256, generado al empaquetar).
- **Rol `admin`:** se muestra como «Coordinador»; el valor interno no cambió.
- **Endpoints nuevos:** lista completa en `docs/API.md` → «Agregadas en 1.7.8 – 1.8.7».
- **Herramientas:**
  - `herramientas/pruebas_todas.py` (servidores limpios y todas las pruebas; obligatoria para empaquetar);
  - `herramientas/integridad.py` (manifiesto);
  - `empaquetar.py` exige pruebas al día y `app.js` minificado.
