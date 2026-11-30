# Changelog de Custodiapp

El detalle de cada versión, con los problemas encontrados y los pendientes, está en `docs/BITACORA.md`. Los informes de auditoría están en `docs/auditoria/`.

## 1.9.108 (30-nov-2026)

- Correo del código: un solo código grande para copiar (servidor y panel de licencias).
- Web: «Nuevo reporte» universal en En Ruta y Dashboard; franja del aviso legible; precintos en rejilla; chofer ocupado con aviso visible; Solicitudes paginadas a 2 columnas; fichas PDF nuevas (custodio, chofer, camión); foto de perfil del camión.
- App 1.5.39: menú «+» animado; Nuevo reporte por tarjetas; mapa con ficha del servicio; un solo «Reanudar marcha»; firma con pie; fotos y acceso en registros; destinatarios con clientes y canales; Rutas y puntos; Usuarios; permisos del operador.
- Pruebas nuevas: `v19108_nuevo_reporte_web.js`, `v19108_fichas_pdf.js`, `Firma1539Test`, `Sala1539Test`.

## 1.9.107 (29-nov-2026)

- Servidor: un reporte se revisa una sola vez (`propuesta_tomar`, turno atómico; la sincronización rechaza cambiar un reporte ya revisado o en revisión por otro; Telegram y la app avisan). `enSalida` en el servicio al recibir «En el punto de salida». Prueba `v19107_revision_unica.js` 9/9.
- Web: aprobar y «no enviar» toman el turno; panel del custodio/chofer con el mismo botón principal que la app («Reanudar marcha» en una parada).
- PDF: fuentes del sistema y alturas libres en el generador (textos encimados en el teléfono); trazabilidad, cumplido y reporte sin textos fuera del margen.
- Paradas: llegada o salida una sola vez (`paradaPend` en el servicio, rechazo con «espere» en la sincronización, cierre automático al aprobar si ya se registró). Prueba `v19107_parada_unica.js` 7/7.
- Ubicación de los reportes: nunca solo coordenadas (`lugar_corregir` al recibir y al publicar; la app nombra con parada/punto cercano sin internet). GPS del reporte al instante. Prueba `v19107_ubicacion_nombre.php` 5/5.
- Correos dados de baja: lista en Destinatarios (`correos_baja`) y aviso al volver a agregarlos en la web y la app. Prueba `v19107_bajas.js` 5/5.
- GPS de la persona: filtro «Por servicio…» con la trayectoria de cada servicio que hizo (inicio → entrega).
- Avisos de vía editables y quitables (web y app); correo con una foto sola a todo el ancho. Prueba `v19107_avisos_fotos.php` 4/4.
- App 1.5.36–1.5.37: minuta con servicios escritos, botón principal compartido, ruta y mapa guardados para navegar sin señal.

## 1.9.106 (29-nov-2026)

- Servidor: `enlace_servicio` da (y crea si falta) el enlace público del servicio para el informe y el cumplido. Prueba `v19106_enlace_servicio.js` 6/6.
- Web: «Reanudar marcha» con cualquier parada en curso (aunque esté fuera de orden); paradas que quedaron atrás sin marcar.
- App 1.5.35: Reanudar en el botón de reporte, horas de paradas, barra de avance, cumplido e informe siempre, reporte con «Sin novedad».

## 1.9.105 (29-nov-2026)

- Servidor: custodios y choferes entran con passkey (`login_escolta` con `pk_directo`) y manejan sus passkeys en `dos_pasos` (solo registrar, ver y quitar). Prueba `v19105_passkey_custodio.js` 9/9.
- Web: Configuración → Seguridad: «Pedir passkey a custodios y choferes» y «Bloquear la app con huella o PIN» (`seguridad.pkCampo`, `seguridad.bloqueoApp`).
- Apps 1.5.31 a 1.5.34: captcha en ventana, ingreso Material 3 Expressive con código en 6 casillas, desafío del captcha completo, entregados en lista, perfil de la sala con foto, passkey del custodio, mapa de paradas con ruta y «Ordenar por recorrido».

## 1.9.104 (29-nov-2026)

