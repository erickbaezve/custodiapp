# Hallazgos de seguridad — Custodiapp (auditoría independiente sobre 1.9.63 → correcciones en 1.9.66)

Fecha: 24 de noviembre de 2026. Cada hallazgo se comprobó en el código; las líneas son las de la versión 1.9.66.

Nota sobre versiones: el plan pedía la corrección como «1.9.64», pero 1.9.64 y 1.9.65 ya se entregaron con otros cambios (portal del cliente y navegación), así que las correcciones salen en **1.9.66**. Nada de 1.9.63 se borró.

Estados: CONFIRMADO · PARCIAL · NO REPRODUCIBLE · FALSO POSITIVO · RIESGO POTENCIAL · CORREGIDO (implementado **y** probado) · PENDIENTE (implementarlo requiere un entorno que aquí no hay).

| ID | Hallazgo | Estado | Evidencia (archivo:línea) | Severidad | Corrección / decisión | Prueba |
|---|---|---|---|---|---|---|
| AUTH-01 | El token se guarda en IndexedDB | CONFIRMADO, se mantiene por diseño | `servidor/rcc-offline.js:538` `kvSet("token", token)` | Media | Es necesario para trabajar sin conexión (custodios sin señal). Mitigaciones que ya existen: CSP sin `unsafe-inline` en scripts (1.9.x), escape de HTML en todo el render (`esc`), la cookie `rcc_tok` es HttpOnly + SameSite=Strict y solo sirve para fotos (`auth.php:22`), las API exigen el token en un encabezado (protege contra CSRF). Mover el token de las apps nativas a Keystore/Keychain va con GPS-01. | Prueba de CSP y XSS existentes (`seguridad.js`, barrido) |
| AUTH-02 | Sesiones largas en el teléfono y para custodios | PARCIAL | `servidor/lib/auth.php:11` (`sesion_ms`: 3650 días en app/custodio) y `:38` (caduca a los 90 días sin uso) | Baja | Decisión operativa: el custodio trabaja sin señal. Controles existentes: caducidad por 90 días sin uso, sesión única por usuario, «Cerrar sesiones» del coordinador, desactivar usuario cierra sus sesiones (`api/index.php:1018`), registro de IP, agente y último uso por sesión. Rotación del token: **pendiente** (ver plan). | `contacto.js`, `v1647*` sesiones |
| AUTH-03 | El ingreso deja saber qué cuentas existen | PARCIAL → CORREGIDO en parte | `api/index.php:309-322`: una cédula registrada devolvía su tipo de documento | Media | Ahora la cédula registrada y la inexistente reciben la misma respuesta (`tipo` vacío). **Queda**: para usuarios (no cédulas) la lista de métodos de 2 pasos puede diferir de la de un usuario inexistente (`['correo']`); está detrás de captcha y límite de 30 intentos/15 min por IP. | `v1966_auditoria_api.js` |
| AUTH-04 (nuevo) | Cambiar correo/teléfono/Telegram no cerraba las otras sesiones | CONFIRMADO → CORREGIDO | `api/index.php:952` (`contacto_cambiar`) | Media | Se cierran las sesiones de los otros equipos y se conserva la actual. | `contacto.js` (15/15) |
| GPS-01 | Clave del GPS en SharedPreferences (Android) y UserDefaults (iOS) | CONFIRMADO → PENDIENTE | `movil/plugins/rcc-gps/android/.../RccGpsPlugin.java:102`; `ios/.../RccGpsPlugin.swift:25` | Media | Migrar a Android Keystore e iOS Keychain sin borrar lo viejo hasta verificar. **No se hizo en esta tanda**: aquí no hay Android SDK ni Xcode para compilar y probar; cambiar código nativo sin compilar puede romper las apps. | Pendiente en un equipo con Android Studio / Xcode |
| GPS-02 | Un punto atrasado cambiaba la posición actual | CONFIRMADO → CORREGIDO | `servidor/lib/gps.php:79` (`gps_punto`) | Alta | El punto atrasado se guarda en el recorrido; la posición del equipo y del servicio solo avanzan en el tiempo. | `v1966_auditoria.php` (3 casos) |
| GPS-03 | Telemetría y odómetro sin control de valores | CONFIRMADO → CORREGIDO | `gps.php:18` (`gps_telem`), `:36` (`gps_odo_creible`), `:96` (`gps_telem_guardar`) | Media | Se descartan valores imposibles; el odómetro no retrocede ni salta más de 150 km/h × tiempo + 5 km; un equipo nuevo que difiere más de 2000 km del kilometraje cargado no lo cambia. Todo rechazo queda en la auditoría. Rangos por tipo de sensor: pendiente (hoy son límites físicos amplios). | `v1966_auditoria.php` (5 casos), `v1963_telemetria.php` |
| GPS-04 | Clave del GPS en la URL (`k=`) | CONFIRMADO, se mantiene por compatibilidad | `gps.php` (`gps_leer`) | Baja | Ya se acepta la autenticación básica (encabezado) y OwnTracks/Traccar la usan; `k=` queda para equipos que solo saben eso. Recomendación en HARDENING: HTTPS obligatorio y no guardar la URL completa en el registro del servidor web. Rotación: el panel ya permite «nueva clave» por equipo (`api/extra.php:164`). | — |
| BAK-01 | Sesiones vivas tras restaurar un respaldo | CONFIRMADO → CORREGIDO | `servidor/lib/respaldo.php:141` | Alta | `DELETE FROM sesiones` dentro de la transacción de restauración; queda registrada por `respaldo_restaurado`. | `v1966_auditoria.php` (2 casos) |
| BAK-02 | Las fotos no van en el respaldo | CONFIRMADO → PENDIENTE | `respaldo.php:4` («Las fotos no se incluyen») | Media | Hoy las fotos están en `datos/fotos` o en el almacenamiento S3 configurado. Falta un respaldo de fotos y documentos (por tamaño, aparte del de datos) y su prueba de restauración. | Pendiente |
| LIC-01 | El panel de licencias depende de `.htaccess` | FALSO POSITIVO | `licencias/lib.php:9`: los datos son `.php` que empiezan con `<?php exit` | — | No se pueden descargar aunque el servidor (Nginx) no lea `.htaccess`. | Revisión de código |
| LIC-02 | Autenticación reforzada del superadministrador | NO REPRODUCIBLE (ya existe) | `licencias/seguridad.php:193` (métodos), `:502` (passkey con verificación de usuario) | — | Doble factor obligatorio con app de códigos, passkey, Telegram o correo y códigos de respaldo. | Pruebas del panel existentes |
| INF-01 | Claves de ejemplo y puerto 8080 publicado en Docker | CONFIRMADO → CORREGIDO | `docker/docker-compose.yml` | Alta | Sin claves de ejemplo: `docker/generar_env.sh` crea `docker/.env` (600) con claves al azar; sin `.env` el arranque se detiene con un mensaje claro. Puerto solo en `127.0.0.1` por defecto y base de datos en red interna. Instalaciones existentes conservan su clave (`RCC_DB_CLAVE_ACTUAL`) y su clave maestra. | Script probado (crea, no sobrescribe, conserva la clave actual) |
| INF-02 | Reglas distintas en Apache y Nginx | NO REPRODUCIBLE (ya documentado) | `docs/HARDENING.md:17-21` | — | Reglas equivalentes para Nginx ya documentadas. Falta comprobarlas con peticiones HTTP reales en el VPS del dueño. | Pendiente en el servidor real |
| INF-03 | Separación de la clave maestra | PARCIAL | `servidor/lib/config.php:36` | Media | Por defecto está en `datos/.clave_maestra` (mismo volumen que los datos); puede ir en `RCC_CLAVE_MAESTRA`. El respaldo externo (S3) no la lleva. Recomendación: guardarla fuera del servidor. | — |
| INF-04 | Puertos administrativos expuestos | NO REPRODUCIBLE (depende del VPS) | `docs/HARDENING.md:50` (ufw) | — | Hay guía de firewall; la comprobación es en el VPS. | Pendiente en el servidor real |

