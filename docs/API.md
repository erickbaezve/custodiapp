# API de Custodiapp (versión 1.8.8)

La misma API sirve a la página web, al programa de **Windows y Mac** (`escritorio/`, Electron) y a la app de
**Android y iPhone** (`movil/`, Capacitor). Las apps abren la aplicación del servidor del cliente y usan esta API
para ingresar, sincronizar sin conexión, subir fotos y enviar correos.

- Dirección base: `https://SU-DOMINIO/api/index.php?r=<acción>`
- Formato: JSON (`Content-Type: application/json`). Respuestas de error: `{"error": "...", "mensaje": "..."}`. Un error interno (500) trae además `"incidente": "E-AAMMDD-XXXX"` (búsquelo en el Centro de seguridad).
- Autenticación: `Authorization: Bearer <token>` (el token lo entrega `login` o `login_escolta`; `login_escolta` es el ingreso del custodio). Sin cookies.
- Apps nativas: se aceptan los orígenes `capacitor://localhost`, `https://localhost`, `http://localhost`,
  `ionic://localhost` y `app://rastreo`. Otros orígenes se agregan en `config.local.php` → `'origenes' => 'https://a.com,https://b.com'`.
- Licencia bloqueada (vencida o suspendida): `login`, `login_escolta`, `activar`, `sync` y `foto_subir` responden **402**
  con `{"error":"licencia","licencia":{...}}`.

## Sin sesión
| Acción | Método | Qué hace |
| --- | --- | --- |
| `estado` | GET | ¿Servidor instalado? Nombre de la empresa, versión, licencia, reCAPTCHA. Lo usan las apps para "Conectar con su servidor". |
| `login_paso` | POST `{usuario, captcha?}` | Paso 1 del ingreso (coordinador, operador o visitante): devuelve `paso` y los métodos de verificación disponibles. |
| `login` | POST `{usuario, paso, metodo?, codigo?, passkey?}` | Paso 2: código de verificación (correo, app, SMS, WhatsApp, Telegram) o passkey. El sistema no usa claves. Devuelve `token` y `usuario`. |
| `login_escolta` | POST `{cedula, tipo?, metodo?, codigo?, captcha?}` | Ingreso del custodio o chofer con su documento habilitado + código por correo, WhatsApp, SMS o Telegram. |
| `activar` | POST `{codigo}` | Activa una invitación con el código recibido y abre sesión. |
| `seguimiento` | GET `t=<token público>` | Datos públicos de un servicio (enlace para el cliente). |
| `difusion_baja` | GET `t=<token de 32 hex>` | Baja de una lista de difusión (enlace de cada correo). Página HTML en es/en/pt. |
| `manifest` · `icono` | GET `s=180\|192\|512`, `m=1` (maskable) | Manifiesto de la app instalable e íconos con la marca. |

## Con sesión
| Acción | Rol | Qué hace |
| --- | --- | --- |
| `yo`, `logout`, `licencia` | todos | Perfil, cerrar sesión, estado de la licencia. |
| `sync` | todos | POST `{cursor, ops:[{id,k:"set"\|"update"\|"delete"\|"correo",path,data}]}` → aplica los cambios (permisos por rol, sin duplicados por `id`) y devuelve los documentos nuevos desde `cursor`. |
| `foto_subir` / `foto` | todos | Subir (multipart `id`, `archivo`) y descargar fotos y notas de voz. |
| `panico` | operador, custodio | Alerta de pánico inmediata (correo y Telegram). |
| `telegram_reenviar` | admin, operador | Reenvía por el bot el último reporte. |
| `usuario_crear`, `usuario_desactivar`, `escolta_habilitar`, `restablecer` | admin | Gestión de usuarios. |
| `correo_config` | admin | GET: correo de salida actual (sin claves). POST: probar y guardar. |
| `uso_servidor` | admin | Tamaño de la base de datos, fotos, respaldos y disco. |
| `respaldo_lista`, `respaldo_crear`, `respaldo_descargar`, `respaldo_restaurar` | admin | Copias de seguridad. |
| `actualizar` | admin | Instala la versión publicada en el panel de licencias. |
| `telegram`, `telegram_prueba`, `telegram_estado` | admin | Configurar y probar el bot. |
| `sistema_restablecer` | admin | Borra todos los datos (pide escribir RESTABLECER y un código de confirmación). |

## Datos (documentos que viajan en `sync`)
`servicios/<id>`, `servicios/<id>/reportes/<id>`, `conductores/<id>`, `escoltas/<id>` (custodios; el nombre interno se mantiene), `perfiles/<uid>`,
`invitaciones/<id>`, `config/general`, `catalogo/general`, `directorio/<id>`, `propuestas/<uid>/items/<id>`,
`chats/<escolta>` + `/msgs/<id>` (custodio ↔ sala), `chatsadm/<operador>` + `/msgs/<id>` (operador ↔ administración),
`minutas/<id>`, `turno/actual`, `bitacora/<uid>/...`.