- Web: etiquetas adhesivas de 10 × 15 cm por bulto (PDF). Prueba `v19104_etiquetas.js` 4/4.
- Servidor: `app_fallo` (cierres de la app a la bitácora); Firebase acepta la app nativa `com.custodiapp.campo`. Prueba `v19104_app_fallo.js` 6/6.
- Apps 1.5.24 a 1.5.30: mapa de personas con GPS, acordeones, marcar puntos en el mapa, escanear guía, etiquetas, auditoría visual, registro de cierres, firma fija y avisos al instante.

## 1.9.103 (29-nov-2026)

- Servidor: passkeys dentro de la app Android (`/.well-known/assetlinks.json`, origen `android:apk-key-hash`). Prueba `v19103_passkey_app.php` 9/9.
- App 1.5.22: vista compacta, ventanas a lo ancho, nuevo reporte universal, GPS por enlace, formulario de servicio igual a la web, ingreso con logo, versión e idioma, cumplido del visitante.
- App 1.5.23: ingresar con passkey, pedir registrarla al entrar, seguridad en «Mi perfil».

## 1.9.102 (29-nov-2026)

- Servidor: fotos al corregir un reporte (`propuesta_editar`). Prueba 14/14.
- App 1.5.18: mapa como la web, GPS en vivo en reportes, mi perfil, turno arriba, barra con movimiento.

## 1.9.101 (29-nov-2026)

- Servidor: `servicio_cerrar` (suspender o cancelar con último reporte al cliente). Web: botón y etiquetas Suspendido/Cancelado. Prueba `v1999_propuesta_editar.php` (13).
- App 1.5.17: suspender o cancelar, alerta sin reportar, minutas de turno, avisos en segundo plano.

## 1.9.100 (29-nov-2026)

- Servidor: `reporte_sala` acepta `parada` ({a: llego|salio, i, n}) y la marca con `tgs_parada_marcar`. Prueba `v1999_propuesta_editar.php` (9).
- App 1.5.12: menú lateral de la sala, paradas como el custodio, colores de estado, mapa con ruta.

## 1.9.99 (28-nov-2026)

- Servidor: `propuesta_editar` (corregir un reporte pendiente: custodio el suyo, sala cualquiera; solo campos permitidos, deja `editado`) y `propuesta_resolver` con `cambios`. `reporte_sala` acepta hasta 8 fotos ya subidas. Prueba `v1999_propuesta_editar.php` (8).
- Apps Android 1.5.0–1.5.10: panel de la sala (ver `docs/BITACORA.md`).

## 1.9.98 (28-nov-2026)

- Web: novedades antes de iniciar (`data-repnov`, botón «Novedad» del itinerario y «Reportar una novedad» del custodio); `estadoTras` / `tgs_estado_tras`: una novedad antes de iniciar no saca el servicio del itinerario. Pruebas `v1998_novedad_antes.js` (8) y `v1996_propuesta_app.php` (15).
- Web del custodio: misma secuencia de botones que la app.
- App 1.4.2: reCAPTCHA en pantalla completa.

## 1.9.97 (28-nov-2026)

- Telegram: un solo aviso por convoy (`tgs_aviso_toca`, `tgs_convoy_txt`) y aprobación una sola vez con doble toque. Prueba `v1996_propuesta_app.php` (14).
- App 1.4.1: «Reporte para todo el convoy» apagado por defecto; «Enviar reporte» grande otra vez.

## 1.9.96 (28-nov-2026)

- Web: orden de los reportes del custodio o chofer (`repToca`, `yaEnOrigen`): 1.º «En el punto de salida», 2.º «Inicio de ruta». Prueba `pruebas/v1996_orden_reportes.js` (7).
- Servidor: `r=propuesta_resolver` (aprobar o no enviar desde la app, mismo camino que Telegram). Prueba `pruebas/v1996_propuesta_app.php` (9).
- App nativa 1.4.0: ingreso universal (custodio, chofer, coordinador, operador y visitante) y panel de la sala (En ruta, Por aprobar, Programados).

## 1.9.95 (28-nov-2026)