| DEP-01 (nuevo) | Leaflet se carga desde cdnjs sin `integrity` (SRI) | CONFIRMADO → PENDIENTE | `app/rastreo.html` (`loadLeaflet`) | Baja | La CSP solo permite scripts de cdnjs. Corrección: servir Leaflet desde el propio servidor o agregar el hash SRI calculado sobre el archivo real (aquí no hay acceso a cdnjs para calcularlo). | Pendiente |
| DEP-02 (nuevo) | `npm audit` del escritorio: 6 moderadas (minimatch dentro de electron-builder) | RIESGO POTENCIAL | `escritorio/package-lock.json` | Baja | Solo se usa al empaquetar, no va en la app; la «solución» de npm es bajar de versión mayor: no se aplica. | `npm audit` ejecutado |

## Lo que no se pudo probar aquí (y no se da por aprobado)
- Apps Android e iOS (compilación, Keystore/Keychain, GPS en segundo plano).
- Pruebas de carga (10 a 500 usuarios) y medición de CPU/RAM: hay `pruebas/carga_medir.js`, pero los números válidos son los del servidor real.
- Reglas de Nginx/Apache, firewall, aaPanel y TLS con peticiones reales.
- Restauración completa en otro VPS (con fotos).

## Actualización 1.9.68 (plan de correcciones sobre 1.9.66)
El detalle, la causa raíz, las pruebas y los pendientes están en `INFORME_1.9.68.md`. En resumen:
- **Corregidos y probados:** 2.1 (odómetro), 2.2 (concurrencia GPS), BAK-02, AUTH-02, AUTH-03, GPS-03/6.1, GPS-04 (con transición), INF-03, DEP-01, DEP-02. AUTH-01 queda mitigado.
- **Código listo, falta probar en teléfonos:** GPS-01.
- **Validado en Docker, falta el VPS real:** INF-01, INF-02 e INF-04.
- **Hallazgos nuevos encontrados al validar:**
  - **INF-05.** El `docker-compose.yml` de 1.9.66 era YAML inválido y no arrancaba. Corregido.
  - **INF-06.** La indicación de copiar `datos/.clave_maestra` a `RCC_CLAVE_MAESTRA` producía otra clave. Corregido con el formato `b64:`.
  - **INF-07.** `.dockerignore` no excluía `datos/respaldos` ni `datos/.clave_maestra`. Corregido.
  - **DEP-03.** SheetJS también venía de cdnjs sin SRI. Corregido.