## Apps
- **Windows / Mac:** `escritorio/` → `npm install && npm run dist:win` (o `dist:mac`).
- **Android:** `movil/` → `npm install && node preparar.js && npx cap add android && npx cap sync android`, luego Android Studio o `./gradlew assembleDebug`.
- **iPhone:** `movil/` → `npx cap add ios && npx cap sync ios`, abrir `ios/App/App.xcworkspace` en Xcode (requiere Mac y cuenta Apple Developer).
- **Sin computador:** GitHub → Actions → «Instaladores» → Run workflow genera .exe, .dmg, .apk y el proyecto de iPhone.
- Para entregar la app ya conectada a un cliente, escriba su dirección en el campo «servidor» del workflow (o la variable `RCC_SERVIDOR`).


## Acciones adicionales
Lista completa y permisos por rol: ver `docs/ARQUITECTURA.md` §4. Acciones no descritas arriba:
`usuario_editar`, `usuario_eliminar`, `contacto_cambiar`, `primer_admin`, `pago_reportar`, `espera`, `dos_pasos` (info, probar, metodo, iniciar, activar, quitar, passkey_*), `consentimiento`, `mis_datos`, `suprimir_datos`, `sesiones_info`, `sesiones_cerrar`, `auditoria`, `gps`, `gps_dispositivos`, `gps_ruta`, `limpieza_cfg`, `limpieza_ejecutar`, `mensajeria`, `wa_reenviar`, `sms_reenviar`, `fotos_lista`, `foto_borrar`, `optimizar`, `act_estado`, `buscar_actualizacion`, `seguridad_prueba`, `contacto`.


## API para clientes externos (v1): resumen (1.6.70)

`GET api/index.php?r=v1&p=resumen` con `Authorization: Bearer <clave>` (permiso «servicios»). Devuelve solo los servicios que la clave puede ver:

```json
{"en_ruta": 4, "detenidos": 1, "con_novedad": 0, "programados": 2, "entregados_hoy": 3, "entregados_7d": 11, "hora": "2026-11-10T00:00:00+00:00"}
```

Útil para mostrar el estado de la operación en el tablero o la intranet del cliente sin descargar la lista completa.

## Agregadas en 1.7.8 – 1.8.7

Permisos: **C** = coordinador (rol interno `admin`), **O** = operador, **S** = cualquier usuario con sesión. Todas las que cambian datos son **POST** (GET responde 405).

| Acción | Método | Quién | Qué hace |
| --- | --- | --- | --- |
| `centro_seguridad` | GET | C | Salud del servidor, actividad sospechosa (7 días), sesiones abiertas, errores con incidente, respaldos y compatibilidad. |
| `centro_integridad` | POST | C | Revisa los archivos contra `lib/integridad.json` (SHA-256). |
| `centro_sesion_cerrar` | POST `{id}` | C | Cierra una sesión (id = 12 hex del hash del token). |
| `difusion_datos` | GET | C | Listas (automáticas y propias, con conteos) y campañas. |
| `difusion_base` | GET | C | Contactos de la base de datos para elegir (destinatarios, custodios, choferes, clientes). |
| `difusion_contactos` | GET `lista=<id>` | C | Contactos de una lista. |
| `difusion_lista_guardar` · `difusion_lista_borrar` | POST | C | Crear/renombrar o borrar una lista propia (las automáticas no se borran). |
| `difusion_contactos_agregar` | POST `{lista, texto? \| seleccion?[] \| importar?}` | C | Agregar contactos (texto pegado, selección de la base o chats del bot). |
| `difusion_contacto_borrar` | POST `{id}` | C | Quitar un contacto de una lista propia. |
| `difusion_campana_guardar` · `difusion_campana_borrar` | POST | C | Borrador de campaña (`boton_url` solo `https://`). |
| `difusion_vista` · `difusion_prueba` | POST | C | Vista previa (HTML del correo y texto de Telegram) y envío de prueba (límite 20/min). |
| `difusion_enviar` · `difusion_procesar` | POST `{id}` | C | Arma la cola y envía por tandas (el cron sigue si se cierra la pantalla). |
| `push_clave` | GET | S | Clave pública VAPID. |
| `push_suscribir` · `push_baja` | POST `{endpoint, keys:{p256dh, auth}}` | S | Registrar/quitar el teléfono (solo FCM, Mozilla, Apple, Windows; formato estricto). |
| `push_panel` | GET | C, O | Personas con avisos activos e historial. |
| `push_enviar` | POST `{grupo: todos\|custodios\|choferes\|personas, ids?, titulo, texto?}` | C, O | Envía la notificación (límite 30/min). |
| `respaldo_probar` | POST | C | Prueba de restauración del último respaldo (no toca la base). |
| `respaldo_externo_ahora` | POST | C | Copia el último respaldo al almacenamiento S3 configurado. |
| `act_estado` | GET | C | Avance de la actualización y punto de regreso disponible. |
| `actualizacion_deshacer` | POST | C | Vuelve a la versión anterior (pide código de confirmación). |