- «En Ruta» (`vServicios`): `srvPendPrimero` pone primero los servicios con un reporte por aprobar (el más antiguo antes), y `srvTienePend` muestra la marca «Por aprobar».
- App nativa 1.3.3: guía y precintos arriba del estado; incluye las correcciones de 1.3.2 (cámara y galería, colores, reporte por bloques).
- App nativa 1.3.2 (`nativo/android`):
  - paradas en una hoja inferior;
  - la parada que toca viene preelegida;
  - Split Button para navegar;
  - FAB Menu para elegir el servicio del reporte;
  - bloqueo con huella o PIN;
  - fecha y hora a la vista;
  - el cliente arriba de la ruta.
  - botón de pánico: se mueve entero al mantenerlo;
  - Mis datos: ya no se cierra al tomar o elegir fotos;
  - fotos de Mis datos a todo el ancho.

## 1.9.94 (28-nov-2026)

- Mis datos con aprobación: `servidor/lib/ficha_cambio.php` y las rutas `ficha_mia`, `ficha_solicitar` y `ficha_resolver`.
  - La solicitud se guarda en `fichacambios/<usuario>`. Solo se aceptan campos permitidos por tipo; nombre y documento quedan fuera.
  - Al aprobar, el cambio se copia a la ficha, `fichas_propagar` lo lleva a los servicios, y el teléfono, el correo o el Telegram nuevos se copian a la invitación.
  - Vistas web: «Mis datos» (custodio y chofer) y «Cambios de datos por aprobar» (sala).
- `chofer_ocupado()`: el servidor rechaza asignar un chofer que ya tiene otro servicio sin entregar. En el formulario también se avisa (`conOcupado`).
- Servicio:
  - Paradas en un `<details>` «Ver paradas (N)».
  - Salida y entrega como ubicaciones (`.dptos2`).
  - Destinatarios en el servicio en ruta (`destVer`).
  - «En el punto de salida» con quién está (`presentes`).
- Destinatarios en el celular: casilla de 20 px y nombre a la izquierda.
  - Al abrirse el teclado ya no se redibuja la vista; antes el teclado se cerraba.
  - La ventana de editar queda centrada.
- App nativa 1.3.0, que usa estas rutas:
  - notas de voz, menú lateral, preferencias, Mis datos y convoy;
  - formulario de entrega por partes, horas locales y aviso de membresía vencida.

## 1.9.93 (28-nov-2026)

- El mapa de paradas y la ventana del destinatario se dibujan fuera de `.mbg`: su `backdrop-filter` convertía a `position:fixed` en relativo a la ventana del formulario (en el teléfono el mapa quedaba arriba, sin cubrir la pantalla).
- App nativa Android «Custodiapp Ruta» (`nativo/android`) para prueba: APK de depuración en la entrega.

## 1.9.92 (26-nov-2026)

- Paradas en el mapa (`pmAbrir`, `pmPintar`, `pmOrdenar`, `pmGuardar`): Leaflet a pantalla completa, ruta OSRM por las paradas, tocar = agregar (nombre por `puntoCercano`/`viaCercana`), arrastrar = mover, × = quitar; se guardan en el orden del recorrido con `ub` = lat, lng.
- Fotos de soporte: miniatura inmediata; `resizeImg` usa la foto original si el navegador no puede reducirla y avisa si no se puede leer.
- Destinatarios del servicio: fila compacta (nombre + canales), ventana `dstEdHtml` para editar y × para quitar.

## 1.9.91 (26-nov-2026)

- El sello de las fotos (`foto_sello`) guarda con la calidad de Configuración (`foto_calidad()`: alta 1600/80, media 1280/72, ahorro 1024/65) en vez de 85 %: la foto sellada ya no pesa ~35 % más.
- Una sola tabla de calidad para la subida y el sello.
- La cola de la app sube hasta 3 fotos a la vez.

## 1.9.90 (26-nov-2026)

- Correo antes que Telegram en la cola (`correo_procesar_cola`); en la sincronización Telegram sale después de responder al teléfono (`fastcgi_finish_request` / `litespeed_finish_request`).
- Los correos de la sincronización salen primero (`$opsCorreo`); un correo con error espera 1, 2, 4… minutos (`_prox`) y ya no frena cada sincronización.
- Telegram: fotos en álbum (`sendMediaGroup`) subidas una vez y reenviadas por `file_id`; `getUpdates` como máximo una vez por minuto.
- La app ya no manda las fotos en base64 dentro del correo cuando ya están en el servidor.
- Turno `_tgl`: un Telegram en curso no se envía dos veces.

## 1.9.89 (26-nov-2026)

