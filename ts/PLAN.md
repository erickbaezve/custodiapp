# Versión TypeScript (Node.js + Next.js) · plan de trabajo

Versión nueva **desde cero**, en paralelo a la versión PHP (que **no se toca** y sigue siendo la que se instala hoy).
Usa **la misma base de datos y la misma API**, así se puede pasar de una a otra sin perder datos.

Estado: **Fase 1 hecha y probada (alfa 1)**. `npm install`, `tsc` y `next build` pasan sin errores; probada de punta a punta
(ingreso → servicios → detalle → nuevo servicio) contra SQLite con `npm run demo` (usuario erick / clave1234).

## Fase 1 · Base (hecha)
- [x] Backend: configuración por variables `RCC_*` o `config.local.json` (mismas claves que PHP).
- [x] Base de datos: SQLite nativo de Node 22 (`node:sqlite`) o MySQL (mysql2); **mismo esquema** que PHP.
- [x] Sesiones y claves compatibles con PHP (token sha256, bcrypt `$2y$`).
- [x] Ingreso de usuario y de escolta por cédula, salida, `yo`, `estado`, `licencia`.
- [x] Licencia contra el panel del superadministrador (firma HMAC, revisión cada 5 min, bloqueo 402).
- [x] Sincronización `sync` (cola de cambios, permisos por rol, sin duplicados) y enlace público `seguimiento`.
- [x] Correo de salida SMTP con cola (nodemailer).
- [x] API en `/api/<acción>` y también `/api/index.php?r=<acción>` (las apps y la interfaz actual funcionan contra Node).
- [x] Frontend Next.js: ingreso, servicios (búsqueda, paginación, atrasados), detalle, reporte, registrar entrega, nuevo servicio, panel del escolta.

## Fase 2 · Operación completa
- [x] Probar fase 1 con `npm install` y corregir lo que aparezca.
- [x] Fotos y notas de voz: subida, lectura con rangos (iPhone), listar y borrar; almacén local / S3 / R2 / Google (backend probado). Falta la pantalla.
- [x] Botón de pánico por correo (backend). [ ] Telegram y aprobación de reportes del escolta.
- [ ] Correos con el diseño corporativo (inicio, reporte, entrega) y reenvío.
- [ ] Telegram (bot, webhook, reenvío con fotos).
- [ ] Conductores, escoltas, clientes, rutas y destinatarios (con buscadores).
- [ ] Editar servicio completo (correos del servicio, precintos, frecuencia, sin escolta).

## Fase 3 · Sala de control
- [ ] Mensajes: chats escolta ↔ operador y operador ↔ administración.
- [ ] Minutas de turno, bitácora y asistencia.
- [ ] Mapa en vivo y Modo TV.
- [ ] Estadísticas (calendario año/mes/día, filtros, ordenar, Excel, informe PDF).
- [ ] Enlace público y vista de visitantes.

## Fase 4 · Administración
- [x] Usuarios: crear, clave, desactivar, eliminar y habilitar custodio (backend probado). [ ] Pantalla y verificación en dos pasos.
- [ ] Configuración (marca, colores, país, correo de salida, Telegram, seguridad).
- [ ] Copias de seguridad, uso del servidor, optimizar almacenamiento, actualizaciones.
- [ ] Instalador web, datos de ejemplo, vencimiento de documentos.
- [ ] Funciona sin internet completo (IndexedDB + service worker) y apps (Capacitor / Electron).