## Actualización 1.9.69
- **Corregidos con prueba concurrente real:** AUTH-05, GPS-05 y BAK-03. Ver `INFORME_1.9.69.md`.
- **Hallazgos nuevos:**
  - **GPS-06.** Una lectura GPS podía borrar un odómetro recién aprobado (telemetría sin bloqueo). Corregido.
  - **BAK-04.** El respaldo de datos todavía se cifra entero en memoria. Pendiente, con propuesta.
- **Pendientes:** GPS-01 en teléfonos reales, VPS real y el fallo intermitente de la prueba GPS (en estudio).

## Actualización 1.9.70 y 1.9.71 (misión final)
El detalle y la evidencia están en `INFORME_FINAL_1.9.71.md`.
- **BAK-04** (1.9.70): respaldo de datos por bloques (`RCCENC2`). Corregido y probado.
- **Corregidos con prueba simultánea real en SQLite y MariaDB:** AUTH-06, GPS-07 y GPS-08.
- **Hallazgos nuevos, todos corregidos:**
  - **DB-01.** `ajuste_guardar()` no era atómico: dos pedidos a la vez daban error 500. Era la causa del fallo intermitente de la prueba GPS.
  - **AUTH-07.** El límite de intentos se podía pasar con pedidos simultáneos (40 de 40 con límite 30).
  - **BAK-06** (anotado como BAK-05 en 1.9.71; se renumera porque la auditoría del dueño usa BAK-05 para la restauración). S3 con puerto propio: la firma no incluía el puerto en el Host y las fotos daban 403.
  - **INF-08.** El log de Apache de la imagen Docker guardaba la clave `k=` y los tokens de seguimiento.
  - **INF-09.** Había dos Dockerfile y Compose usaba el que no tenía los cambios.
  - **INF-10.** `generar_env.sh` terminaba con código de error.
- **Pendientes:** GPS-01 en teléfonos reales, el VPS real y el retiro definitivo de `k=`.

## Actualización 1.9.72
Numeración de la auditoría del dueño:
- **BAK-05** es la restauración incompleta.
- **INF-05** es la rotación de la clave ante fallos parciales. No confundir con el INF-05 de 1.9.68, que era el YAML de Compose.
- **GPS-09** son las paradas con posiciones antiguas.

**Corregidos con prueba**, que falla con 1.9.71 y pasa con 1.9.72:
- **BAK-05.** Ajustes, chats de Telegram y app de códigos no se restauraban; la app de códigos ni se respaldaba.
- **INF-05.** Un corte a mitad de la rotación dejaba claves mezcladas; la web y el cron podían escribir durante la rotación.
- **GPS-09.** Posiciones viejas o anteriores al inicio anotaban paradas; la escritura del servicio entero podía deshacer cambios simultáneos, incluido el «entregado».

**Hallazgos nuevos corregidos:**
- **BAK-07.** La rotación no volvía a cifrar los secretos de adentro de los respaldos.
- **UI-01.** «Editar reporte» no funcionaba: compartía el atributo con «Editar ruta».
- **UI-02.** «Quitar foto» del reporte compartía el atributo con «eliminar servicio».
- **GPS-10.** El reporte del coordinador adjuntaba solo la posición del GPS, y el enlace de mapa sin coordenadas buscaba el texto de la ubicación y llevaba a otro lugar.