- Incluye lo de la 1.9.88 (no se entregó por separado).
- Bot de Telegram del custodio: «Parada» pregunta a qué parada llegaron (o «otra parada»); nuevo «Reanuda la marcha» pregunta de cuál salen.
- La marca de la parada se anota también al aprobar o publicar por Telegram (`tgs_parada_marcar`, igual que la app).
- Centro de seguridad: «Probar mapa de las fotos» (GD, cURL, OpenStreetMap, nombre del lugar).

## 1.9.88 (26-nov-2026, incluida en la 1.9.89)

- Paradas del servicio sin hora estimada; con ubicación (enlace de Maps/WhatsApp, lat, lng o la del punto guardado) para que el GPS las marque solo.
- «En el punto de salida, esperando la carga» se anuncia como «Llegó al punto de salida y espera la carga» con quién y dónde (correo, asunto, link público, Telegram).

## 1.9.87 (26-nov-2026)

- Auditoría de seguridad de las 140 rutas (sin sesión y por rol), de los datos ajenos y del rol: prueba permanente `v1987_seguridad.js`.
- Corregido: `primer_admin` y `telegram_estado` solo para coordinadores y operadores.
- Fotos siempre sin datos ocultos (EXIF/XMP: ubicación GPS, modelo), con la orientación aplicada.
- `herramientas/buscar_secretos.py`: el empaquetador se niega si hay claves pegadas en el código.
- Panel del custodio y chofer: «Reportes enviados» solo de servicios activos.

## 1.9.86 (25-nov-2026)

- PDF nuevo (5 diseños): «Fotos de los reportes» con fecha, lugar y quién; fotos con sello en el teléfono y en el correo.
- Formulario: «Enviar reporte» (nuevo) y «Guardar reporte» (al editar).

## 1.9.85 (25-nov-2026)

- Botón de paradas según el momento: «Registrar parada» o «Reanudar marcha»; el formulario solo pide la parada, el GPS y el detalle.
- Botones con nombre concreto: Nuevo reporte, Editar servicio, Duplicar servicio, Descargar informe, Descargar cumplido, Escanear precinto.
- Telegram: la firma de quien recibe llega con la entrega (también al reenviar).
- Enlace «Descargar cumplido (PDF)» del correo: solo pantalla de descarga, sin mostrar el documento.

## 1.9.84 (25-nov-2026)

- Un solo botón «🅿 Paradas» (custodio/chofer y sala): el formulario lista las paradas con lo que falta (llegada o salida), las completas y «otra parada».
- Correo: reenvío dentro del bloque de la novedad (mismo color, sin tarjeta blanca); firma y foto del cumplido al ancho del botón; «Reportó» siempre; sala a cargo sin repetir a quien aprobó por Telegram; «sin precinto».
- Fotos y firma del correo visibles en el correo web (Cross-Origin-Resource-Policy).

## 1.9.83 (25-nov-2026)

- Paradas marcadas a mano por el custodio, chofer, operador o coordinador (llegó/salió, hora y quién), aunque la parada no tenga coordenadas; paradas no programadas.
- Arreglo: «En el punto de salida, esperando la carga» ya no envía «Su carga salió».
- Arreglo: el reporte del custodio espera a que su foto suba; en «Por aprobar» ya no aparece sin foto.
- Precintos del panel de custodios y choferes iguales a los de En Ruta.
- Correos, PDF y cumplidos: nombre real del custodio, quién aprobó y «Sala de control a cargo» (operadores y coordinadores del servicio).
- Link público: quién reportó (y quién aprobó) en cada reporte y «Sala de control a cargo».
- Todos los botones «Descargar» bajan el PDF sin abrir la impresión (link público, enlace del correo, panel en el navegador, Analítica, factura de licencias).
- Código de barras de la guía en el correo a todo el ancho (imagen nítida, escaneable; probado con lector).
- Equipo del servicio en el correo: sin el número de teléfono; botones con los logos de WhatsApp y Telegram (íconos con la versión en la dirección para que el correo no use el viejo).

## 1.9.82 (25-nov-2026)

- Fotos del reporte dentro del correo en todos los diseños (y adjuntas); arreglo: el correo salía sin fotos cuando la app no podía bajarlas.
- Cumplido: firma y foto de la entrega siempre; cada reporte muestra quién lo hizo.
- «Solo el logo» respetado en correos de reporte, PDF nuevos y link público.
- Link público en dos columnas: etapas, reportes y «¿Dudas?» en una sola tarjeta.

