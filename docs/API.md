# API de Custodiapp (versión 1.6)

La misma API sirve a la página web, al programa de **Windows y Mac** (`escritorio/`, Electron) y a la app de
**Android y iPhone** (`movil/`, Capacitor). Las apps abren la aplicación del servidor del cliente y usan esta API
para ingresar, sincronizar sin conexión, subir fotos y enviar correos.

- Dirección base: `https://SU-DOMINIO/api/index.php?r=<acción>`
- Formato: JSON (`Content-Type: application/json`). Respuestas de error: `{"error": "...", "mensaje": "..."}`.
- Autenticación: `Authorization: Bearer <token>` (el token lo entrega `login` o `login_escolta`; `login_escolta` es el ingreso del custodio). Sin cookies.
- Apps nativas: se aceptan los orígenes `capacitor://localhost`, `https://localhost`, `http://localhost`,
  `ionic://localhost` y `app://rastreo`. Otros orígenes se agregan en `config.local.php` → `'origenes' => 'https://a.com,https://b.com'`.
- Licencia bloqueada (vencida o suspendida): `login`, `login_escolta`, `activar`, `sync` y `foto_subir` responden **402**
  con `{"error":"licencia","licencia":{...}}`.

## Sin sesión
| Acción | Método | Qué hace |
| --- | --- | --- |
| `estado` | GET | ¿Servidor instalado? Nombre de la empresa, versión, licencia, reCAPTCHA. Lo usan las apps para "Conectar con su servidor". |
| `login_paso` | POST `{usuario, captcha?}` | Paso 1 del ingreso (administrador, operador o visitante): devuelve `paso` y los métodos de verificación disponibles. |
| `login` | POST `{usuario, paso, metodo?, codigo?, passkey?}` | Paso 2: código de verificación (correo, app, SMS, WhatsApp, Telegram) o passkey. El sistema no usa claves. Devuelve `token` y `usuario`. |
| `login_escolta` | POST `{cedula, tipo?, metodo?, codigo?, captcha?}` | Ingreso del custodio o chofer con su documento habilitado + código por correo, WhatsApp, SMS o Telegram. |
| `activar` | POST `{codigo}` | Activa una invitación con el código recibido y abre sesión. |
| `seguimiento` | GET `t=<token público>` | Datos públicos de un servicio (enlace para el cliente). |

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