## 1.9.81 (25-nov-2026)

- PDF del reporte y del cumplido: los 5 diseños tienen composiciones distintas (tabla, línea de tiempo, ejecutivo, tarjetas, minimalista).
- Íconos de los correos centrados en cualquier programa de correo; el del aviso es un círculo sólido con el símbolo en blanco.

## 1.9.80 (25-nov-2026)

- Todos los correos se pueden editar: pantalla «Correos del sistema» con activar/desactivar, copias y textos es/en/pt con variables, vista previa claro/oscuro y prueba.
- Diseño de los correos del sistema: Tarjetas, Franja de color o Minimalista, con color propio.
- Panel de licencias: módulo «Correos» con lo mismo para sus 9 correos.
- Correo del código: cada número centrado en su casilla y el código completo debajo para copiarlo.

## 1.9.79 (25-nov-2026)

- Contacto y «Pago reportado» con la plantilla nueva.
- Correos del panel de licencias con el diseño nuevo y modo claro/oscuro (código dígito por dígito, ingreso, avisos, contacto, prueba, facturas, difusión).
- El aviso «Se actualizó el sistema» se envía con el código de la versión nueva.

## 1.9.78 (25-nov-2026)

- Modo claro y oscuro en todos los correos (reportes, cumplidos, códigos y avisos del sistema) con texto legible; código de barras, firma y logo sobre blanco.
- Link público clásico, A y B siguen el tema del teléfono o del computador; C siempre oscuro.
- «Ver ejemplo» del correo con botones Claro y Oscuro.

## 1.9.77 (25-nov-2026)

- Cada código por correo, SMS o Telegram dice para qué es (actualizar, restaurar, borrar fotos, restablecer, ingresar…), en el idioma de la persona.
- Avisos de seguridad con el evento como título y su explicación; diseño nuevo de todos los correos del sistema.
- Dos diseños más: correos y PDF D · Tarjetas y E · Minimalista; link público B · Mapa grande y C · Oscuro.
- Pantalla de diseño en acordeón.

## 1.9.76 (25-nov-2026)

- Revisión de diseño de todas las pantallas en celular, tableta, laptop y PC (280 combinaciones sin desbordes ni textos cortados).
- Celular: aviso «Reportar» legible, nombre de la empresa visible, fecha corta, botones y filtros más grandes, tarjeta de entregados del custodio completa.
- Entregados: el nombre del cliente ya no queda tapado; rutas sin abreviatura muestran la ciudad; tabla del panel sin cortes en laptop.

## 1.9.75 (25-nov-2026)

- «Enviar un correo de prueba» funciona (antes: error interno).
- Diseño de correos y documentos: botón **Guardar** (y «Descartar»), selector con miniaturas y «Ver ejemplo» en ventana emergente.
- Link público: mapa por carretera, datos del servicio primero, «En vivo» solo con posición reciente.
- Llegada estimada con la posición actual; nunca una hora vencida.
- Correo B: «Reporte en ruta» para reportes sin novedad, logo legible en la cabecera oscura, botones visibles en el modo oscuro de Gmail.

## 1.9.74 (24-nov-2026)

- **Diseños iguales a la propuesta aprobada** en los correos A, B y C (novedad y cumplido), los PDF y el link público.
- **Pantalla «Diseño de correos y documentos»** (menú de administración): Clásico, A, B o C para correo de novedad, correo de cumplido, PDF del reporte y PDF del cumplido; link público Clásico o A; «Ver ejemplo» y «Enviar un correo de prueba».
- **Cumplido para cobrar:** chofer y custodios con documento, vehículo y placa después de los datos del cliente y antes del mapa (correo y PDF).
- **Equipo del servicio en 2 columnas** en computador; guía con código de barras arriba a la derecha.
- **Llegada estimada, avance y km** planificados y recorridos en correos, PDF y link público.
- **Link público:** idioma ES/EN/PT arriba, «Descargar reporte/cumplido (PDF)», firma y foto al entregar, resumen por gravedad.
- **PDF de trazabilidad GPS** con el formato nuevo.

## 1.9.73 (24-nov-2026)

- **Diseños nuevos de los documentos para el cliente**, a elegir en Personalización:
  - Correos de novedad y de cumplido: Clásico, A (Compacto), B (Línea de tiempo) o C (Ejecutivo).
  - PDF del reporte y del cumplido: Clásico o Nuevo, con QR de verificación.
  - Link público: Clásico o Nuevo, para celular, tablet y computador.
- **Qué mostrar:** mapa de rutas, equipo, botones de contacto y paradas.
- **Mapa** del inicio y de la entrega con la ruta planificada y el recorrido real del servicio (GPS de todos sus equipos o reportes con ubicación).
- Todos con logo, guía con código de barras, colores por gravedad y datos de la empresa al pie.

## 1.9.72 (24-nov-2026)

- **BAK-05:** restaurar repone ajustes, chats de Telegram y la app de códigos de cada usuario, sin tocar el estado propio del servidor.
- **INF-05:**
  - La rotación de la clave maestra lleva un diario, deja el sistema en mantenimiento (503) mientras dura y tiene `cli/clave_maestra.php recuperar`. Nunca deja una mezcla de claves.
  - También vuelve a cifrar los secretos de adentro de los respaldos.
- **GPS-09:** las paradas ignoran posiciones viejas o anteriores al inicio de la ruta, la salida es posterior a la llegada y no se pisan cambios simultáneos.
- **Reporte por correo:** chofer y custodios con solo iconos, solo los canales que tienen y en una columna.
- **Reportes manuales:**
  - El enlace de mapa sale solo con una ubicación adjunta.
  - El GPS ya no se adjunta solo en el reporte del coordinador u operador.
- **Arreglos:** «Editar» de un reporte (no hacía nada desde 1.9.18) y «quitar foto» del reporte.

## 1.9.71 — Versión final candidata a producción (24-nov-2026)

**Corregido con pruebas simultáneas reales en SQLite y MariaDB:**
- **AUTH-06:** cerrar sesión durante una rotación ya no deja tokens vivos (familia bloqueada en la misma transacción).
- **GPS-07:** una lectura de odómetro medida antes de la validada se ignora. El kilometraje solo cambia si la telemetría se aceptó; si no, se deshace todo.
- **GPS-08:** un solo orden de bloqueos (equipo → anomalía → camión) y reintentos limitados ante interbloqueo.
- **Ajustes atómicos:** dos pedidos a la vez ya no dan error 500. Era la causa del fallo intermitente de la prueba GPS.
- **Límite de intentos atómico:** ya no se puede pasar con pedidos simultáneos.

**Otras correcciones:**
- **S3 con puerto propio** (MinIO, R2): las fotos en modo S3 ya no dan 403. Validado contra un S3 real.
- **Logs sin secretos:** Apache en Docker ya no registra la clave `k=` ni los tokens de seguimiento.
- **Docker:** un solo Dockerfile; healthcheck; configuración de Nginx con HTTPS lista y probada (`docker/nginx/`).
- **`generar_env.sh`** termina sin código de error.

**Herramientas y documentación:**
- `cli/migrar.php`, índices nuevos y `docs/auditoria/MIGRACIONES.md` con el SQL de reversión.
- Actualización desde 1.9.69 y vuelta atrás probadas en Docker con MariaDB (`herramientas/prueba_actualizacion_docker.sh`).
- `docs/RESPALDOS.md` reescrito y unificado.
- Plan de despliegue con criterio de reversión.

## 1.9.70
- Respaldo de datos por bloques (`RCCENC2`) y restauración por partes en una sola transacción.
- Mapa de flujos de las 59 funciones.
- Manuales PDF al día.

## 1.9.69
- Rotación atómica de sesiones (AUTH-05).
- Aprobación de odómetro protegida (GPS-05).
- Respaldo por streaming con estado real de la copia externa (BAK-03).
- Rotación de la clave maestra sin reinstalar.

## 1.9.68
- Odómetro con lecturas pendientes de validar.
- Posición GPS atómica.
- Respaldo de fotos, audios y documentos.
- Sesiones con tope y rotación.
- Leaflet y SheetJS locales con SRI.
- Docker corregido.
- Clave maestra con formato `b64:`.

## 1.9.67
- Planes del panel de licencias con las 10 funciones nuevas y la justificación de su precio.
