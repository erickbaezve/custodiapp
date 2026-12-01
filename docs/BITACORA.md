# Bitácora de trabajo de Custodiapp

Registro para quien edite el proyecto después (otra IA o una persona): qué se hizo en cada versión,
por qué, qué problemas aparecieron y qué quedó pendiente. **Cada cambio se registra aquí antes de entregar.**
El historial para el cliente final está en `docs/MANUAL.md` §23; esta bitácora es la versión técnica.




## App 1.5.40 · 30 de noviembre de 2026 (Claude) — Editar clientes y destinatarios en pantalla completa, menú de la sala en grupos, teléfonos con indicativo

- **Pedido del dueño**: «ajusta bien el panel de operador y coordinador en la app; todo Material UI, intuitivo, rápido de entender; en el menú
  hamburguesa, en las listas de destinatarios y clientes siento que al editar no hay mucho Material Expressive; que todo sea funcional».
- **Antes**: Clientes, Destinatarios, Rutas, Puntos y Ciudades se editaban en un diálogo (`DialogoAncho`) con campos planos; «Eliminar» al lado de
  «Guardar» borraba sin preguntar; el error era solo un borde rojo sin texto; el menú de la sala era una lista larga con las preferencias abiertas.
- **App** (`ui/pantallas/Catalogos.kt` reescrito, `Menu.kt`, `PanelSala.kt`):
  - `EditorCatalogo`: pantalla completa con tarjetas por sección (`Tarjeta`, ícono en forma Expressive), campos con ícono y teclado según el dato
    (`CampoCat`: correo, teléfono, números; mayúsculas en abreviatura y RIF), el error debajo del campo (`catalogoError`), «Guardar» flotante
    (`MediumExtendedFloatingActionButton`), papelera arriba con confirmación «¿Eliminar …?» y aviso «Guardado» / «Eliminado».
  - Cliente: Datos del cliente, Contacto y «Quién recibe sus reportes» (destinatarios con interruptor; solo el coordinador los cambia).
  - Destinatario: «¿A quién se le envía?», Canales por defecto (chips con ícono; si falta Telegram o celular el chip queda apagado y lo explica;
    aviso si no queda ningún canal), Clientes y «Se agrega solo a cada servicio nuevo» con su explicación.
  - Rutas (salida, destino, km y horas en una fila), Puntos (tipo con íconos de colores, datos, ubicación con «Marcar en el mapa») y Ciudades.
  - Lista: botón «Nuevo cliente» / «Nuevo destinatario»… con texto, canales activos en cada destinatario, «Destinatarios: N» en cada cliente,
    lápiz de editar y lista vacía con ícono (`ListaVacia`).
  - Menú de la sala: grupos Operación (Solicitudes, Minuta(s), Cambios de datos), Registros y Administración (Usuarios, solo coordinador);
    íconos en color; «Preferencias» plegada (en el custodio sigue abierta).
  - Lo que se guarda no cambió (mismos campos y la misma actualización de `config/general` al cambiar quién recibe los reportes de un cliente).
- **Teléfonos con indicativo** (pedido del dueño: «los números de teléfono en la app en los formularios deben tener indicativo todos»):
  - `ui/Telefono.kt` → `CampoTelefono`: selector «VE +58 ▾» delante del número (lista `TEL_PAISES` = PAISES/TEL_ABR de la web; por defecto
    `marca.cc` de la empresa, si no 58) y debajo «Se guarda como +58 4141234567».
  - `data/Modelo.kt`: `telCC`, `telArmar`, `telNumero`, iguales a los de la web (se guarda «+CC número», sin el 0 inicial).
  - Un número viejo sin indicativo se completa con el país de la empresa al abrir el formulario (queda guardado al guardar).
  - Usado en los 7 formularios: registro de custodio/chofer/camión, Mis datos, Mi perfil, Usuarios, Clientes, Destinatarios y
    destinatarios del servicio (sala).
- **Menú del «+» de la sala** (dueño: «al activar el botón más se corta el menú desplegable»): la ventana flotante (`Popup`) medía justo lo de
  las píldoras (4 dp de margen) y recortaba la sombra y la animación de entrada (cada píldora sube 32 dp deslizándose y rebota al crecer).
  Ahora la ventana tiene 24 dp de margen arriba y a los lados y 48 dp abajo, y se desplaza lo mismo para que las píldoras queden donde
  estaban. Captura `47_menu_mas`. No se pudo capturar a mitad de la animación en Robolectric (el reloj de la prueba no la detiene): revisar
  en el teléfono.
- **Segunda vuelta con capturas del dueño desde el teléfono** («Telegram debe ir con arroba; en tipo de identificación no está la lista
  desplegable; quién recibe debe tener un buscador porque la lista es larga, lo mismo para clientes de este destinatario; en rutas
  habituales debe verse el mapa con la ruta marcada y llenar solos la distancia y el tiempo; en ciudad falta la abreviación»):
  - `CampoTelegram` (`ui/Telefono.kt`): «@» fijo delante y se guarda «@usuario» (`tgArmar`: sin espacios ni @ repetidas; un número de chat o
    teléfono queda sin @). Un Telegram viejo sin @ se completa al abrir. En Registro, Mis datos, Mi perfil, Destinatarios y destinatarios
    del servicio.
  - `CampoTipoDoc`: lista desplegable con los tipos de la web (V, E, CC, CE, PA, PPT, TI, RIF, OT con su nombre completo); vacío → V o CC
    según el país de la empresa (antes era un campo de texto que quedaba vacío).
  - Cliente → «Quién recibe sus reportes» y Destinatario → «Clientes de este destinatario»: buscador (con más de 5 / 8), «Elegidos: N» y los
    elegidos primero.
  - Rutas: mapa con la ruta por carretera (`MapaParadas`, OSRM) y km y horas calculados solos (`rutaDatos`: distance/1000 y duration/3600,
    como `osrm` de la web; `kmTxt`, `horasTxt`). Al abrir una ruta guardada con km y horas se respetan; si cambia la salida o el destino, se
    recalculan. Sin coordenadas de las ciudades explica que se registren en «Ciudades y puntos»; sin señal pide escribirlos.
    **No se pudo capturar el mapa en las pruebas (osmdroid sin red): revisar en el teléfono.**
  - Ciudad: «Abreviatura (3 letras, para la guía)» → `codigo` (mayúsculas, máx. 4, como la web); se ve en la lista.
- **Textos**: 40 nuevos en es/en/pt (`nativo/textos.json` → `gen_textos_nativos.py`).
- **Pruebas**: `Catalogo1540Test` 17/17 (reglas para guardar, Telegram con @, km y horas, tipo de documento por defecto, teléfonos con indicativo, número viejo completado al abrir, destinatarios por cliente y 8 capturas (con el menú «+» abierto): listas, editar cliente, editar destinatario claro
  y oscuro, menú del coordinador y del operador; revisadas a ojo).
- **Versión**: app 1.5.40 (versionCode 59) entregada; la segunda vuelta salió como **app 1.5.41 (versionCode 60)**, firmada con la llave nueva (2B:3E…). 203 pruebas de la app sin fallas. El servidor no cambió (sigue 1.9.108).

## Sesión de cierre de 1.9.108 · 30 de noviembre de 2026 (Claude, sesión nueva) — retomar la suite, APK de prueba, entrega

Sin cambios de código: la 1.9.108 / app 1.5.39 ya estaba hecha y subida a `main` (PR #2). Esta sesión retoma lo que quedó a medias
porque la sesión anterior se quedó sin tokens con la suite corriendo.

**Estado encontrado**
- `pruebas/ultimo_resultado.json` (parcial, 05:17): 3492/3493. La única falla, «veces_usada» (textos nativos), ya estaba corregida en `da8fcba`
  (la suite había arrancado antes de esa corrección), pero no se había vuelto a correr la suite entera → `empaquetar.py` se negaba.
- GitHub: `main` = 1.9.108 completa. Las ramas viejas `claude/openwa-1.9.38` y `claude/tg-cuenta` aparecen «sin unir» por historial distinto,
  pero su contenido (OpenWA, TelegramApiServer) ya está en `main`; no hace falta unirlas.

**Problemas del contenedor nuevo (para la próxima sesión)**
- **Falta `zsh`**: 5 pruebas (`v180_lic_difusion.sh`, `v187_lic_auditoria.sh`, `v1912_lic_intentos.sh`, `v189_instalador_totp.sh`,
  `v1980_lic_correos.sh`) se lanzan con `zsh` y `pruebas_todas.py` se cae con `FileNotFoundError: 'zsh'`. Solución: `apt-get install -y zsh`.
- **Android SDK**: el entorno «Default» no deja salir a `dl.google.com`. Se creó el entorno personal **«custodiapp»** (dl.google.com y
  maven.google.com) y la sesión se pasó a él. SDK en `/opt/android-sdk`: cmdline-tools, `platforms;android-37.1`, `build-tools;37.0.0`,
  `platform-tools`; `nativo/android/local.properties` con `sdk.dir=/opt/android-sdk` (ignorado por git). El nombre «latest» del índice de
  Google da 404: usar `commandlinetools-linux-9862592_latest.zip`.
- **Minificadores**: `npm i terser clean-css acorn` en una carpeta aparte y `NODE_PATH=<esa carpeta>/node_modules` al correr `construir_app.py`.

**APK 1.5.39 (versionCode 58)**
- `./gradlew assembleDebug` compila (4 min). **La llave `firma/custodiapp.keystore` no estaba en el contenedor** y el dueño no la tenía a mano:
  se le entregó un APK **de prueba firmado con una llave temporal** (SHA-256 `64:5A:AA:FE:…:05:35:D`), con el aviso de que no se instala
  encima de la app actual (hay que desinstalar), que las passkeys de la app no sirven con esa firma (`app_firma.php` solo acepta DC:A0:…:08:3E)
  y que la siguiente versión firmada bien tampoco se instalará encima de esta.
- **Pendiente**: cuando el dueño adjunte `custodiapp.keystore`, volver a firmar la 1.5.39 (o compilar con la llave en `nativo/android/firma/`)
  y entregarla. No subir la llave al repositorio.

**Llave de firma nueva (pedido del dueño: «créale una nueva llave»)**
- `nativo/android/firma/custodiapp.keystore` NUEVA (PKCS12, RSA 4096, alias y contraseña los de `build.gradle.kts`), válida hasta 2057,
  huella SHA-256 `2B:3E:F1:84:FF:D0:C4:0F:AE:FE:BF:81:A5:DD:CA:5A:A8:A4:8C:F7:DC:CB:90:E2:C7:DE:FC:3E:A7:FA:F0:EF`. Reemplaza a DC:A0:…:08:3E.
  No va al repositorio (`*.keystore` ignorado); se le entregó al dueño junto con el APK 1.5.39 firmado con ella. Detalle en `firma/LEEME.md`.
- Consecuencias: los teléfonos con una app firmada con la llave vieja deben desinstalarla antes de instalar esta; las passkeys creadas en la
  app con la llave vieja dejan de servir.
- **Pendiente**: para que las passkeys funcionen en la app nueva, el dueño agrega en `config.local.php` de su servidor
  `'android_huellas' => '<huella 2B:3E… completa>'` (lo lee `app_huellas()`; sin cambiar código). En la próxima versión del servidor conviene
  agregar la huella nueva a `RCC_APP_HUELLAS` (`servidor/lib/app_firma.php`) y decidir si se quita la vieja. Las próximas sesiones necesitan
  que el dueño copie la llave a `nativo/android/firma/` antes de compilar.

**Suite y entrega**
- Corrida 1 (solo con `zsh`): 3318/3318, pero sin las 10 pruebas «MariaDB real», la de «S3 real», la de Drive con MySQL (1/7, se omite sin
  `mariadbd` local) y un chequeo de 1.9.83 (código de barras, necesita `zbarimg`). **No vale para entregar: hay que tener todo lo de abajo.**
- Entorno completo para la suite (como en 1.9.71):
  - MariaDB de pruebas: `dockerd &` y `docker run -d --name rccp-maria --network host -e MARIADB_ROOT_PASSWORD=… mariadb:11 --port=3307`,
    luego `RCC_PRUEBAS_MYSQL=127.0.0.1:3307:root:<clave>`;
  - S3 de pruebas: `pip install --ignore-installed blinker "moto[server]"`, `INITIAL_NO_AUTH_ACTION_COUNT=4 moto_server -p 5055`,
    crear con boto3 un usuario IAM con llave y el bucket, y `RCC_S3_PRUEBA=http://127.0.0.1:5055|<bucket>|<llave>|<secreto>`;
  - `apt-get install -y mariadb-server zbar-tools` (y `service mariadb stop`: la prueba de Drive levanta su propio MariaDB).
  - Las claves se generaron al momento y quedaron fuera del repositorio.
- Corrida 3: 16 fallas, todas «MariaDB real» («El sistema aún no está instalado», SQLSTATE 2002), justo después de instalar `mariadb-server`.
  Por separado pasaban (22/22) y en la corrida 4 no se repitió: se tomó como un fallo pasajero del entorno. Si vuelve a pasar, revisar
  si el `mariadb` de apt quedó corriendo o dejó un socket en `/run/mysqld`.
- **Corrida 4: 3493/3493** (204 pruebas, barrido 954/954), igual que la corrida parcial de ayer más la corrección de «veces_usada».
- `gen_i18n.py`, `construir_app.py` (minificado con terser/clean-css) y `verificar_i18n.py` → «i18n OK» (4480); `app.js` no cambió.
- `app/rastreo.html` copiado a `/home/claude/rastreo.html`; barrido 0 problemas.
- Entregado el paquete `Custodiapp-v1.9.108.zip` (`empaquetar.py`). APK firmado: pendiente de la llave del dueño (ver arriba).

## Servidor 1.9.108 + app 1.5.39 · 30 de noviembre de 2026 (Claude) — Menús completos de la sala en la app, un solo «Reanudar marcha», fichas PDF nuevas

- **Pedido** (capturas del dueño): menú «+» sin animación; Nuevo reporte separado por secciones como Nuevo servicio; el código del correo salía dos veces (casillas + texto); «Ver en el mapa» con la información del servicio; Editar camión/custodio/chofer sin fotos ni «Acceso y configuración»; faltaba «Usuarios» en el panel del coordinador y diferenciar operador/coordinador según permisos; PDF de custodios/choferes/camiones con el formato nuevo; camión con foto de perfil; destinatarios en clientes, destinatario por empresa y canales por defecto; «Rutas y puntos» en un solo menú con submenús y marcar en el mapa; botón universal «Nuevo reporte» en la web; «Reiniciar ruta» y «Reanudar marcha» a la vez; franja del aviso ilegible; varios precintos mal en PC; agregar un chofer ocupado «no hacía nada»; Solicitudes de clientes sin paginación; la firma de la app sin pie.
- **Servidor**: `correo_codigo_html` (correo.php) y el correo de licencias (licencias/lib.php): un solo código grande, con borde punteado, que se selecciona entero al tocarlo (antes 6 casillas + el código otra vez).
- **Web** (`app/rastreo.html`):
  - «Nuevo reporte» junto a «Nuevo servicio» en En Ruta y Dashboard (`repPickLista`, `repPickHtml`, modal `repPick`; con un solo servicio abre directo);
  - franja `.al-h` del aviso de reporte con fondo sólido oscuro y texto blanco;
  - varios precintos: `.dprec.muchos` / `.eprec.muchos` en rejilla a todo el ancho (la regla va en el `<style>` principal; ojo: el último `</style>` del archivo está dentro de un texto de JS);
  - chofer ocupado: `selCon`/`selCon2` ponen el motivo en `st.err` y el aviso (`.toast`) va por encima de las ventanas (antes z-index 40 quedaba detrás del formulario); el selector `s_consel` y el autocompletar pasan por `selCon`;
  - Solicitudes de clientes con `pagina("solp"/"solo")` y 2 columnas desde 900 px;
  - fichas PDF: `fichaDocHtml` (cabecera de la empresa, franja, perfil con foto, tarjetas, vencimientos con color, fotos a 2 columnas) para custodio, chofer y camión;
  - camión con foto de perfil (`fotoField("cam")`, `FOTOS_CAM` con `foto`).
- **App 1.5.39**:
  - menú «+» con entrada animada (escala desde el botón, deslizamiento y escalonado) y el «+» gira; Nuevo reporte de la sala con fondo `surface` para que Ubicación, Novedad y Fotos se vean como tarjetas separadas;
  - «Ver en el mapa»: hoja de abajo con la ficha del servicio (`FichaServicioMapa`: estado, ruta, paradas, tripulación con llamar, último reporte, Ver servicio, Cómo llegar);
  - un solo «Reanudar marcha»: se quitó la tarjeta naranja «Reiniciar ruta» de `BotonParadas` (el principal ya lo dice) y `reiniciar_ruta` dice lo mismo en los 3 idiomas;
  - firma de entrega con pie (`firmaPng(trazos, pie)` + `piFirma`: «Firma tomada por: nombre · rol», fecha y hora, ubicación o «GPS apagado»);
  - Editar custodio/chofer/camión: foto de perfil, fotos de licencia/documentos/vehículo (las de «Mis datos») y «Acceso y configuración» (disponible, acceso a la app, verificación de ingreso por correo/Telegram/WhatsApp en orden → `verif`);
  - Destinatarios: clientes elegibles con chips y canales por defecto (`mail`, `tg`, `wa`, `sms`); Clientes: quién recibe sus reportes (el coordinador lo cambia);
  - «Rutas y puntos» un solo menú (`MenuRutasPuntos`): Rutas habituales, Rutas usadas en servicios (`rutasUsadas`, «Guardar como habitual»), Puntos de control y referencias, Ciudades y puntos; «Marcar en el mapa» en puntos y ciudades;
  - «Usuarios» (solo coordinador, `PantallaUsuarios`): crear, permisos del operador, restablecer verificación, quitar acceso (`usuario_crear/editar/desactivar`, `usuario_dos_reset`); al editar se reenvían documento, Telegram, cargo, empresas y horario para no borrarlos;
  - operador según permisos (`Campo.puede`): sin «aprobar» no ve la pestaña de aprobación; sin «crearSrv» el «+» solo ofrece Nuevo reporte; sin «registros» no ve los registros ni Rutas y puntos.
- **Pruebas**: `v19108_nuevo_reporte_web.js` 9/9, `v19108_fichas_pdf.js` 3/3; correos (`v1977`, `v1979`, `v1980_correos_editables`) actualizados al código único; app `Firma1539Test` 1/1, `Sala1539Test` 3/3.
- **Problemas**: el disco del contenedor se llenó (copias viejas de entregas en el scratchpad): se borraron; el CSS de precintos se insertó primero dentro de un texto de JS (rompía la página) y se movió al `<style>` principal.
- **Pendiente**: «al seleccionar En Ruta se entrecorta» (web): no se pudo reproducir; se pidió al dueño un video o más detalle.

## Servidor 1.9.107 + app 1.5.36 · 29 de noviembre de 2026 (Claude) — Aprobación única, mismo botón para custodio y chofer, minutas con servicios, mapa sin señal

- **Pedido**: minutas de la app con los servicios en ruta y pendientes; un entregado aprobado en una plataforma no se puede aprobar en otra; precargar el mapa de la ruta antes de iniciar para navegar sin señal; paradas iguales para todos; botón principal dinámico y con el mismo texto en todos los paneles (el chofer veía otro texto que el custodio).
- **Causas**:
  - el botón principal («Ya estoy en el punto de salida» / «Iniciar ruta») se decidía con los reportes propios: el custodio avisó y el chofer seguía viendo el primer botón;
  - la web aprueba escribiendo directo y la app/Telegram por el servidor: no había un turno común.
- **Servidor**: `propuesta_tomar`; `tgs_reclamar($path, $uid)` y `tgs_turno`; `tgs_rechazar` toma el turno y devuelve null si ya fue revisado (Telegram lo avisa); la sincronización rechaza cambios de `rev` de lo ya revisado o en revisión por otro; `enSalida` en el servicio.
- **Web**: `propTomar` antes de aprobar y de «no enviar»; panel del custodio: «Ya estoy en el punto de salida» (mismo texto que la app), `enSalida`, «Reanudar marcha» como botón principal en una parada.
- **App 1.5.36**: `textosMinuta` (igual a `turnoTextos` de la web); `enOrigen` con `enSalida`; `MapaSinSenal` (ruta de `nav_ruta` en archivo y mosaicos zoom 11–15 del corredor, tope 2500) y la navegación usa la ruta guardada sin señal; aviso «Mapa de la ruta guardado».
- **Paradas**: ya iguales en todos (1.9.106: `paradaProx` con la parada activa en web y app; la sala usa la misma función).
- **PDF (capturas del dueño: textos encimados y fuera del margen en trazabilidad, cumplido y reporte)**: el documento se dibuja como imagen (SVG) y ahí no están las fuentes web: en el teléfono la letra salía más ancha y el texto se pasaba de las alturas fijas copiadas. Ahora `pdfFuentes` pone Arial/Courier (del sistema) antes de medir y `pdfClonarEstilos` no copia la altura calculada de los cuadros con texto. Además: franja azul de la trazabilidad con ajuste de línea, título «TRAZABILIDAD GPS» sin partirse, filas de paradas y de novedades del cumplido con columnas que no se montan.
- **Avisos de vía** (pedido del dueño: «lo escribí mal y no lo pude editar»): Editar y Quitar en la web (`data-avedit`, `data-avdel`, `avisoEditarGuardar`) y en la app de la sala (lista de avisos en el servicio, `Campo.avisoCambiar`); al corregir, el custodio recibe «⚠ AVISO DE VÍA (corregido)» por el chat. App 1.5.37.
- **Parada una sola vez** (pedido del dueño: «el chofer marca el reinicio, la sala también y el custodio también; con uno basta; si ya hay uno pendiente debe decir que espere»):
  - servidor: `parada_ya_hecha`, `parada_pend_otro`, `parada_pend_limpiar` (tg_sala.php); la sincronización rechaza la propuesta repetida con «Ya hay un reporte … esperando aprobación (lo envió X). Espere…» o «Ya se registró…»; `paradaPend` en el servicio; al aprobar (app, Telegram o web con `propuesta_tomar`) si ya se registró, el pendiente queda «no enviado» con el motivo;
  - app 1.5.38: el botón de reporte dice «Esperando aprobación» y avisa quién lo envió; si el servidor no acepta un reporte de la cola, notificación «El reporte no se envió» con el motivo (antes desaparecía sin aviso);
  - web (panel del custodio/chofer): «⏳ Esperando aprobación · nombre».
- **Sin señal** (pregunta del dueño): el reporte queda en la cola del teléfono con su hora y ubicación y sale solo al volver la señal (ya existía).
- **Reportes desde la vía** (pedido del dueño: «es complicado enviar un reporte y estar pendiente de la vía»; tres reportes salieron con «7.661782,-72.596685» como ubicación):
  - causa: sin señal, el Geocoder del teléfono no respondía y el reporte quedaba con las coordenadas; los de Telegram decían «Ubicación adjunta»;
  - servidor: `lugar_es_generico` / `lugar_corregir` (punto del catálogo o dirección) al recibir reportes y propuestas por la sincronización y al publicar (`tgs_publicar`: app, Telegram y sala);
  - app 1.5.38: posición al instante (última conocida de menos de 3 min o la del GPS del servicio) y luego una nueva (máx. 8 s); nombre: parada del servicio o punto del catálogo a menos de 300 m (`lugarCercano`, sin internet), Geocoder del teléfono, OpenStreetMap; «Sin novedad» ya elegido en ruta (1.5.35);
  - problema: el turno de revisión dejaba entrar dos veces a la misma persona (doble toque en «Aprobar» publicaba dos veces); `tgs_reclamar` solo es reentrante para la web (`propuesta_tomar`). La prueba `v1996_propuesta_app.php` lo detectó.
- **Correos dados de baja** (pedido del dueño: «¿puede mostrar quiénes se dieron de baja y advertirme si los vuelvo a agregar?»): antes la baja solo apagaba el correo en cada servicio y lista, sin registro central. Ahora `r=baja` guarda `ajustes.correos_baja` (correo → fecha, cantidad); `correos_baja` (GET lista, POST reactivar con quién y cuándo; sala solamente). Web: «Correos dados de baja» en Destinatarios y confirmación al agregar en el servicio, en Destinatarios y en el cliente; el correo del cliente que se agrega solo queda apagado si está de baja. App 1.5.38: aviso «Este correo se dio de baja» antes de agregarlo.
- **GPS por servicio** (pedido del dueño): en la ficha GPS de la persona, «Por servicio…» (`gpsServiciosDe`, modo `srvx` en `gpsRango`): trayectoria del inicio de ruta a la entrega (+15 min) de cada servicio que hizo como custodio, chofer o por la placa (últimos 40).
- **Correo**: una foto sola (o la última impar) va a todo el ancho (`crep_galeria`); antes quedaba un hueco a la derecha.
- **Revisión de diseños**: los 12 correos (clásico y A–E, novedad y cumplido) a 390 px sin nada que se salga; PDF del cumplido y del reporte del enlace público revisados; prueba `v199_pdf_carta.js` 24/24.
- **Problema**: un cambio en el formulario del aviso dejó un error de sintaxis en `app.js` y la suite falló en todas las pruebas de la web; se corrigió y se comprueba la sintaxis de `app.js` antes de lanzar la suite.
- **Pruebas**: `v19107_revision_unica.js` 9/9; `v19107_avisos_fotos.php` 4/4; app `Minuta1536Test` 3/3.
- **Pendiente**: OpenStreetMap no permite descargas masivas de mosaicos; con muchos camiones conviene un servidor de mapas propio (se puede configurar como el de rutas).

## Servidor 1.9.106 + app 1.5.35 · 29 de noviembre de 2026 (Claude) — Reanudar marcha en todos lados, cumplido siempre, horas de paradas

- **Pedido** (capturas del dueño): no aparece «Descargar cumplido»; las paradas que marca la sala quedan «En parada» sin «Reanudar»; en el entregado no hay informe ni cumplido; la barra de avance se adelanta a paradas no hechas; el reporte del custodio debe venir con datos puestos y, en una parada, el botón de reporte debe ser «Reanudar». Ajustar también la web.
- **Causas**:
  - la acción de parada era «la primera sin terminar» en orden: con la parada 4 marcada por la sala y la 3 sin marcar, se pedía «Llegué» a la 3;
  - el cumplido y el informe dependían de `tokenPublico`, que solo crea la sala al enviar el reporte;
  - la web guarda las horas de paradas en milisegundos y la app las mostraba como texto.
- **Servidor**: `enlace_servicio` (crea el enlace si falta; solo para quien puede leer el servicio).
- **Web**: `paradaProx` prioriza la parada activa; `paradaSaltada` («quedó atrás sin marcar»).
- **App 1.5.35**: `paradaProx`/`paradaActiva`/`paradaSaltada`/`estadosParadas`; `modoReporte` = PARADA si hay parada activa (el botón dice «Reanudar marcha», naranja); `instante` acepta milisegundos; avance hasta la última parada marcada; marca «–» en la barra para las saltadas; `abrirDocServicio` (cumplido, informe, seguimiento) en entregados del custodio, del visitante y de la sala; reporte con «Sin novedad» por omisión.
- **Pruebas**: `v19106_enlace_servicio.js` 6/6; app `ParadasActivasTest` 5/5.
- **Pendiente**: la barra de avance de la web usa la posición del último reporte (no las paradas); revisar si el dueño lo nota.

## Servidor 1.9.105 + app 1.5.34 · 29 de noviembre de 2026 (Claude) — Passkey del custodio, seguridad de la app, ruta entre paradas, foto de perfil

- **Pedido**: «haz lo que falte» (pendientes listados: passkey para custodios y choferes, opciones de seguridad que elige la empresa, ruta entre paradas y orden por recorrido en la app, foto de perfil de la sala).
- **Servidor**:
  - `login_escolta` con `pk_directo`: con la cédula, pide la passkey del usuario escolta (si tiene) y la verifica con huella/PIN obligatoria; sin captcha ni código. Sin passkey: «Ingrese con un código de verificación» (no revela si la cédula existe: igual respuesta).
  - `dos_pasos` para el custodio: listar, registrar y quitar passkeys; lo demás (método del código) lo sigue definiendo la sala (400).
- **Web**: Configuración → Seguridad: «Pedir passkey a custodios y choferes» (por omisión encendido) y «Bloquear la app con huella o PIN» (apagado). Textos en es/en/pt.
- **App 1.5.34**:
  - «Ingresar con passkey» también con documento (custodio/chofer); «Mis datos» trae «Seguridad de la cuenta»; al entrar se pide registrar la passkey si la empresa lo pide (`pkCampoEmpresa`).
  - Bloqueo de la app: el de cada persona (1 min) o el que exige la empresa (`bloqueoEmpresa`, 5 min).
  - Paradas: mapa con A, paradas numeradas y B, la ruta por carretera que pasa por ellas (OSRM, o línea punteada sin señal) y «Ordenar por recorrido» (`ordenParadas`, igual que `pmOrdenar` de la web).
  - Mi perfil del coordinador y operador: foto (cámara o galería, carpeta `general`, campo `perfiles/<uid>.foto` como la web).
- **«Suspender o cancelar» en la web**: ya existía (`data-cierre`); se quitó de pendientes.
- **Pruebas**: `v19105_passkey_custodio.js` 9/9; app `SeguridadEmpresaTest` 2/2 y `ParadasOrdenTest` 3/3.
- **Pendiente**: confirmar en teléfono real la passkey del custodio (Credential Manager) y el captcha; app de iPhone.

## App 1.5.33 · 29 de noviembre de 2026 (Claude) — Desafío del captcha completo

- **Problema** (captura del dueño): el desafío de imágenes de Google salía cortado (solo la franja azul de arriba).
- **Causa**: Google mide el desafío con el alto de la vista web en el momento en que lo abre. La vista medía 104 dp (solo la casilla) y crecía después, pero el desafío ya estaba armado chico.
- **Solución** (`Recaptcha.kt`): la vista web mide siempre 620 dp y se recorta lo visible (104 dp con la casilla, 620 dp con el desafío, con animación). La casilla queda arriba (sin `min-height:100vh`).
- Pendiente: confirmarlo en el teléfono (Google no carga el captcha en las pruebas locales).

## App 1.5.32 · 29 de noviembre de 2026 (Claude) — Ingreso Material 3 Expressive, código en 6 casillas, perfil de la sala, entregados en lista

- **Ingreso reestructurado** (`ui/pantallas/Ingreso.kt`):
  - logo en forma de galleta de 12 lados que gira despacio y «respira»; versión arriba a la derecha;
  - pasos en píldoras (1 · Usuario, 2 · Código): la activa se alarga con resorte y la hecha muestra ✓;
  - el contenido va en una tarjeta `extraLarge` y los dos pasos se deslizan (`AnimatedContent`);
  - **código en 6 casillas** (`CampoCodigo`): un `BasicTextField` oculto con las 6 casillas como decoración; la que toca se resalta y crece; cada número entra con animación; pegar funciona; se envía solo al completar; si el código es incorrecto, las casillas tiemblan y se vacían;
  - los otros métodos («Recibir por…») como chips; «Atrás» con ícono.
- **Aviso de vía** en el servicio del custodio: a todo el ancho y el lugar en su propia línea (antes se cortaba).
- **Entregados**: en «lista» y «compacta» se ven como filas (antes siempre como tarjetas), con «Descargar cumplido» como botón de ícono (`BotonesFilaEntregado`). También el visitante en la sala.
- **Perfil del coordinador y del operador** con el diseño de «Mis datos» del custodio: cabecera con degradado, avatar en galleta, nombre, rol en píldora y bloques con ícono (`Bloque` ahora es `internal`).
- Textos nuevos: `paso_usuario`, `paso_codigo` (es/en/pt).
- **Pruebas**: `Ingreso1532Test` (6 casillas, filtra letras, envío automático una sola vez); auditoría con `28_ingreso_codigo`, `44_custodio_entregados_compacta`, `45_custodio_entregados_lista`.
- **Servidor**: `v1987_seguridad.js` marcaba `app_fallo` como escalada de permisos; es a propósito (cualquier usuario con sesión informa sus fallos) y se agregó a las rutas propias.

## App 1.5.31 · 29 de noviembre de 2026 (Claude) — Captcha en ventana emergente

- **Pedido**: «abrir el botón del captcha en un popup».
- «No soy un robot» abre una ventana emergente centrada, del ancho de la pantalla con margen, con título y ✕ (antes era una pantalla completa casi vacía).
- La ventana mide 104 dp y crece sola a 620 dp si Google pide el desafío de imágenes.

## Servidor 1.9.104 · 29 de noviembre de 2026 (Claude) — Etiquetas en la web, fallos de la app, Firebase con la app nativa

- **Web**: «🏷️ Imprimir etiquetas» en el servicio.
  - La ventana trae vista previa y cantidad (por omisión, los bultos).
  - Descarga un PDF con páginas de 10 × 15 cm (`etqSvg`, `etqPdf`; JPEG por página como los demás PDF), igual a la etiqueta de la app.
  - Problema: el QR ya traía ancho y alto, y quedaban repetidos (SVG inválido). Se quitan antes de colocarlo.
- **Servidor**:
  - `app_fallo` guarda en la bitácora el resumen en `detalle` (255) y la pila en `despues` (4000);
  - `fcm_leer_google_services` acepta la app nativa (`appIdNativa`, `apiKeyNativa`).
- **Pruebas**: `v19104_etiquetas.js` (4/4) y `v19104_app_fallo.js` (6/6).

## App 1.5.30 + servidor 1.9.104 (en preparación) · 29 de noviembre de 2026 (Claude) — Auditoría, segunda vuelta: custodio, tableta, fallos, firma y avisos al instante

- **Auditoría**: se agregaron 13 capturas.
  - Custodio y chofer: inicio en tarjetas y lista, menú, menú del reporte, servicio, reporte, parada, entrega, chat e historial. Se ven consistentes y no se cambió nada.
  - Tableta de 10": la sala y el servicio se estiraban a todo el ancho; ahora el contenido va centrado con un máximo de 760 dp (el mapa sigue a pantalla completa).
- **Registro de cierres** (`data/Fallos.kt`):
  - si la app se cierra, guarda versión, teléfono, Android, mensaje y pila (los 20 más recientes);
  - al abrir, los manda al servidor (`app_fallo`, bitácora de auditoría nivel «aviso», pila en `despues`);
  - «Acerca de» tiene «Enviar informe de fallo» para compartirlos;
  - también se guardan los errores de la cámara.
- **Firma fija**: `nativo/android/firma/custodiapp.keystore` (fuera del repositorio; huella DC:A0:…:08:3E, la de todas las versiones entregadas, válida hasta 2056). `build.gradle.kts` la usa si está; ver `firma/LEEME.md`. El dueño guarda una copia.
- **Avisos al instante** (Firebase Cloud Messaging, `data/AvisosFcm.kt`):
  - la app no lleva google-services.json: pide al servidor la configuración (`push_fcm_app`), arranca Firebase y registra el teléfono (`push_fcm_registrar`);
  - con la app cerrada, `ServicioAvisos` muestra el aviso y sincroniza;
  - el servidor 1.9.104 acepta en el google-services.json la app nativa `com.custodiapp.campo` (`appIdNativa`, `apiKeyNativa`), además de la anterior.
  - **Requisito del dueño**: en Firebase, agregar la app Android `com.custodiapp.campo` al proyecto, descargar el google-services.json y subirlo de nuevo en la web (Configuración → Notificaciones).
- **Pruebas**:
  - servidor: `pruebas/v19104_app_fallo.js` (6/6) y `v197_push_fcm.js` (20/20);
  - app: 74 pruebas, incluidas las 40 capturas de la auditoría.

## App 1.5.29 · 29 de noviembre de 2026 (Claude) — Auditoría visual completa (primera vuelta)

- **Pedido**: «que esté más completa, más pulida». Se hizo una revisión completa con capturas automáticas.
- **Método**: `auditoria/Auditoria.kt` captura 27 pantallas de la sala, el visitante y el ingreso, ventanas emergentes incluidas (`captureScreenRoboImage`), con datos realistas: 6 servicios en todos los estados, reportes, chat, solicitud, minuta y catálogos.
  - Corre en claro (`AuditoriaClaro`) y oscuro (`AuditoriaOscuro`) y deja las imágenes en `build/auditoria/<tema>/`.
  - Las pantallas altas usan «+hNNNNdp» para conservar el idioma y el tema.
- **Arreglos encontrados**:
  1. La pestaña «Entregados» se cortaba en el borde: píldoras más angostas.
  2. Custodios, choferes y camiones tenían un hueco al pie de cada fila (renglón superior vacío): ya no.
  3. El historial decía «Aprobado por» con el nombre de quien envió: ahora «Enviado por» y, si se revisó, «Aprobado por» con el revisor.
  4. El visitante veía la marca «!» de reporte por aprobar: ya no.
  5. «Con novedad» se cortaba en los botones de estado: menos margen interno.
  6. Rutas y puntos mostraban iniciales raras («B→»): ahora un ícono por tipo (ruta, peaje, gasolinera, descanso, base, cliente, riesgo).
  7. «Seguridad de la cuenta» sin red decía «sin red»: ahora el mensaje normal de conexión.
  8. La etiqueta del convoy ocupaba dos renglones: «Convoy (opcional)».
  9. Las pantallas de la sala se cerraban si Android no dejaba programar la revisión en segundo plano (WorkManager): ahora se ignora ese fallo.
- **Pendiente de esta auditoría**:
  - pantallas del custodio y chofer (sus capturas viejas siguen en CapturasTest);
  - tableta;
  - mapa (osmdroid no dibuja en las pruebas);
  - la siguiente vuelta: firma fija, avisos al instante (FCM) y registro de fallos.

## App 1.5.28 · 29 de noviembre de 2026 (Claude) — Etiquetas adhesivas y menú del «+» sobre el botón

- **Pedido**: «imprimir etiquetas adhesivas con la información base del servicio, como las transportadoras».
- `ui/Etiquetas.kt`: PDF de 10 × 15 cm (4×6", el tamaño estándar de las impresoras térmicas Zebra, Xprinter o TSC), una etiqueta por bulto («1 / N»; por omisión, los bultos del servicio). Lleva:
  - la empresa;
  - la guía con código de barras Code 128 (el mismo de la web);
  - DESDE con su dirección exacta, y PARA en grande con su dirección y el cliente;
  - precintos, carga, peso, placa y salida;
  - el QR del enlace de seguimiento (ZXing 3.5.3).
- En el servicio (coordinador y operador), «Imprimir etiquetas» muestra la vista previa y la cantidad, y abre la impresión de Android con papel de 10 × 15 cm o comparte el PDF con la app de la impresora.
- **Problema**: repo.maven.apache.org respondía 429. ZXing se baja del espejo repo1.maven.org solo para ese grupo (`exclusiveContent` en settings.gradle.kts).
- **Menú del «+»**: ahora es un Popup anclado encima del botón, alineado a la derecha (antes salía corrido a la izquierda).
- Prueba `EtiquetasTest`, que guarda la imagen de ejemplo en build/capturas/30_etiqueta.png.
- **Pendiente**: la misma etiqueta en la web (próximo servidor) e impresión directa por Bluetooth cuando se sepa el modelo de la impresora.

## App 1.5.27 · 29 de noviembre de 2026 (Claude) — Escanear guía y precintos en el formulario

- **Pedido**: «para precintos o guías, principalmente guías».
- En «Nuevo servicio» y «Editar servicio», el campo Guía y cada campo de precinto tienen un botón para escanear el código de barras o QR (`escanearCodigo`).
- La guía escaneada queda como guía propia (no la reemplaza la automática).

## App 1.5.26 · 29 de noviembre de 2026 (Claude) — Escanear en el buscador

- **Pedido**: «en el buscar, un botón de escanear código de barras o QR, en todos los paneles con buscador de servicios».
- `CampoBusqueda(escanear = true)` muestra un botón con el lector de Google (ML Kit, sin permiso de cámara); con texto escrito sale la «✕».
- Se activó en la lista de la sala (coordinador, operador y visitante), en «¿A qué servicio le hace el reporte?» y en los entregados del custodio y del chofer.
- Si se escanea el QR del enlace de seguimiento (`?t=TOKEN`), se busca por el token: las listas y `entregados()` ahora buscan también por `tokenPublico`.
- Prueba `EscanerTest`.

## App 1.5.25 · 29 de noviembre de 2026 (Claude) — Mapa que carga, acordeones, marcar en el mapa, cámara, visitante como la web

- **Mapa.** CARTO pedía clave y mostraba «API KEY REQUIRED». `MapaBase` usa los mosaicos de OpenStreetMap, como la web, con el nombre de la app y la caché de la app. En modo oscuro los colores se invierten con un filtro.
- **Recorrido sin garabato.** `limpiarRecorrido` quita los saltos sueltos del GPS (más de 1,5 km) y los puntos a menos de 40 m del anterior. Línea más fina.
- **Cámara de la sala.** No abría porque la app declara el permiso de cámara y Android exige pedirlo; el error se tragaba en silencio. `ui/Camara.kt` (`rememberTomarFoto`) pide el permiso y guarda el archivo pendiente aunque Android cierre la pantalla. Se usa en el reporte de la sala, en «Nuevo servicio» y al editar un reporte.
- **Acordeones.**
  - `BloqueForm(plegable, abierto0, resumen)`.
  - «Nuevo servicio»: cada sección se pliega y, cerrada, muestra su resumen («Pendiente» si falta algo); la primera va abierta.
  - Reporte de la sala: 3 bloques (Ubicación, Novedad, Fotos), y la hoja abre a pantalla completa.
- **Marcar en el mapa** (`DialogoElegirPunto`, `data/Geocodificar.kt` con Nominatim como la web): buscar el lugar o tocar el mapa, arrastrar el marcador, y el nombre se llena solo.
  - Sirve para el punto de salida, el de entrega y cada parada; también hay «Agregar parada en el mapa».
  - `completarServicio` recibe las coordenadas de cada parada.
- **Opciones del «+»** grandes, en píldora.
- **Visitante como el portal de la web.**
  - Solo «En ruta» y «Entregados»; sin barra, sin mapa, sin historial interno ni manifiesto.
  - El equipo (custodio y chofer) solo aparece si el servicio tiene «Contacto para visitantes».
- **Pruebas**: `MapaPersonasTest` (recorrido limpio y paradas con coordenadas) y todas las de la sala, en verde.

## App 1.5.24 · 29 de noviembre de 2026 (Claude) — Editar sin cierre, mapa de personas con GPS, menú del servicio, rutas y puntos

- **Editar servicio cerraba la app.** La etiqueta de cada parada usaba el texto «Parada %1$d · %2$s» con un solo dato (MissingFormatArgumentException), así que fallaba con cualquier servicio con paradas. Ahora usa `parada_num`.
  - Prueba `EditarServicioTest`, que abre el formulario con un servicio completo.
  - `pruebas/nativo_textos.py` revisa que cada texto reciba tantos datos como marcadores tiene (8/8).
- **Mapa en blanco.** osmdroid usaba una carpeta de caché que Android ya no permite y los mosaicos de OpenStreetMap, que rechazan a muchas apps. `ui/MapaBase.kt` usa la caché de la app, el nombre de la app en las peticiones y mapas de CARTO (claro u oscuro). Aplica a los 3 mapas (sala, servicio y navegación del custodio, sin cambiar nada más de su pantalla).
- **Mapa de la sala estilo «Personas»**:
  - abajo, la lista de custodios y choferes con ubicación (`personasGps`), con el tiempo desde la última posición;
  - al elegir uno: el mapa va a su posición, dibuja el recorrido real en verde (`servicio_recorrido` del servidor, o los reportes) y la ruta planificada punteada; abajo sale su ficha con el servicio, «Ver servicio», «Cómo llegar» y «Llamar»;
  - los marcadores muestran las iniciales. Prueba `MapaPersonasTest`.
- **Menú de tres puntos** en el servicio (coordinador y operador): Editar, Suspender o cancelar, Eliminar.
  - Eliminar borra el servicio y sus reportes por la cola, como `delSrv` de la web; el servidor revisa el permiso «eliminar».
  - Esos botones salieron de la lista de acciones.
- **Menú lateral**: se quitó Analítica. Se agregaron «Rutas» (origen, destino, km, horas) y «Puntos de control» (nombre, tipo de la web, coordenadas o enlace, vía, km y radio de geocerca para zona de riesgo o prohibida) en `catalogo/general`.
- **Visitante**: ya no ve la alerta de «sin reportar» ni puede abrir el formulario de reporte desde ella.

## Servidor 1.9.103 + app 1.5.23 · 29 de noviembre de 2026 (Claude) — Passkey dentro de la app

- **Pedido**: «cada usuario debe tener un passkey; si no lo tiene, pedir que lo registren. Esto también en la app».
- **Servidor**:
  - `lib/app_firma.php`: paquete y huellas SHA-256 del certificado de la app (más `android_huellas` en la configuración para una app firmada por la empresa).
  - `wa_origen_ok` acepta `android:apk-key-hash:…` solo de esas huellas.
  - `?r=assetlinks` responde el JSON de Digital Asset Links. `.htaccess` reescribe `/.well-known/assetlinks.json` antes de la regla que bloquea rutas con punto; la regla de Nginx está en HARDENING.md.
  - Prueba `pruebas/v19103_passkey_app.php` (9/9), con una firma ES256 real de origen Android y el rechazo de otra app.
- **App 1.5.23** (Credential Manager 1.5.0, `data/Passkey.kt`):
  - si el método es passkey, la app la usa (antes decía «entre desde la web»); si se cancela, pasa al método alterno;
  - botón «Ingresar con passkey» (sin captcha ni código, `pk_directo`);
  - al entrar a la sala, si la cuenta no tiene passkey, se pide registrarla («Más tarde» vale hasta volver a abrir la app);
  - «Mi perfil» tiene «Seguridad de la cuenta» con las passkeys y el botón para agregar una.
  - Prueba `PasskeyTest`.
- **Problema / riesgo**:
  - el APK se firma con la llave de depuración de este entorno, con huella DC:A0:…:08:3E. Si la llave cambia, las passkeys creadas en la app dejan de servir y la app no se instala encima.
  - Pendiente: una llave de firma fija para producción (variable RCC_KS del workflow) y agregar su huella.
- **Pendiente**: passkey para custodios y choferes (hoy entran con documento y código, y en la app usan el bloqueo con huella). Requiere cambiar `login_escolta`.

## App 1.5.22 · 29 de noviembre de 2026 (Claude) — Vista compacta, ventanas, reporte universal, formulario completo, ingreso y visitante

- **Vista compacta**: fila propia de 2 líneas, sin el espacio vacío de abajo; en la sala, 3 dp entre filas (lista y compacta).
- **Ventanas emergentes**: `DialogoAncho` (Comun.kt) reemplaza los 12 AlertDialog. Ocupa el ancho de la pantalla con 10 dp de margen y 10 a 14 dp de margen interno (antes 24 dp).
- **Entregados**:
  - «Descargar informe» abre el recorrido completo (`seguimiento.html?t=…&imprimir=reporte`, `enlaceInforme`).
  - Se agrega «Descargar cumplido» (`&imprimir=cumplido`).
  - El visitante ve cada entregado como tarjeta con guía, estado, ruta, cliente, placa, fecha y «Descargar cumplido»; en el detalle, informe y cumplido.
- **GPS del reporte de la sala** (`CampoGps`):
  - acepta coordenadas o un enlace de Google Maps (`coordsDeTexto`: !3d!4d, @, q=, query=, ll=, geo:) y tiene botón Pegar;
  - si el servicio no tiene GPS, lo dice;
  - los enlaces cortos (maps.app.goo.gl) no traen coordenadas y se avisa.
- **Nuevo reporte universal**:
  - el «+» de la sala abre un menú con Nuevo reporte y Nuevo servicio;
  - Nuevo reporte pide el servicio (en ruta o programado, con buscador) y abre su formulario;
  - la alerta de «sin reportar» tiene un botón Reportar por servicio.
- **Formulario de nuevo servicio igual al de la web** (`ExtrasServicio`, `aplicarExtras`, `extrasDe` con los mismos campos de saveSrv):
  - convoy;
  - punto exacto de salida y de entrega (dirección más coordenadas o enlace);
  - entrega pactada hasta y desde; frecuencia de reporte;
  - «va con custodio», segundo chofer, segundo custodio;
  - detalle de la mercancía: peso, volumen, bultos, HAZMAT y cadena de frío;
  - destinatarios al crear (`EditorDestinatarios` reutilizable).
- **Ingreso**: logo, CUSTODIAPP, lema, versión, selector de idioma (es/en/pt), servidor y pie con créditos, como la web.
- **Pruebas**: CoordsTextoTest y ServicioExtrasTest. Textos nuevos en es/en/pt (nativo/textos.json).
- **Pendiente**: el estado inicial del servicio (la web permite elegirlo; la app crea «programado»); «Tengo un código de invitación» en el ingreso.

## App 1.5.21 · 29 de noviembre de 2026 (Claude) — Ventanas emergentes a lo ancho

- **Pedido**: «los popups se ven muy angostos; deben ir hasta los bordes».
- Las 12 ventanas emergentes (AlertDialog) de la app usan `usePlatformDefaultWidth = false` y ocupan el ancho con 16 dp de margen. El buscador del selector de custodio, chofer o camión dice «Buscar» (antes «Guía, placa o cliente»).

## App 1.5.20 · 29 de noviembre de 2026 (Claude) — Sin repetidos en la sala

- **Pedido**: «revisa la app de coordinador y operador, hay cosas que se repiten».
- Barra inferior: Servicios, Aprobar, Mapa, Chat (se quita «Más», que repetía el menú lateral: registros, cambios de datos, huella, panel web, cerrar sesión).
- Menú lateral: se quitan «Aprobar» y «Chat» (ya están en la barra); «Cambios de datos por aprobar» abre su propia pantalla (solo la lista para aprobar o rechazar).

## App 1.5.19 · 29 de noviembre de 2026 (Claude) — Chat del coordinador con los operadores y vista compacta

- **Pedidos**: «el chat del panel de coordinador es solamente con los operadores»; «en la vista de lista falta la guía; una vista adicional más pequeña tipo lista (como Drive)».
- Chat de coordinación como la web (`chatsadm/<operador>__<coordinador>`, mensajes «adm»/«op», contadores noLeidoAdm/noLeidoOp): el coordinador ve solo sus hilos con los operadores y «Nuevo chat» busca operadores; el operador ve «Coordinación» arriba y sus chats con custodios y choferes debajo, y en «Nuevo chat» también los coordinadores (`directorio/admins`). Avisos de esos mensajes con la app cerrada. Prueba `chatDeCoordinacion`.
- Vista de lista con la guía en la primera línea; tercera vista «compacta» (una fila por servicio: estado, ruta, guía · placa · cliente) en la sala y en el custodio.

## Servidor 1.9.102 + app 1.5.18 · 29 de noviembre de 2026 (Claude) — Mapa como la web, GPS en reportes, mi perfil, fotos al corregir, turno arriba

- **Pedidos**: «el mapa sigue sin la ruta trazada ni la ubicación actual, guíate de la web»; «el coordinador y operador no pueden editar su perfil»; «al reportar se puede extraer la ubicación de choferes y custodios con GPS»; «en compartir faltan los íconos de WhatsApp y Telegram»; «al editar un reporte se puede agregar foto y volver a tomar la ubicación»; «el botón de turno arriba a la derecha»; «menú flotante con movimiento».
- **Servidor 1.9.102**: `propuesta_editar` y la aprobación con cambios aceptan `fotos` (ids válidos, máx. 12). Prueba 14/14.
- **App 1.5.18**: posición actual como `posActual` de la web (`gpsVivo` del custodio o chofer si es más nuevo que el último reporte); ruta trazada por carretera con OSRM pasando por salida, paradas y destino (`RutasOsrm`, `puntosRuta`), en el mapa del servicio y en el mapa general al elegir una tarjeta; coordenadas de ~650 ciudades generadas desde PAIS_CIU y CCOORD de la web (`COORD_CIUDAD` en Ciudades.kt, por gen_textos_nativos.py); chip «🛰️ GPS · quién» en el reporte de la sala y en «Editar reporte» (más la última ubicación de cada custodio o chofer); fotos al editar un reporte; «Mi perfil» (nombre directo; correo, teléfono y Telegram con código por `contacto_cambiar`); íconos reales de WhatsApp y Telegram en «Compartir»; botón de turno arriba a la derecha (verde Entrada / rojo Salida); barra inferior con movimiento (píldora que se desliza con resorte, ícono que rebota, vibración).

## Servidor 1.9.101 + app 1.5.17 · 29 de noviembre de 2026 (Claude) — Suspender o cancelar, sin reportar, minutas y avisos

- **Pedido**: «hazlo (avisos, sin reportar, suspender o cancelar) y también la minuta en operadores; esa minuta la ve el coordinador».
- **Servidor 1.9.101**: `servicio_cerrar` (propuesta.php + api): último reporte al cliente por el camino normal de la sala (como novedad: «Servicio suspendido/cancelado» con el motivo, sin aviso de entrega) y el servicio pasa al historial (estado entregado + `cierre`, `cierreMotivo`, `cierreEn`, `cierrePor`). Pruebas en `v1999_propuesta_editar.php` (13/13).
- **Web**: botón «⛔ Suspender o cancelar» junto a «Editar servicio» (ventana con tipo y motivo; `st.db.cerrarServicio` en rcc-offline.js); las listas muestran «⛔ Cancelado» / «⏸ Suspendido» en lugar de «Entregado» (`cierreLab`). Textos en es/en/pt.
- **App 1.5.17**: «Suspender o cancelar» (rojo) en el servicio; alerta roja «N sin reportar hace más de 60 min» arriba de En ruta, con llamar al custodio; minuta de turno del operador (entrada/salida, mismos campos que la web; `turno/actual`), «Minutas de turno» para el coordinador con contador de no leídas; avisos con la app cerrada (`Vigilante`, WorkManager cada 15 min: por aprobar, mensajes, solicitudes, minutas y sin reportar). Prueba `NuevoServicioTest.sinReportarYMinutas`.
- **Límite**: Android no deja revisar más seguido que cada 15 min con la app cerrada; para avisos instantáneos hace falta Firebase en la app (pendiente).

## App 1.5.16 · 29 de noviembre de 2026 (Claude) — Barra alineada con el «+», solicitudes, analítica y solicitar servicio

- **Pedidos**: «alinea el menú flotante con el botón +, sin diferencia de espacio ni tamaño»; «¿qué menús adicionales de la web para operador y coordinador?».
- Barra y «+» con la misma altura (56 dp) y la misma base: en la sala van en una sola fila; el «+» del custodio pasa a redondo y morado como el de la sala.
- **Solicitudes de clientes** (`Solicitudes.kt`, menú lateral con contador): pendientes primero; «Crear servicio» abre «Nuevo servicio» con cliente, ruta, fecha, carga y notas ya puestos y deja la solicitud aceptada con el número; «Rechazar» con motivo (lo ve el cliente).
- **Analítica** (menú lateral): en ruta, programados, con novedad, por aprobar, entregados hoy y del mes, y clientes del mes.
- **Visitante: «Solicitar servicio»** (menú lateral): empresa de sus empresas, salida, destino, fecha, carga, camiones, contacto y notas; el servidor ya lo permitía (portal del cliente).

## App 1.5.15 · 29 de noviembre de 2026 (Claude) — Buscadores iguales y compactos

- **Pedido**: «revisa todos los labels de búsqueda, algunos están muy grandes».
- `ui/Busqueda.kt` (`CampoBusqueda`): un solo buscador para toda la app (una línea, texto normal, lupa y «✕» para limpiar). Reemplaza los 7 que había (servicios de la sala, entregados del custodio, registros, clientes/destinatarios, destinatarios del servicio, nuevo chat, selector de registros). Pistas más cortas en es/en/pt.

## App 1.5.14 · 29 de noviembre de 2026 (Claude) — Barra inferior como la de Telegram

- **Pedido**: «el menú flotante como el de Telegram, en todos los paneles, con el botón + a la derecha cumpliendo su función en cada panel».
- `ui/BarraInferior.kt` (`BarraTelegram`): píldora con sombra, cada sección con ícono y nombre, la elegida en una píldora del color del tema, contadores en rojo. Se usa en el custodio (Servicios, Reportes, Entregados; el «+» sigue abriendo el menú para reportar) y en la sala (Servicios, Aprobar, Mapa, Chat, Más; el «+» crea un servicio o, en Chat, abre «Nuevo chat»). Ocupa el ancho dejando lugar al «+».

## App 1.5.13 · 29 de noviembre de 2026 (Claude) — Pestañas en píldora que se deslizan

- **Pedido**: «el menú de arriba me gusta, pero más como el de Telegram o WhatsApp, que se mueva al deslizar el dedo».
- `PanelSala.kt` (`ListaServicios`): buscador arriba; píldoras En ruta / Programados / Entregados con su cantidad; `HorizontalPager` para pasar de una a otra deslizando; la píldora elegida se resalta con el color del tema.
- Servidor 1.9.100 empaquetado (3415/3415). La suite falló antes por el reinicio del contenedor: Docker, MariaDB y moto se levantan de nuevo (las claves de moto se regeneran sin mostrarlas).

## Servidor 1.9.100 + app 1.5.12 · 29 de noviembre de 2026 (Claude)

- **Pedidos**: «Entregado debe estar en verde, cada estado tiene su color; no veo los botones en colores; la ruta no se ve trazada»; «menú hamburguesa en la sala como el del custodio»; «las paradas se ejecutan mal en el panel de operador y coordinador».
- **Servidor 1.9.100**: `reporte_sala` acepta `parada` y la marca (llegada/salida) con `tgs_parada_marcar`, igual que el reporte del custodio. Prueba `v1999_propuesta_editar.php` 9/9.
- **App 1.5.12**: tarjeta de estado con `colorFuerte` (entregado verde, ruta azul, detenido naranja, novedad rojo, cargue ámbar); botones con color (historial azul, editar ámbar, informe verde); `BotonParadas` del custodio en la sala («Paradas · n/N» → «Reiniciar ruta»), el formulario de la sala muestra la parada y envía `parada`; mapa del servicio con la ruta trazada (`nav_ruta` desde la salida al destino, si falla línea por las paradas), salida, paradas, destino y posición; menú lateral (`MenuLateral` con `sala = true`: aprobar, chat, registros, clientes, destinatarios, cambios de datos, panel web, preferencias y huella).
- **Versión**: 1.9.100 (version_compare la ordena después de 1.9.99).

## Servidor 1.9.99 empaquetado + apps 1.5.10 y 1.5.11 · 28 de noviembre de 2026 (Claude)

- **Servidor 1.9.99** empaquetado (3414/3414). `reporte_sala` acepta hasta 8 fotos ya subidas. Suite: fallas previas eran del entorno (servidores de prueba huérfanos ocupando puertos 8089/8098); se cierran antes de correr.
- **App 1.5.10**: «Editar servicio» usa el formulario completo de «Nuevo servicio» (sin tocar estado, enlace, destinatarios ni ubicación: `cambiosEdicion`); Programados ordenados por salida (`itinerario`); Clientes (catalogo/general, coordinador y operador) y Destinatarios (config/general, solo coordinador) en Más (`Catalogos.kt`); fotos en el reporte de la sala (se suben antes de publicar); historial editable por la sala; huella por usuario (se apaga al cerrar sesión, interruptor también en la sala); buscador más pequeño.
- **App 1.5.11**: precintos uno por campo con «Agregar precinto»; la parada usa campo simple con sugerencias (el menú desplegable dentro de una fila cerraba la app); chats sin mensajes muestran el último reporte del servicio (antes un 🎤); «Nuevo chat» en hoja inferior agrupada por custodios y choferes con su servicio.
- **Pendiente**: «Suspender o cancelar» (necesita servidor y web para no mandar correo de entrega), notificaciones (campana), solicitudes de clientes, mapa con equipos GPS reales, visitante: solicitar servicio.

## App 1.5.8 y 1.5.9 + servidor 1.9.99 · 28 de noviembre de 2026 (Claude) — Corregir reportes, Entregados, nuevo servicio completo y mapa

- **Servidor 1.9.99** (`propuesta.php`, `api/index.php`): `propuesta_editar` (el custodio o chofer corrige su reporte pendiente; coordinador y operador cualquiera) y `propuesta_resolver` acepta `cambios` (la sala corrige al aprobar). Solo campos permitidos (ubicación, coords, novedad, estado, detalle, quién recibe); deja `editado`/`editadoPor`. Prueba `pruebas/v1999_propuesta_editar.php` (7/7), registrada en `pruebas_todas.py`.
- **App 1.5.8**: «Revisar y editar» en Aprobar (`EditarReporte.kt`, aprueba con los cambios); el custodio toca su reporte pendiente para corregirlo; pestaña Entregados en la sala; búsqueda por precinto; textos «GPS», «🚚 Convoy» y la etiqueta del portapapeles pasan a recursos (la prueba nativo_textos lo exigía).
- **App 1.5.9** — «Nuevo servicio» igual al de la web (`NuevoServicio.kt`): cliente con lista del catálogo, guía automática ABREV-AAMMDD-NNN (`nuevaGuia`, `abrevCliente`), ruta guardada o salida/destino con lista de ciudades (coordenadas del catálogo), calendario y reloj, equipo, paradas, carga y manifiesto, precintos o «Sin precinto», fotos de soporte (cámara trasera o galería, por la cola), observaciones; valida guía repetida y precinto ya asignado; destinatarios automáticos.
- **Mapa de la sala**: se ajusta una sola vez tras el primer dibujo (antes quedaba en blanco), íconos pequeños por estado, posición más reciente (servicio o reportes del equipo) y tarjetas abajo para centrar y abrir el servicio.
- **Problema**: la suite 1.9.99 falló con «fetch failed» porque se compilaba la app al mismo tiempo; se vuelve a correr sola.

## App 1.5.7 · 28 de noviembre de 2026 (Claude) — Error 404 explicado, «+» siempre visible, nuevo chat y formulario de servicio Expressive

- **Error 404 al publicar o aprobar desde la app**: el servidor del dueño está en 1.9.95; `reporte_sala` y `propuesta_resolver` llegaron en 1.9.96–1.9.98. La app ahora explica «Actualice el servidor a la versión 1.9.98 o superior» (`nuevo404` en `Campo.kt`). Hay que instalar el servidor 1.9.98.
- **«+» siempre visible** en la sala: en Chat abre «Nuevo chat» (buscador de custodios y choferes); en las demás secciones, «Nuevo servicio».
- **Nuevo servicio** rediseñado: bloques con ícono de color (Cliente, Salida → Destino, Salida programada, Equipo, Carga), calendario y reloj de Material 3, camión/custodio/chofer como tarjetas tonales con avatar y buscador.

## App 1.5.6 · 28 de noviembre de 2026 (Claude) — Buscador de destinatarios en el servicio

- **Pedido**: «en el servicio los destinatarios se ven muy mal; mejor un buscador de destinatarios».
- `SalaServicio.kt`: los destinatarios registrados ya no salen todos como botones; hay un buscador (nombre, correo, empresa, Telegram, teléfono o cliente) que muestra hasta 6 resultados con su avatar, y al tocar uno se agrega al servicio.

## App 1.5.5 · 28 de noviembre de 2026 (Claude) — Menú flotante en la sala

- **Pedido**: «el menú del panel de operador y de coordinador puede ser flotante, tal cual como el del custodio y los choferes».
- `PanelSala.kt`: la barra inferior pasa a `HorizontalFloatingToolbar` en píldora (misma forma, colores y comportamiento que `BarraFlotante` del custodio: la sección elegida muestra su nombre, insignias en Aprobar, Chat y Más); «Nuevo servicio» queda como botón morado redondo al lado. Las listas dejan espacio abajo para la píldora.

## App 1.5.4 · 28 de noviembre de 2026 (Claude) — La sala crea servicios y toma la ubicación del equipo

- **Nuevo servicio** (botón morado en Servicios, coordinador y operador): cliente (sugiere clientes registrados), guía, salida y destino (sugiere lugares ya usados), salida programada, camión, custodio y chofer elegidos de los registros con buscador, carga, precintos, observaciones. `armarServicio` deja el servicio «programado» con tokenPublico, como la web. Se edita después con «Editar servicio».
- **Reporte de la sala**: «Tomar la ubicación de» con la última posición que mandó cada custodio o chofer en sus reportes (`ubicacionPersona`) o la del último reporte del servicio.
- **Pruebas**: `NuevoServicioTest` (2).
- **Límites**: la salida y el destino van como texto (sin coordenadas del catálogo): el mapa del servicio y la ruta planificada siguen en la web. La ubicación del equipo sale de sus reportes, no de los equipos GPS (eso usa la API de GPS de la web).
- **Pendiente**: misma línea visual que el panel del custodio en el formulario de reporte de la sala; chats activos + «Nuevo chat» con buscador; revisar/editar el reporte antes de aprobar; el custodio edita su reporte pendiente; fotos de vehículos en registros; visitante: solicitar servicio; Entregados, Solicitudes, Notificaciones y suspender/cancelar.

## App 1.5.3 · 28 de noviembre de 2026 (Claude) — Servicio de la sala completo y chat estilo Telegram

- **Pedidos**: botones de vista en la lista de la sala; editar el servicio y sus destinatarios; la sala sigue la misma secuencia de reportes del custodio (llegó a la salida → iniciar ruta → reportes; novedad antes de iniciar); chat mejorado al estilo Telegram, con el servicio que lleva cada custodio o chofer y su última ubicación; el botón «Escribir» del custodio salía aplastado.
- **Servicio en la sala** (`SalaServicio.kt`, `PanelSala.kt`): botón de abajo según el paso (`pasoSala`: naranja / azul / morado), «Reportar una novedad» en rojo antes de iniciar, aviso de vía (`Campo.avisoVia`, igual que `saveAviso` de la web, con chat al custodio), editar servicio (guía, cliente, placa, marca, carga, precintos, salida programada, observaciones; la ruta sigue en la web), descargar informe, compartir (copiar enlace, correo, WhatsApp, Telegram, más), contacto para visitantes y destinatarios (activar/pausar, editar, quitar, agregar y agregar desde registrados).
- **Chat** (`ui/Chat.kt`): fondo de color, cabecera en píldora con iniciales, papel y estado, llamar; fijado con el servicio y la última ubicación (abre el mapa); separadores Hoy/Ayer/fecha; burbujas con hora y ✓/✓✓ (contadores noLeidoEsc/noLeidoSala); coordenadas y enlaces que se tocan; barra en píldora con nota de voz (también la sala: `enviarNotaSala`). La lista de chats muestra el servicio y la ubicación de cada persona.
- **Pruebas**: `SalaServicioChatTest` (5).
- **Pendiente** (pedido del dueño): chats solo activos + botón «Nuevo chat» con buscador; revisar y editar el reporte antes de aprobar; fotos de vehículos en registros; plan de menús para la app.

## App 1.5.2 · 28 de noviembre de 2026 (Claude) — Mapa según la vía y servicio de la sala igual al del custodio

- **Pedidos**: «los mapas de la app siempre tienen que orientarse según la vía» y «en el panel de operador y coordinador faltan cosas, te lo voy a comparar con el de custodio».
- **Navegar** (`Navegar.kt`): el mapa gira con el rumbo de la vía (`rumboVia`, `mapOrientation = -rumbo`), el vehículo va como flecha (`ic_flecha_nav`) en el tercio inferior, zoom 17.5; arranca desde la última ubicación conocida y muestra la distancia en línea recta mientras carga la ruta.
- **Servicio en la sala** (`PanelSala.kt` → `PantallaServicioSala`): logo del cliente, estado, último reporte, acciones con color (Ver en el mapa naranja, Registrar entrega verde con quién recibe y documento, Registrar parada azul, Ver historial), camión, equipo con vehículo y chat, recorrido, manifiesto y botón morado «Nuevo reporte». Mapa del servicio (`PantallaMapaServicio`, ruta `sala/mapa/{id}`).
- **Servidor** (`propuesta.php`, `reporte_sala`): acepta `recibeNombre`/`recibe`/`recibeDoc`/`entregaTipo`.
- Textos nuevos en es/en/pt (`nativo/textos.json`).
- **Problemas**: faltaban imports de propiedades de extensión (`manifiesto`, `marca`, `origenDir`, `destinoDir`) e iconos; corregido.
- **Pendiente**: pruebas de la app 1.5.2 completas, suite web 1.9.98 y empaquetado, «Suspender o cancelar», crear/editar servicios desde la app, app iOS, logo.

## 1.9.98 · 28 de noviembre de 2026 (Claude) — Novedades antes de iniciar (web) y captcha en pantalla completa (app 1.4.2)

- **Pedidos**: «el captcha sigue sin poderse ver» (captura) y «¿cómo hacemos para que a los servicios programados del itinerario se les pueda reportar antes de iniciar, como en la app?».
- **Captcha (app 1.4.2)**: hacer crecer el cuadro no bastó, porque Google dibuja el desafío para el tamaño del marco y no lo redibuja. Ahora un botón «No soy un robot» abre una ventana a pantalla completa con la casilla y el desafío; al resolverlo se cierra sola y el botón queda «Verificación lista ✓».
- **Novedades antes de iniciar (web)**:
  - Itinerario: botón «Novedad» por salida (`data-repnov`). Abre el reporte sin «Inicio de ruta» ni datos obligatorios (`ubi.libre`).
  - Web del custodio: «Ya estoy en el punto de salida» → «Iniciar ruta» → «Enviar reporte» (con `repToca`), y «Reportar una novedad» antes de iniciar.
  - `estadoTras(s, rep)` (web) y `tgs_estado_tras` (servidor, aprobaciones por Telegram y la app): una novedad antes de iniciar deja el servicio «programado» o «en cargue», así sigue en el itinerario. El reporte guarda su estado y su alerta. Solo «Inicio de ruta» o un estado «en ruta» lo inician.
- **Pruebas**: `v1998_novedad_antes.js` (8), `v1996_propuesta_app.php` (15).
- **Versiones**: 1.9.98, `sw.js` v416, app 1.4.2 (`versionCode 17`).
- **App 1.4.3** (`versionCode 18`):
  - «Enviar reporte» en morado intenso (`Tono.morado`; el azul pasaba desapercibido). La entrega sigue en verde.
  - Colores personalizables en Preferencias: del teléfono (Material You), de la empresa (color de acento de la web) o azul, verde, morado o naranja (`Pref.colores`, `esquemaDe`).
  - «Mis datos» como pantalla de perfil:
    - cabecera con banda de color y foto grande con forma expresiva (botón de cámara para tomar o elegir);
    - nombre, documento y chips del rol y del estado;
    - secciones con ícono y campos con ícono.
- **Prueba vieja ajustada**: `v1955_custodio.js` esperaba «Enviar reporte de inicio de ruta». Ahora el botón dice «Iniciar ruta»; pasa 31/31.
- **App 1.5.0: módulo de la sala** (coordinador, operador y visitante; pedido: «bien completa y funcional, más que todo coordinador y operador; visitante más sencilla»):
  - Barra de abajo: Servicios · Aprobar · Mapa · Chat · Más (el visitante solo ve Servicios y Mapa).
  - Servicios: «En ruta» y «Programados», con buscador (guía, placa, cliente, persona) y marca «Por aprobar».
  - Aprobar: Aprobar o No enviar con motivo (`r=propuesta_resolver`), con la línea del convoy.
  - Mapa en vivo (osmdroid): cada servicio en su última posición, del color de su estado; tocar abre el servicio.
  - Chat con custodios y choferes: no leídos primero, con contador. Escribir y leer marca «leído», en el mismo formato que la web.
  - Más: «Cambios de datos por aprobar» (Mis datos, `r=ficha_resolver`) con antes → después, panel web completo, salir y versión.
  - Servicio de la sala: guía, precintos, estado, avance, equipo (llamar, WhatsApp, chat) e historial.
    - «Nuevo reporte» (morado): ubicación, GPS, novedad con color, estado y detalle. Sale directo al cliente con `r=reporte_sala`, el mismo camino del reporte de la sala por Telegram (`tgs_publicar`).
  - Avisos en el teléfono para coordinador y operador: reporte nuevo por aprobar, mensaje de un custodio y cambio de datos por aprobar (`Vigia.avisosSala`).
  - Servidor: `reporte_sala` (propuesta.php), solo coordinador u operador con permiso «crear y editar servicios». Prueba en `v1996_propuesta_app.php` (18).
  - Pruebas de la app: `SalaTest` (5) y capturas `19_sala_servicio` y `20_sala_chat`.
- **App 1.5.1** (`versionCode 20`). Registros de la sala en la app (pedido: «coordinador y operador deben agregar y editar custodios, choferes, camiones»):
  - En «Más» → Registros: Custodios, Choferes y Camiones con su cantidad. Cada lista tiene buscador, marca «Con acceso a la app» o «No disponible», y placa.
  - Formulario para agregar o editar con las mismas reglas que la web:
    - nombre, documento (mínimo 5) y teléfono obligatorios;
    - documento único (`duplicado`, con el documento normalizado) y placa única;
    - custodio: vehículo, tipo, armado y vencimientos;
    - chofer: licencia y certificado médico;
    - camión: marca, modelo, tipo, color, empresa, SOAT y revisión.
  - «Disponible» y «Acceso a la app» (`r=escolta_habilitar`, el mismo de la web).
  - Lo puede hacer el coordinador, o el operador con el permiso «registros» (`Campo.puedeRegistros`). El servidor vuelve a validar y lleva los cambios a los servicios.
  - Prueba `SalaTest.registrosYDuplicados` y captura `21_registro_custodio`.
  - Problema: una corrida de pruebas falló por un archivo interno de Gradle que desapareció (`in-progress-results-generic.bin`), no por las pruebas; se repitió desde cero.
- **Pendiente**: botón «Suspender o cancelar» (web y app); el pánico no guarda un documento (va directo a Telegram y correo): para avisarlo en la app hay que guardarlo; notas de voz desde la sala en la app.

## 1.9.97 · 28 de noviembre de 2026 (Claude) — Telegram sin reportes repetidos; app 1.4.1

- **Pedido**: «los reportes en Telegram, ¿por qué los tengo que confirmar 2 veces o me llegan 2 veces?» y «el botón de enviar reporte se ve muy pequeño».
- **Causa**: el interruptor «Reporte para todo el convoy» de la app empezaba encendido. Con dos servicios en el mismo convoy, cada reporte salía una vez por camión. A la sala le llegaban dos avisos casi iguales y, tras aprobar uno, Telegram mostraba el otro como «Siguiente». A eso se suma el doble toque, que ya se arregló en 1.9.96.
- **Arreglo**:
  - `tgs_aviso_toca`: un solo aviso por grupo de convoy (el primero).
  - `tgs_convoy_txt`: línea «🚚 Convoy: N camiones · placas»; con el botón «Aprobar todo el convoy» se aprueban todos de una vez.
  - App: interruptor apagado por defecto; botón de abajo `MediumExtendedFloatingActionButton` con `titleMediumEmphasized`.
- **Archivos**: `servidor/lib/tg_sala.php`, `pruebas/v1996_propuesta_app.php` (14), `nativo/android` (Reporte.kt, ServicioDetalle.kt).
- **Versiones**: 1.9.97, `sw.js` v415, app 1.4.1 (`versionCode 16`).
- **Captcha cortado en la app** (captura del dueño): el cuadro de reCAPTCHA medía 90 dp fijos y el desafío de imágenes no se veía. Ahora un vigía en la página detecta cuando Google abre el desafío (`bframe` visible) y el cuadro crece a 620 dp; al cerrarse vuelve a 90 dp (`Recaptcha.kt`).
- **Pendiente**: botón «Suspender o cancelar» (web); módulo de la sala (chat, mapa en vivo, Mis datos por aprobar).

## 1.9.96 · 28 de noviembre de 2026 (Claude) — Orden de los reportes en la web

- **Qué**: en la web del custodio o chofer, el primer reporte propuesto es «En el punto de salida, esperando la carga» (estado en cargue); el segundo, «Inicio de ruta»; después, los normales. Si la sala rechazó el aviso de salida, se vuelve a proponer. La sala (operadores) sigue proponiendo «Inicio de ruta».
- **Archivos**: `app/rastreo.html` (`yaEnOrigen`, `repToca`; usados al abrir el reporte desde la tarjeta, desde el menú y como valor inicial del formulario), `pruebas/v1996_orden_reportes.js` (7), `herramientas/pruebas_todas.py`.
- **Problema**: la prueba simulaba al custodio con `st.perfil`, pero `isEsc()` también exige la invitación; se usa `st.preview='escolta'`, como las demás pruebas.
- **Versiones**: `RCC_VERSION`/`LIC_VERSION` 1.9.96, `sw.js` v414, MANUAL §23.
- **Servidor, aprobar desde la app** (`servidor/lib/propuesta.php`, ruta `r=propuesta_resolver`):
  - La sala aprueba o no envía un reporte por aprobar con el mismo camino que Telegram: `tgs_aprobar` copia el reporte al servicio, manda el correo y avisa al custodio; `tgs_rechazar` guarda el motivo.
  - Permisos: solo coordinador u operador con permiso «aprobar»; el visitante no puede.
  - El reporte queda marcado «(app)». `tgs_rechazar` recibe el canal (por defecto Telegram, así WhatsApp y Telegram siguen igual).
  - Prueba `pruebas/v1996_propuesta_app.php` (9).
- **App 1.4.0** (`versionCode 15`). Ingreso universal y panel de la sala:
  - Un solo campo, «Usuario o número de documento». El paso 1 (`login_paso`) decide el camino: con `escolta` sigue el custodio o chofer; si no, el usuario entra con `login` y su código (correo, SMS, WhatsApp, Telegram o app de códigos).
  - La passkey no se puede usar dentro de la app: se pide otro método o se explica.
  - Equipo de confianza (`dispositivo`) guardado: la próxima vez no pide código. Rol guardado en `Almacen.rol`.
  - `PantallaSala` (`PanelSala.kt`), con pestañas:
    - «En ruta»: los que esperan aprobación van primero, con marca naranja.
    - «Por aprobar»: con contador; Aprobar en verde, No enviar en rojo con motivo.
    - «Programados».
  - El visitante solo mira (sin «Por aprobar»). Tocar un servicio abre su historial.
- **Problema del entorno**: la prueba de S3 falló por un archivo de claves del simulador viejo (las claves se escriben en la salida del script). Se regeneró; S3 8/8. No era del código.
- **Pedidos del dueño con capturas (app 1.4.0)**:
  - **Navegación** (tardaba y se quedaba en «Calculando…» sin indicaciones). Causa: una ruta larga (Barinas → Maturín) llegaba con decenas de miles de puntos y la app esperaba un GPS fresco.
    - Servidor: `nav_aligerar` deja todos los puntos de los primeros 30 km y, más allá, uno cada tanto (unos 3000 en total). El tiempo de espera pasa de 15 a 25 s. Prueba `pruebas/v1996_nav_aligerar.php` (4).
    - App: arranca con la última ubicación conocida. Mientras llega la ruta, o si el servidor de rutas no responde, muestra la distancia en línea recta, sin dejar la pantalla en blanco. El tiempo de espera es de 30 s.
  - **Camión en la parada 3 recién iniciado.** `avance()` va por tramos de parada en parada, con las marcas en (i+1)/(n+1):
    - en una parada (llegó y no salió), el camión queda sobre su marca;
    - entre paradas, a un tercio del tramo;
    - sin paradas, según la distancia por GPS.
  - **«En cargue» con botones de ruta.** `enRuta` exige que no esté programado ni en cargue (si la sala lo devolvió a cargue, vuelve a pedir «Iniciar ruta»).
  - **Botón de abajo en secuencia:** «Ya estoy en el punto de salida» (naranja) → «Iniciar ruta» (azul) → «Enviar reporte». Esos dos pasos se quitaron de la lista de botones.
  - **Incidencias antes de salir:**
    - Grupo nuevo de novedades «Antes de salir»: carga no lista, servicio en espera (stand by), vehículo varado, servicio suspendido y cancelado por el cliente. Está en la web y en la app, con traducciones.
    - Botón «Reportar una novedad» antes de iniciar; las sugeridas antes de salir las incluyen.
  - **Paradas:** al marcar «Llegué», el botón entero pasa a «Reiniciar ruta» (naranja) y abre la salida de esa parada; al salir, vuelve a «Paradas».
  - **Ubicación automática en todos los reportes**, también en paradas. El botón solo la actualiza; si se da el permiso de ubicación, se toma sola.
  - **Cámara trasera siempre** (`CamaraTrasera`): indicaciones que respetan las apps de cámara comunes. Android no tiene una opción oficial.
- **Panel del custodio completo** (`data/Vigia.kt`):
  - Documentos por vencer en 15 días o vencidos: tarjeta en el inicio que lleva a «Mis datos».
  - Avisos en el teléfono al sincronizar: reporte aprobado, no enviado (con el motivo) y mensajes de la sala. No se avisan en la primera carga ni a la sala.
  - Cola visible: al tocar «por enviar» se ve qué falta, con «Enviar ahora»; al vaciarse, «Todo enviado».
  - Revisión antes de salir, obligatoria en «Iniciar ruta»: precintos, fotos, documentos, mecánica y combustible. Queda escrita en el detalle del reporte.
  - Pánico: tras la alerta, el GPS manda la ubicación cada 5 s durante 10 min.
  - Control de inactividad: en ruta sin reportar 60 min, aviso «¿Todo bien?». 15 min después sin reportar, mensaje automático a la sala con la última ubicación.
  - Pruebas: `VigiaTest` (4) y `PanelTest` con el avance por tramos.
- **Telegram: «tengo que aprobar 2 veces el reporte»**:
  - Causa: `tgs_aprobar` publica el reporte y manda el correo (varios segundos) antes de marcarlo aprobado. Un segundo toque en ese rato lo veía pendiente y lo publicaba otra vez.
  - Arreglo: `tgs_reclamar` toma el reporte con una fila única en `ajustes` (atómico; vence a los 2 min si el proceso se cae), vuelve a leerlo y lo suelta al terminar.
  - Vale para Telegram, WhatsApp y la app.
  - Pruebas en `v1996_propuesta_app.php` (11).
- **Pedido nuevo (siguiente bloque)**: botón «Suspender o cancelar» en el servicio (web). Manda un último reporte con el motivo al cliente por todos los medios; el servicio pasa al historial como Suspendido o Cancelado, sin cumplido.
- **Pendiente** (siguientes etapas del módulo): chat de la sala con los custodios, «Cambios de datos por aprobar» para el coordinador, mapa con GPS en vivo, crear y editar servicios, y avisos de reportes nuevos.

## Reglas de trabajo (pedidas por el dueño del proyecto, Erick Baez)

1. **Todo se registra aquí**: cambios, archivos tocados, problemas encontrados y pendientes.
2. **Cada entrega lleva un número de versión nuevo** (`servidor/lib/version.php` → `RCC_VERSION`,
   `servidor/sw.js` → `VER`, fila nueva en `docs/MANUAL.md` §23 y entrada aquí). `herramientas/empaquetar.py`
   se niega a empaquetar si falta alguno de estos pasos o si el paquete de esa versión ya existe.
3. **Cada versión se le muestra al dueño** (el zip + resumen de cambios) para que la revise.
4. Al terminar una tanda de trabajo siempre se entrega el **paquete completo y funcional** (`Custodiapp-vX.Y.Z.zip`).
5. Textos nuevos o modificados: traducción en español, inglés y portugués (ver `CLAUDE.md` y `herramientas/LEEME_i18n.md`).
6. Credenciales (VPS, bases de datos, claves): nunca en el chat ni en el repositorio. Para el VPS se usa acceso por llave SSH.
7. **Página de seguimiento de versiones** (artefacto privado de Claude): https://claude.ai/artifact/Y2T9a9ZX9U3zrqL54mki5s
   Se actualiza con cada entrega. Su fuente está en `docs/seguimiento/versiones.html` (los datos van en el objeto `DATOS`).
8. **Repositorio**: GitHub `custodiapp` (rama `main`). Cada versión entregada es un commit.

## Cómo se entrega una versión

```bash
# 1. editar; textos en app/rastreo.html (nunca a mano servidor/index.html ni servidor/app.js si hay Node)
python3 herramientas/gen_i18n.py
python3 herramientas/construir_app.py      # requiere Node (node --check y minificación)
python3 herramientas/verificar_i18n.py     # requiere Node; debe decir «i18n OK»
# 2. subir RCC_VERSION y VER, fila en MANUAL §23, entrada en esta bitácora
python3 herramientas/empaquetar.py         # deja entregas/Custodiapp-vX.Y.Z.zip
```

---

## 1.9.95 · 28 de noviembre de 2026 (Claude) — En Ruta: primero lo que espera aprobación

**Pedido del dueño**: «en servicios en ruta, cuando un custodio envíe un reporte por aprobar, ese servicio en la lista pasa al primer lugar, ¿así debería ser?» Sí.

**Qué se hizo**
- `rastreo.html`:
  - `srvPendPrimero(list)` se aplica después de `sortSrv`: los servicios con reportes en `pendList()` van primero, ordenados por la hora del pendiente más antiguo;
  - `srvTienePend(id)` agrega la marca «Por aprobar» en la tarjeta.
- Prueba `v1995_pend_primero.js` (4).
- **Logo del cliente en la app del custodio o chofer**: `clientes_logos()` (`docs.php`). La sincronización del custodio le pone `clienteLogo` (solo el id de la foto) a cada uno de sus servicios: la ficha del cliente, con sus contactos, no viaja. `r=foto` deja ver ese logo solo si es de un cliente de sus servicios. Prueba `v1995_logo_cliente.php` (5).
- Versión 1.9.95, `sw.js` v413.
- La app nativa 1.3.2 va en la entrada «Apps nativas».

## 1.9.94 · 28 de noviembre de 2026 (Claude) — Mis datos con aprobación, un chofer por camión y el servicio más claro

**Pedidos del dueño**
- «El custodio puede editar los datos de su carro… toda la información del formulario de custodios o choferes; la sala debe aprobar, en todo el sistema.»
- Destinatarios mal ajustados en el celular, y la ventana de editar cerraba el teclado.
- Muchas paradas: un desplegable.
- Salida y entrega como ubicación.
- «¿Quién es el custodio o el chofer en el punto de salida? A veces va solo el chofer.»
- Destinatarios también en el servicio en ruta.
- «Los choferes no deben manejar 2 camiones al mismo tiempo; el custodio sí.»

**Qué se hizo**
- `servidor/lib/ficha_cambio.php` (nuevo) y las rutas `ficha_mia`, `ficha_solicitar` y `ficha_resolver` en `api/index.php`.
  - Lista blanca de campos:
    - custodio: contacto, vehículo, placa, tipo, armado, vencimientos y fotos;
    - chofer: contacto, licencia, vencimientos y fotos de la licencia.
  - Nombre y documento no se piden: son la identidad de ingreso.
  - Hay una solicitud por usuario, en `fichacambios/<uid>`. El custodio la lee en la sincronización; nadie la escribe directo, ni siquiera el operador.
  - Para resolverla hace falta ser coordinador, u operador con el permiso «registros».
  - Al aprobar, en una transacción: se actualiza la ficha, `fichas_propagar` lo lleva a los servicios, y el teléfono, el correo o el Telegram nuevos pasan a la invitación.
  - Las fotos de su propia ficha se pueden ver (`r=foto`).
- `docs.php`: `chofer_ocupado()`. `sync` rechaza el servicio si el chofer asignado ya tiene otro sin entregar.
  - Compara por id y por cédula.
  - Solo revisa cuando cambia el chofer, así que los servicios viejos no se bloquean.
- `rastreo.html`:
  - Menú → «Mis datos» (custodio/chofer): `misDatosHtml`, `fmEnviar`.
  - Menú y «Más» → «Cambios de datos por aprobar» (`vFichaCambios`, `fcResolver`), con su ícono.
  - `parPlegable` (paradas en `<details>`), `ptVer` con `.dptos2` (salida/entrega como ubicación) y `destVer` (destinatarios en ruta).
  - `presentesOpc`/`presentesHtml`: en «En el punto de salida», la sala marca quién está. El custodio o chofer se marca solo. `esperaTxt` dice «Chofer X y Custodio Y llegaron…».
  - `conOcupado` en `selCon`/`selCon2`.
  - Destinatarios en el celular: casilla de 20 px y el nombre a la izquierda.
  - El `resize` ya no redibuja mientras hay un campo con foco ni con la ventana del destinatario abierta.
  - `.dlgov` centrada, con 100dvh.
- `docs/INSTRUCTIVO-CONVOY.md` (nuevo).
- Pruebas: `v1994_ficha_cambio.php` (20), `v1994_chofer_unico.php` (7) y `v1994_web_sala.js` (12).
- `v1987_seguridad.js`: `ficha_mia` y `ficha_solicitar` pasan a ser rutas «propias».

**Problemas encontrados**
- El teclado se cerraba al editar un destinatario. Causa: el listener de `resize` (7476) redibujaba la vista «servicios/detalle», y el foco no se devolvía porque la ventana no está dentro de `.modal`.
- En la app nativa las horas se mostraban en UTC: `t.take(16)` mostraba 03:06 en vez de 22:06 del día anterior. Corregido en la app 1.3.0.

- Pedido del dueño: «el operador de turno no debe mostrar sus teléfonos, WhatsApp ni Telegram; para eso están los de la sala». Se quitaron del panel del custodio (web, «Le monitorea») y de la app (tarjeta de la sala y equipo del servicio). La sala interna sigue viendo el teléfono del operador.

**Pendiente**
- Avisar por Telegram a la sala cuando llega una solicitud de «Mis datos». Hoy se ve en el menú, con contador.

## 1.9.93 · 28 de noviembre de 2026 (Claude) — Mapa de paradas a pantalla completa + APK nativa de prueba

**Pedido (con capturas):** «Al darle elegir en el mapa el formulario o mapa sale mal, sale es arriba». «Continúa y dame la app también».

**Causa:** `.mbg` (fondo de las ventanas) tiene `backdrop-filter: blur(6px)`; un ancestro con `backdrop-filter` (o `transform`/`filter`) es el bloque contenedor de los `position: fixed` de adentro. El mapa (`.pmov`) y la ventana del destinatario (`.dlgov`) quedaban fijos al área desplazable del formulario, no a la pantalla.
**Cambio:** el render del modal agrega esas capas como hermanas de `.mbg` (`capas`), no dentro de `.modal`; mapa con alto mínimo 45vh. La prueba `v1992_paradas_mapa.js` desplaza el formulario y comprueba que la capa empiece en 0 y mida toda la pantalla (17/17).
**Entrega:** APK de depuración de «Custodiapp Ruta» (`nativo/android`, ver la entrada siguiente) para probar en teléfonos; la de producción necesita la llave de firma del dueño.

## En curso · Apps nativas del custodio y del chofer (Claude)

**Pedido:** «Reescríbela con el diseño real de cada sistema» (Android: Material 3 Expressive; iPhone: Liquid Glass). Alcance elegido por el dueño: **solo custodio y chofer**.

**Hecho (Android, `nativo/android`, app «Custodiapp Ruta», id `com.custodiapp.campo`, convive con la app actual):**
- Kotlin + Jetpack Compose, `MaterialExpressiveTheme` + `MotionScheme.expressive()`, colores dinámicos (Material You) o los de la marca; `LargeFlexibleTopAppBar`, `MediumFlexibleTopAppBar`, `HorizontalFloatingToolbar` con FAB, `LoadingIndicator`, `CircularWavyProgressIndicator` (pánico manteniendo presionado), formas `MaterialShapes` (galleta) para el estado.
- Pantallas: servidor (una vez), ingreso (documento + captcha propio + código por correo/SMS/WhatsApp/Telegram con métodos alternos; reCAPTCHA de Google abre la web), mis servicios / reportes enviados, detalle del servicio, reporte, parada (llegada/salida, no programada), entrega (recibe, tipo, firma dibujada, fotos), escaneo de precintos (Google code scanner).
- Datos: misma API que la web (`docs/NATIVO-API.md`), token rotado (`X-RCC-Token`), sincronización cada 20 s, cola sin internet (fotos primero, de a 3; el reporte espera a sus fotos), fotos comprimidas según «Calidad de las fotos nuevas» con sello del servidor, GPS en servicio en primer plano (`r=gps_app`, `X-RCC-Detener`, `X-RCC-Cfg`).
- Textos: una sola fuente `nativo/textos.json` (es/en/pt) → `herramientas/gen_textos_nativos.py` genera strings.xml, Localizable.xcstrings y la tabla de novedades (traducciones de la web).
- Compilación: AGP 9.5.3, Gradle 9.9.2, compileSdk 37.1 (Compose 1.13 lo exige), Kotlin 2.4.21. APK de depuración compila. Pruebas: `ModeloTest` (5, reglas iguales a la web) y `CapturasTest` (Robolectric + Roborazzi: capturas de 5 pantallas, sin emulador porque no hay KVM). `pruebas/nativo_textos.py` en la suite.

**Problemas:** Maven Central devolvía 429 (se reintenta con pausas y `--max-workers=2`); `compileSdk 36`/AGP 8.13 no sirven con Compose 1.13; un `PlainTooltip` dentro de la barra flotante no compila fuera de `TooltipScope` (se usaron botones con texto, que además se entienden mejor).

**App 1.1.0 (28-nov, pedido del dueño: «¿la app no está con la interfaz Material Expressive?»):** la 1.0.0 usaba el tema y algunos componentes, pero se veía como Material normal. Ahora: tarjeta protagonista del servicio en curso (contenedor de color, forma `SoftBurst`, tipografía *Emphasized*), listas segmentadas (`ListItem` con `segmentedShapes` y fondo `surfaceContainerHigh`: el color por defecto se confundía con el fondo), botones conectados (`ToggleButton` + `ButtonGroupDefaults.connected*ButtonShapes`) para estado y tipo de entrega, botones que se deforman al tocarlos (`ButtonDefaults.shapes()`), `ShortNavigationBar` y deslizar para actualizar con `PullToRefreshDefaults.LoadingIndicator`. Firmas tomadas de los fuentes de material3 1.5.0 (no de memoria).

**App 1.1.1 (28-nov, pedidos del dueño):** «las capturas no se ven compactas, mucho espacio entre todo» → encabezados medianos en vez de grandes, márgenes de 24→16 dp, separación de bloques 12–14→6–8 dp, tarjeta protagonista y pánico más bajos, listas segmentadas con relleno de 8 dp, foto 80 dp, firma 170 dp. «Al iniciar sesión con cédula aparece RCC» → el subtítulo del inicio mostraba `config/general.marca.nombre` (el nombre de empresa guardado en el servidor); ahora dice siempre «Custodiapp Ruta». Queda por confirmar con el dueño si «RCC» salía en otro lugar.

**App 1.1.2 (28-nov):** «el cuadro de firma se puede ampliar para que ocupe toda la pantalla de manera horizontal» → botón «Ampliar»: pantalla completa (Dialog sin márgenes) que gira el teléfono a horizontal (`SCREEN_ORIENTATION_SENSOR_LANDSCAPE`) y vuelve a la orientación anterior al cerrar. Los trazos se guardan normalizados (0–1) con proporción fija 2,4:1 en el cuadro pequeño, en el grande y en el PNG (1440×600), así la firma se ve igual en los tres. `configChanges` en la actividad para que girar no reinicie la pantalla (se perdía lo escrito). Prueba de captura en horizontal + tamaño del PNG.

**App 1.1.3 (28-nov):** «en modo oscuro no se ve bien» → las pantallas de servidor e ingreso no estaban dentro de una superficie del tema: el texto salía negro sobre fondo oscuro. Toda la app va ahora dentro de `Surface(colorScheme.background)`; capturas en oscuro de ingreso, inicio y entrega en `CapturasTest` (9). «Dice que tiene captcha de Google y me saca al explorador» → reCAPTCHA de Google dentro de la app (`RecaptchaWeb`: WebView con `loadDataWithBaseURL(servidor)`, así Google ve el dominio registrado; v2 = casilla con tema claro/oscuro, v3 = invisible con la acción «login» que exige el servidor; token por un puente JS) y «Reintentar» si no carga. No se pudo probar con Google real aquí (sin dominio registrado): probar en el teléfono.

**App 1.2.0 (28-nov, pedido: «revisa bien las funciones del panel de custodios y choferes y adáptalo»):** inventario de `vEscolta0`/`salaCard` de la web y traído a la app: tarjeta de la sala (nombre, teléfono, Llamar, WhatsApp, Chat con contador `noLeidoEsc`, operador de turno = `servicio.operador`), **chat con la sala** (`chats/<escoltaId|uid>/msgs`, mismo formato e índice que la web, marca leído), detalle del servicio con los botones de la web en su orden (antes: Navegar a la salida, «Ya estoy en el punto de salida», reporte de inicio; en ruta: **Enviar reporte** primero y más grande, Navegar al destino, Registrar entrega —apagado si hay una pendiente—, parada/reanudar, Escanear precinto —si no coincide crea la novedad «Precinto no coincide» como la web—, Pánico, Ver historial), avisos de vía (48 h), camión, chofer/custodio/«Le monitorea» con llamar y WhatsApp, pestaña **Entregados** con buscador y **Descargar cumplido** (pantalla de descarga del enlace público `seguimiento.html?t=…&imprimir=cumplido`), historial del servicio (reportes aprobados), pestaña Reportes solo de servicios activos (como la web 1.9.87), **GPS por SMS sin señal** (`r=gps_sms_clave`, mismo mensaje firmado `CU1 … HMAC` que la app actual; la prueba compara la firma con la que calcula PHP). Pruebas: ModeloTest 5, PanelTest 4, CapturasTest 11.

**App 1.2.1 (28-nov, pedido: «los botones y la app deben tener animaciones… falta información del servicio, la guía en código de barras, revisa todo»):** guía con código de barras Code 128-B (misma tabla `C128` de la web, fondo blanco también en oscuro; leído con zbarimg desde la captura: `CODE-128:261126-001`), precintos como sellos, avance con `LinearWavyProgressIndicator` (inicio + paradas completadas), puntos exactos de salida/entrega (abren el mapa), manifiesto plegable, «Último reporte enviado» con su estado. Animaciones: rebote con resorte al presionar botones (`rememberRebote`), entrada escalonada de tarjetas (`aparecer`), `animateItem` en listas, `animateContentSize`, transiciones de pantalla con resorte en el NavHost, barra de avance animada. Pruebas: PanelTest 6 (+código de barras, +avance), CapturasTest 11, ModeloTest 5. Fuera: telemetría del equipo GPS del camión (solo con equipos instalados).

**App 1.2.2 (28-nov):** «la ruta abreviada en grande y la completa en menor tamaño» → `rutaCorta` (códigos de ciudad: catálogo `CODIGOS_CIUDAD`/IATA → código del catálogo → abreviatura automática) en titular y `rutaLarga` debajo en letra pequeña, en el inicio y en el servicio.

**App 1.2.3 (28-nov):** «WhatsApp, llamar y Telegram con sus iconos, sin texto» → `ui/Contacto.kt` `BotonesContacto`: botones de solo icono (trazos SVG de la web como `ImageVector`, colores de marca #25D366 y #229ED9), con descripción accesible traducida.

**App 1.2.4 (28-nov, pedido: «el botón de crear reporte flotante, la barra inferior flotante, que se vea más dinámica»):** inicio sin barra de navegación fija: `HorizontalFloatingToolbar` vibrante (Expressive) que se esconde al bajar y vuelve al subir (`exitAlwaysScrollBehavior`), con pestañas que se estiran mostrando el nombre de la seleccionada y botón flotante integrado «Crear reporte» (abre el reporte del servicio en curso, o el de inicio si aún no sale) o «Chat» si no hay servicio. En el servicio: `MediumExtendedFloatingActionButton` «Enviar reporte» que se encoge a icono mientras se desplaza, y encabezado que se colapsa con el desplazamiento; se quitó el botón de reporte dentro de la lista. La forma del estado gira despacio mientras el servicio va en ruta. Las capturas apagan las animaciones infinitas (`Movimiento.continuo=false`). Archivos: `Inicio.kt`, `ServicioDetalle.kt`, `MainActivity.kt`, `Animaciones.kt`, `CapturasTest.kt`. Problema: faltaba `import animateFloat` (extensión de `InfiniteTransition`).

**App 1.3.0 (28-nov, pedidos del dueño: «¿qué le falta frente a la PWA? Notas de voz, menú hamburguesa, el custodio edita su carro con aprobación, placas, camión resaltado, salida y entrega, paradas, GPS discreto, espacios y letras, tarjetas iguales, botones de vista, precintos, convoy, formulario de entrega, membresía vencida»)**

Hecho:
- **Notas de voz** en el chat. `Grabadora`: AAC en MP4, 24 kb/s, máximo 3 min. El audio sube por la cola y el mensaje sale con `audio:<id>`. `NotaVoz` reproduce con avance ondulado; `Api.bajar` descarga el archivo y lo guarda en caché.
- **Menú lateral** (`Menu.kt`) con:
  - Mis datos, chat y sincronizar;
  - Preferencias: formato de hora, apariencia e idioma (Android 13+ usa `LocaleManager`; antes, `attachBaseContext`);
  - Ayuda, Acerca de y cerrar sesión.
- **Mis datos** (`MisDatos.kt`): formulario por bloques, calendario de Material 3, fotos con cámara o galería que suben enseguida, y el estado de la solicitud. Usa `r=ficha_*` de 1.9.94.
- **Horas locales** (`fechaHora`): antes se mostraba UTC (03:06 en vez de 22:06). Respetan el formato de 12 o 24 h.
- **Placa como placa** (`Placa`).
- **Camión resaltado** (`TarjetaCamion`, con ícono en forma expresiva).
- **Equipo del servicio**: placa, moto o carro, y armado o no armado del custodio.
- **Salida y entrega** unidas por una línea (`TarjetaRecorrido`).
- **Paradas** en línea de tiempo, con «Llegué» o «Salí» en la próxima (`LineaParadas`).
- **Ubicación discreta**: un punto con «Ubicación activa · hace N min». Al tocarlo se abren consejos y el atajo para quitar el ahorro de batería (`IndicadorUbicacion`, a partir de `GpsServicio.estado`).
- **Tarjetas iguales** para todos los servicios (`TarjetaServicio`; ya no hay una «protagonista» más grande).
- **Botones de vista** (tarjetas o lista), que se recuerdan.
- **Precintos** a todo el ancho, máximo 2 por fila.
- **Contacto del operador**: un solo botón de llamar.
- **Convoy**:
  - `convoyDe`, que no cuenta los entregados;
  - tarjeta del convoy en el servicio;
  - en el reporte, el interruptor «Reporte para todo el convoy»: el mismo reporte por camión con `convoyGrupo`; la entrega nunca va al convoy.
- **Entrega por bloques**: quién recibe (tipo de documento en lista), estado de la carga (si es parcial o con daños, exige el detalle), precintos al llegar (verificación con la cámara), firma, y fotos con la indicación de la remisión.
- **Membresía vencida**: el servidor responde 402 «licencia». La app no cierra la sesión, muestra el aviso y guarda todo en la cola.
- Pruebas:
  - `Version130Test`: hora local, 12/24 h, Mis datos, nota de voz, convoy y entrega parcial.
  - Capturas nuevas: menú, mis datos, inglés, membresía vencida y vista de lista.

Problemas encontrados:
- Una prueba de capturas no terminaba: el reloj de `IndicadorUbicacion` (`while(true) delay`) hacía avanzar sin fin el reloj virtual de Robolectric. Ahora depende de `Movimiento.continuo`.
- `aparecer()` dejaba invisibles las tarjetas en las capturas: ahora arranca en 1 cuando no hay movimiento.
- `ExposedDropdownMenu` no resolvía con material3 1.5: se usa `DropdownMenu`.

**iPhone, iPad y Mac** (rehechas por pedido del dueño: «debe ser SwiftUI / UIKit HIG Liquid Glass»): maquetas fieles a la HIG con:
- NavigationStack con título grande y botones de vidrio en la barra;
- List `.insetGrouped` con íconos estilo Ajustes y colores del sistema;
- TabView flotante de vidrio con la acción aparte;
- `.glassProminent` para «Enviar reporte», chat estilo Mensajes y la entrega como formulario agrupado;
- iPad con NavigationSplitView y barra lateral flotante; Mac con barra lateral, lista y detalle, y barra de herramientas unificada.

Mismas funciones que Android, en `docs/nativo/ios-maquetas/` (HTML + PNG). No son la app compilada: esa se compila en GitHub Actions con macOS.

**App 1.3.1 (28-nov, pedidos del dueño)**
- «Error 404» en Mis datos: el servidor todavía era 1.9.93, sin `r=ficha_*`. Ahora la app explica que hay que actualizar el servidor a 1.9.94.
- **Bloqueo con huella, rostro o PIN** del teléfono (`ui/Bloqueo.kt`, `androidx.biometric`):
  - se enciende en Menú → «Bloquear con huella o PIN»;
  - se pide al abrir la app y al volver después de 1 minuto;
  - el GPS sigue enviando mientras está bloqueada;
  - `MainActivity` pasa a ser `FragmentActivity`.
- «Al día», «Ubicación activa» y la versión de la app van arriba a la derecha, en letra pequeña (`EstadoArriba`).
- Barra de avance:
  - ícono de salida a la izquierda y bandera de entrega a la derecha (✓ al entregar);
  - el camión avanza sobre la barra según `avance()`;
  - las paradas van como «galletas» Expressive en su punto del recorrido (hecha ✓, en parada «P», pendiente con número), con el contador 🅿 n/N.
- Revisión de Material 3 Expressive en todos los botones:
  - atrás y menú: botón tonal redondo con forma que cambia al tocarlo (`BotonAtras`, `FilledTonalIconButton` + `IconButtonDefaults.shapes()`);
  - todos los `IconButton`, `TextButton` y `OutlinedButton` con `shapes()`;
  - interruptores con ícono en el pulgar.
- Pruebas de capturas que no terminaban:
  - una `rememberInfiniteTransition` con inicio = fin sigue pidiendo cuadros y Roborazzi nunca encuentra la pantalla quieta: el giro se arma solo si el servicio va en ruta y hay movimiento;
  - la barra ondulada de la nota de voz quieta se cambió por una línea fija;
  - `kotlinx.coroutines.debug=off` en las pruebas.

**App 1.3.2 (28-nov, pedidos del dueño sobre capturas de 1.3.1)**
- Arriba a la derecha se cortaba: ahora son 2 líneas («✓ Al día · ● Ubicación activa · ahora» y la versión).
- Paradas:
  - en el servicio, un botón «Paradas · n/N · Próxima: …» abre una hoja inferior con la línea de tiempo y «Llegué» / «Salí»;
  - en «Registrar parada», la que toca ya viene elegida, y «Cambiar» abre la lista en una hoja.
- «Navegar al destino» (botón dividido) a todo el ancho.
- «Escanear precinto» suelto se quitó: el precinto se verifica en la entrega («Precintos al llegar») y al cambiarlo en un reporte.
- El cliente va arriba de la ruta abreviada en el servicio.
- Tarjetas del inicio: estado y cliente en lugar de la placa.
- En la vista de lista de Entregados, el cumplido queda como botón de ícono.
- Tipo de documento angosto en la entrega.

**Web (para 1.9.95)**: en «En Ruta», el servicio con un reporte por aprobar sube al primer lugar (el que más espera, antes) y lleva la marca «Por aprobar» (`srvPendPrimero`, `srvTienePend`; prueba `v1995_pend_primero.js`).

**App 1.3.2 (continuación)**
- **Navegación dentro de la app** (`Navegar.kt`, `data/Navegacion.kt`, osmdroid). Pedido del dueño: «nada de Waze o Google Maps: que se queden en la app».
  - Mapa de OpenStreetMap con la ruta más corta (`r=nav_ruta`, la de la web).
  - La maniobra siguiente arriba, con flecha y distancia; voz que la anuncia a ~300 m y al llegar.
  - Abajo, lo que falta y la hora de llegada.
  - Recalcula si se sale más de 80 m de la ruta; la pantalla queda encendida.
  - Se quitaron Waze y Google Maps del botón dividido y de la salida y la entrega.
- **Encabezados**:
  - Inicio: no se encoge (encogido, el saludo y la fecha se cortaban).
  - Servicio: una sola fila a la altura del botón atrás, con el logo del cliente, el cliente y la ruta abreviada.
- **Logos**: la empresa en la tarjeta de la sala; el cliente en el encabezado del servicio y en la tarjeta; Custodiapp al pie del menú.
- Tarjeta del servicio: estado y guía a la izquierda, cliente a la derecha.
- **Botón de pánico**: ahora se mueve el botón entero, no solo el anillo. Al mantenerlo crece, se llena de rojo de izquierda a derecha y vibra en cada cuarto; al completarse envía la alerta y se sacude. Si se suelta antes, vuelve a su lugar.
- **Mis datos: la app se cerraba al tomar o elegir una foto** (reporte del dueño con captura). `MisDatos.kt`:
  - Antes había un juego de lanzadores de cámara y galería por cada fila dentro de la lista perezosa. Ahora hay uno solo para toda la pantalla (`rememberSelectorFotos`).
  - Lo pendiente (campo, carpeta y archivo) va en `rememberSaveable`: si Android cierra la pantalla mientras la cámara está abierta, la foto se carga al volver.
  - La copia desde la galería y la compresión van fuera del hilo principal.
  - Cualquier fallo, incluida la falta de memoria, se avisa con un mensaje y la app no se cierra. Textos nuevos `foto_no_abre` y `foto_no_sube` (es/en/pt).
  - Al recargar la ficha no se pisa una foto que ya se subió.
  - Prueba nueva: `FotosMisDatosTest`. Comprueba que galería y cámara abren y que, si la pantalla se vuelve a crear con la cámara abierta, la app no se cierra.
  - Ojo: no tuve el registro del fallo del teléfono. La causa más probable eran los lanzadores dentro de la lista y el trabajo en el hilo principal; queda por confirmar en el equipo.
- **Camión de la barra del recorrido**: en «programado» o «en cargue» va al principio. En ruta avanza según la distancia real entre la salida y la entrega, con la posición del teléfono o la del último reporte. Antes, sin paradas, quedaba fijo en la mitad. Prueba en `PanelTest.avanceDelServicio`.
- **Orden de los reportes** (`modoReporte`): 1.º «En el punto de salida, esperando la carga»; 2.º siempre «Inicio de ruta» (botón «Iniciar ruta» nuevo); después, los normales. Ya iniciada la ruta no se ofrecen esas dos. Pendiente: aplicar la misma regla en la web.
- **Novedades en acordeón por sección**, con «Sugeridas ahora» abierta arriba. Textos nuevos `iniciar_ruta` y `nov_sugeridas` (es/en/pt).
- **Botones según su importancia**:
  - Pánico rojo lleno con texto blanco. El relleno más oscuro avanza dentro de la forma; antes asomaba una franja roja detrás al crecer.
  - «Enviar reporte» en el color principal, y su texto sigue el orden de los reportes.
  - Ya en ruta, «Navegar al destino» es un solo botón lleno: el menú solo tenía «Navegar a la salida», que ya no corresponde.
- **Lista de servicios con un tinte sutil del color de su estado** (`coloresSegmentoEstado`, 40 % del color del estado).
- **Colores característicos** (`Tono`/`colorFuerte` en `Comun.kt`):
  - Botones: Registrar entrega verde; Navegar al destino y «Ya estoy en el punto de salida» naranja; Navegar a la salida e Iniciar ruta azul.
  - Estado del reporte: en cargue ámbar, en ruta azul, detenido naranja, con novedad rojo.
  - Estado de la carga: completa verde, parcial ámbar, con daños rojo.
  - La novedad elegida toma el color de su estado. Los textos se achican solos para no cortarse («Con noveda…»).
- **Botón flotante de abajo más pequeño** (Small, una línea): «Enviar reporte» o «Inicio de ruta».
- **Formulario de reporte por bloques** (pedido: «más Material Expressive»), en tarjetas Ubicación, Novedad, Detalle y Fotos:
  - La novedad es una tarjeta grande con la forma y el color de su estado.
  - Los campos son redondeados; la cámara es un botón con forma que cambia al tocarlo.
  - «Enviar reporte» lleva ícono.
- Botón «Paradas» (y «Registrar parada») en azul.
- **Causa real de «no abre la cámara ni la galería»** (confirmada con prueba):
  - Desde 1.3.1 `MainActivity` es `FragmentActivity` (para la huella), y `androidx.biometric:1.1.0` trae `fragment 1.2`. Esa versión rechaza los códigos de petición de más de 16 bits que usa `ActivityResultRegistry` («Can only use lower 16 bits for requestCode»).
  - Arreglo: `androidx.fragment:fragment-ktx:1.8.9`.
  - `FotosMisDatosTest` ahora corre sobre `FragmentActivity` (registrada en `src/debug/AndroidManifest.xml`). Sin el arreglo falla («debe abrir la cámara / la galería»); con él pasa.
  - Lección: probar con la misma clase de pantalla que usa la app.
- **Fotos a todo el ancho** (pedido: «ajusta al borde, no quiero espacios a la derecha»): miniaturas de 2 en 2 que llenan la fila, título de hasta 2 líneas («Tarjeta de propiedad · …» ya no se corta). Tocar la miniatura abre la cámara.

**App 1.3.3 (28-nov)** — `versionCode 14`, `versionName 1.3.3`
- Servicio: primero la guía (código de barras) y los precintos, después la tarjeta del estado y la barra del recorrido (pedido del dueño).
- Incluye todo lo de 1.3.2: cámara y galería corregidas, colores por importancia, reporte por bloques, orden de reportes, novedades en acordeón y camión según el recorrido.

**Pendiente:** iPhone (SwiftUI + Liquid Glass, compilar en GitHub Actions macOS); chat con la sala; SMS sin señal en Android (existe en la app actual); firma de la APK de producción (llave del dueño); probar en teléfonos reales.

## 1.9.92 · 26 de noviembre de 2026 (Claude) — Paradas en el mapa, fotos visibles y destinatarios claros

**Pedidos (con capturas del formulario de servicio en el teléfono):** elegir las paradas en un mapa con la ruta trazada (agregar, quitar, intuitivo); «al agregar una foto no se ve la foto que seleccioné»; destinatarios: «que se vea solo el nombre… botón de editar con un popup con toda la información y una x para quitar».

**Cambios (app/rastreo.html):**
- Paradas: botón «🗺 Elegir en el mapa» → `pmAbrir` (estado `st.pm`), capa `.pmov` a pantalla completa, `pmPintar` (Leaflet sin animaciones: con animación quedaba un error `_leaflet_pos` al cerrar), `pmDibujar` (A/B, paradas numeradas arrastrables, ruta OSRM por las paradas o línea punteada sin internet), `pmOrdenar` (posición sobre la línea de la ruta), `pmNombre` (punto guardado a ≤200 m o la vía por Nominatim/LocationIQ), `pmGuardar` → `r.parL` con `ub` «lat, lng» y `parSync`.
- Fotos de soporte: miniatura inmediata con la original; `resizeImg` = `resizeImg0` + respaldo a la original (JPEG/PNG/WebP ≤ 12 MB); aviso si no se puede leer. Causa: en el teléfono `resizeImg` fallaba (foto enorme/de la nube) y el `catch` la descartaba sin aviso.
- Destinatarios: `.dst` (nombre + canales), ✎ `data-ced` → ventana `dstEdHtml`/`dstEdGuardar` (estado `st.ce`), × `data-crm`. Primero se llamó `ceHtml` y pisaba la de «Correos del sistema» (mismo nombre global): renombrada.
- Prueba nueva `pruebas/v1992_paradas_mapa.js` (16) con capturas.

**Pendiente:** el «check-in» del custodio en el punto de salida confirmado por operador/coordinador (propuesta enviada al dueño).

## 1.9.91 · 26 de noviembre de 2026 (Claude) — Fotos más livianas

**Pedido:** «optimízame esos tiempos… ¿hay que reducirle más el tamaño a las fotos o comprimirlas?»

**Medición:** el teléfono ya reduce a 1280 px al 72 % (Configuración «media»; 3–5 MB → 150–400 KB). El problema estaba después: `foto_sello` (lib/lugar.php) volvía a guardar al **85 %** y con tope de 1600 px → la foto sellada (la del correo, Telegram y el PDF) pesaba ~35 % más. Las fotos de la cola subían una por una.

**Cambios:**
- `lib/lugar.php`: `foto_calidad()` (alta 1600/80, media 1280/72, ahorro 1024/65, según `config/general.marca.fotoCalidad`); `foto_sello` usa ese tope y esa calidad.
- `api/index.php` (`foto_subir`): usa `foto_calidad()` (antes tenía su propia tabla).
- `servidor/rcc-offline.js`: la cola sube hasta 3 fotos a la vez (`hilo()` ×3); el límite del servidor (240 cada 10 min) sobra.
- Prueba nueva `pruebas/v1991_fotos_livianas.php` (5).

**No se cambió:** el tamaño por defecto (1280 px): más chico haría ilegibles placas y precintos en algunas fotos; quien tenga mala señal puede elegir «Ahorro». No se usa WebP: algunos programas de correo no lo muestran.

## 1.9.90 · 26 de noviembre de 2026 (Claude) — Correos de reportes más rápidos

**Pedido:** «los reportes a los correos se están demorando mucho… solo tengo 2 destinatarios, si pongo 20 ¿se amplía más ese tiempo?»

**Causas encontradas:**
1. `correo_procesar_cola` mandaba **primero Telegram** (getUpdates + getWebhookInfo, un sendMessage, un sendLocation y **un sendPhoto por foto y por destinatario**, subiendo la foto cada vez) y recién después el correo; todo dentro de la petición `sync` del teléfono.
2. La app mandaba otra vez las fotos en base64 dentro de la operación del correo, aunque ya las había subido y el servidor usa las suyas (con sello) desde la 1.9.85: el teléfono subía cada foto **dos veces**.
3. La sincronización procesaba los 3 correos pendientes **más viejos**: un correo con error ocupaba el turno y se reintentaba en cada sincronización (con su tiempo de espera del SMTP/API).
4. Los destinatarios de correo **no** eran el problema: desde la 1.9.19 van en grupos de 40 con copia oculta (2 o 20 = un envío).

**Cambios:**
- `lib/correo.php`: `correo_procesar_cola($max, $tgDespues, $ops)`: correo primero, Telegram después; con `$tgDespues` Telegram va en `register_shutdown_function` tras `correo_soltar_respuesta()` (FPM, LiteSpeed o vaciado de salida). Mientras Telegram está en curso la fila queda `pendiente` con `_ok` completo y turno `_tgl` (120 s): si el proceso se corta, el cron termina solo Telegram sin repetir el correo. Los `$ops` de la sincronización van primero (`ORDER BY CASE WHEN op_id IN …`); un error guarda `_prox` = ahora + 60·2^intentos.
- `lib/telegram.php`: `tg_enviar` lee getUpdates como máximo cada 60 s (`tg_act_t`) salvo que un destinatario no aparezca; `tg_enviar_fotos`: álbum `sendMediaGroup` (o `sendPhoto` si es una), `file_id` reutilizado para los demás destinatarios, respaldo una por una.
- `api/index.php` (sync): `$opsCorreo` con los correos encolados en esa petición → `correo_procesar_cola(min(10,max(3,n)), true, $opsCorreo)`.
- `app/rastreo.html`: `srvF` → si todas las fotos son ids del servidor no se adjuntan en base64.
- Pruebas: nueva `pruebas/v1990_correo_rapido.php` (16); ajustadas `v1919_correos_muchos.php` (simula que pasó la espera del reintento) y `v1985_telegram_fotos.php` (cuenta las fotos del álbum).

**Pendiente:** medir en el VPS real el tiempo de `sync` con un reporte con fotos (antes/después).

## 1.9.89 · 26 de noviembre de 2026 (Claude) — Lo pendiente: paradas por Telegram y diagnóstico del mapa de las fotos

**Por qué:** el dueño pidió «Termina todo lo pendiente». Pendientes: (1) botón de paradas en el bot de Telegram del custodio; (2) el diagnóstico ofrecido para saber por qué una foto sale sin mini mapa; (3) la propuesta de cifrar cédulas y teléfonos en la base. La 1.9.88 no se entregó por separado: su suite estaba corriendo cuando empezaron estos cambios, así que va dentro de la 1.9.89.

**Qué se hizo:** `tg_reporte.php`: `TGR_EVENTOS` agrega «Reanuda la marcha tras parada» (al final: no cambia los índices de los demás botones); al elegir «Parada autorizada» o «Reanuda…», `tgr_pedir_parada` muestra las opciones de `tgs_parada_opciones` (llegada a las que faltan + «otra parada» / salida de las que tienen llegada) con `r:pa:N` y «No marcar ninguna parada» (`r:psn`); «otra parada» usa como nombre el lugar de la ubicación compartida; la propuesta lleva `parada {i, a, n}`; `tgr_estado_de`: parada → detenido, reanudar → en ruta; el resumen muestra la parada; «Atrás» vuelve al evento. `tg_sala.php`: `tgs_parada_marcar` (misma lógica que `extraServicio` de la app) en `tgs_publicar`, y `tgs_aprobar` copia `parada`: antes, una parada aprobada por Telegram no quedaba anotada en el servicio. `api/extra.php`: `fotos_diagnostico` (solo coordinador): GD con fuentes, cURL, descarga de un mosaico de OpenStreetMap y `lugar_nombre`; en la app, botón «Probar mapa de las fotos» en el Centro de seguridad con la explicación de cada caso. Pruebas `v1989_telegram_paradas.php` (8) y `v1989_fotos_diag.js` (5).

**No se hizo (con motivo):** cifrar cédulas y teléfonos dentro de la base de datos. No era un pendiente sino una propuesta: los respaldos ya van cifrados (AES-256-GCM) y la base no es accesible desde afuera; cifrar campo por campo obliga a cambiar el ingreso por cédula, la búsqueda de custodios por teléfono en Telegram/WhatsApp, la validación de cédulas únicas y los buscadores de la app. Queda documentado en `docs/SEGURIDAD.md` para decidirlo con el dueño.

## 1.9.88 · 26 de noviembre de 2026 (Claude) — incluida en la 1.9.89 — Paradas con ubicación y llegada al origen

**Por qué (pedido del dueño con captura del editor de paradas):** «La hora de una parada no debería colocarse porque el camión puede llegar a otra hora por tráfico; más bien colocaría algo para poner la ubicación donde se hará la parada» y «el reporte de en punto de salida debería decir que el custodio acaba de llegar al origen y está esperando por la carga».

**Qué se hizo:** `parEditor`: cada parada tiene nombre, **ubicación** (`data-parc`: enlace de Maps/WhatsApp o lat, lng, leído con `parseCoords`; si es un punto guardado, `parCoords`) y minutos permitidos; sin hora. Aviso bajo cada parada: «Ubicación lista · el GPS marca la llegada y la salida solo» o «Sin ubicación: el custodio la marca con «Registrar parada»». Al guardar, `paradasP[i].coords = parseCoords(ub) || parCoords(n)` (lo usa `gps_paradas_aplicar`). `crep_espera($r, $s)`: título «Llegó al punto de salida y espera la carga» y detalle «El custodio X llegó al punto de salida en ORIGEN (lugar) y está esperando que carguen el camión» en el correo (`novTipo`/`novDet`), el asunto, la tarjeta de Telegram de la sala (`tgs_tg_html`) y el link público (API `seguimiento`); en la app, `esperaTxt` para el Telegram que arma la app. El tipo de evento no cambia de nombre (filtros, estadísticas y el estado «en cargue» siguen igual). Prueba `v1988_paradas_espera.js` (9).

## 1.9.87 · 26 de noviembre de 2026 (Claude) — Auditoría de seguridad (método «buscar → explotar → confirmar»)

**Por qué:** el dueño compartió 8 videos de seguridad para apps hechas con IA (claves fuera del código, RLS, límites, cabeceras, CORS, errores, subida de archivos, webhooks, dependencias, la herramienta «Security Audit» de Cloudflare) y pidió «implementa lo que sea necesario para que mi sistema sea más seguro».

**Revisión punto por punto (ya cumplido):** claves en `config.local.php` y ninguna en el historial de Git (revisado con patrones de Telegram, Resend, Brevo, Mercado Pago, AWS); sin contraseñas guardadas (códigos de un solo uso con hash, 2FA de coordinador); `limite()` con `aviso_ataque` a los coordinadores; permisos por documento y por foto; CSP sin inline, HSTS, X-Frame-Options, nosniff, redirección a HTTPS; CORS con credenciales solo para el origen propio; `display_errors` apagado; subida con tipo por contenido, tamaño y recompresión; webhooks de Telegram (secret_token) y Mercado Pago (firma); Leaflet local con SRI; SQL parametrizado; respaldos cifrados (AES-256-GCM).

**Auditoría hecha:** sondeo de las 140 rutas (`case` de `api/index.php` y `api/extra.php`) sin sesión y con custodio, visitante, cliente y operador; sincronización con un servicio ajeno (lectura y escritura) y subida de rol por el perfil. **Hallazgos:** `primer_admin` respondía el id del primer coordinador a cualquier usuario con sesión; `telegram_estado` daba el usuario del bot y la cantidad de contactos a visitantes y clientes (y forzaba un `getUpdates`). Ambos ahora solo para `admin`/`operador`. Lo demás resistió (403, sin datos ajenos, el campo `rol` del perfil se descarta).

**Además:** `foto_subir` quita siempre EXIF/XMP/tEXt (antes solo si la foto pesaba más de 100 KB y la recompresión ahorraba un 5 %), aplicando antes la orientación EXIF; `herramientas/buscar_secretos.py` (patrones + entropía para no confundir ejemplos de prueba) y `empaquetar.py` se niega si encuentra algo. Prueba `v1987_seguridad.js` (9).

**No se hizo (y por qué):** cifrar cédulas y teléfonos dentro de la base de datos: los respaldos ya van cifrados y el acceso a la base está cerrado; cifrar campo por campo rompería los buscadores por cédula y teléfono. Queda como propuesta para hablar con el dueño.

**También (pedido con captura):** «Esos reportes enviados deben desaparecer cuando el servicio termina en el panel de custodios y de choferes». `vEscolta0` ya ocultaba los de servicios entregados, pero solo si el servicio seguía cargado; al terminar, el servicio sale de la lista del custodio, `srvById` no lo encuentra y el reporte seguía visible. Ahora solo se muestran los de servicios activos (`sv && sv.estado !== 'entregado'`). Prueba `v1987_reportes_enviados.js` (4).

## 1.9.86 · 25 de noviembre de 2026 (Claude) — Fotos en el PDF nuevo, fotos con sello, «Enviar reporte»

**Por qué (pedido del dueño con captura del formulario de entrega, después de recibir la 1.9.85):** «el botón debe decir enviar reporte cuando es nuevo y guardar reporte cuando lo edito; las fotos que envían los custodios y la sala no salen en el reporte; esa foto debe tener ubicación, hora, fecha como antes; la foto de entrega tampoco aparece». Diagnóstico: (a) `pdfNuevoHtml`/`pdfVariante` (diseños A–E) solo ponían la firma y la foto de la entrega; el PDF clásico sí listaba las fotos de cada reporte. (b) `assets.upload` guarda la foto en la caché del teléfono (`BLOB+id`) sin el sello que pone el servidor (`foto_sello`) y el service worker la sirve primero desde esa caché: quien la subió la veía sin lugar, hora ni quién. (c) El correo adjuntaba los blobs del teléfono (sin sello). Hecho: `fotosPdfSec(R, excl)` («FOTOS DE LOS REPORTES (n)», hasta 24, con fecha · lugar · quién; sin repetir la firma ni la foto de la entrega del cumplido) dentro del `pie` de `pdfNuevoHtml` (los 5 diseños); `rcc-offline.js` borra `BLOB+id` de la caché cuando `foto_subir` responde bien; `crep_armar` adjunta las fotos guardadas en el servidor si existen; botón «Enviar reporte» / «Guardar reporte» (`u.editId`). Pruebas `v1985_fotos_pdf.js` (6) y `v1985_telegram_fotos.php` (5). **Por confirmar con el dueño:** si las fotos no se ven dentro del correo, saber qué proveedor usa (con Brevo las imágenes se cargan desde el servidor y el programa de correo puede pedir «mostrar imágenes»).

**Pendiente:** botón de paradas en el bot de Telegram del custodio.

## 1.9.85 · 25 de noviembre de 2026 (Claude) — Formulario de paradas directo y botones con nombre concreto

**Por qué (pedido del dueño con capturas):** al abrir el formulario desde el botón de paradas no hace falta «Ubicación actual» (ni estado ni tipo de evento); el botón debe decir «Registrar parada» y, al reanudar, algo como «Reanudar»; nombres de botones más concretos («Editar reporte», «Duplicar», «Descargar PDF»…), teniendo en cuenta el panel de custodios y choferes.

**Qué se hizo:** `ubiForm`: con `u.paradaModo` el bloque se llama «Parada» y empieza con `paradaSelHtml` (#u_parm); se ocultan #u_ub, #u_est y #u_tipo (los llena `paradaElegir`); #u_ub solo para `llego|-1` («Nombre o lugar de la parada»). `paradaBtnTxt(s)` («🅿 Registrar parada» / «▶ Reanudar marcha» según `paradaProx`) en los dos botones; `paradaAccionTxt(u)` en el título y el botón de enviar. Renombrados: «Ingresar reporte» → «Nuevo reporte», «Editar» → «Editar servicio», «Duplicar» → «Duplicar servicio», «Informe PDF» → «Descargar informe», «Cumplido PDF» → «Descargar cumplido» (2), «Verificar precinto (cámara)» → «Escanear precinto». Las pruebas usan selectores, no textos. Prueba `v1985_paradas_form.js` (10).

**Después, dos pedidos más:** (1) «¿la firma del entregado y la foto no se envían por Telegram? ¿las fotos de los reportes tampoco?». Reproducido con Telegram simulado: las fotos del reporte sí salen (`tg_enviar` con los adjuntos del correo), pero la firma nunca (en el correo va dentro del mensaje, no como adjunto). `crep_armar` devuelve `tgAdjuntos` = adjuntos + firma (`firma.png`); `tgs_correo_args`, la cola de la app (`api/index.php`, plantilla) y `correo_procesar_cola` lo usan para Telegram; `telegram_reenviar` acepta `firma` y la app la manda; hasta 7 imágenes. Prueba `v1985_telegram_fotos.php` (4). (2) «El botón de descargar cumplido en el correo aparece para imprimir»: el PDF sí se bajaba, pero la página `?imprimir=` dibujaba el documento detrás (se veía como la vista de impresión, y mal en el celular). Ahora `impDescargaHtml`: tarjeta «Cumplido de entrega · Guía …», estado «Descargando el PDF…» → «Listo: se descargó …», «Descargar de nuevo» y «Ver el seguimiento»; el documento se arma oculto (iframe de `rcc-pdf.js`). `v1983_descargas.js` actualizada (17).

## 1.9.84 · 25 de noviembre de 2026 (Claude) — Paradas con un solo botón, reenvío y firma en el correo, «Reportó» siempre

**Por qué (pedido del dueño con capturas):** los botones de parada se veían mal en el celular y eran confusos («debería haber un solo botón que diga paradas y al abrir el formulario salgan las paradas programadas»); en el correo de entrega la firma tenía otro tamaño que el botón; no veía al operador o coordinador que reportó ni a los operadores a cargo; «reenvío» y «novedad» debían ser del mismo color sin la barra blanca detrás.

**Diagnóstico:** (1) el botón llevaba el texto completo («Llegó a la parada 1 · Templo Histotico») y se cortaba en el celular. (2) La firma tenía `max-width:220px` y el botón el ancho completo. (3) `crep_fuente` ocultaba «Reportó: X» si X ya salía en «GPS de Custodio X» (el caso del dueño, que es coordinador y custodio de prueba). (4) Al aprobar por Telegram, `aprobadoNombre` es «Nombre (Telegram)» y `crep_sala_nombres` lo contaba como otra persona. (5) `ct_card(ct_reenvio)` + `ct_card(ct_novedad, '', '0')`: dos tarjetas blancas. (6) Además: «precintos sin precintos» en el cumplido, y `pub_img` respondía con `Cross-Origin-Resource-Policy: same-origin` (la firma no se veía en un correo abierto en el navegador; Gmail no se afecta porque usa su proxy).

**Qué se hizo:** `app/rastreo.html`: `tieneParadas`, `paradaOpciones`, `paradaElegir`, `abrirParadas`; `paradaSelHtml` con `u.paradaModo` muestra `#u_parm` («¿Qué parada marca?»); botón «🅿 Paradas» (`data-spar`/`data-epar` = id del servicio) junto a «Ver en el mapa». `correo_plantillas.php`: `ct_novedad($M, true)` lleva el reenvío dentro; `ct_bloque_color`, `ct_fila` (sin tarjeta blanca); firma y foto `max-width:100%`; «Reportó» siempre; `crep_sala_nombres` une «(Telegram)» con el rol; «sin precinto». `api/index.php`: `pub_img` con CORP cross-origin. Pruebas `v1984_paradas_boton.js` (10) y `v1984_correo.php` (9); `v1983_paradas.js` actualizada. En el panel del custodio «Paradas» va después de «Registrar entrega» (la prueba 1.9.55 exige navegar, reporte y entrega primero); en el detalle «Ver en el mapa» y «Paradas» comparten fila y «Aviso de vía» queda a todo el ancho (`v1938_ui.js` actualizada).

**Pendiente:** botón de paradas en el bot de Telegram del custodio.

## 1.9.83 · 25 de noviembre de 2026 (Claude) — Paradas a mano, correo de salida, fotos en «Por aprobar», precintos

**Por qué:** el dueño preguntó cómo registrar que el chofer está en su 1.ª, 2.ª parada (sus paradas «Templo Histotico» y «La Parada» no tienen coordenadas: «no se marca con el GPS»); avisó que con «En el punto de salida, esperando la carga» le llegó el correo de que la carga salió; que al aprobar un reporte del custodio con foto la foto no sale; y que los precintos del panel de custodios se ven distintos a los de En Ruta. Después: «en los reportes siguen sin aparecer el operador o coordinador que reportó; lo mismo en los descargables, PDF o cumplidos deben mostrar qué operadores estuvieron a cargo».

**Diagnóstico:** (1) las paradas solo se marcaban con el GPS (`gps_paradas_aplicar`, 300 m de la coordenada). (2) `crep_armar` trataba el primer reporte del servicio como inicio (`$nH <= 1`) aunque fuera «esperando la carga» (estado cargue). (3) `rcc-offline.js` sube las fotos primero, pero si una falla por error temporal (señal débil) igual enviaba el reporte: la sala lo recibía con el id de una foto que todavía no estaba en el servidor. (5) el reporte aprobado del custodio se guarda con `porNombre: "Custodio"` (su nombre va en `escoltaNombre` y el operador en `aprobadoNombre`): `crep_fuente` y `porQ` mostraban «Reportó: Custodio» / «Sala · Custodio» y nunca quién aprobó; ningún documento listaba a la sala. (4) `.ecard .eprec` ponía los precintos en columnas lado a lado con la etiqueta arriba; `.dh2 .dprec` (En Ruta) uno debajo del otro con la etiqueta a la izquierda.

**Qué se hizo:** `app/rastreo.html`: `paradaAccion/paradaSugerida/paradaProx/paradaSelHtml/repParada`; el formulario del reporte pregunta «¿A qué parada llegaron?» / «¿De qué parada salen?» (sugiere la siguiente; «Otra parada (no programada)»; «No marcar»); el reporte lleva `parada {i,a,n}`; `extraServicio` anota `paradasEst[i]` (llego/salio, por/porS, manual) y aprende `paradasP[i].coords`; las paradas extra se agregan con `extra:true`; convoy por nombre; `aprobar` copia `parada`. Botones `data-epar` (panel del custodio/chofer) y `data-spar` (detalle, sala). `correo_reporte.php`: `crep_antes_salida($r)`. `rcc-offline.js`: las fotos que no subieron quedan en `pend`; los cambios que las usan (y los posteriores del mismo documento) esperan a la próxima sincronización. CSS 1.9.83 para `.ecard .eprec` (≥601 px). Quién reportó: `crep_fuente`, `crep_quien`, `quienTxt` y `porQ` usan `escoltaNombre` y agregan «Aprobó: …»; `crep_sala_nombres($hist)` / `salaNombres(R)` (porNombre de los reportes de la sala + aprobadoNombre, sin repetir ni genéricos) y el bloque «SALA DE CONTROL A CARGO» en los 6 correos (`ct_sala` dentro de `ct_fotos`, y en el clásico), en `pdfNuevoHtml` (A–E, vía `pie`) y en `informeHtml`/`cumplidoHtml` (`salaPdfSec`). Equipo del servicio (pedido con foto del correo en el iPhone): `crep_personas_contacto` ya no pone el teléfono en `extra` (solo «sin teléfono registrado» si no tiene ningún canal) y el clásico quita la línea del número; el botón verde se veía como una burbuja cuadrada porque el `wa-*.png` de la 1.6.35 era una burbuja y los programas de correo (y el proxy de imágenes de Gmail) lo guardan por su dirección: `correo_transporte` agrega `?v=RCC_VERSION` a `icons/correo/*.png` después del modo oscuro. Después el dueño pidió: el operador o coordinador que reporta también en el link público, y que «todos absolutamente todos los botones que contengan un descargable solo descarguen el documento sin mandarlos a imprimir». Causa: `pdfGuardar` usaba la descarga de la app instalada (`window.claude.use('downloads')`) y en el navegador caía al `fallback` (imprimir); el link público y el enlace del correo abrían `seguimiento.html?imprimir=…` con `window.print()`; Analítica tenía «Imprimir informe»; la factura de licencias «Imprimir / Guardar PDF». Hecho: `pdfDescargarBlob` (Blob + `<a download>`) y `pdfGuardar` sin imprimir; el generador (`pdfSvgImgs`…`pdfDescargarBlob`, marcas `@@PDF-INI@@/@@PDF-FIN@@`) se copia al compilar a `servidor/rcc-pdf.js` y `licencias/rcc-pdf.js` (`window.rccPdf`); `seguimiento.js`: `segPdf(tipo, btn)`, botones `data-pdf`, la vista `?imprimir=` descarga sola; Analítica «Descargar informe de cumplimiento de ruta (PDF)»; factura «Descargar PDF» con el generador incrustado con nonce. Link: API `quien` (`crep_quien_corto`) y `salaCargo`; `salaCargo(d)` en clásico, A–C (en ruta y entregado) y en su PDF. Código de barras (pedido con foto: «mucho espacio a los lados»): estirar las barras hechas con celdas (`width` en %) las redondea a píxeles enteros y el código deja de leerse (comprobado con zbar: ninguna captura se leía). Ahora `crep_barras_png` (GD, 4 px por módulo, 10 módulos de zona de silencio), `crep_barras_url` (firma `correo_foto_firma('barras:'.$txt)`), ruta pública `api/index.php?r=barras&c=&f=` (404 sin firma) y `crep_barras_img` (width 100%, máx. 460 px) en `ct_barras`; `correo_incrustar` la incrusta (cid). En PC la columna del código en A/B tiene 44 %. Leído con zbar en 390/360 px (DPR 2–3) y en PC en los diseños A–D. Pruebas `v1983_paradas.js` (13), `v1983_correo_salida.php` (14) y `v1983_descargas.js` (17); `v1973_correo_plantillas` y `v1974_documentos` aceptan el código como imagen.

**Pendiente:** botones de parada en el bot de Telegram del custodio; si una foto es rechazada definitivamente (tamaño, plan) el reporte sale sin ella y el custodio ve el aviso de «fallido».

## 1.9.82 · 25 de noviembre de 2026 (Claude) — Fotos en los correos, firma, quién reportó, «solo el logo» y link en 2 columnas

**Por qué:** el dueño preguntó si las fotos del custodio o la sala salen en los diseños nuevos y avisó que las fotos nunca llegaron (Telegram, app del custodio y chofer, panel del operador); preguntó si sale el nombre del operador; pidió respetar «solo el logo»; y propuso unir las columnas del link público.

**Diagnóstico:** (1) la app arma los adjuntos bajando cada foto; si no puede, manda la lista vacía y `crep_armar` no buscaba las fotos guardadas (`!isset($o['att'])`): el correo salía sin fotos. (2) Los diseños nuevos solo decían «📎 N fotos adjuntas»; no las mostraban. (3) La firma y la foto del cumplido solo salían si estaban en `pubImgs` y el servicio tenía enlace público. (4) Los diseños nuevos no mostraban quién reportó. (5) Los correos de reporte, los PDF nuevos y el link público ignoraban «solo el logo».

**Qué se hizo:** `correo_foto_url/correo_foto_firma` (enlace firmado con la clave maestra) y `pub_img&id=&f=` en `api/index.php`; `correo_incrustar` incrusta esas fotos (cid) y Resend las manda en línea (`content_id`). `crep_armar` adjunta las fotos guardadas si la lista viene vacía; galería `crep_galeria` en clásico y A–E; cumplido con firma y foto siempre (sin repetir la foto de la entrega en la galería). `crep_fuente` agrega «Reportó: nombre». `ct_nom($M)`, `pdfNuevoHtml` (y el Ejecutivo ahora con logo) y `seguimiento.js` respetan «solo el logo». Link público: dos columnas como máximo; `nUni()` une etapas del viaje, reportes y «¿Dudas?» (en ruta) o novedades, calificación y «¿Dudas?» (entregado) en una sola tarjeta. Pruebas: `v1982_fotos_correo.php` (11); `v1981_pdf_disenos.js` (9) con «solo el logo»; `v1973_seguimiento.php` actualizada a 2 columnas.

**Pendiente:** con Brevo las fotos se cargan desde el servidor (Brevo no admite imágenes incrustadas); el programa de correo puede pedir «mostrar imágenes». Probar con un reporte real con foto desde Telegram y desde la app.

## 1.9.81 · 25 de noviembre de 2026 (Claude) — Diseños del PDF realmente distintos

**Por qué:** el dueño vio que en el PDF los diseños Compacto, Ejecutivo y Minimalista eran iguales, y Línea de tiempo y Tarjetas también.

**Diagnóstico:** `pdfNuevoHtml` usaba la misma composición para A–E; solo cambiaban la cabecera (oscura en B, banda de color en D, línea en E) y algunos bordes. Los correos sí eran distintos (se comprobó con los 10 ejemplos).

**Qué se hizo:** `pdfVariante(V, partes)` en `app/rastreo.html`: B · Línea de tiempo (tira de datos oscura, mapa, recorrido vertical con puntos de color, quién recibió con firma y foto), C · Ejecutivo (título centrado con doble raya, resumen redactado, 4 cifras grandes, datos en tabla, novedades relevantes, líneas de firma; el cumplido es una constancia formal), D · Tarjetas (datos en tarjetas de 3 columnas, entrega destacada, equipo y reportes en cuadrícula), E · Minimalista (sin fondos ni recuadros, datos y reportes en líneas). A queda igual. Textos nuevos traducidos (es/en/pt). Prueba `pruebas/v1981_pdf_disenos.js` (8).

**Íconos de los correos (pedido del dueño con fotos de la pantalla):** el «!» y la «i» del aviso no quedaban centrados y el círculo claro casi no se veía. Todos los círculos de los correos (ícono del aviso en la app y en el panel de licencias, iniciales del equipo, check del cumplido A, número del paso en B y en el clásico) pasan de un `div` con `line-height` a una celda de tabla con `valign=middle` y `line-height:1`, que se centra igual en Gmail, Outlook y Apple Mail. El ícono del aviso ahora es un círculo sólido del color del tono con el símbolo en blanco. Prueba en `v1980_correos_editables.php`.

**Pendiente:** el texto redactado del diseño Ejecutivo se traduce por partes (la app traduce cada texto por separado); en inglés y portugués la frase puede quedar menos natural.

## 1.9.80 · 25 de noviembre de 2026 (Claude) — Todos los correos editables

**Por qué:** el dueño preguntó qué correos envía el sistema y pidió que todos se puedan editar: textos, activar/desactivar, copias y destinatarios, y diseño y color.

**Qué se hizo:**
- `servidor/lib/correos_editables.php` (nuevo): catálogo de 24 correos con grupo, a quién le llega, si se puede apagar o copiar, variables y textos originales es/en/pt (sacados de `av_t` y `cod_motivo`, una sola fuente); `ce_txt`, `ce_activo`, `ce_copias`, `ce_enviar`, `ce_html`, `ce_vista`, `ce_dis`, `ce_color`, `ce_empresa`.
- Envíos conectados: inicio de sesión, equipo nuevo, coordinador desde equipo nuevo, alerta de ataque, avisos críticos (`av_enviar` con `$clave` y `$vars`), botón de pánico, 13 códigos (`cod_correo` en `mensajeria.php` y `tg_mas.php`), respaldo (idioma del primer coordinador; si está apagado lo dice), prueba del correo de salida, reportes y cumplidos (asunto editable en `crep_armar`; apagado y copias en la cola, con las copias calculadas en el servidor).
- `correo_plantilla`: diseños Tarjetas, Franja de color y Minimalista y color de acento propio.
- API `correos_catalogo`, `correos_vista`, `correos_prueba` (solo coordinador) en `api/extra.php`.
- App: pantalla «Correos del sistema» (menú Sistema y buscador de Administración; enlace desde «Diseño de correos y documentos»): grupos en acordeón, interruptor, copias, idioma, campos con el original en gris, variables que se insertan con un toque, vista previa (Celular/PC, Claro/Oscuro) con el borrador y envío de prueba, guardar/descartar.
- Panel de licencias: `lic_ce_cat` (9 correos), `lic_ce`, `lic_ce_on`, `lic_ce_cc`, `lic_mail_ce`, `lic_ce_vista`; módulo «Correos» (Comunicación) con formulario por correo e idioma, restaurar, vista previa en página propia (CSP sin scripts) y diseño/color; `lic_correo_html` con los 3 diseños.
- i18n: unos 70 textos nuevos en es/en/pt; los textos del catálogo que ya están en inglés o portugués van a `herramientas/i18n_ignorar.txt`.
- Pedido del dueño (captura de Gmail): los números del código no quedaban centrados en cada casilla y no se podía copiar. Ahora cada dígito es su propia celda de tabla con `valign=middle` y `line-height:1` (centrado en cualquier programa de correo) y debajo va el código completo en una sola línea («Para copiarlo, mantenga presionado el código», `user-select:all`), en la app y en el panel de licencias.
- Pruebas: `v1980_correos_editables.php` (17), `v1980_correos_ui.js` (15), `v1980_lic_correos.sh` (13); `v1977` y `v1979` actualizadas a las celdas nuevas.

**Problemas encontrados:** `config/general.correos` ya existía (lista de correos de destino); los textos se guardan en `correosTx`. Al escribir en «Copias» el valor quedaba como texto y el redibujado fallaba (`join` de un texto): corregido. Un clic mientras se escribe no redibujaba (la app espera a que termine de teclear): las acciones de esta pantalla redibujan al momento. En la prueba del panel, guardar sin la casilla «Enviar este correo» lo apaga (es lo esperado; se ajustó la prueba).

**Pendiente:** los correos de difusión se escriben en cada mensaje (solo diseño). El contacto con el proveedor y «Pago reportado» que salen de la instalación del cliente van al proveedor y no se editan desde la empresa (se editan en el panel de licencias). Probar en un correo real.

## 1.9.79 · 25 de noviembre de 2026 (Claude) — Todas las notificaciones con el diseño nuevo

**Por qué:** el dueño mandó capturas de correos de notificación (inicio de sesión, código de acceso, error del sistema, «Se actualizó el sistema 1.9.78») con el diseño viejo.

**Diagnóstico:** los de inicio de sesión, código y error eran de la 1.9.76 (antes de instalar la 1.9.77; el texto «Use este código para terminar de ingresar. Vence en…» ya no existe). El de «Se actualizó el sistema 1.9.78» lo envió la petición que instaló la actualización, que todavía corría el código de la versión anterior (funciones ya cargadas en memoria). El error `array_map(): Argument #2 must be of type array, string given` del 24-nov 21:44 es el del «Enviar correo de prueba» corregido en 1.9.75.

**Qué se hizo:**
- `servidor/lib/avisos.php`: `av_version_disco()`; si el aviso es `actualizacion` y la versión en disco ≠ `RCC_VERSION`, se guarda en el ajuste `av_crit_pend`; `aviso_critico_pendiente()` lo envía desde `sync` (coordinador) con el código nuevo, conservando IP y hora originales.
- `servidor/api/index.php`: respaldo del formulario de contacto con `correo_plantilla` (datos en tarjetas, mensaje aparte). `servidor/lib/licencia.php`: «Pago reportado» con `correo_plantilla` (tono ok).
- Panel de licencias: `lic_correo_html` reescrita con el diseño del sistema (`$o`: tono, etiqueta, filas, codigo, vence); código para ingresar dígito por dígito con fecha e IP y aviso; ingreso con tono alerta y equipo; avisos con tono por evento (mora rojo, pago verde); contacto con tarjetas; prueba en verde. `lic_mail` aplica `correo_modo_oscuro` (`licencias/lic_oscuro.php`, copia exacta de `servidor/lib/correo_oscuro.php`; la prueba verifica que sean iguales).
- i18n: 7 textos nuevos del panel de licencias en es/en/pt.
- Prueba `pruebas/v1979_correos_notif.php` (10).

**Pendiente:** el aviso de la actualización a 1.9.79 todavía lo envía la 1.9.78 (ya con diseño nuevo); la mejora aplica desde la siguiente actualización. Gmail en Android aplica su propio modo oscuro.

## 1.9.78 · 25 de noviembre de 2026 (Claude) — Modo claro y oscuro en todos los diseños

**Por qué:** el dueño pidió que todos los diseños (los nuevos y los anteriores) se vean bien en modo claro y en modo oscuro.

**Qué se hizo:**
- `servidor/lib/correo_oscuro.php` (nuevo): `correo_modo_oscuro($html)` recorre los estilos en línea del correo y genera clases `dkbN` (fondo), `dktN` (texto) y `dkdN` (borde) con su color oscuro dentro de `@media (prefers-color-scheme:dark)`; cambia `color-scheme` a «light dark». Decide por luminosidad: blanco → #16202b, gris muy claro → #0b1016/#1f2a37, tintes → el mismo tono oscuro; texto oscuro → claro del mismo tono. No toca fondos medios u oscuros (botones, franjas, pie) ni su texto, ni el fondo de las imágenes (firma). `.bw` = código de barras siempre blanco, `img.lg` = logo con fondo blanco, iconos `-k.png` invertidos. Idempotente.
- Se aplica en `correo_transporte` (todo correo que sale) y en el ejemplo del panel (`docs_ejemplo_correo`).
- Clase `bw` en el código de barras (`ct_barras` y clásico) y `lg` en los logos (`ct_logo`, clásico, `correo_cabecera`).
- Link público: el clásico tiene reglas `@media (prefers-color-scheme:dark)` en `seguimiento.css`; A y B ponen `body.n-oscuro` según `matchMedia` (recarga si cambia el tema) y usan `NCD` (colores de nivel oscuros); C siempre oscuro. `?ejemplo=clasico` ahora también funciona. Etapas y contadores ajustados en oscuro.
- Panel «Diseño de correos y documentos»: en «Ver ejemplo» del correo, botones Claro/Oscuro (`docsTema`, `docsTemaHtml`); en PDF, nota «Los PDF se imprimen en papel: siempre van en claro.».
- Pruebas: `pruebas/v1978_modo_oscuro.php` (11: 12 correos con reglas, contraste mínimo ≥ 4.5, barras, firma, botones, iconos, códigos del sistema) y `pruebas/v1978_modo_oscuro.js` (33: link clásico/A/B/C en claro y oscuro, contraste ≥ 7, barras sobre blanco, panel Claro/Oscuro).
- i18n: 2 textos nuevos en es/en/pt.

**Problemas encontrados:** el fondo de página #eef1f5 (gris azulado) se trataba como tinte de color: se subió el umbral de saturación para tratarlo como neutro. Las casillas del código tenían borde oscuro que desaparecía en oscuro: los bordes oscuros neutros pasan a gris claro. El texto oscuro sobre botones de color medio (naranja) se aclaraba: ahora un elemento con fondo propio conserva su texto.

**Pendiente:** Gmail (app de Android) no aplica `prefers-color-scheme`; hace su propia inversión parcial. Los PDF siguen en claro a propósito (papel). Revisar en un iPhone real (Apple Mail) y en Outlook.

## 1.9.77 · 25 de noviembre de 2026 (Claude) — Correos del sistema según el motivo, diseños D/E y acordeón

**Por qué:** el dueño pidió que cada código diga para qué es (al actualizar: «código para actualizar») y mejorar el diseño de los correos del sistema; después pidió 2 diseños más por documento y cada apartado del panel en acordeón o ventana.

**Qué se hizo:**
- `lib/correo.php`: `correo_plantilla()` rediseñada (franja de la marca, ícono + etiqueta + título por tono, datos en 2 columnas apilables, pie oscuro, `color-scheme: light only`; parámetro nuevo `$etiqueta`). `cod_motivo($motivo, $idioma)` con 13 motivos en es/en/pt y tono (alerta en los que borran o reemplazan datos); `correo_codigo_html()` con el código dígito por dígito, «Vence en 10 minutos», acción/usuario/fecha/equipo/IP y aviso «Si usted no lo pidió…».
- `lib/mensajeria.php`: `dos_enviar(..., $motivo)` arma correo, SMS y Telegram según el motivo; `confirmar_accion($u, $in, $motivo)`. Motivos en `api/index.php` (contacto, restablecer, borrar_fotos, restaurar_archivos, restaurar, actualizar, deshacer) y `api/extra.php` (dos_pasos, metodo, suprimir); `tg_mas.php` usa el diseño del código para vincular Telegram.
- `lib/avisos.php`: `av_enviar(..., $etiqueta)`; aviso crítico con el evento como título y `av_critico_texto()` que explica qué pasó; etiquetas «SEGURIDAD DE SU CUENTA» y «ALERTA DE SEGURIDAD».
- Diseños nuevos: correos `crep_tpl_D` (Tarjetas) y `crep_tpl_E` (Minimalista) para novedad y cumplido; PDF D (cabecera del color de la marca, indicadores teñidos) y E (sin recuadros); link público B (mapa grande arriba, clase `n-mgr`) y C (oscuro, `body.n-oscuro`); `?ejemplo=B|C`.
- Panel: opciones Clásico/A–E (link público Clásico/A–C), miniaturas nuevas, acordeón (`st.docsAb`, uno abierto a la vez, el diseño elegido visible en la cabecera).

**Problemas encontrados:** la primera suite dio 2665/2819: los scripts que preparan el servidor de pruebas (`pruebas/preparar_servidor_local.sh` y `preparar_servidor_pruebas.sh`) parchean `dos_enviar` buscando su firma exacta, y al agregar `$motivo` el parche no se aplicaba y ningún usuario de prueba podía ingresar; ahora buscan la firma con una expresión regular. Además, la clase `.n-big` de B chocaba con la del título del hero (se renombró a `n-mgr`); en el modo oscuro «Llamar» y «Enviar calificación» quedaban invisibles (se aclararon).

**Pruebas:** `v1977_correos_sistema.php` (12); `v1973/v1974_documentos_ui` actualizadas al acordeón y a 6 opciones.

## 1.9.76 · 25 de noviembre de 2026 (Claude) — Revisión completa de diseño (móvil, tableta, laptop y PC)

**Por qué:** el dueño pidió repasar absolutamente todo lo de diseño en móvil, tableta, PC y laptop.

**Cómo se revisó:** un recorrido automático con Playwright (en el scratchpad, `aud/audit*.js`) renderiza con datos de ejemplo las 35 vistas del coordinador, 7 del operador, la del custodio y la del chofer, más modales y menú, en 375, 768, 1024, 1366 y 1920 px (280 combinaciones). Mide desborde horizontal, elementos fuera de la pantalla, texto recortado sin «…», botones de menos de 30 px en el celular y errores de JavaScript; además se revisaron a ojo las capturas de las pantallas principales, los formularios (nuevo servicio, reporte, entrega, editar), el ingreso y el link público.

**Encontrado y corregido (`app/rastreo.html`):** aviso de reportes atrasados con botones que cortaban «Reportar ADV-…» por ambos lados (ahora una columna con texto que se ajusta); en ≤420 px la marca quedaba en un punto (ahora el nombre en 11,5 px y sin lema); fecha de la barra en dos renglones (fecha corta en ≤480 px); toques pequeños (filtros de estado 22 px, selectores 30 px, botones pequeños 26–28 px, capas del mapa, colores de Personalización: mínimo 34–40 px en el celular); etiqueta «✓ ENTREGADO» encima del nombre del cliente; tarjeta de entregados del custodio apretada (cuadrícula nueva con reglas más específicas que las de 700 px); `abr()` vacío dejaba rutas «→» sin ciudades en 12 lugares (`rutaAb` y llegadas esperadas); tabla «Servicios en ruta · avance» cortada en 1366 (la ruta usa el nombre corto de la ciudad); botones de capas tapaban el crédito de Leaflet; «→ ~—» cuando no hay hora estimada.

**Problema propio detectado antes de entregar:** la regla que oculta la fecha corta quedó dentro del bloque del celular, así que en tableta y PC la fecha salía dos veces («…de 2026mar, 24 nov.»); se movió afuera y se subió la prioridad de la del celular. Se agregó `pruebas/v1976_diseno.js` (16) para que no vuelva a pasar.

**Resultado:** 280/280 sin desbordes, recortes ni errores. Quedan solo toques algo pequeños en botones de tablas (PDF/Editar/Eliminar en listas, ✕ de sugerencias) y el panel de licencias no se pudo revisar aquí (requiere su propia instalación).

## 1.9.75 · 25 de noviembre de 2026 (Claude) — Pedidos del dueño sobre la 1.9.74

**Por qué:** el dueño probó la 1.9.74 en producción y reportó: (1) «Enviar un correo de prueba» daba error interno; (2) el mapa del link público era una línea recta; (3) llegada estimada vencida (23 nov 4:47 p. m. con el servicio aún en ruta, «99 %») y «En vivo · hace 9 h»; (4) pidió los datos del servicio primero en el link público; (5) el correo B se veía raro (modo oscuro de Gmail en iPhone, «NOVEDAD NORMAL» con «!»); (6) no había botón para guardar la configuración; (7) un selector más visual; (8) «Ver ejemplo» corría los márgenes: pidió ventana emergente.

**Qué se hizo:**
- `api/extra.php` + `lib/docs_ejemplo.php`: `docs_prueba_enviar()` pasa el destinatario en una lista (`enviar_correo` espera un arreglo: TypeError en `array_map`).
- `seguimiento.js`: `rutaVial()` pide la ruta por carretera a OSRM (permitido en la CSP) y reemplaza la línea recta; si OSRM no responde queda la línea entre puntos. «En vivo» solo con posición de menos de 15 min; si no, «Última posición hace …». Orden: estado → su carga → ubicación y mapa → etapas → reportes → contacto.
- `correo_plantillas.php`: `crep_km_falta`, `crep_eta_ts` (con posición: ahora + km que faltan a 50 km/h, nunca antes de lo planificado; sin posición: solo si no está vencida) y `crep_avance` (por km si hay posición). Mismo criterio en la app (`docRuta`).
- Correo B: franja «Reporte en ruta» con ✓ para reportes sin novedad; logo de imagen sobre recuadro blanco en la cabecera oscura; botones de contacto con `background-image` del mismo color (Gmail en modo oscuro no aclara las imágenes de fondo; el ícono blanco quedaba invisible); `color-scheme: light only` en todos los correos.
- Panel: borrador (`st.docsBorr`) hasta **Guardar**/«Descartar», barra fija «Hay cambios sin guardar»; miniaturas SVG por diseño (`docsMini`); «Ver ejemplo» en ventana emergente directamente en `<body>` (`docsModalPintar`, pantalla completa en el celular, Escape y clic afuera cierran; el PDF se escala a tamaño carta). El ejemplo del PDF trae coordenadas para mostrar avance y llegada estimada.

**Problemas encontrados:** el modo oscuro de Gmail en iPhone invierte todos los colores del correo (no respeta `color-scheme`); el ajuste evita lo que se rompía (íconos y logo), pero el correo se verá con colores invertidos en ese modo. El link público en el navegador de pruebas no llega a OSRM (sin red): se verificó el respaldo.

**Pruebas:** `v1974_documentos` (22: correo de prueba con lista, llegada estimada vencida/actual) y `v1974_documentos_ui` / `v1973_documentos_ui` actualizadas a «Guardar» y a la ventana emergente.

## 1.9.74 · 24 de noviembre de 2026 (Claude) — Diseños iguales a la propuesta, pantalla «Diseño de correos y documentos», cumplido con chofer y custodios

**Por qué:** el dueño revisó la 1.9.73 y pidió que todo quedara igual a la propuesta aprobada («no quiero volver a repetir»), que el PDF de trazabilidad GPS tuviera el formato nuevo, que el cumplido llevara los datos del chofer y los custodios después del cliente y antes del mapa (con ese cumplido cobran), que el equipo del servicio fuera en 2 columnas en PC (3 → 2 + 1) con la guía arriba a la derecha, y preguntó dónde se elige el formato (debía estar visible en el panel).

**Qué se hizo:**
- Correos (`servidor/lib/correo_plantillas.php`, `correo_reporte.php`): A novedad rehecho según la propuesta (cabecera con guía a la derecha, pasos con fecha de inicio, % de avance y llegada estimada, ubicación + mapa lado a lado, tabla «Reportes del servicio», pie en pares etiqueta/valor); A cumplido nuevo (`crep_tpl_A_fin`: franja verde, 4 indicadores, mapa con km planificados/recorridos, lugar y recibió, firma/foto/«Descargar cumplido (PDF)», novedades + paradas en 2 columnas). B: sin barra de pasos, ícono en la franja, placa en la línea de ruta, datos con valores en negrita, pie «Etiqueta · valor». C: celdas en 2 columnas también en el celular (hora, ruta, camión, llegada estimada; en el cumplido cliente y camión), «Comentario de la sala», «GUÍA» bajo el código, leyenda del mapa en texto. Equipo en 2 columnas (`ct_equipo`), «sin teléfono registrado», «No armado». Cumplido A/B/C: `ct_equipo_cum` (rol, nombre, documento, vehículo/placa) antes del mapa; en el cumplido nuevo la cédula se muestra aunque `marca.ocultar` esté activo (en novedades sigue oculta; la clásica no cambia). Nuevas claves del modelo: eslogan, fechaDia/Hora, personas, placa, kmPlan, kmReal, kmTxt, pdfCum, iniTxt, etaTxt, avance.
- Datos: `crep_ruta_info` (horas/km del catálogo o estimación), `crep_eta_ts`, `crep_km_real` (servidor); `docRuta`, `kmLinea`, `docEquipo` (app). `rutaPng` deja en `st._rutaKm` los km de la ruta OSRM y del recorrido.
- PDF (app, `pdfNuevoHtml(s,R,tipo,IMG,variante)`): reporte con ruta+estado+indicadores (inicio, avance, reportes, llegada estimada)+equipo a la izquierda y mapa a la derecha, tabla con «reportado por» y leyenda; cumplido con franja, 8 celdas, **tabla de chofer y custodios (documento, vehículo/placa, teléfono)**, mapa + entrega lado a lado, novedades y paradas en 2 columnas, pie con QR. Variantes B (cabecera oscura) y C (sobria). Selección separada `docs.pdfr` / `docs.pdfc` (el `docs.pdf` viejo se respeta y se migra al guardar).
- PDF de trazabilidad GPS (`gpsPdfHtml`): formato nuevo (cabecera con guía y código de barras, ruta, franja con equipo y placa, 5 indicadores, mapa, resumen e historial con colores de gravedad, pie de la empresa).
- Panel: vista propia `documentos` (menú «Diseño de correos y documentos»); 5 documentos, «Ver ejemplo» (iframe con datos de demostración: correos desde el servidor, PDF en la app, link público abre `seguimiento.html?ejemplo=A`), «Enviar un correo de prueba». API: `docs_ejemplo` y `docs_prueba` (solo coordinador) en `api/extra.php`; `lib/docs_ejemplo.php` arma los correos con un servicio de demostración en memoria (`$GLOBALS['CREP_HIST_DEMO']`, `CREP_TPL_FORZADO`); imagen `icons/correo/mapa-ejemplo.png`.
- Link público (`seguimiento.js/.css`, API `seguimiento`): cabecera con logo y ES/EN/PT, llegada estimada y «Salió», % y km faltantes, leyenda con paradas, «Descargar reporte/cumplido (PDF)» (`?imprimir=reporte|cumplido` → `imprimirHtml` y `window.print()`), entregado con quién recibió, lugar, firma y foto (solo las ya publicadas), viaje completo (duración, km planificados y recorridos), resumen por gravedad y encuesta; modo `?ejemplo=A[&fin=1]` sin consultar el servidor. La API agrega `eta`, `avance`, `kmPlan`, `kmReal`, `escoltaArmado`, `pod.lugar/firma/foto`; sigue sin teléfonos ni cédulas del equipo.

**Problemas encontrados:** (1) un comentario `//` añadido en la línea de `$ocultar` se tragó la definición de `$ocTel` (avisos «Undefined variable»): corregido. (2) La propuesta «SeguimientoB» era la vista de entregado del mismo diseño, no una variante: el link público queda Clásico/A. (3) Los textos de los correos siguen solo en español (pendiente desde 1.9.72). (4) La suite completa detectó que la nueva opción «Diseño de correos y documentos» no tenía icono en el menú «Más» (`v1950_menu_mas`, 3002/3003): se agregó `IC.documentos`.

**Pruebas:** nuevas `v1974_documentos.php` (19) y `v1974_documentos_ui.js` (10); `v1973_correo_plantillas` y `v1973_documentos_ui` actualizadas a los diseños nuevos.

**Pendiente:** correos en EN/PT; el cumplido del link público no lleva cédulas (por privacidad: es público); el doble traductor de la página pública; iOS, VPS de staging y bucket de producción (requieren al dueño).

## 1.9.73 · 24 de noviembre de 2026 (Claude) — Diseños nuevos de correos, PDF y link público, con selector en el panel

- **Pedido del dueño:** aprobó las propuestas del lienzo («Propuestas reporte y seguimiento») y pidió programarlas con un selector en la configuración.
- **Configuración:**
  - `config/general · marca.docs` = {nov, cum, pdf, pub}, con valores 'clasico', 'A', 'B' o 'C'.
  - `marca.docsOpc` = {rutas, equipo, tel, paradas}.
  - Tarjeta en Personalización (`docsDisenoHtml`). Por defecto, A.
- **Correos** (`lib/correo_plantillas.php`, nuevo):
  - Plantillas A (Compacto), B (Línea de tiempo) y C (Ejecutivo), para la novedad y para el cumplido.
  - Hechas con tablas y estilos en línea; se apilan en el celular.
  - `crep_armar()` arma un modelo único y elige la plantilla. La clásica sigue igual.
  - `crep_equipo()` acepta ocultar los botones de contacto.
- **Mapa del correo** (`rutaPng` en la app):
  - Ruta planificada punteada en azul, recorrido real en verde y leyenda.
  - Nueva API `servicio_recorrido` con `gps_recorrido_servicio()` en `lib/gps.php`: posiciones de todos los equipos del servicio (asignado, placa, chofer y custodios) entre la salida y la entrega; si no hay GPS, los reportes con coordenadas; hasta 400 puntos.
- **PDF** (`pdfNuevoHtml` en la app):
  - Cumplido y reporte del servicio con logo, datos de la empresa, código de barras, estado por gravedad, cuadrícula de datos, mapa, quién recibió, firma y foto, novedades con color, paradas y equipo.
  - QR de verificación si hay link público.
  - Con PDF en «Clásico» se usa el de siempre.
- **Link público** (`seguimiento.js` y `seguimiento.css`, `nuevoHtml` y `mapaRutas`):
  - Diseño nuevo en una columna en el celular, dos en tablet y tres en el computador.
  - Mapa Leaflet con la ruta planificada (aproximada: salida, paradas y destino) y el recorrido real.
  - Etapas con las paradas, reportes por día con color, datos de la carga con código de barras, contacto con la sala y pie de la empresa.
  - Al entregar, quién recibió y la encuesta de estrellas, que ya existía.
  - La API `seguimiento` suma: tpl, opc, nivel y fuente de cada reporte, plan, recorrido, paradasEst y emp. Sigue sin teléfonos ni cédulas del equipo.
- **Pruebas nuevas:**
  - `v1973_correo_plantillas` (22/22 en SQLite y MariaDB).
  - `v1973_recorrido` (5/5 en SQLite y MariaDB).
  - `v1973_seguimiento` (11/11, con navegador real).
  - `v1973_documentos_ui` (13/13).
  - `v1930_telegram_alertas` y `v1958_correo_unico` ahora eligen «Clásico» de forma explícita, porque prueban ese diseño.
- **Problemas encontrados y corregidos al probar:**
  - En la plantilla A, el chip de la novedad en su propia columna aplastaba la ubicación en el celular; ahora va debajo.
  - La línea de tiempo de B usaba un degradado CSS que muchos correos no muestran; se quitó.
  - El SVG del código de barras no tenía tamaño en el PDF.
  - Las barras de color de la tabla del PDF eran muy anchas.
  - En la página pública, el contenedor de 720 px limitaba la vista de computador, y la tercera columna no se estiraba.
  - **Error de traducción que ya existía:** el traductor de la página pública traduce dos veces («Mercancía» → «Cargo» → «Position», porque «Cargo» también es una palabra en español). Se evitó con «Contenido de la carga». Queda pendiente corregir el traductor para que no vuelva a traducir un texto ya traducido.
- **Suite:** 2955/2955 con MariaDB y S3 reales.
  - La primera corrida dio 2954/2955: el link público nuevo mostraba «1 custodio» en vez de los **nombres** del chofer y de los custodios, que la página clásica sí mostraba.
  - Se recuperaron los nombres con su vehículo. Lo detectó `v1933_dos_custodios`.
- **Pendientes:**
  - Los correos (todas las plantillas, igual que el clásico) salen solo en español.
  - La ruta planificada del link público es aproximada (tramos rectos); la del correo y el PDF sigue las calles (OSRM).

## 1.9.72 · 24 de noviembre de 2026 (Claude) — BAK-05, INF-05, GPS-09 y pedidos del dueño sobre reportes

- **BAK-05 (restauración incompleta):**
  - La restauración (formatos RCCENC2 y anterior) ahora repone **ajustes**, **chats de Telegram** y la **app de códigos (TOTP)** de cada usuario.
  - Antes iban en el respaldo y no se restauraban, y la columna TOTP ni se respaldaba: después de restaurar, los coordinadores perdían app de códigos y passkeys.
  - El estado propio del servidor no vuelve atrás (lista `RESP_AJ_LOCAL`).
  - La restauración del formato anterior ahora deshace la transacción si falla.
  - Archivo: `lib/respaldo.php`. Prueba: `v1972_restaurar_completo` (13/13 en SQLite y MariaDB; con 1.9.71, 3/13).
- **INF-05 (rotación de la clave ante fallos parciales):**
  - Diario `datos/.rotacion.json`. Mientras exista, la web, la API y el cron responden 503 «mantenimiento» (`RccMantenimiento` en `db()`).
  - Un solo punto de confirmación: la transacción de la base con la marca `clave_rot_id`.
  - Escrituras con fsync y renombres repetibles.
  - Nueva orden `php cli/clave_maestra.php recuperar`, que deshace o termina la rotación.
  - Con la clave por variable, se termina sola al arrancar con la nueva.
  - **Hallazgo nuevo corregido:** la rotación no volvía a cifrar los secretos de adentro de los respaldos. Al restaurar un respaldo viejo después de rotar, esos secretos no habrían abierto. Ahora se reescriben (RCCENC2 completo, verificado).
  - `instalado()` ya no confunde mantenimiento con «no instalado».
  - Archivos: `lib/rotar_clave.php`, `lib/config.php`, `lib/db.php`, `api/index.php`, `cli/clave_maestra.php`, `lib/respaldo.php` (lector con clave explícita).
  - Prueba: `v1972_rotacion_fallos` (20/20) corta el proceso de verdad en 3 puntos y con la clave por variable.
- **GPS-09 (paradas con posiciones antiguas):**
  - Marca por servicio `gpspar:<id>` común a todos sus equipos.
  - Se ignoran las posiciones anteriores al inicio de la ruta.
  - La salida tiene que ser posterior a la llegada.
  - Se escribe sobre el servicio releído con bloqueo (`gps_servicio_tx`), y `gpsVivo` también.
  - Las paradas se marcan en `_c` como escritas por el GPS, y la API ya no deja que una app con datos viejos las pise (`paradasEst` en `$RES`).
  - Limpieza de marcas de más de 60 días.
  - Prueba: `v1972_paradas` (15/15 en SQLite y MariaDB, con 13 procesos simultáneos; con 1.9.71, 1/11).
- **Pedidos del dueño:**
  - **Reporte por correo:** tarjetas del chofer y los custodios con solo iconos (llamar, WhatsApp, Telegram), solo los canales que la persona tiene y en una columna. Iconos de WhatsApp y Telegram regenerados con los logos de la app. Prueba: `v1972_correo_equipo` (7/7).
  - **Mapa en reportes manuales:** el enlace «Mapa» sale solo si el reporte tiene coordenadas adjuntas; antes buscaba el texto («La Parada») y llevaba a otro lugar. En el reporte del coordinador u operador la ubicación del GPS ya no se adjunta sola: se toca «Ubicación del GPS» o se escribe. También en el historial del correo.
  - **«Editar» de un reporte no hacía nada** (desde 1.9.18): usaba el mismo `data-redit` que «Editar ruta». Renombrado a `data-rutaedit`.
  - **Mismo tipo de choque en «quitar foto»** del reporte: usaba `data-fdel`, igual que «eliminar servicio». Renombrado a `data-fotodel`.
  - Prueba: `v1972_reporte_ui` (9/9; con 1.9.71, 5/9).
- **Android:** con el entorno nuevo «custodiapp» (con acceso a dl.google.com) se instaló el Android SDK 36 y se compilaron el APK de depuración y el de publicación sin firmar.
  - El APK trae `RccSecreto` y el plugin GPS. Detalle en `evidencias/1.9.72_apk_android.txt`.
  - El primer intento falló porque el script excluía también `plugins/rcc-gps/android`; se corrigió.
  - No hay KVM, así que no hubo emulador.
  - `versionCode` y `versionName` salen 1 y «1.0»: hay que ponerlos antes de publicar (documentado en `APPS-NATIVAS.md`).
- **Suite:** 2877/2877 con MariaDB y S3 reales. La primera corrida dio 2876/2877 por la prueba de 1.9.18 que usaba `data-redit`; se actualizó.
- **Propuestas de diseño** del correo del reporte y de la página pública: lienzo en claude.ai, para elegir antes de implementar.
- **Reels de Instagram:** no se pudieron leer (el host está bloqueado en este entorno y los videos no se pueden ver).
- **Pendiente con motivo:**
  - iOS: necesita una Mac.
  - Staging en el VPS y bucket de producción: necesitan acceso del dueño.
  - Autorizar el despliegue: es decisión del dueño.

## 1.9.71 · 24 de noviembre de 2026 (Claude) — Misión final: auditoría, corrección integral y preparación para producción

- **Informe ejecutivo:** `docs/auditoria/INFORME_FINAL_1.9.71.md`. Plan de despliegue y rollback: `ACTUALIZACION_Y_ROLLBACK_1.9.71.md`. Migraciones: `MIGRACIONES.md`. Respaldos: `docs/RESPALDOS.md` (reescrito).
- **Entorno de pruebas real:**
  - MariaDB 11.8 en Docker.
  - S3 real con firma verificada: moto 5.0.28 con IAM (Docker Hub negó MinIO).
  - Nginx 1.27 con HTTPS (certificado de prueba).
  - Staging Docker completo: app + MariaDB + Nginx.
- **Corregido con evidencia (la prueba falla con el código viejo y pasa con el nuevo):**
  - AUTH-06.
  - GPS-07 y GPS-08.
  - `ajuste_guardar` atómico: el error «UNIQUE constraint failed: ajustes.clave» era la causa del fallo intermitente.
  - Límite de intentos atómico: con 1.9.69 pasaban 40 de 40.
  - Host firmado de S3 con puerto.
  - Logs de Apache sin `k=` ni `?t=`.
- **También corregido:**
  - Dockerfile duplicado unificado.
  - `generar_env.sh` con código de salida 0.
  - Healthcheck en Compose.
  - CORS con los encabezados propios.
  - Índices `auditoria (accion, t)` y `sesiones_revocadas (t)`.
  - `cli/migrar.php`.
  - Texto del instalador.
- **Pruebas nuevas:**
  - `v1971_concurrencia` (10/10).
  - `v1971_s3_real` (8/8).
  - `v1971_migrar` (4/4).
  - `herramientas/prueba_actualizacion_docker.sh` (10/10).
  - La suite repite 5 pruebas de concurrencia contra MariaDB real (`RCC_PRUEBAS_MYSQL`) y la de S3 real (`RCC_S3_PRUEBA`).
- **Ajuste de una prueba vieja:** `v1966_auditoria` pasaba gracias al error GPS-07 (guardaba el odómetro con una hora anterior a la posición del equipo). Ahora usa una hora de medición posterior.
- **Revisión del paquete:** `pruebas/preparar_servidor_mysql.sh` traía como valor predeterminado la clave de la base de pruebas desechable. Ahora la exige como argumento. Se buscaron en los 4 paquetes las claves de S3 y de MariaDB de las pruebas: 0 apariciones. Las huellas están en `docs/auditoria/SHA256SUMS.txt`.
- **Suite final:** 2785/2785, con las pasadas de MariaDB y S3 reales.
- **Pendiente con motivo:**
  - Apps compiladas y probadas en teléfonos (sin Android SDK ni macOS aquí).
  - Validación en el VPS real.
  - Instalador en tres idiomas.
  - Retiro final de `k=`.

## 1.9.70 · 24 de noviembre de 2026 (Claude) — Respaldo de datos por bloques, mapa de flujos y manuales PDF

- **BAK-04: respaldo de datos por bloques.**
  - Formato `RCCENC2`: bloques comprimidos y cifrados, con una línea JSON por registro y un registro final con el SHA-256 de todas las líneas.
  - Se escribe leyendo la base fila por fila (`respaldo2_escribir`) y se restaura línea por línea en una transacción (`respaldo2_restaurar`): si falla a la mitad, no queda nada.
  - `respaldo_leer_gz`, `respaldo_probar` y la rotación de la clave reconocen el formato nuevo. Los respaldos `RCCENC1` y `.json.gz` se siguen abriendo.
  - Evidencia: con 64 MB y 40.000 documentos, 1.9.69 se queda sin memoria; 1.9.70 usa 16 MB para crear y 25 MB para restaurar en una instalación vacía.
  - Prueba: `v1970_respaldo_datos.php` (10/10).
- **Fallo intermitente de la prueba GPS simultánea.** 40 corridas seguidas pasaron 26/26, incluso con carga en paralelo. No se reprodujo fuera de la suite completa. La prueba ya guarda el código HTTP y el error de curl si reaparece.
- **Mapa de flujos.** Nuevo `docs/flujos/flujos.html`, generado por `herramientas/gen_flujos.py`: 59 funciones con quién las usa, plan, dónde están, diagrama y pasos. Los 59 diagramas se validaron con mermaid 11.4.1. También quedó publicado como página.
- **Corrección:** el menú decía «Intinerario»; ahora «Itinerario».
- **Manuales PDF** regenerados con 1.9.67 a 1.9.70.

## 1.9.69 · 24 de noviembre de 2026 (Claude) — Requerimiento AUTH-05, GPS-05 y BAK-03; rotación de la clave maestra y prueba real de Android

- **AUTH-05:** rotación atómica (`UPDATE … WHERE sucesor IS NULL` dentro de una transacción con bloqueo), columna `familia`, revocación de la familia completa en logout, Sesiones, topes y revocaciones por usuario, y tabla `sesiones_revocadas` que registra la reutilización.
  - Evidencia: 1.9.68 creaba de 2 a 4 sucesores en 20 de 20 rondas de 10 peticiones simultáneas; 1.9.69 crea 1 en 20 de 20.
  - Prueba: `v1969_sesiones_familia.php` (16/16).
- **GPS-05:** aprobación en una transacción con estado condicional y *compare-and-swap* de la telemetría; no se aprueba si hay una validada más nueva; columna `valor_aprobado`.
  - **Hallazgo GPS-06:** `gps_telem_guardar()` podía borrar el odómetro recién aprobado; ahora también es transaccional.
  - Prueba: `v1969_odo_concurrencia.php` (9/9).
- **BAK-03:** `s3_put_archivo()` por streaming con Content-MD5 y verificación del ETag; respaldo y restauración de archivos por partes; estados local, externo y restauración; reintentos (3 por envío y el cron); el endpoint separa el resultado local del externo.
  - Evidencia: con 64 MB de memoria, 1.9.68 se queda sin memoria; 1.9.69 usa 30 MB para 120 MB.
  - Prueba: `v1969_respaldo_s3.php` (18/18), con un S3 simulado (`pruebas/s3_simulado.php`).
- **Problema propio corregido:** PDO no reconoce un `BEGIN IMMEDIATE` hecho con `exec()`. Se agregaron `tx_ini()`, `tx_ok()` y `tx_mal()` en `db.php`.
- **Informe:** `docs/auditoria/INFORME_1.9.69.md`.

- **Rotación de la clave maestra en el lugar.** Nuevo `servidor/lib/rotar_clave.php` y el comando `php cli/clave_maestra.php rotar --si`:
  1. Comprueba que todo abre con la clave actual; si no, cancela sin cambios.
  2. Crea un respaldo de seguridad con la clave vieja.
  3. Vuelve a cifrar los valores `enc:v1:` de la base y de `config.local.php`, y todos los respaldos `.rccenc` y `.rccarc`.
  4. Lo verifica todo con la clave nueva y recién entonces reemplaza (la base en una transacción).
  - Admite la clave por variable con `RCC_CLAVE_MAESTRA_NUEVA`.
  - Prueba: `pruebas/v1969_rotar_clave.php` (16/16), sobre una copia de la instalación de pruebas.
- **GPS-01 (Android).** `RccSecreto.java` se compila contra las clases reales de Android 14 (`android-all` 14-robolectric-10818077, SHA-1 verificado, bajado del espejo de Google de Maven Central). La migración se ejecuta en la JVM con un «AndroidKeyStore» simulado: `pruebas/jvm/PruebaSecreto.java` y `pruebas/v1968_android_jvm.sh`, 11/11.
- **Problemas encontrados:**
  - repo1.maven.org devolvió «429: límite de pedidos»; se usó el espejo de Google.
  - maven.google.com redirige a dl.google.com, que está bloqueado aquí, así que no se pudo bajar androidx, Play Services ni Firebase para compilar el plugin completo.
  - En la prueba de rotación, el error de un valor que no abre salía sin el prefijo «Rotación cancelada» y el respaldo previo se creaba antes de comprobar: se reordenó (primero se comprueba todo, después se respalda).
- **Pendiente:**
  - Compilar el APK y la app de iPhone en Android Studio y Xcode, e instalarlas sobre una versión vieja.
  - Correr `docker/verificar_vps.sh` en el VPS real.
  - Retirar `k=` cuando ningún equipo la use.

## 1.9.68 · 24 de noviembre de 2026 (Claude) — Auditoría: plan de correcciones sobre 1.9.66

- **Pedido:** el «Plan de correcciones técnicas y seguridad» (versión objetivo 1.9.67). 1.9.67 ya era el reparto de planes, así que sale como **1.9.68**.
- **Base:** commit `fb508a1` de 1.9.66, con su zip de entrega. Desde aquí no se pueden subir etiquetas.
- **Informe completo:** `docs/auditoria/INFORME_1.9.68.md`. También: `ACTUALIZACION_Y_ROLLBACK_1.9.68.md`, `REGISTRO_CAMBIOS_1.9.68.md`, evidencias en `docs/auditoria/evidencias/` y huellas en `SHA256_1.9.68.txt`.
- **Hecho y probado:**
  - Odómetro: validado y pendiente por separado, tabla `gps_odo_anomalias`, el coordinador aprueba o rechaza en Camiones.
  - GPS atómico: el UPDATE condiciona la hora y verifica con `rowCount`.
  - Rangos por sensor y tope por desconexión con la hora de medición.
  - Clave GPS por encabezado; `k=` anotado y se puede apagar.
  - Respaldo de archivos `.rccarc` y restauración en una instalación limpia.
  - Sesiones con tope (180 días teléfono, 90 navegador), 30 días sin uso, rotación cada 7 días y revocación.
  - Métodos señuelo en el ingreso.
  - Clave maestra con `b64:`, la herramienta `cli/clave_maestra.php` y `.dockerignore`.
  - Leaflet y SheetJS locales con SRI.
  - minimatch 11.0.9: `npm audit` da 0 y la app de escritorio compila.
- **Probado en Docker real** (php:8.3-apache y mariadb:11): instalación desde cero, rutas sensibles con 403, puertos, persistencia, reinicio automático y restauración entre dos instalaciones.
- **Problemas encontrados:**
  1. El `docker-compose.yml` de 1.9.66 era YAML inválido y no arrancaba.
  2. La instrucción de copiar la clave maestra a la variable producía otra clave.
  3. `.dockerignore` no excluía la clave ni los respaldos.
  4. SheetJS también venía de cdnjs.
  5. En la prueba de concurrencia, la latitud de prueba pasaba de 90° y daba 400 (era culpa de la prueba).
  6. Tres pruebas viejas comprobaban la política anterior (90 días sin uso, sesiones de 10 años y el texto de `load()`). Se ajustaron.
- **Pendiente:**
  - GPS-01: compilar las apps e instalarlas sobre una versión vieja en Android e iPhone (migración y rastreo tras reiniciar).
  - VPS real: `docker/verificar_vps.sh` con HTTPS, firewall y una red externa.
  - Rotación de la clave maestra sin reinstalar.
  - Retiro final de `k=`.

## 1.9.67 · 24 de noviembre de 2026 (Claude) — Planes del panel de licencias con las funciones nuevas

- Pedido: «las funciones del panel de licencias deben actualizarse… seleccionarlas para cada plan… que se justifique el precio de cada plan».
- `licencias/lib.php`: 10 funciones nuevas en `FUNCIONES` y en sus grupos (manifiesto, escaner, navegacion, convoy, portal_cliente, geocercas, recorrido, flota, permisos, telemetria). Planes: Básico 11 · Profesional 24 · Empresarial 34 · Total 41. Nueva `PLANES_INFO` (para quién es y por qué vale) que se ve en cada tarjeta de «Planes y precios» (`licencias/index.php`, clase `.pinf`).
- Criterio: Básico = operar sin papel (manifiesto, escáner); Profesional = sala de control en vivo (navegación, convoy, portal del cliente); Empresarial = flota propia con GPS (geocercas, recorrido, flota, permisos); Total = integración y datos de equipos (telemetría).
- App (`app/rastreo.html`): cada función nueva se apaga con `lic()` (navegación abre Google Maps; escáner, recorrido y flota avisan; geocercas sin alertas; convoy, manifiesto, permisos y telemetría desaparecen; portal y solicitudes fuera del menú).
- Servidor: `extra.php` responde 402 a `aprobar_convoy` y `nav_ruta` sin la función; `docs.php` (`rcc_lic_fn`) no deja al visitante crear solicitudes sin «portal_cliente» y sin «permisos» el operador tiene todos; `gps.php` sin «telemetria» no genera alertas; `tg_sala.php` sin «convoy» no ofrece aprobar convoy.
- Problema encontrado: `VISTA_LIC.solicitudes` tenía un ícono SVG en vez del nombre de la función (se pegó por error en 1.9.61); corregido a `portal_cliente`.
- Compatibilidad: una función que la licencia no nombra sigue activa, así que los clientes actuales no pierden nada hasta que se guarde su ficha con un plan.
- Prueba nueva: `pruebas/v1967_planes.php` (27 comprobaciones).
- Pendiente: el dueño debe poner el precio de cada plan en «Planes y precios» y revisar las fichas de sus clientes (al guardar una ficha con plan se aplican las funciones del plan).

## 1.9.66 · 24 de noviembre de 2026 (Claude) — Auditoría de seguridad: primera tanda de correcciones

- Pedido: plan integral de remediación de la auditoría externa (sobre 1.9.63) y auditoría independiente de cada hallazgo.
- Se revisaron los 15 hallazgos en el código y apareció uno nuevo (AUTH-04). Detalle, líneas y estado en `docs/auditoria/HALLAZGOS_SEGURIDAD.md`; plan en `PLAN_REMEDIACION.md`; matriz de permisos en `MATRIZ_PERMISOS.md`; pruebas en `RESULTADOS_PRUEBAS.md`.
- Corregido y probado: BAK-01 (restaurar cierra todas las sesiones), GPS-02 (la posición no retrocede con puntos atrasados), GPS-03 (telemetría imposible y odómetro con retroceso o salto se descartan; el kilometraje del camión no salta), AUTH-04 (cambiar el contacto cierra las otras sesiones), AUTH-03 (el ingreso no revela cédulas registradas), INF-01 (Docker sin claves de ejemplo, `docker/generar_env.sh`, puerto en 127.0.0.1, base en red interna).
- Falsos positivos o ya resueltos: LIC-01 (los datos del panel son `.php` con salida inmediata), LIC-02 (2 pasos obligatorio con passkey/TOTP), INF-02/INF-04 (documentados en HARDENING).
- Pendiente con motivo: GPS-01 (Keystore/Keychain: requiere compilar las apps), BAK-02 (respaldo de fotos), rotación del token, pruebas de carga y de servidor real.
- Problema propio encontrado antes de entregar: la primera versión de `generar_env.sh` ponía una clave maestra y una clave de base de datos nuevas también en instalaciones existentes (habría dejado los respaldos ilegibles y la base sin conexión). Se cambió: no toca la clave maestra y respeta `RCC_DB_CLAVE_ACTUAL`.
- Archivos: `servidor/lib/respaldo.php`, `servidor/lib/gps.php`, `servidor/api/index.php`, `docker/docker-compose.yml`, `docker/generar_env.sh`, `.gitignore`, `herramientas/i18n_ignorar.txt` (mensajes internos de auditoría).
- Pruebas: `v1966_auditoria.php` (10, va al final de la suite porque cierra todas las sesiones), `v1966_auditoria_api.js` (1), `contacto.js` (+1).

## 1.9.65 · 24 de noviembre de 2026 (Claude) — Navegación: el mapa gira con el rumbo y rutas alternas

- Pedido (captura de la navegación): «sería bueno que el mapa rotara para orientarme mejor; si una ruta está cerrada o congestionada, ¿cómo hace el custodio para desviarse o tomar una ruta alterna que llegue al mismo destino?».
- **Navegación: el mapa gira y rutas alternas.** (1) Botón **«🧭 Rumbo»**: el mapa gira para que hacia arriba quede hacia donde va el camión (como Google Maps); con **«🧭 Norte»** queda fijo con el norte arriba (se recuerda la elección). (2) Botón **«Rutas»**: busca hasta 2 rutas alternas al mismo destino, las dibuja en el mapa (punteadas, de otro color) con su distancia y tiempo, y el custodio elige cuál seguir. (3) Si se sale de la ruta (vía cerrada, desvío), la app ya **recalcula sola** el camino desde donde esté. (4) Botón **«⚠ Vía»** (custodio/chofer): avisa a la sala «Vía cerrada o derrumbe», «Congestión vehicular» o «Protesta o trancazo»: se abre el reporte con esa novedad y la ubicación.
- Archivos: `app/rastreo.html` (`navGirar`, `navAlternas`, `navUsar`, `navQuitarAlt`; el mapa va dentro de un marco y, al girar, es más grande que la pantalla para que no queden esquinas vacías), `servidor/lib/navegar.php` (`nav_ruta(..., $alt)`, `nav_una`), `servidor/api/extra.php` (`alternativas`).
- Problema: el panel nuevo con `display:flex` ignoraba `hidden` y tapaba los botones de «Pasos» (lo detectó `v1951_navegar_ui.js`).
- Pedido después (capturas): «estas vistas de camiones en móviles están mal».
  - **Camiones (y demás bases de datos) «en lista» en el celular:** placa, datos y botones uno debajo del otro a todo el ancho; antes el tipo salía letra por letra y los botones se salían de la pantalla. Causa: la fila usaba una grilla de 2 columnas con la primera de ancho 0; además una regla con `:not(:has(...))` invalidaba la regla nueva entera. Prueba: `v1965_lista_movil.js` (3; con el código anterior falla).
- La primera suite falló en `v1965_nav_rumbo.js` porque intentaba guardar una captura en `/dev/null` (sin extensión): corregido.
- Pruebas: `v1965_nav_rumbo.js` (9).
- Pendiente: probar en la calle el giro del mapa (con el GPS real del teléfono).

## 1.9.64 · 24 de noviembre de 2026 (Claude) — Portal del cliente en el celular

- Pedido (capturas del celular): «mira cómo se ve el panel de visitante» (las pestañas y el botón se salían por la derecha).
- **Portal del cliente en el celular:** ya no se sale de la pantalla (las pestañas «Solicitar servicio», «Mis solicitudes» y «Entregados y cumplidos» van en 3 columnas con el texto partido, y las tarjetas y el botón «Descargar cumplido» ocupan el ancho). Archivo: `app/rastreo.html` (CSS `.ptabs`, `.solc`). Prueba: `v1961_portal_ui.js` (+1: sin desborde a 390 px).
- El PR #1 se fusionó con `main` (1.9.9 a 1.9.63) por pedido del dueño.

## 1.9.63 · 24 de noviembre de 2026 (Claude) — Telemetría lista para los rastreadores

- Pedido: «si te falta algo más hazlo». Lo último de la lista era la telemetría; se dejó lista para cuando lleguen los equipos.
- **Telemetría lista para los rastreadores.** Cuando el equipo GPS del camión la envíe, Custodiapp lee **encendido, combustible, temperatura, puerta, batería, odómetro y alarmas** (nombres habituales de Traccar, OsmAnd/Traccar Client y webhook genérico, también dentro de «telemetria»). Se ve en el detalle del servicio y en el panel del custodio/chofer («Telemetría del equipo GPS»), resaltando lo que está mal (temperatura fuera de rango, puerta abierta, combustible bajo, alarma). Si el servicio lleva **cadena de frío** y la temperatura sale del rango (Configurar empresa → Operación: mínima y máxima, por defecto 2 a 8 °C), o el equipo manda una **alarma** (pánico, corte de energía…), la sala recibe un aviso por Telegram (una vez por hora por servicio y tipo). El **odómetro** del equipo actualiza el kilometraje del camión en Mantenimiento y gastos.
- Archivos: `servidor/lib/gps.php` (`gps_telem`, `gps_telem_guardar`, `gps_telem_alertas`, columna `telem`), `app/rastreo.html` (`telemChips`, `telemVer`, `tempMin`/`tempMax`).
- Cuidado: en Traccar «battery» viene en voltios; solo se usa «batteryLevel»/«batt» como porcentaje. «totalDistance» viene en metros.
- Pruebas: `v1963_telemetria.php` (10), `v1963_telemetria_ui.js` (4).
- Pendiente: probar con un rastreador real (los nombres de los campos cambian según el modelo; si alguno no se lee, se agrega a `gps_telem`).

## 1.9.62 · 24 de noviembre de 2026 (Claude) — Permisos por usuario

- Pedido: lo pendiente de la lista («permisos finos por usuario»).
- **Permisos por usuario.** Al editar un operador (Usuarios → Editar datos) el coordinador marca qué puede hacer: crear y editar servicios, eliminar servicios y registros, aprobar o rechazar reportes, crear y cambiar custodios/choferes/camiones/clientes/rutas, y llevar el mantenimiento y gastos de la flota. Por defecto todo está permitido. Siempre puede ver los servicios, enviar reportes y usar el chat. En la app, si no tiene un permiso, el botón avisa «No tiene permiso para esto… Pídaselo a un coordinador»; y **el servidor lo hace cumplir** aunque se intente por otro camino (sincronización, Telegram o la aprobación del convoy). El operador no puede darse permisos desde su perfil; el coordinador siempre puede todo.
- Archivos: `servidor/lib/docs.php` (`PERMISOS_OP`, `permiso_op`, reglas del operador en `puede_escribir`, `permisos` protegido en el perfil), `servidor/api/index.php` (`usuario_editar` guarda los permisos), `servidor/lib/tg_sala.php` (aprobar/rechazar por Telegram), `app/rastreo.html` (`PERMISOS`, `perm`, `permClick`, `permChecks`).
- Decisión: sin «crear y editar servicios» el servidor no deja crear servicios pero sí actualizar los existentes (los reportes cambian su ubicación y estado); la edición se bloquea en la app.
- Pruebas: `v1962_permisos.php` (10), `v1962_permisos_ui.js` (6).
- Pendiente de la lista: solo la telemetría (requiere los equipos rastreadores en los camiones).

## 1.9.61 · 24 de noviembre de 2026 (Claude) — Mantenimiento y gastos de la flota y portal del cliente

- Pedido: «haz lo que está pendiente, no necesitas que te apruebe nada».
- (1) **Mantenimiento y gastos de la flota:** en Camiones, cada camión tiene «🔧 Mantenimiento y gastos»: se registran mantenimientos (cambio de aceite, cauchos, frenos…, con fecha y km del próximo) y gastos (combustible, peaje, viáticos…), con monto, kilometraje y detalle; se ven los totales del mes, del año y por categoría, el kilometraje y el historial. El próximo mantenimiento aparece en la lista de camiones (en rojo si faltan 7 días o 500 km) y en la barra de documentos por vencer. (2) **Portal del cliente:** el cliente (visitante) tiene «Solicitar servicio», «Mis solicitudes» y «Entregados y cumplidos» (sus entregados de los últimos 120 días, con «Descargar cumplido»; se apaga en Configurar empresa). La sala ve «Solicitudes de clientes» en el menú (con contador): «Crear servicio» abre el formulario ya lleno y deja la solicitud aceptada con su número de guía; «Rechazar» guarda el motivo, que el cliente ve. El servidor solo deja al cliente crear solicitudes suyas, pendientes y de sus empresas, y ver las suyas.
- Archivos: `app/rastreo.html` (`mantAbrir`, `mantHtml`, `mantGuardar`, `mantChip`, `mantNum`; `vPortal`, `portalBar`, `solCard`, `vSolicitudes`, `solEnviar`; opción `portalEntregados`), `servidor/lib/docs.php` (lectura y escritura de `solicitudes` para el visitante; entregados de 120 días).
- Problemas: los montos con punto decimal («150.50») se leían como 15050; ahora se distinguen «150,50», «150.50» y «1.500». La suite detectó que «Solicitudes de clientes» estaba en el menú ☰ pero no en «Más» (`v1950_menu_mas.js`): se agregó a la barra con su ícono.
- Pruebas: `v1961_flota.js` (10), `v1961_portal.php` (10), `v1961_portal_ui.js` (8).
- Pendiente de la lista: permisos por usuario; telemetría (requiere los equipos rastreadores).

## 1.9.60 · 24 de noviembre de 2026 (Claude) — Datos del servicio en el correo, manifiesto de carga y autocompletar direcciones

- Pedidos: «en los reportes dale formato a los datos del servicio, coloca el número del chofer y del escolta, también WhatsApp, Telegram y llamadas» y «haz lo que está pendiente» (manifiesto de carga y autocompletar direcciones de la lista).
- (1) **Datos del servicio en el correo con formato:** el chofer y el custodio van en tarjetas con su **número** y botones **Llamar, WhatsApp y Telegram** (Telegram si su ficha tiene usuario); en el celular cada dato lleva su título arriba. En Configurar empresa la opción se separó: «Ocultar los documentos (cédula)» (marcada como antes) y «Ocultar los teléfonos» (nueva, desmarcada: los teléfonos salen). (2) **Manifiesto de carga:** en el servicio, después de «Detalle de la mercancía», se cargan los renglones (descripción, cantidad, unidad y peso) con el total al momento; se ve en el detalle de la sala y en el panel del custodio/chofer (desplegable), y sale en el informe, la guía de salida (PDF) y el correo. (3) **Autocompletar la dirección exacta:** mientras se escribe la dirección de salida o de entrega aparecen sugerencias de los puntos del catálogo, de direcciones ya usadas en otros servicios y, si la empresa usa LocationIQ, de ese servicio; al tocar una queda la dirección y el punto exacto. Con el buscador público de OpenStreetMap se sigue usando «Buscar» (su política no permite autocompletar).
- Archivos: `servidor/lib/correo_reporte.php` (`crep_equipo`, manifiesto, `ocultarTel`, clases `dl`/`dv`), `app/rastreo.html` (`manForm`, `manVer`, `manPdf`, `manLimpio`, `ptLocales`, `ptAuto`, opción `ocultarTel`).
- Problemas: el manifiesto se escribe sin redibujar el formulario (si no, se cierra el teclado); el total se actualiza en el mismo lugar. Ya existía «Detalle de la mercancía» (totales): el manifiesto va justo después, como el detalle por renglón.
- Pruebas: `v1960_manifiesto.js` (9) y `v1958_correo_unico.php` (+3).
- Pendiente de la lista: mantenimiento y gastos de la flota, portal del cliente, permisos por usuario; telemetría (requiere los equipos).

## 1.9.59 · 24 de noviembre de 2026 (Claude) — Convoy

- Pedido: «me gusta lo de convoy» (propuesta de la 1.9.57: agrupar los camiones que salen juntos y un reporte para todos).
- **Convoy.** En el formulario del servicio hay un campo **«Convoy»** (opcional, con los convoyes activos para elegir) para marcar los camiones que salen juntos. En el panel del custodio y del chofer los camiones del mismo convoy se ven en **un solo bloque** («🚚 Convoy Valencia · 3 camiones · CCS → VLN»), cada uno con su guía, precintos y chofer, y arriba el botón **«Reporte para todo el convoy»** (o «Reporte de inicio para todo el convoy»): se llena una vez y se envía el mismo reporte a cada camión (cada uno queda con su placa y su guía, y la sala los recibe como siempre). La **entrega** se registra en cada camión, con su firma y sus precintos. La sala ve la etiqueta «🚚 convoy» en la lista de En ruta y en el detalle.
- Archivos: `app/rastreo.html` (`convoyDe`, `convoyServicios`, `convoyLista`, `convoyChip`, `convoyAgrupar`; `data-convrep`; `saveProp` crea una propuesta por camión con el mismo `convoyGrupo`; `gemBadge` muestra la etiqueta).
- Problemas: el título decía «Convoy Convoy Valencia» cuando el nombre ya empieza por «Convoy» (corregido); la etiqueta no salía en la vista de tarjetas grandes de la lista (se agregó en `sr2`).
- Pruebas: `v1959_convoy.js` (8).
- Después (el dueño: «no necesitas de mi autorización»): **Aprobar todo el convoy:** en «Por aprobar» (app) y en el bot de Telegram de la sala, los reportes de un convoy traen el botón «🚚 Aprobar todo el convoy (N)», que aprueba y envía al cliente todos los del mismo envío de una vez. Archivos: `servidor/lib/tg_sala.php` (`tgs_convoy_pend`, `tgs_aprobar_convoy`, botón `g:ac:`; `tgs_aprobar` recibe el canal), `servidor/api/extra.php` (`aprobar_convoy`), `app/rastreo.html` (`data-aprconv`). Prueba: `v1959_convoy_aprobar.php` (6) y `v1959_convoy.js` (9).
- Pedido: «el botón de guardar en configurar empresa no funciona» (captura del celular).
  - **«Guardar configuración» (Configurar empresa):** si falta un dato obligatorio (nombre, WhatsApp o Telegram de la empresa) ahora se avisa arriba, se abre su sección y el cursor va al campo; antes el aviso quedaba al final y, con la sección cerrada, parecía que el botón no hacía nada. En un celular simulado, con los datos completos, guarda bien; si aun así no guarda en el teléfono del dueño, hay que ver qué aviso sale (la sincronización muestra «Un cambio no se guardó en el servidor: …» si el servidor lo rechaza). Archivo: `app/rastreo.html` (`saveCfg`). Prueba: `v1959_config_guardar.js` (3).

## 1.9.58 · 23 de noviembre de 2026 (Claude) — Un solo modelo de correo del reporte

- Pedido: «¿por qué el reporte que se envía por Telegram es tan distinto al del sistema? El del sistema está bien; ¿podemos unificarlo para no sobrecargar el sistema y que se envíe un solo modelo?».
- **Un solo modelo de correo del reporte.** Antes la app armaba su correo (cabecera con la guía y código de barras, bloque principal, pasos, resumen, datos del servicio, reportes anteriores) y la sala por Telegram enviaba otro más sencillo. Ahora el correo lo arma **el servidor** (`lib/correo_reporte.php`) con el diseño de la app, y lo usan los dos: la app solo manda el reporte, las fotos y las imágenes ya publicadas (mapa, QR, firma y foto de la entrega), y al aprobar o reportar desde Telegram sale **exactamente el mismo correo**, incluidos los especiales «Inicio de servicio» y «Carga entregada». El mapa de la ruta que sube la app queda guardado en el servicio y el servidor lo reutiliza en los correos que salen desde Telegram. Las imágenes que llegan de la app se aceptan solo si son del propio servidor.
- Archivos: `servidor/lib/correo_reporte.php` (nuevo: `crep_armar`, `crep_destinatarios`, código de barras, cabecera, pie, colores con contraste como en la app), `servidor/api/index.php` (operación `correo` con `plantilla`), `servidor/lib/tg_sala.php` (`tgs_correo_args` usa el modelo único), `app/rastreo.html` (`enviarCorreoSrv`; `mapaCorreo` en el servicio).
- Problemas encontrados: al reemplazar la función de Telegram se perdió la carga de `correo.php` y el correo no entraba a la cola (lo detectó `v1929_telegram_sala.php`); las novedades críticas del servidor no coincidían con las de la app: ahora el servidor usa la misma lista (`CREP_NOVEDADES`).
- Pruebas: `v1958_correo_unico.php` (12), `v1958_correo_app.js` (3), `v1915_duplicados_gps.js` (+2: la plantilla por la cola y descarte de imágenes ajenas), `v1930_telegram_alertas.php` ajustada al modelo nuevo.
- Pedido después (capturas): «la novedad aparece en diferente lado, ¿se ve bien así?» y «¿todos los reportes se pueden ajustar al borde en el formato móvil?».
  - **Correos a todo el ancho en el celular:** en pantallas angostas el correo del reporte y los demás correos del sistema ya no tienen el marco gris ni las esquinas redondeadas; ocupan de borde a borde. **Estado del servicio siempre en el mismo lugar:** a la derecha de la línea de las ciudades (si los nombres son largos se parten en su columna y el estado no salta a otra línea). Archivos: `servidor/lib/correo_reporte.php`, `servidor/lib/correo.php` (`.ew`/`.et` en `@media`), `app/rastreo.html` (`.dh-names` y `.ecn` en grilla).
- Pruebas viejas ajustadas al modelo único: `v1933_dos_custodios.js` (formato «Nombre · Armado / Nombre»), `v1915_duplicados_gps.js` (si el correo ya salió, la carga queda vacía). Estas dos fallaron en la suite y en las comprobaciones de GitHub del PR.
- Pendiente: en la vista previa sin servidor la app sigue armando el correo ella misma (no hay servidor que lo arme).

## 1.9.57 · 23 de noviembre de 2026 (Claude) — Cada uno ve a sus compañeros; estado en la línea de las ciudades

- Pedido (capturas del iPhone): «el aviso de estado del servicio en En ruta y Entregados en el móvil se ve mal; en el panel del chofer, si lleva 2 custodios deben aparecer los 2; en el del custodio, si hay 2 choferes, los 2; nadie necesita ver sus propios datos; el custodio 1 debe ver al 2 y viceversa; si van 3 camiones juega con eso».
- **Cada uno ve a sus compañeros, no a sí mismo.** El **chofer** ve al otro chofer (si van 2) y a los custodios; el **custodio** ve a los choferes y al otro custodio (si van 2): el custodio 1 ve al custodio 2 y viceversa, para poder comunicarse. El título dice exactamente a quién se ve («Chofer y otro custodio», «Otro chofer y custodios», «Choferes»…). Con varios camiones (convoy) cada camión es su propio servicio y su tarjeta muestra a su chofer. **El estado del servicio** (En ruta, Entregado…) va en la línea de las ciudades, a la derecha, en la tarjeta del custodio/chofer y en el detalle de «En ruta» y «Entregados» en el celular (antes quedaba solo, en una fila arriba).
- Archivos: `app/rastreo.html` (`equipoDe(x)` arma la lista una sola vez y la usan `filaContacto` y `filaContactoLbl`; el estado se dibuja en `.ecn` y en `.dh-st`).
- Problema encontrado: el título se calculaba aparte de la lista y decía «Chofer y custodios» aunque el custodio solo veía a su compañero.
- Pedido después (captura de Telegram): «mira que no hay formato en Telegram, revisa eso en el bot».
  - **Telegram, «No enviar» con formato:** tarjeta con guía, evento, ubicación y quién lo envió, la pregunta en negrita y cada motivo con su ícono (📍 ubicación, 📷 fotos, 📝 información, 🔁 evento, ♻️ duplicado); antes los motivos llevaban «▫️», que en el iPhone se ve como un cuadro gris vacío. La lista de comandos del bot usa 🔹 por la misma razón. Archivos: `servidor/lib/tg_sala.php` (`TGS_MOTIVOS_ICO`, «No enviar» con `tgr_tarjeta`), `servidor/lib/tg_roles.php`.
- Pruebas: `v1957_equipo.js` (9) y `v1932_telegram_botones.php` (20: tarjeta de «No enviar» y motivos con ícono).
- Pendiente (propuesta): agrupar en un «convoy» los servicios que salen juntos (mismo custodio y misma hora), para ver los camiones en una sola tarjeta.

## 1.9.56 · 23 de noviembre de 2026 (Claude) — El monitoreo se asume al iniciar el turno

- Pedido: «¿el botón de asumir el monitoreo es necesario? Con iniciar el turno ya lo asume, ¿no? Además esos botones están muy pegados».
- **El monitoreo se asume solo al iniciar el turno.** Se quitaron los botones «Asumir el monitoreo» (detalle del servicio) y «Asumir el monitoreo de los servicios en curso» (Monitoreo en vivo): cuando el operador marca la **entrada del turno**, pasa a monitorear todos los servicios en curso (no los que aún no salen) y se avisa al cliente, al custodio y al chofer como antes. Mientras está en turno, los servicios que arrancan **sin operador** también los asume solo; el que ya tiene operador no se le quita. Los coordinadores no marcan turno, así que no asumen. Además, los botones de la sala en el detalle («En el punto de salida», «Reproducir recorrido») quedan **separados** (ya no pegados).
- Archivos: `app/rastreo.html` (`autoMonitoreo(todos)`: al guardar la entrada del turno con `todos`, y tras cada cambio de servicios sin `todos`; usa la misma acción `cambio_operador` del servidor, que ya avisa por Telegram/WhatsApp/correo; `asumirTodosHtml` devuelve vacío).
- Pruebas: `v1954_diseno.js` (23: sin botones de asumir, fuera de turno no asume, al entrar asume los en curso y no los que no han salido, en turno asume solo los que arrancan sin operador).
- Pendiente: probar con dos operadores en turno a la vez (el último que entra asume los servicios en curso).

## 1.9.55 · 23 de noviembre de 2026 (Claude) — Panel del custodio y chofer ordenado y segundo chofer

**Pedido del dueño** (capturas en iPhone): el panel de custodios se ve mal en el móvil (cosas encima de otras), las listas desplegables se esconden, poder poner 2 choferes como con 2 custodios, la división entre chofer y custodios llega solo a la mitad, ordenar el servicio (ruta y cliente al mismo nivel, precinto con código de barras), botones por orden de importancia (una columna en móvil, dos en web y tableta), «Navegar a la salida» solo hasta llegar al origen y «Navegar al destino» solo cuando inicie el servicio.

**Qué se hizo:** **Panel del custodio y chofer ordenado y segundo chofer.** (1) Cada servicio: arriba la ruta abreviada y el cliente al mismo nivel (en el celular, el cliente debajo); la guía con código de barras y los precintos; camión, chofer(es) y custodio(s) con líneas divisorias a todo el ancho; botones por orden de importancia en una columna en el celular y dos en tableta y computador. (2) Botones según el momento: antes de llegar al punto de salida «Navegar a la salida» y «Ya estoy en el punto de salida»; ya en el origen (o avisado), el reporte de inicio de ruta; en ruta «Navegar al destino», reporte y entrega; siempre «Verificar precinto», «Pánico» y «Ver historial». (3) **Segundo chofer** (relevo) en el servicio: «+ Agregar segundo chofer» en el formulario; se ve en el detalle, en la app del custodio y del otro chofer, y el segundo chofer ve el servicio en su app, Telegram y WhatsApp, reporta, navega y su GPS cuenta. (4) La tarjeta de la sala ya no se monta sobre «Servicios en ruta» y las listas desplegables del formulario (camión, chofer) ya no se cortan en el celular.
- Servidor: el segundo chofer (`conductor2`) cuenta en `servicios_de_escolta` y `puede_leer` (docs.php), `tgr_servicios`, pánico, navegación, cambio de operador y GPS (`gps.php`).
- La tarjeta de la sala era fija (`stk`, sticky) y tapaba el título siguiente: ahora va en su lugar. Las secciones del formulario (`.fsa`) recortaban las listas: ahora `overflow:visible`.
- Pedido después: «al dar navegar a la salida o al destino debe haber un botón de atrás; si Waze o Google Maps abren en la misma pantalla no hay manera de volver». (5) Navegación: botón **«‹ Volver»** arriba y el botón «atrás» del teléfono vuelve al servicio; **Google Maps y Waze abren en su propia app** (en iPhone `comgooglemaps://` y `waze://`, en Android la navegación de Google Maps) y si no están instalados, en una pestaña nueva, sin perder Custodiapp. Problema encontrado por la prueba: al cerrar la navegación mientras el mapa animaba un zoom, Leaflet daba error; ahora la pantalla se oculta al instante y el mapa se quita 0,7 s después (con los ids renombrados por si se vuelve a abrir enseguida).
- Pedido después (capturas del iPhone): «en móvil la guía y los precintos deben ajustarse al ancho, ¿el cliente puede ir al lado de la ruta?, ¿por qué la guía tiene 2 colores y ese borde negro si el fondo es blanco? En modo oscuro juega con eso».
  - (6) **Guía sin borde ni franja negra** en el panel del custodio y chofer, «En ruta» y «Entregados»: el número va en negro sobre el bloque blanco del código de barras (en modo oscuro el bloque blanco resalta solo, con un contorno claro). **El cliente va al lado de la ruta** (siglas → siglas · cliente) y, en el celular, la guía y los precintos ocupan todo el ancho, sin el espacio vacío antes de «Camión». Reportes y PDF ya iban así (1.9.54).
  - Detalle técnico: en el detalle del servicio la fila de la ruta pasa a grilla en el celular (siglas, flecha, siglas, cliente) porque con flex el nombre del cliente saltaba a otra línea; el estado queda arriba a la derecha.
  - Pruebas: `v1955_custodio.js` (31: cliente en la misma fila, guía sin borde ni franja, guía y precintos a todo el ancho) y `v1941_guia_bloque.js` ajustada (la franja ya no es negra).
- Pruebas viejas ajustadas a la regla nueva (`v1951_navegar_ui.js`, ahora 41/41, `v1951_puntos_ui.js`). Pruebas nuevas: `v1955_custodio.js` (26/26) y `v1955_chofer2.php` (4/4).

---

## 1.9.54 · 23 de noviembre de 2026 (Claude) — Diseño unificado, mapa con puntos exactos, esperando la carga y cambio de operador

**Pedido del dueño** (con capturas del correo, del enlace público y del informe): unificar el diseño (cabecera blanca y corporativa, logo sin recuadro, guía con código de barras a la derecha en computador, pasos sin el círculo cortado, ruta del enlace público), «Ver en el mapa» con la línea de los puntos exactos, que custodio/chofer/sala informen que están en el punto de salida esperando la carga, avisar al cliente, custodios y choferes del cambio de operador, formato de los menús de Telegram y WhatsApp, y cómo se ejecutan las paradas.

**Qué se hizo:** (1) **Diseño unificado y corporativo**: el enlace público, el correo, el informe, el cumplido y la guía tienen cabecera blanca y sobria (el color de la empresa solo en la línea inferior, el logo sin recuadro blanco) y la guía como rótulo con código de barras; en el correo (computador) la guía va a la derecha y en el celular debajo del logo; en el enlace público, ruta con las mismas siglas de la app y pasos sin montarse (el paso actual del informe ya no sale con el círculo cortado). (2) **«Ver en el mapa»** traza la línea entre el punto exacto de salida y el de entrega (o entre ciudades si no se marcaron); el avance y el aviso de desvío también los usan. (3) **«En el punto de salida, esperando la carga»**: el custodio o el chofer lo informan con un botón antes de salir (va a la sala con su GPS y, al aprobarlo, le llega al cliente) y la sala lo puede enviar desde el detalle del servicio por salir; el servicio queda «En cargue». (4) **Cambio de operador**: «Asumir el monitoreo» en el detalle del servicio y «Asumir el monitoreo de los servicios en curso» en Monitoreo en vivo (por ejemplo al empezar el turno): el cliente recibe un reporte de la sala «Desde ahora este servicio lo monitorea …», y el custodio y el chofer reciben el aviso por Telegram y WhatsApp y ven en su app quién los monitorea. (5) Menús de WhatsApp con mejor formato (iconos, negritas y separadores).
- Archivos: `servidor/seguimiento.js` y `.css` (abreviatura como la app, código de barras Code 128, `trk2`), `app/rastreo.html` (`barrasMail` en tablas para el correo, `cabEmailHtml`, estilos de `.ihead` e `.itrack`, `srvO`/`srvD`, botones `data-eespera`/`data-respera`/`data-asumir`, `asumirMonitoreo`), `servidor/api/extra.php` (`cambio_operador`: reporte con `tgs_publicar`, operador en el servicio, avisos por Telegram y cola de WhatsApp), `servidor/lib/wa_roles.php` (formato).
- Paradas programadas: se cargan en el servicio (sección Paradas: punto del catálogo, hora estimada y minutos permitidos); la llegada y la salida las marca el GPS solo al entrar y salir del radio del punto, el detalle muestra su estado y se marca en rojo si se pasa del tiempo permitido; el custodio puede además reportar «Parada para descanso», etc.
- Problema: los estilos de la lista del historial del enlace público se metían en los pasos (líneas grises y ovaladas); se aislaron.
- Después pidió quitar el borde y la franja negra de la guía (el fondo ya es blanco): en el enlace público, el correo y los documentos la guía queda como código de barras con el número en oscuro debajo, sin recuadro.
- Pruebas: `v1954_operador.js` (9/9) y `v1954_diseno.js` (20/20).
- Pruebas viejas ajustadas al diseño nuevo: `v1941_pdf_rotulo.js` (la guía ya no va en franja negra) y `v199_pdf_carta.js` (la proporción 4:1 del logo se mide sin el margen del recuadro blanco que ya no existe; el logo no se recorta).

---

## 1.9.53 · 23 de noviembre de 2026 (Claude) — Geocercas, escáner de guía y precinto, reproducción del recorrido

**Pedido del dueño:** «implementa lo que falta y empaqueta antes de que se terminen los tokens».

**Qué se hizo:** **Geocercas, escáner y reproducción del recorrido.** (1) **Geocercas**: en Rutas y puntos, un punto puede ser «Zona de riesgo» o «Zona prohibida para detenerse», con su radio en metros; se dibujan en los mapas y la sala recibe alerta (aviso en Monitoreo en vivo y mensaje) si un servicio en curso entra en una zona de riesgo o se detiene en una prohibida. (2) **Escáner**: «Escanear» en el buscador (guía o precinto con la cámara, o escrito a mano si el equipo no lee códigos) y «Verificar precinto (cámara)» en cada servicio del custodio: si no coincide con el registrado avisa y manda una novedad a la sala. (3) **Reproducir recorrido** en el detalle del servicio: los reportes y la posición GPS en orden de hora, animados en el mapa, con velocidad 1×/3×/8× y barra de avance.
- Escáner: `BarcodeDetector` con la cámara trasera (Chrome en Android); en iPhone/equipos sin lector, entrada manual. Precinto comparado sin espacios ni guiones.
- Geocercas en el cliente (posición actual de cada servicio contra las zonas), revisión cada 30 s con mensaje una sola vez por servicio y zona.
- Prueba `v1953_funciones.js` (19/19).
- Pedido del dueño: «cuando voy a escribir en la versión móvil se cierra automáticamente el teclado». **El teclado del teléfono ya no se cierra al escribir.** Causas: (a) al redibujar, el foco solo se devolvía si «se veía» el teclado abierto (resta de alturas de pantalla), y en la app de Android la pantalla se achica con el teclado y la resta da 0: en buscadores y filtros el teclado se cerraba después de cada letra; (b) la espera ante sincronizaciones era de solo 3 s desde la última tecla, no contaba el toque en el campo y solo cubría campos dentro de formularios. Ahora el foco vuelve si tocó o escribió en ese campo en los últimos 20 s, y ninguna actualización de fondo redibuja mientras tanto en ningún campo de texto; lo que causa la persona (filtrar, tocar un botón, Enter) se ve al instante. `campoTexto()`, `TECLEO.acc` (acción propia: clic en botón, Enter; no cuenta tocar el campo ni el `change` del campo, que el navegador dispara al redibujar). La búsqueda de dirección exacta muestra su resultado con `render(true)`. Prueba nueva `v1953_teclado.js` (9/9, teléfono táctil) y `v1923_teclado_ingreso.js` ajustada a la espera de 20 s.
- Pedido del dueño: «actualiza las opciones de Telegram para cada usuario; así como hay chatbot de Telegram debe haber en WhatsApp con el servicio de WhatsApp a elección; en el buscador el botón de escanear para operadores, coordinadores y visitantes, cada uno con sus permisos». (5) **WhatsApp por rol, con cualquier proveedor** (Meta, OpenWA, WuzAPI, Evolution o Baileys): la persona se reconoce por su número. Custodio o chofer (teléfono de su ficha): 1 Mis servicios · 2 Enviar reporte (ubicación compartida o escrita y novedad) · 3 Navegar al destino (o a la salida antes de salir; enlaces de Google Maps y Waze) · 4 Verificar precinto · 5 Pánico (con confirmación) · 6 Sala de control. Coordinador u operador (teléfono de su perfil): 1 Reportes por aprobar («A 1» aprueba, «X 1 motivo» rechaza) · 2 Servicios en ruta · 3 Alertas (pánico, novedades y geocercas) · «B dato» busca guía, placa o precinto. Destinatarios y visitantes siguen con el bot de consultas. (6) **Telegram**: el custodio y el chofer tienen «🧭 Navegar» (manda el punto de entrega y botones de Google Maps y Waze) y «🔍 Verificar precinto»; la sala tiene «⚠️ Geocercas». Las geocercas también se revisan en el servidor (cron) y la sala recibe el aviso por Telegram una sola vez por servicio y zona. (7) **Escanear** también en la búsqueda del visitante (solo sus servicios) y en los entregados del custodio. Archivos nuevos: `servidor/lib/campo.php` (navegar, verificar precinto, geocercas en el servidor) y `servidor/lib/wa_roles.php` (asistente por rol; estado por número en `wars:`). `bot_wa_webhook` atiende primero el asistente por rol (función «whatsapp» del plan) y después el bot de consultas; lee también los mensajes de ubicación. Problemas: la búsqueda «B» de la sala no aceptaba mayúscula (corregido); `tgr_crear` abre su propia transacción, así que la prueba limpia al final en vez de usar una transacción. La batería completa encontró que el asistente contestaba con el menú cualquier texto de un custodio y tapaba la conversación humana del CRM de WhatsApp (`v192_wa_crm.js`): ahora solo responde a sus opciones o dentro de un paso empezado, y el texto libre queda para la sala (se quitó «hola» como atajo del menú). Prueba `v1953_wa_tg.php` (21/21, Telegram simulado) y `v1953_funciones.js` ampliada (21/21).

**Pendiente (de la lista de 21):** portal del cliente para pedir servicios, manifiesto de carga, mantenimiento y gastos, permisos finos por usuario, autocompletar direcciones al escribir, telemetría (requiere rastreadores físicos). Alertas de geocerca también por Telegram/correo (hoy en pantalla).

---

## 1.9.52 · 23 de noviembre de 2026 (Claude) — Mapa del correo con la ruta de la sala y datos de ejemplo al día

**Pedido del dueño:** «actualiza todos los datos de ejemplo y muestra para que estén al 100% con esta versión; en el reporte de inicio y en el de entrega aparece un mapa del recorrido en el correo: ¿puede ser el que seleccione la sala de control? Si la sala no lo coloca, que sea el de la ruta normal». También preguntó qué falta.

**Qué se hizo:**
- `rutaPng()` (imagen del recorrido del correo): si el servicio tiene `origenCoords` o `destCoords` con `destExacto`, la ruta (OSRM) y los puntos van ahí y debajo de cada punto se escribe la dirección (máx. 34 caracteres); si no, de ciudad a ciudad como antes.
- Datos de ejemplo: `ejDoc()`/`ejPt()` agregan a cada servicio de ejemplo dirección y coordenadas de salida y de entrega a menos de 5 km del centro de su ciudad; los 4 principales siempre, y en los 30 masivos uno de cada cuatro queda sin punto (para ver la ruta normal). Direcciones traducibles con 6 reglas.
- Prueba `v1952_ejemplos_mapa.js` (8/8: 34 servicios, 26 con punto y 8 sin; mapa del correo pide a OSRM la ruta entre los puntos exactos o entre ciudades).

---

## 1.9.51 · 23 de noviembre de 2026 (Claude) — Navegación al destino para custodios y choferes y punto exacto de salida y de entrega

**Pedido del dueño:** «en el panel de custodios y choferes, en cada servicio activo, un botón para ampliar un mapa donde se vea el recorrido que tiene que hacer y por dónde va, como si estuviera navegando en Google Maps o Waze, con indicaciones; marcar la ruta más corta hacia el destino». Además pidió hacer todo lo que falte de la lista de 21 funciones, adaptado al sistema (se hará en las versiones siguientes, una por vez).

**Qué se hizo:**
- Servidor: `servidor/lib/navegar.php` (`nav_ruta`: OSRM `route/v1/driving` con `steps=true`, `geometries=geojson`, `overview=full`; devuelve distancia, duración, puntos [lat, lon] y pasos con tipo, giro, salida de rotonda, calle, referencia, distancia y lugar). API `nav_ruta` (solo el custodio o chofer asignado y la sala; mismo control que el pánico; 40 por 10 min por usuario; coordenadas validadas), `nav_cfg` y `nav_estado` (OSRM propio, solo coordinador).
- La dirección pública de OSRM es fija y solo lleva coordenadas numéricas validadas: no se fija la IP (en un servidor con DNS raro fallaba). Un OSRM propio puede estar en el mismo VPS (127.0.0.1): lo escribe solo el coordinador.
- App: botón azul «Navegar al destino» en cada servicio activo del custodio o chofer. Pantalla completa (fuera del render de la app, para que el mapa no se reconstruya): próximo giro con flecha, distancia y calle; hora de llegada, falta y tiempo; Pasos; Voz (speechSynthesis, en el idioma elegido, se recuerda); Google Maps y Waze con el destino; Salir. Sigue el GPS (`watchPosition`); si se aleja más de 70 m (o el doble de la precisión) dos veces, recalcula (como mucho cada 20 s). La flecha apunta hacia donde sigue la ruta si el GPS no da rumbo. Al llegar (80 m) avisa. Mantiene la pantalla encendida. En computador, el panel va a la derecha.
- Sin ubicación del destino: no abre y explica qué falta. Sin GPS: usa la última posición conocida y lo dice. Sin ruta (sin conexión o sin camino): lo explica, muestra la distancia en línea recta y deja Google Maps y Waze.
- Integraciones → Servicio de mapas: campo «Servidor de rutas… (opcional)».
- Traducciones: 49 textos y 5 reglas (rotonda con número de salida, mensajes del servidor con código).
- Problemas: (1) la lista de pasos tapaba la barra de abajo en el celular y no se podía cerrar: ahora va sobre el mapa y tiene «Volver al mapa»; (2) el botón «Salir» tenía id `navX` y la pantalla `navx`: en la página de prueba sin doctype (modo quirks) el selector no distingue mayúsculas; se renombró a `navSalir`; (3) este entorno no tiene DNS ni acceso a OSRM, cdnjs ni teselas: la prueba sirve Leaflet desde `node_modules` (si no está, prueba sin mapa) y simula OSRM con su formato documentado.
- Pruebas: `v1951_navegar.js` (20/20, API contra el servidor de pruebas y OSRM simulado) y `v1951_navegar_ui.js` (35/35 con mapa; 33/33 sin Leaflet).

- **Punto exacto de salida y de entrega** (pedido del dueño: «el servicio dice CCS → BLA, pero ¿en qué punto exacto de Caracas sale y en qué punto exacto está el destino?»): sección nueva en el formulario del servicio (nuevo y editar) con dirección + **Buscar** (Nominatim o LocationIQ si está configurado; hasta 5 resultados para elegir; la búsqueda agrega la ciudad y el país), **Elegir en el mapa** (pantalla propia con Leaflet: tocar o arrastrar; la dirección se completa con la geocodificación inversa), **Mi ubicación** y **Quitar punto**. Se guardan `origenDir`, `origenCoords`, `destDir`, `destCoords` (el punto exacto o, si no hay, el centro de la ciudad como antes) y `destExacto`. Enter en la dirección busca (no guarda el servicio). La sección cerrada resume «Salida: … · Entrega: …». El detalle del servicio y la tarjeta del custodio muestran los puntos con enlace al mapa. La navegación va al punto exacto, y antes de salir hay **«Navegar a la salida»** (verde).
- Problema: el acordeón del formulario (`fsaWrap`) reconstruye cada `<fieldset>` y perdía la clase; los estilos van en un bloque interno.
- Prueba `v1951_puntos_ui.js` (21/21; 18/18 sin Leaflet).
- La prueba vieja `v1920_formularios.js` comprobaba el orden exacto de las secciones del nuevo servicio: se agregó «Punto exacto de salida y de entrega» después de «Servicio» (es donde se completa la ruta).

**Pendiente:** probarla en la calle con un teléfono real (GPS, voz, apps de Google Maps y Waze) y con el OSRM público desde el servidor real.

---

## 1.9.50 · 23 de noviembre de 2026 (Claude) — Copia en Google Drive con MySQL, modo TV con 3 vistas, menú «Más» completo

**Pedido del dueño** (capturas en Android con la 1.9.49): «la copia de Drive no funciona» (aviso `SQLSTATE[HY000]: General error: 1267 Illegal mix of collations (utf8mb4_0900_ai_ci,IMPLICIT) and (utf8mb4_unicode_ci,IMPLICIT) for operation '='`); «el precinto en Entregados está muy pegado al estado»; «los 2 primeros botones de vista del modo TV son prácticamente iguales, no sé si 4 vistas sean mucho para móvil y PC; reestructura esas vistas, dame una mejor propuesta».

**Qué se hizo:**
- `gd_esquema()` (servidor/lib/gdrive.php): `gd_copias` se creaba con `DEFAULT CHARSET=utf8mb4` sin `COLLATE`, así que en MySQL 8 tomaba `utf8mb4_0900_ai_ci` y el cruce con `fotos` (`utf8mb4_unicode_ci`) fallaba. Ahora se crea con `utf8mb4_unicode_ci` y, en MySQL, `ALTER TABLE gd_copias CONVERT TO …` repara la tabla ya creada (marca `gd_esq`=2, una sola vez). Revisadas las demás tablas que se crean fuera de `db.php`: todas llevan la intercalación (telegram_chats no la lleva pero no se cruza con otras).
- Prueba nueva `v1950_gdrive_mysql.php` (7/7): levanta un MariaDB temporal con otra intercalación por defecto, **reproduce el error 1267** con la tabla vieja, comprueba que se repara sola, que el cruce y el estado de la copia funcionan y que una instalación nueva nace bien. Si el equipo no tiene MariaDB/MySQL, se omite (lo dice).
- Lista de En Ruta / Entregados / Monitoreo: 6 px entre el estado y el precinto (antes casi pegados). La prueba `v1949_listas_orden.js` ahora mide esa separación y cubre también Entregados (29/29); antes no revisaba la vista grande de Entregados por un error de la propia prueba.
- **Modo TV reestructurado**: de 4 vistas (Compacta y Normal casi iguales, Grande, Lista) a 3: **Tarjetas** (columnas automáticas: 1 en celular, 2 tableta, 3–4 PC/TV), **Grande** (para ver de lejos: ruta de 52 px, empresa de 26 px; solo en pantallas anchas) y **Lista** (tabla en PC; 3 líneas en el celular con hora corta). Tarjeta nueva: estado + guía compacta / empresa (2 líneas) / ruta abreviada (`abrC`) y completa / salida o ubicación / personal o reporte; el borde y el rótulo del estado con el color del estado. Las vistas guardadas «compacta» y «normal» pasan solas a Tarjetas; «Grande» en el celular pasa a Tarjetas. Se quitaron `tvItin`, `tvItinLista` y `tvLista` (reemplazadas por `tvCard`, `tvFila`, `tvCuerpo`).
- Problemas: usé la misma clase (`t2g`) para la rejilla y para la guía (la guía salía estirada); y el color del borde en la lista no cambiaba por especificidad. Ambos corregidos antes de probar.
- Prueba nueva `v1950_tv_vistas.js` (40/40: 390, 1366 y 1920 px; Itinerario y En ruta; botones visibles; vistas viejas; empresa sin cortar; Grande más grande y con menos columnas; colores por estado).

- **Menú «Más» completo** (pedido: «hay cosas en el menú hamburguesa que no están en el menú Más; intégralas con su icono»): «Más» ahora incluye todo lo del menú ☰ que no está en la barra, con las mismas condiciones de rol y plan: Analítica, Bitácora y asistencia, Archivo mensual; Chats con custodios / con operadores / con la administración, WhatsApp, Telegram (cuenta); Configuración de la empresa, Personalización, Almacenamiento, Limpieza y uso, Mi membresía; Reportar un error, Ayuda y Acerca de. 15 iconos nuevos (`IC.*`). Grupos: Operación, Comunicación, Registros, Administración, Ayuda. «Camiones» caía en Operación (faltaba en los grupos): ahora en Registros. «Chat con la administración» cierra la hoja al abrirse.
- Problema: otra vez un comentario `//` a mitad de línea (en la prueba) dejó el código sin efecto; se cambió por `/* */`.
- Prueba nueva `v1950_menu_mas.js` (14/14: coordinador y operador; nada del ☰ falta, todos con icono, sin repetidos, agrupados, el operador no ve opciones de coordinador, tocar abre la vista y cierra la hoja).

**Pendiente:** confirmar en el servidor real que la copia en Google Drive abre y copia (la tabla se repara al abrir la sección).

---

## 1.9.49 · 23 de noviembre de 2026 (Claude) — Precintos rotulados en las listas; manual de integraciones y requisitos

**Pedido del dueño** (capturas en Android): «en la vista grande los precintos están desordenados y nada dice que son precintos; en la segunda pueden ir debajo de la fecha y en la tercera debajo del estado; lo mismo en Entregados; en Monitoreo en vivo quitar la placa y agregar los precintos (grande), debajo de la fecha (mediana) y debajo del estado (lista); actualizar en el manual las integraciones necesarias para activar cada servicio y los requisitos para agregar cada usuario, chofer, custodio o camión».

**Qué se hizo:**
- `precChips()` / `precLinea()`: vista grande (`srowHtml`) con línea `.sr3p` «PRECINTOS …»; mediana (`srowComp`) `.cprec` bajo la primera línea (alineado a la derecha, debajo de la fecha); lista (`srowLista`) `.l-pr` en la fila 2, columna del estado (primer precinto y «+N»). Monitoreo en vivo usa las mismas vistas; en su tarjeta grande se quitó la placa y se agregó `precLinea`.
- La lista no fijaba la columna de cada dato en algunas pantallas (en Monitoreo en computador el estado caía en una tercera fila): ahora cada dato tiene su lugar fijo en las 3 columnas. En la mediana del celular (390 px) el estado se cortaba (ya pasaba antes): la fecha se achica con «…».
- Manual §16 reescrito (tabla de todas las integraciones: para qué sirve y qué se necesita) y §12.1 nueva (requisitos de cada registro, sacados de las validaciones del sistema).
- Después pidió «sin saltos de línea, los precintos en una sola línea, aunque se vea más pequeña la letra»: `.sprec` sin salto (letra de 10,5 px; si no caben, se recortan con «…»).
- Prueba `v1949_precintos_listas.js` (21/21: 3 vistas × En Ruta, Entregados y Monitoreo × celular y computador).

**Segunda parte (mismo día, antes de entregar)** — pedido del dueño con capturas: «la ruta se repite 2 veces y la del texto grande debe ser abreviada; hay un salto de línea entre la guía, los precintos y la empresa; en la lista no se alcanza a ver el nombre del cliente; dame una mejor propuesta, más organizado».
- `abrAuto()` / `abrC()`: si la ciudad no tiene código (IATA o del catálogo), se arma uno de 3 letras (Villa Del Rosario → VRO, San Antonio del Tachira → SAT, Barcelona → BRC, Barinas → BRN; sin «de/del/la/los…», en una sola palabra usa consonantes para que no choquen). `rutaCortaHtml()` muestra «VRO → SAT» con los nombres completos al pasar el ratón.
- Vista grande: arriba siempre la ruta abreviada; los nombres completos una sola vez debajo. Monitoreo en vivo (grande): el estado va en la línea de la empresa (antes quedaba solo en una línea).
- Mediana: línea 1 guía · fecha · estado; línea 2 empresa completa y la ruta corta a la derecha; línea 3 precintos alineados a la izquierda (se quitó el hueco); línea 4 ubicación.
- Lista: rejilla por áreas (`.lst3`). En pantalla angosta 3 líneas: guía · estado / empresa completa · precinto / fecha · ruta corta. En pantalla ancha 2 líneas con la columna de la guía fija (150 px) para que la empresa quede alineada entre filas.
- Problema: el verificador de traducciones tomó «DEL», «LAS», «LOS» de la lista de palabras de enlace como textos visibles; se cambió por una expresión regular.
- Prueba de respaldos (`v186_respaldo.php`) falló en la batería completa (5/9) porque el puerto 8097 seguía ocupado: ahora libera el puerto antes de levantar el S3 de prueba y espera a que responda (antes 0,5 s fijos).
- Prueba nueva `v1949_listas_orden.js` (16/16: abreviaturas, 3 vistas × En Ruta y Monitoreo × celular y computador).

---

## 1.9.48 · 23 de noviembre de 2026 (Claude) — Copia nocturna en Google Drive

**Pedido del dueño:** «¿hay manera de alojar las fotos en Google Drive sin depender del sistema?»; luego: «que sea un almacenamiento secundario y que cada noche se guarden esas fotos y esos correos en Google Drive automáticamente; haz lo que creas conveniente, la mejor opción para no saturar el VPS; que el VPS no salga tan caro».

**Decisión:** Drive no sirve como almacén principal (límites de uso, fotos privadas, espacio), pero sí como **copia nocturna** y como **archivo** de lo viejo: así el VPS necesita poco disco.

**Qué se hizo:**
- `servidor/lib/gdrive.php` (nuevo): OAuth de Google con el permiso mínimo `drive.file` (state aleatorio de 15 min, canje en `?r=gdrive_cb`, token de renovación y secreto cifrados `gd_refresh`/`gd_secreto`); Drive API v3: carpetas (ids en caché), subida multiparte con huella MD5 devuelta por Drive, descarga `alt=media`. Tabla `gd_copias` (qué se copió y con qué huella).
- `gd_copiar()` por tandas de ~45 s: fotos → `Custodiapp/AAAA-MM/<Guía>/` (la guía sale de los reportes que mencionan la foto) o `Custodiapp/Otros/<carpeta>/`; correos enviados → `.html` (con destinatarios, asunto y fecha) en `…/<Guía>/Correos/` (la guía sale del asunto). Si Drive pide esperar (403/429), se sigue la noche siguiente.
- **Liberar el VPS:** fotos copiadas con más de N días cuya huella local coincide con la de Drive se borran del disco; `fotos.almacen='gdrive'` y `almacen_leer('gdrive', id)` las trae de Drive (informes, PDF, enlace público).
- Cron: entre «desde» y «hasta» (hora de la empresa; por omisión 1–5). API (solo coordinador): `gdrive_estado`, `gdrive_cfg`, `gdrive_url`, `gdrive_copiar`, `gdrive_quitar`.
- App: Integraciones → «Copia en Google Drive» (pasos de Google Cloud con el URI de redirección, campos, horario, liberar días, estado de la cuenta y del espacio, contadores, Copiar ahora, Desconectar).
- Pruebas: `v1948_gdrive.php` (18/18, Google simulado) y `v1948_gdrive_ui.js` (6/6).

Una foto cuyo archivo ya no está en el disco se anota en `gd_copias` como faltante (`drive_id='-'`) una sola vez, para no reintentarla cada noche (lo mostró la batería completa, cuya base tiene fotos de otras pruebas sin archivo). Problema en la batería: el Google simulado usaba el puerto 8098, que es el del panel de licencias de la batería (no arrancaba y al terminar apagaba el panel); pasó al 8072.

**Pendiente:** probar con una cuenta real de Google (la pantalla de consentimiento debe estar publicada para que el permiso no venza a los 7 días).

---

## 1.9.47 · 23 de noviembre de 2026 (Claude) — «Capacidad para su volumen» en el celular

**Pedido del dueño** (captura en el iPhone): «mira cómo se ve esto en móvil» (la tabla de 4 columnas de *Servidor y recursos → Capacidad para su volumen* salía aplastada: «VA LO R», «1 2 8 M»).

**Qué se hizo:** la tabla usa `tbl stk` (tarjetas por debajo de 1.000 px, con «Valor» y «Estado» rotulados y el detalle a lo ancho). La recomendación por volumen (`REC`) no coincidía con `SERVIDOR-3000.md` (para 3.000 servicios/mes decía 2 vCPU · 4 GB · 40 GB, y las fotos solas suman ~18 GB al mes): ahora 4 vCPU · 8 GB · 80 GB y fotos en S3 (o 300 GB), y una línea sobre el volumen de correo y el proveedor de envío. Prueba `v1947_capacidad_ui.js` (6/6).

---

## 1.9.46 · 23 de noviembre de 2026 (Claude) — Capacidad para 3.000 servicios al mes y puesta en marcha

**Pedido del dueño:** «en los entregados el precinto queda muy pegado a la última ubicación; si te queda algo pendiente hazlo; actualiza manuales y recomendaciones de servidor para que el sistema trabaje al 100 % con 3.000 dispositivos, servicios y usuarios a la vez; ¿cuál es el paso a seguir para terminar y ponerlo a funcionar con clientes reales?».

**Hallazgo:** cada pantalla abierta mantiene una petición «espera» (tiempo real) hasta 15 s y consultaba `MAX(rev)` a la base cada 0,7 s: con 3.000 pantallas serían ~3.000 procesos de PHP ocupados y ~4.300 consultas/s solo para eso. Con el tiempo real apagado, además, dormía 8 s ocupando el proceso.

**Qué se hizo:**
- `rev_max_cache()` (db.php): APCu si existe; si no, un archivo `datos/rev.cache` que se renueva como máximo una vez por segundo. La «espera» lo usa.
- Ajuste `tiempo_real_campo` (API `tiempo_real_cfg`, solo coordinador): tiempo real solo para la sala; `escolta` y `visitante` reciben «off» al instante y sincronizan cada 20 s. Con tiempo real apagado ya no se duerme 8 s.
- Integraciones → Servidor y recursos: tarjeta «Capacidad: tiempo real» (interruptores y estado de APCu).
- Detalle del servicio: `.dh2` con margen inferior (precinto separado de «Ubicación actual»).
- Documentos: `docs/SERVIDOR-3000.md` (carga por componente, VPS 8 vCPU · 16 GB, PHP-FPM/MySQL/Nginx, vigilancia, prueba de carga) y `docs/PUESTA-EN-MARCHA.md` (infraestructura, panel, instalación, apps, piloto, pendientes reales, legal y soporte); MANUAL §3.2; se incluyen en el paquete.
- Prueba `v1946_capacidad.js` (9/9).

**Corrección del dueño:** «son ~30 servicios diarios; 3.000 servicios al mes; los usuarios son destinatarios que reciben correos, cada servicio 20 personas o más; como mucho 100 conexiones a la vez». Se rehízo `SERVIDOR-3000.md` con esa carga: lo que más pesa es el **correo** (~10 reportes × 20 destinatarios × 3.000 = ~600.000 entregas al mes; el sistema envía cada reporte una vez con los destinatarios en copia oculta, pero los proveedores cuentan cada destinatario) y las **fotos** (~18 GB al mes); servidor recomendado 4 vCPU · 8 GB; tiempo real solo para la sala con 30 o más conectados (texto de la app ajustado).

Además se corrigió la prueba `v1935_telegram_mas.php`, que calculaba las fechas en UTC y el sistema en la hora de la empresa: entre la medianoche UTC y la local, «vence en 5 días» salía como 6.

**Pendiente:** prueba de carga con 100 sesiones y prueba de entrega de correo (20 destinatarios) en el servidor real; lo demás pendiente está en `PUESTA-EN-MARCHA.md` §F.

---

## 1.9.45 · 22 de noviembre de 2026 (Claude) — Guía más baja en los documentos

**Pedido del dueño:** «la guía en los documentos descargables se ve muy alta, ¿no la puedes ajustar?».

**Qué se hizo:** `.irot` en el encabezado del informe, cumplido y guía de salida: código de barras de 22 px (antes 34), número de 14 px (antes 17) con menos relleno; el rótulo pasa de ~81 a ~53 px de alto y sigue leyéndose. `v1941_pdf_rotulo.js` comprueba ahora que el rótulo mida 60 px o menos (7/7).

Además, el dueño instaló la 1.9.44 y seguía viendo el ingreso del panel: la actualización la ejecuta la versión anterior (que no sabía limpiar) y la limpieza de la 1.9.44 solo corría en el cron. Ahora la consulta `estado` (la primera que hace la app al abrirse) llama a `act_limpiar_panel()` como máximo una vez por hora. Prueba `v1943_paquete.php` (12/12). Para su caso se le indicó borrar `index.php` por cPanel.

---

## 1.9.44 · 22 de noviembre de 2026 (Claude) — Telegram con una cuenta normal: todos los chats, grupos y canales

**Pedido del dueño:** «integrar la API de Telegram, no solamente el bot, para tener todos los chats de Telegram, grupos y demás; poder enviar mensajes a personas aunque no hayan escrito». Luego: «sí, arranca, integra todo»; y «recuerda no dañar las correcciones de las auditorías».

**Qué se hizo** (trabajado en una rama aparte, `claude/tg-cuenta`, y unido después de entregar la 1.9.43):
- `servidor/lib/tg_cuenta.php` (nuevo): cliente de **TelegramApiServer** (github.com/xtrime-ru/TelegramApiServer, MIT, sobre MadelineProto; revisado su README, docker-compose y .env.docker.example): `/api[/users/<sesión>]/<método>` por POST JSON, respuesta `{success, response}`, usuario y clave opcionales (Basic, `PASSWORDS`). Inicio de sesión `phoneLogin` → `completePhoneLogin` → `complete2falogin` (con pista); `getSelf` para el estado; `setWebhook` hacia `?r=tgu_webhook&k=<secreto>`. Lectura con `messages.getDialogs` y `messages.getHistory` (nombres de usuarios y títulos de grupos/canales); envío con `messages.sendMessage`; primer contacto por @usuario (`getInfo`) o por número (`contacts.importContacts`), con tope diario y espera mínima. Identificador de chat estilo Bot API (persona = id, grupo = -id, canal o supergrupo = -100…id). Ubicaciones, fotos, audios, documentos y contactos se guardan como texto (la ubicación con enlace al mapa). Errores de Telegram traducidos (código equivocado, dos pasos, PEER_FLOOD, FLOOD_WAIT, privacidad, sin permiso para escribir).
- Tablas `tgu_chats` y `tgu_mensajes` (sin duplicados por chat y número de mensaje). Webhook tolerante (actualización suelta, en lista o dentro de `update`/`result`/`params`) y cron cada 5 min por si el webhook falla.
- API (coordinador y operador; configurar y conectar solo el coordinador): `tgu_estado`, `tgu_config`, `tgu_login`, `tgu_webhook_set`, `tgu_sinc`, `tgu_lista`, `tgu_chat`, `tgu_enviar`, `tgu_nuevo`.
- **Seguridad (sin tocar lo de las auditorías):** dirección solo del mismo servidor o https pública con la IP ya revisada (misma regla anti-SSRF de OpenWA); clave y secreto del webhook cifrados (`tgu_clave`, `tgu_secreto`) y nunca devueltos; webhook con clave comparada en tiempo constante; límites por usuario (inicio de sesión, sincronizar, enviar); bitácora de conexión, configuración y contactos nuevos; el texto de los chats se muestra escapado (prueba con `<img onerror>` y `<script>`).
- App: Integraciones → «Telegram: cuenta normal» (pasos, campos, estado, inicio de sesión por pasos, registrar webhook); Más → «Telegram (cuenta)» con filtros (Todos, Personas, Grupos, Canales, Sin leer), ⟳ sincronizar, «+ Nuevo», historial y respuesta; ✈️ en el detalle del servicio.
- Pruebas: `v1944_tg_cuenta.js` (30/30, TelegramApiServer simulado con usuario y clave) y `v1944_tg_ui.js` (12/12).

**Problemas:** la documentación de MadelineProto (docs.madelineproto.xyz) no abrió desde esta sesión: la forma de las actualizaciones (updateNewMessage → message con peer_id, from_id, message, media) se tomó del esquema de Telegram (MTProto) y el lector acepta variantes. En una instalación nueva, el primer aviso del webhook consultaba la tabla de chats antes de crearla y se perdía (en la batería completa, con servidor limpio, fallaba; al repetir la prueba ya existía la tabla): ahora `tgu_procesar_webhook` crea las tablas primero.

**Pendiente:** probarlo con un TelegramApiServer real en el VPS del dueño (sobre todo el formato del webhook); descargar fotos y archivos de los chats (por ahora se guarda el aviso «📷 Foto»).

---

## 1.9.43 · 22 de noviembre de 2026 (Claude) — El aviso de suscripción no tapa la pantalla

**Pedido del dueño** (captura en el iPhone): «el aviso de suscripción abajo no deja ver el resto».

**Causa:** la barra del aviso (`#rcc-lic`, creada en `rcc-offline.js`) es fija abajo y en el celular ocupa 2 líneas (~63 px más la zona segura), pero la página dejaba un espacio fijo pensado para una línea, y en el celular la barra de navegación (`.top .tabs`, fija en `bottom:0`) quedaba debajo del aviso.

**Qué se hizo:** la barra fija `--lich` en el `body` con su alto real (también al girar el teléfono) y suma la zona segura del iPhone; `body.lic-on` deja ese espacio; en pantallas de menos de 700 px la barra de navegación sube `--lich`; en el modo «dock» y «lateral» se usa el mismo valor. Problema encontrado: la primera regla quedó dentro de un bloque `@media (min-width:700px)` que empieza varias líneas antes; se movió al final de la hoja. Prueba `v1943_aviso_lic.js` (11/11: 390, 768 y 1366 px, con el código real que arma la barra).

**Candado contra el paquete equivocado** (pedido del dueño: «actualicé el sistema y ahora me sale el inicio de sesión del panel de licencias; quizá seleccioné la actualización de licencias en vez de la del sistema; pongamos algo que impida que se instale donde no debe»): «Publicar actualización» del panel aceptaba cualquier ZIP; el de `rastreo-licencias.zip` trae su `.htaccess` (`DirectoryIndex index.php`) e `index.php`, y el actualizador del sistema los copiaba en la carpeta del sistema. Ahora: `lic_zip_tipo_sistema()` en el panel (exige index.html, api/index.php y lib/version.php, rechaza el del panel y una versión distinta a la escrita); `act_zip_tipo()` en el sistema (no instala nada que no sea del sistema); `act_limpiar_panel()` quita del sistema los archivos del panel (solo si de verdad son del panel) al actualizar y en el cron. «Actualizar este panel» ya rechazaba el paquete del sistema. Prueba `v1943_paquete.php` (11/11).

**Pendiente:** la cuenta normal de Telegram (TelegramApiServer) va en la 1.9.44.

---

## 1.9.42 · 22 de noviembre de 2026 (Claude) — Precintos más bajos

**Pedido del dueño** (captura en el iPhone con la 1.9.41): «los cuadros de los precintos menos altos; en móvil pueden ser más pequeños que la guía; en PC y otras pantallas un precinto arriba y otro abajo, un poco menos altos, que los 2 juntos no pasen el alto de la guía».

**Qué se hizo:** `.dprec` en pantallas de más de 600 px es una cuadrícula de 2 filas de `(--dh − 6 px)/2` con flujo por columnas (precinto 1 arriba, precinto 2 abajo; el 3.º y 4.º en otra columna); cada precinto en una línea («PRECINTO 1  204748949»). Con un solo precinto, una fila centrada. En el celular, 44 px de alto, lado a lado (el dueño los pidió aún más bajos), y se quitó el punto de color (`srvDot`) del detalle para ganar espacio. Luego pidió la letra de la guía más pequeña para ganar altura: `--dh` 74 px (64 px en el celular), número de 15 px (13,5 px en el celular) y botón de copiar más chico. También (captura del dueño): en Integraciones → WhatsApp los 5 botones de proveedor se salían a la derecha en el celular; ahora `.seg.waprov` es una cuadrícula con nombres cortos («Meta (oficial)», «OpenWA», «WuzAPI»…). Pruebas: la de respaldos dejaba vivo su S3 simulado en el puerto 8097 y la del instalador hablaba con él (ahora se libera el puerto); el instalador limita a 60 pruebas cada 10 min por IP en la carpeta temporal del sistema y, de tanto correr la prueba, el contador se llenaba (ahora la prueba lo limpia); y los servidores de prueba se esperan hasta que respondan en vez de un «sleep» fijo. Prueba `v1941_guia_bloque.js` actualizada (38/38).

---

## 1.9.41 · 22 de noviembre de 2026 (Claude) — Guía y código de barras en un mismo bloque; precinto rotulado

**Pedido del dueño** (captura del detalle en el iPhone, v1.9.39): «el código de barras debe verse junto a la guía, en el mismo módulo o franja, quizá blanca; el precinto debe identificarse, solo aparece un número; ajusta móvil, PC, tablet, laptop».

Después mandó de referencia una guía impresa (código de barras arriba, franja negra «GUIA No:» abajo) y preguntó cómo se verían 2 precintos en el celular.

**Qué se hizo:** `.gbloque` es un rótulo blanco con borde: `.dbarras` arriba y la `.guia` en franja negra abajo. `.seal.big` lleva `<small>Precinto</small>` (o «Precinto 1», «Precinto 2») encima del número; en pantallas de 600 px o menos los precintos van en cuadrícula a lo ancho y el botón de copiar queda junto al rótulo. Luego pidió que guía y precintos se vean del mismo tamaño: alto común `--dh` (84 px), copiar dentro de la franja negra (`.gband`), y en el celular los precintos con el mismo ancho que el rótulo. Después, con captura del informe en el iPhone: «en los documentos el código de barras debe estar arriba de la guía; el logo en iPhone se ve negro». En el encabezado del informe y del cumplido, `.irot` (código arriba sobre blanco, franja negra «GUÍA número» abajo). El logo negro: al preparar el PDF, `pdfImgUna` pasaba a JPEG toda imagen cuya dirección no decía «.png» ni «logo» (la del servidor no lo dice), y el JPEG no tiene transparencia; ahora los logos y firmas quedan en PNG y lo que pasa a JPEG lleva fondo blanco. Prueba `v1941_pdf_rotulo.js` (6/6). Prueba `v1941_guia_bloque.js` (38/38: 360, 390, 768, 1024 y 1440 px, claro y oscuro, sin desborde).

---

## 1.9.40 · 22 de noviembre de 2026 (Claude) — PDF desde el iPhone: logo sin recorte y código de barras

**Pedido del dueño** (con captura del informe descargado en un iPhone): «descargué este reporte y no tiene código de barras, y mira cómo se ve el logo» (logo cortado a la derecha dentro de su recuadro blanco).

**Causa:** el PDF se arma dibujando el documento como SVG (foreignObject) en un lienzo. En Chrome sale bien (comprobado); en Safari del iPhone el logo tomaba un tamaño equivocado (la imagen recién cambiada a data URL aún no estaba decodificada cuando se copiaban los estilos) y el `<svg>` del código de barras dentro del documento no se pinta.

**Qué se hizo:** `pdfFijar(box)` antes de dibujar: espera `img.decode()`, fija ancho y alto en píxeles del logo según su proporción y sus máximos, `object-fit:contain`; cambia cada `svg.barras` por un PNG dibujado en un lienzo (4×) con el mismo tamaño. Prueba `v1940_pdf_ios.js` (5/5).

**Pendiente:** confirmar en un iPhone real (en esta sesión no hay Safari/WebKit). Si la captura del dueño era de una versión anterior a la 1.9.38, el código de barras no existía aún.

---

## 1.9.39 · 22 de noviembre de 2026 (Claude) — WhatsApp por WuzAPI, Evolution API y Baileys API

**Pedido del dueño:** «Integra también estas API: WuzAPI, Baileys API, Evolution API».

**Qué se hizo:**
- `servidor/lib/pasarelas.php` (nuevo): una capa común para los servidores no oficiales (OpenWA, WuzAPI, Evolution, Baileys): `gw_texto`, `gw_ubicacion`, `gw_imagen`, `gw_conectar`, `gw_estado` (mismos estados que OpenWA: sin_sesion, initializing, qr_ready, ready, disconnected), `gw_a_meta` (webhook → formato de Meta, para que el CRM y el bot no cambien) y `gw_desde_meta` (lo que arman el bot y el CRM → texto). OpenWA sigue en `openwa.php` y la capa lo llama.
- WuzAPI: encabezado `Token`, `/chat/send/text|image|location`, `/session/status|qr|connect`, `POST /webhook`; webhook en JSON o en formulario (`jsonData`), eventos `Message` (Info.Sender, IsFromMe, IsGroup, ID, PushName) y `ReadReceipt` (MessageIDs).
- Evolution API v2: encabezado `apikey`, `/instance/create|connect|connectionState`, `/message/sendText|sendMedia|sendLocation`, `/webhook/set`; eventos `messages.upsert` (key.remoteJid, fromMe, id; message.conversation / extendedTextMessage / locationMessage / imageMessage) y `messages.update` (DELIVERY_ACK, READ).
- Baileys API (nizarfadlan, continuación de ookamiiixd): `x-api-key`, `/sessions/add` (QR), `/sessions/{id}/status`, `/{id}/messages/send {jid,type:"number",message}`; el webhook va en su `.env` (`URL_WEBHOOK`).
- Webhook común `?r=gw_webhook&p=<proveedor>&k=<secreto>` (secreto `gw_secreto` cifrado, comparación en tiempo constante; un webhook de un proveedor que no es el elegido se ignora). Claves nuevas cifradas: `wuz_clave`, `evo_clave`, `bly_clave`, `gw_secreto`.
- Mensajería, bot, CRM, diagnóstico y «Conectar / Ver estado» pasan de «si es OpenWA» a «si no es Meta».
- App: selector con 5 proveedores; `gwFS()` con dirección, clave, instancia, ayuda de instalación, dirección del webhook y QR (Evolution también muestra el código para vincular con el número). Estado y QR comunes en `owaEstHtml()`.
- Pruebas: `v1939_pasarelas.js` (34/34, tres servidores simulados), `v1939_ui.js` (8/8). `v199_openwa.js` sigue 26/26. Se quitó la línea repetida de OpenWA en `pruebas_todas.py`.

**Problemas:** la documentación en línea de Evolution (doc.evolution-api.com) y la de Baileys API (Postman) no abrieron desde esta sesión: las rutas de Evolution v2 y de Baileys API se tomaron de sus repositorios y de su uso conocido, y el lector de webhooks acepta las variantes (lista, `messages`, `remoteJidAlt`). WuzAPI se revisó con su API.md. Un comentario `//` en medio de una línea PHP volvió a comentar el resto (ya estaba en las lecciones). El servidor de pruebas es una copia: hay que reiniciarlo tras cambiar el código.

**Pendiente:** probar con servidores reales de WuzAPI, Evolution y Baileys API en el VPS del dueño. Baileys API está archivado: se recomienda Evolution o WuzAPI.

---

## 1.9.38 · 21 de noviembre de 2026 (Claude) — OpenWA en la rama, código de barras, precinto por Telegram y ajustes

**Pedidos del dueño:** «implementa OpenWA (github.com/rmyndharis/OpenWA, open-wa.org), revísalo bien»; «Aviso de vía no se ve bien en móvil cuando el servicio está programado y debe ir naranja»; «la guía puede ir acompañada de un código de barras, también en el PDF»; «no veo el cambio de precinto al hacer reportes en Telegram»; «no aparece la opción de operador en Telegram»; «las imágenes que envíe la sala también deben tener pie, con la ubicación más reciente, de quién es, y el mapa»; «las cédulas de custodios no se deben repetir, igual las de choferes»; «si un chofer lleva GPS ¿por qué aparece como custodio en el mapa?»; «agregué datos de ejemplo y en Telegram no aparecen».

**Qué se hizo:**
- **OpenWA**: la rama principal (main) traía un commit de otra sesión «Custodiapp 1.9.9: WhatsApp por OpenWA» que dejó el PR #1 con conflicto. Se unió main a esta rama: el código (openwa.php, Integraciones, webhook firmado `X-OpenWA-Signature`, bot, CRM, códigos) entró sin conflicto; en documentos y archivos generados se conservó lo de esta rama y se sumaron las 43 traducciones y la prueba `v199_openwa.js`. Se revisó contra la documentación de OpenWA (README, docker-compose, docs/06-api-specification): `X-API-Key`, `POST /api/sessions`, `/start`, `/qr`, `/messages/send-text`, webhooks con secreto y firma HMAC-SHA256 del cuerpo. open-wa.org no se pudo abrir desde esta sesión. Nuevo: `owa_enviar_ubicacion` (send-location) y `owa_enviar_imagen` (send-image en base64); los avisos de salida/entrega por OpenWA llevan el pin y las fotos del comprobante (`msg_extra_wa`). `v199_openwa.js` 26/26.
- App: `barrasSvg()` (Code 128 B con dígito de control, SVG) en el detalle (`.dbarras`) y bajo la guía del informe y del cumplido (`.ibarras`). «Aviso de vía» naranja (#d9730d) y a lo ancho cuando queda solo en su fila. Duplicados de custodio/chofer por dígitos de la cédula (`cedN`) con mensaje «Ya existe un custodio con la cédula …».
- Servidor: `sync` rechaza una cédula repetida en `escoltas` o en `conductores` (solo si cambia; la misma persona puede estar en las dos). `gps_es_chofer()`: el equipo del teléfono es de chofer si su ficha está en Choferes (antes dependía de la marca del perfil); al listar el Mapa de GPS se corrigen los que quedaron como custodio.
- Telegram: evento «Cambio de precinto» (paso de precintos nuevos, resumen, item y, al aprobar, `precintos`/`precintosN` del servicio igual que `norm()` de la app); servicios y reportes de ejemplo visibles (las alertas automáticas los siguen ignorando); botón «🔗 Vincular otro usuario» en el menú de la sala.
- Sello de fotos: `ubiDe` («Ubicación de: …»). En fotos de la sala sin ubicación propia, el servidor usa el GPS más reciente del servicio (o el último reporte) y dice de quién es; con la ubicación del reporte, de quién salió.
- **«No aparece la opción de operador»**: las capturas del dueño muestran la v1.9.36; el vínculo de coordinador y operador en el mismo Telegram llegó en la 1.9.37.
- Pruebas: `v1938_ui.js` (10/10, incluye leer el código de barras), `v1938_servidor.php` (14/14).
- **Segunda unión con main**: la otra sesión volvió a publicar en main («Custodiapp 1.9.38: WhatsApp por OpenWA» + unión de esta rama hasta la 1.9.37). Se unió otra vez: código automático; de main entra `img_libera()` en `db.php` (imagedestroy es obsoleta en PHP 8.5 y su aviso rompía resultados; `lugar.php` ya la usa) y `LIC_VERSION` del panel pasa a 1.9.38; documentos y generados de esta rama.

---

## 1.9.37 · 18 de noviembre de 2026 (Claude) — Coordinador y operador en el mismo Telegram

**Pedido del dueño:** «tengo el mismo usuario de Telegram para coordinador y para operador pero no encuentro la manera de entrar como operador; pude entrar como coordinador».

**Causa:** cada Telegram guardaba un solo usuario de la sala (`tgs:<chat>` = un id); al vincular el segundo se borraba el primero, y `tgm_staff_candidato` solo ofrecía vincular si no había ningún usuario de la sala vinculado.

**Qué se hizo:**
- `tgs:<chat>` guarda una lista (JSON; el formato viejo, un id suelto, se sigue leyendo). `tgs_usuarios($chat)` devuelve los usuarios de la sala por rol; `tgs_usuario($chat)` el del rol elegido (`tgmodo`). `tgs_vincular` agrega a la lista; `tgs_desvincular` quita solo ese usuario; `tgs_chats` no repite el chat (y devuelve los ids como texto).
- `tgx_roles` incluye coordinador y operador a la vez; el selector muestra el nombre de cada uno y los botones «🔗 Vincular como …» de los usuarios de la sala de esa persona que aún no están vinculados (`tgm_staff_candidatos`, por usuario de Telegram o teléfono del perfil). `/start` lo ofrece una vez al día; el código va al correo de ESE usuario (`t:vinc:<id>`, solo si coincide con el Telegram).
- Prueba `v1937_telegram_dos_usuarios.php` (11/11). Problema encontrado en la prueba: los ids de chat usados como claves de un arreglo PHP se volvían números; corregido.

---

## 1.9.36 · 18 de noviembre de 2026 (Claude) — Fotos selladas en todo el sistema, con mini mapa

**Pedido del dueño:** «toda foto que se envíe por medio del sistema, bien sea apps o web, tenga esos datos de la persona y usuario que envía; mejora el formato y a la derecha, abajo, la ubicación en imagen; todo de manera sutil, que no sea intrusivo».

**Qué se hizo:**
- `servidor/lib/lugar.php`: `foto_sello($bytes, $d)` reemplaza a `foto_sellar` (que queda como compatibilidad). Velo degradado (de transparente a oscuro suave), texto a la izquierda en tamaños chicos (nombre y rol en amarillo, usuario en gris al lado; guía · placa · cliente; lugar; evento; fecha · coordenadas ±m; empresa · «Enviado desde …»), líneas largas a una segunda línea. Mini mapa abajo a la derecha: `foto_mapa()` une hasta 4 mosaicos de OpenStreetMap (zoom 16) centrados en el punto, con pin, crédito «© OpenStreetMap» y bordes redondeados; los mosaicos se guardan 30 días en `datos/mapas/`. `RCC_TILE_BASE` solo para pruebas.
- `foto_subir` (API): las imágenes de las carpetas «reportes» y «servicios» se sellan con `foto_datos_subida()`: quién, rol y usuario salen de la sesión (no del teléfono); guía, placa y cliente del servicio (`sid`); lugar con `lugar_nombre`; la hora es la de la toma si es razonable (≤7 días), si no la de subida. Firmas, logos y documentos de fichas no se sellan.
- App: ya no sella en el teléfono (`fotoSellada` quedó sin uso); cada foto guarda la posición y la hora de la toma y viaja con `fotoMeta()` (servicio, coordenadas o las del reporte, precisión, evento, canal). La cola de la app (`rcc-offline.js`) guarda esos datos y los envía como `sello`.
- Telegram usa el mismo formato (`tgr_sello` devuelve los datos; incluye el @usuario de Telegram).
- Pruebas: `v1936_fotos_selladas.php` (9/9, subida real por la API con mapas simulados) y `v1936_fotos_ui.js` (6/6). Muestra: `docs/comercial/foto-sellada-mapa.jpg`.

---

## 1.9.35 · 18 de noviembre de 2026 (Claude) — Lo de la app, también en Telegram

**Pedido del dueño:** «la sala debe informar también si aprobó o no el reporte como confirmación; impleméntale más cosas que ya estén en el sistema, que no se te quede nada. ¿Para operador y coordinador no hay menú en Telegram?».

**Qué se hizo:**
- Nuevo `servidor/lib/tg_mas.php`. `tgm_avisar_revision()`: aviso con tarjeta (evento, ubicación, motivo, quién revisó y cuándo) a quien hizo el reporte; su chat sale de `tgChat` o de su ficha (Telegram o teléfono). Lo dispara `sync` cuando un `propuestas/*/items/*` pasa de «pendiente» a «aprobado» o «rechazado» (aprobación desde la app) y también `tgs_aprobar`/`tgs_rechazar` (desde Telegram).
- Sala: `tgm_lista` (programados, entregados hoy), `tgm_historial` (12 reportes más recientes), `tgm_vencimientos` (mismas reglas que la barra de la app: 15 días), `tgm_gps` (equipos con señal y antigüedad), `tgm_resumen` (en curso, programados, entregados, reportes y críticas de hoy, por aprobar, pánico, documentos). Botones en el menú y comandos de texto.
- Custodio y chofer: `tgm_mi_servicio` (ruta, carga, precintos, chofer y custodios, paradas programadas con su estado), `tgm_mis_reportes`, `tgm_contacto` (teléfono, WhatsApp con el código de país, correo).
- **Menú de la sala**: sí existía, pero solo tras vincular el Telegram con el código de la app; por eso el dueño no lo veía. Ahora, si un coordinador u operador (por su usuario de Telegram o teléfono en el perfil) escribe /start sin vincular, se le ofrece «🔗 Vincular»: el código de 6 dígitos le llega a su correo registrado y se escribe en el chat (`tgm_enviar_codigo`, una vez cada 2 min).
- Prueba `v1935_telegram_mas.php` (17/17): incluye una aprobación real desde la app (por `sync`, con un servidor que usa el Telegram simulado). Problema encontrado: el WhatsApp de la sala escrito con 0 (0414…) no se pasaba al formato internacional; corregido.

---

## 1.9.34 · 18 de noviembre de 2026 (Claude) — Telegram: lugar con nombre y fotos selladas

**Pedido del dueño:** «cuando sala aprueba dice "Ubicación GPS (Telegram)" y debe decir la ubicación exacta con nombre del buscador; todas las fotos que se envían en Telegram deben tener impresas ubicación, hora, nombre de la persona que envía, en fin todo lo que lleva un reporte; mira qué más puedes implementar».

**Qué se hizo:**
- Nuevo `servidor/lib/lugar.php`: `lugar_nombre($lat, $lon)` con las mismas reglas que la app (`puntoCercano` + `viaCercana`): punto del catálogo a ≤200 m (exacto), si no dirección de OpenStreetMap o LocationIQ (clave de Integraciones → Mapas) + «· a X km de <punto>» (≤5 km). Caché 30 días en ajustes `geo:<lat4,lon4>`, 1,1 s entre consultas a OpenStreetMap, identificación genérica del cliente. `RCC_GEO_BASE` solo para pruebas.
- `foto_sellar($bytes, $lineas)`: GD + fuente DejaVu (incluida en `servidor/lib/fuentes/` con su licencia, protegida por `.htaccess`); reduce a 1600 px, franja oscura abajo, primera línea en negrita amarilla, líneas largas pasan a la siguiente. `tgr_sello()` arma las líneas del reporte; la foto del documento firmado dice «Entrega · Recibe: …».
- Telegram: la ubicación del custodio o chofer queda con nombre, `gpsQuien` = «Telegram de …», `fuenteGps` y `precision`; el GPS que elige la sala también se nombra; `tgs_aprobar` nombra los reportes viejos genéricos. Tarjeta de aprobación y correo del servidor con «GPS de … (±m)»; en la app el dato «Posición del GPS de» muestra la precisión.
- Prueba `v1934_telegram_lugar_fotos.php` (11/11). Muestra: `docs/comercial/telegram-foto-sellada.jpg`.

---

## 1.9.33 · 18 de noviembre de 2026 (Claude) — Dos custodios en todo

**Pedido del dueño:** «recuerda que cuando hay 2 custodios deben salir 2 custodios tanto en el reporte como en los PDF como en los links, etc.».

**Qué se hizo:**
- App: `escsDe(s)`, `escNoms(s)` y `escLbl(s)` (custodio 1 y 2, respetando «sin custodio»). Se usan en `shareTxt` (WhatsApp), `tgHtml` (Telegram), correo del reporte (fila «Custodios» con los dos; en el HTML uno por línea), `informeHtml` y `cumplidoHtml` (PDF: bloque «Custodio 2»), ficha del servicio (una ficha por custodio con sus botones de contacto), `idCard`, `mapaSelHtml`, línea de tiempo, lista de entregados (`entlFila`), Excel (misma columna, nombres y teléfonos separados por «·»), buscadores (`srvMatch`, lista, entregados, búsqueda global por nombre, documento o vehículo del custodio 2), estadísticas por custodio, `svsDe` (chats), `gpsExtSrv` e historial de cambios.
- Servidor: enlace público de seguimiento (`escolta2` en la API pública y «Custodios» en `seguimiento.js`), API externa (`custodio2`), pánico (texto, Telegram y correo con «Custodios del servicio»), alerta de pánico a la sala por Telegram (Custodio 2) y correo/Telegram que arma el servidor (filas Chofer y Custodios).
- Traducciones: «Carga» faltaba en inglés en el enlace público; «Custodio 2» ahora es «Escort 2» / «Escolta 2».
- Prueba `v1933_dos_custodios.js` (12/12), incluye abrir el enlace público en el navegador.
- **Problema encontrado en la prueba completa:** «Paradas programadas: editor» falló 2/9 de forma repetible. Causa: al tocar «Agregar parada» el foco iba a la fila nueva 30 ms después (setTimeout); si en ese lapso se escribía en otro campo, el foco tardío se lo quitaba y el texto caía en la parada nueva. Ahora se redibuja forzado y el foco va en el acto. 9/9 tres veces seguidas.

---

## 1.9.32 · 18 de noviembre de 2026 (Claude) — Telegram con botones, dinámico e intuitivo

**Pedido del dueño:** «¿todas las acciones pueden estar en botones como siempre lo hemos venido haciendo? Que el flujo sea perfecto, dinámico e intuitivo».

**Qué se hizo:**
- **Pantallas en el mismo mensaje**: al tocar un botón, `tgr_enviar` edita el mensaje tocado (`editMessageText`, `tgr_editar_desde` desde el receptor de botones); si la respuesta necesita teclado de respuesta (ubicación), quita los botones viejos y envía una nueva. «Última ubicación» envía el mapa y la tarjeta debajo.
- **Reporte**: cada paso es una función (`tgr_pedir_ubi/evento/detalle/recnom/recdoc/firma/fotos`) con **⬅️ Atrás** (`tgr_atras`, conserva lo respondido) y **✖ Cancelar**; en la ubicación del custodio, «Atrás» y «Cancelar» van en el teclado junto a «Enviar mi ubicación». Eventos en dos columnas. **Respuestas rápidas** del detalle por evento (`TGR_FRASES`). Al terminar o cancelar: «📝 Otro reporte» / «☰ Menú».
- **Sala**: cola de aprobación en **una tarjeta** (`tgs_pend_lista($i)`, «1 de N», anterior/siguiente); aprobar o rechazar pasa al siguiente en la misma tarjeta. **No enviar** con motivos en botones (`TGS_MOTIVOS`), escribir otro o «Volver al reporte». Ficha con «⬅️ En curso»; menú con «🔎 Buscar guía o placa»; avisos al custodio con «Menú» / «Nuevo reporte»; el «Cancelar» del pánico vuelve al menú.
- Pruebas: `v1932_telegram_botones.php` (19/19). Las de Telegram anteriores ahora cuentan también los mensajes editados.

---

## 1.9.31 · 18 de noviembre de 2026 (Claude) — El bot de Telegram según el rol

**Pedido del dueño:** «al inicio muéstrame un menú de cómo quiero interactuar: como operador, custodio, chofer o coordinador, teniendo en cuenta que ese usuario de Telegram puede tener varios roles; si solo es custodio, que se le muestre solo el menú de custodios; lo mismo para visitantes, operadores y coordinadores».

**Qué se hizo:**
- Nuevo `servidor/lib/tg_roles.php`: `tgx_roles` (sala vinculada → coordinador u operador; fichas de custodio y de chofer, `tgr_personas` ahora devuelve todas; visitante o destinatario por `bot_persona`), `tgx_modo` (rol elegido en el ajuste `tgmodo:<chat>`), `tgx_actor` (quién hace el reporte), selector «¿Cómo quiere usar el bot?», menú de cada rol, «🔄 Cambiar de rol» (/rol), /ayuda del rol y **comandos de Telegram por chat** (`setMyCommands` con `scope` de chat; los generales /start y /menu se cargan una vez).
- El reporte por Telegram y la búsqueda de la sala respetan el rol elegido: como chofer solo ve sus servicios de chofer, y como custodio los de custodio; la sala solo atiende cuando está en modo coordinador u operador.
- Al vincular la sala queda en modo coordinador u operador; al compartir el número se muestra el menú (o el selector).
- Prueba `v1931_telegram_roles.php` (16/16). Las de Telegram anteriores siguen pasando.

---

## 1.9.30 · 18 de noviembre de 2026 (Claude) — Alertas por Telegram y correo con historial

**Pedido del dueño:** «¿qué más te falta? continúa con todo lo que te falte» (lo pendiente de la 1.9.29 y alertas para la sala por Telegram). Se trabajó en una copia aparte (git worktree) mientras corrían las pruebas de la 1.9.29, como pidió el dueño («no detengas las pruebas, lo nuevo lo vas dejando en cola»).

**Qué se hizo:**
- `servidor/lib/panico.php` (nuevo): `panico_alertar()` reúne el aviso de pánico (Telegram y correo a los destinatarios marcados para todos, bitácora) que estaba dentro de la API; la usan la app (`panico`) y el bot.
- Bot: **/panico** (también /sos) para custodios y choferes: botón «CONFIRMAR PÁNICO» por servicio en curso, ubicación = la última de su Telegram (<15 min) o la posición en vivo del servicio, una alerta por minuto como máximo, y pide compartir la ubicación en tiempo real. La bienvenida (/start) lo explica.
- Sala por Telegram: `tgs_alerta_panico` (tarjeta + mapa + botones) y `tgs_alerta_novedad` (novedad crítica). La novedad crítica se detecta en `sync` (reporte nuevo con estado «novedad», se envía después de guardar) y al publicar desde Telegram.
- Correo del servidor (`tgs_correo_args`) con **historial completo** del servicio en texto y en HTML (debajo de los datos del reporte: `correo_plantilla` acepta `$despues`). Resuelve el pendiente de la 1.9.29.
- Empaquetador: no incluye los zips de entrega copiados a la raíz del proyecto (la 1.9.29 salió primero con 14,8 MB por eso; se rehízo con 7,9 MB antes de enviarla).
- Prueba `v1930_telegram_alertas.php` (10/10).

---

## 1.9.29 · 18 de noviembre de 2026 (Claude) — Todo por Telegram: ubicación en tiempo real y sala de control

**Pedidos del dueño:** «¿podemos usar la ubicación en tiempo real de Telegram para ubicarlo constantemente, aparte de la app?» y «los coordinadores y operadores también pueden aprobar o enviar reportes por Telegram, cada uno con su menú; Telegram debe ser la alternativa si no hay datos (muchos planes lo dan gratis); que todo el sistema se pueda manejar por Telegram».

**Qué se hizo:**
- **Ubicación en tiempo real** (`tg_reporte.php` → `tgr_vivo`): el mensaje con ubicación y cada actualización (`edited_message`) entran por `gps_punto()` en un equipo propio «tg-<id>» (protocolo `telegram`, asignado al custodio o chofer). El webhook y `getUpdates` ahora piden `edited_message` (`tg_wh_v` = 4 lo corrige solo una vez en webhooks viejos). La posición en vivo del servicio se renueva al ritmo de la persona (como la app). En la app, `gpsDelServicio` lista todos los GPS de cada persona (antes solo el más reciente) y el nombre dice «· Telegram».
- **Sala por Telegram** (nuevo `servidor/lib/tg_sala.php`): vínculo con código de un solo uso de 10 min (`tg_sala` en la API, tarjeta en Mi cuenta), guardado en ajustes `tgs:<chat>`/`tgsu:<usuario>` y comprobado en cada mensaje (usuario activo, rol coordinador u operador); 5 intentos fallidos por hora. Menú con por aprobar, enviar reporte, en curso, novedades y búsqueda por guía o placa. Aprobar publica el reporte con las mismas reglas que la app (`tgs_publicar`: resumen del servicio, permanencia/demora, inicio y entrega, bloqueo por documentos vencidos, avisos de salida/entrega) y **el correo al cliente lo arma el servidor** (`tgs_correo` con `correo_plantilla`, fotos adjuntas y Telegram a los destinatarios). Rechazar pide el motivo. Quien envió el reporte por Telegram recibe el resultado. Cada reporte nuevo por aprobar (desde la app, vía `sync`, o desde Telegram) se avisa al instante a la sala vinculada.
- **Formato de todos los mensajes del bot** (pedido: «todo lo que se haga en Telegram debe ir con formato bien estructurado»): `tgr_enviar` manda HTML de Telegram (si Telegram rechaza el formato, reenvía en texto simple); lo que escribe la gente pasa por `tgh()` (escapado). Tarjetas (`tgr_tarjeta`: título en negrita, separador y filas «ícono **Etiqueta:** valor»), avisos (`tgr_aviso`), pasos numerados del reporte («📝 Nuevo reporte · Paso 2 de 5» con la guía elegida) y **resumen del reporte antes de enviarlo**. Menú de la sala, reportes por aprobar, servicios en curso, detalle del servicio, última ubicación, confirmaciones, bienvenida (/start explica /reporte y la ubicación en tiempo real al custodio o chofer), /ayuda, y el aviso por Telegram a los destinatarios del cliente cuando el reporte sale del servidor. Vista previa con mensajes reales: `docs/comercial/telegram-vista-previa.png`.
- Pruebas: `v1929_telegram_vivo.php` (10/10), `v1929_telegram_sala.php` (19/19, incluye formato y escapado), `v1929_ui.js` (8/8). En `v1926_telegram_reporte.php` se leen los textos sin etiquetas y se ajustó una frase.

**Pendiente:** el correo que arma el servidor es más simple que el de la app (sin el historial completo del servicio). La app sigue enviando el suyo cuando el reporte se aprueba desde la app.

---

## 1.9.28 · 18 de noviembre de 2026 (Claude) — Habilitar o editar en Usuarios actualiza la ficha

**Pedido del dueño:** «si habilito un custodio o lo edito, también debe editarse en el panel de Custodios: cada persona tiene un id interno».

**Qué se hizo:**
- `escolta_habilitar`: con `escoltaId`, copia a la ficha (`escoltas/` o `conductores/`) el nombre, el documento, el teléfono, el correo y el Telegram escritos, y llama a `fichas_propagar` (servicios y GPS). Todo en una transacción.
- `usuario_editar`: ya actualizaba la ficha, pero no los servicios; ahora también llama a `fichas_propagar`.
- Pedido siguiente del dueño: «si elimino choferes o custodios, ¿por qué no se eliminan del panel de Usuarios?». Ahora, al borrar la ficha en Custodios o Choferes (operación `delete` de `sync`, coordinador u operador), se llama a `purgar_persona`: se eliminan su usuario, sus sesiones, su perfil, su invitación y sus chats. El aviso dice «…eliminado, también de Usuarios» (es/en/pt). Antes solo funcionaba en el otro sentido (borrar en Usuarios borraba la ficha).
- Prueba `v1928_usuario_ficha.js` (8/8).

---

## 1.9.27 · 17 de noviembre de 2026 (Claude) — Error grave: el panel no entregaba actualizaciones

**Problema del dueño:** al actualizar, «No se pudo descargar la actualización».

**Causa (error mío en 1.9.24):**
- en `licencias/descargar.php` agregué el comentario `// 1.9.24: …` en la misma línea, antes de `$d = lic_leer(); $ok = false;`, así que esa parte quedó comentada;
- sin `$d`, ningún cliente coincidía y el panel respondía 403 a todos;
- la prueba `v1924_vitalicia.php` solo revisaba que el texto existiera, sin descargar de verdad.

**Qué se hizo:**
- Línea corregida. `descargar.php` ahora dice el motivo del 403: clave que no existe, licencia vencida o suspendida, versión solo para piloto, o archivo que falta.
- El actualizador del sistema muestra el código y el motivo que devuelve el panel.
- Nueva prueba `v1927_descarga.php` (7/7), que descarga de verdad con `php -S`.
- Revisé el resto del código buscando otros casos de código detrás de un comentario `//`: no hay.

**Lección:** una prueba que solo busca texto en el código no prueba que funcione; las rutas críticas (descarga, ingreso) se prueban ejecutándolas.

**Para el dueño:** primero actualizar el panel de licencias con `rastreo-licencias.zip` (Actualizar este panel), después publicar la 1.9.27 y actualizar los sistemas.

---

## 1.9.26 · 17 de noviembre de 2026 (Claude) — Reportes por Telegram

**Pedido del dueño:** que choferes y custodios puedan enviar reportes por Telegram con todo lo que pide la app (ubicación, fotos, firma).

**Qué se hizo:**
- `servidor/lib/tg_reporte.php`:
  - conversación por estado (`ajuste tgr:<chat>`, dura 30 min): `/reporte` → servicio → ubicación (`request_location`) → evento → detalle → fotos → Listo;
  - en la entrega: nombre y documento de quien recibe, más la foto del documento firmado (obligatoria);
  - `tgr_persona` reconoce a la persona por el usuario o el teléfono de Telegram de su ficha (`escoltas` / `conductores`);
  - `tgr_foto` descarga la foto con `getFile` y la guarda en el almacén de fotos;
  - `tgr_crear` escribe en `propuestas/<uid>/items` (el uid es el de su usuario de la app o `tg-<id>`), así que la sala lo ve en «Reportes por aprobar».
- `telegram.php`: los botones `r:…` y los mensajes de una conversación abierta van primero a `tgr_*`; si no, sigue el bot de consultas.
- Prueba `v1926_telegram_reporte.php` (12/12), con un Telegram simulado.

**Limitación:** Telegram no permite firmar en pantalla; la firma se reemplaza por la foto del documento firmado.

---

## 1.9.25 · 17 de noviembre de 2026 (Claude) — Paradas programadas mejoradas

**Pedido del dueño (aprobado):** elegir las paradas del catálogo, con hora y tiempo permitido, marcarlas cumplidas con el GPS y avisar si se pasa del tiempo.

**Qué se hizo:**
- **Formulario:** `parEditor` (una fila por parada: buscador `dl_ubic`, hora, minutos, quitar), `parLista`/`parSync`. Los nombres siguen en `paradasTxt`, así que las rutas habituales y el resumen funcionan igual.
- Al guardar: `paradasP` = `[{n, hora, min, coords}]`, con las coordenadas del punto de control o de la ciudad (`parCoords`).
- **Servidor:** `gps_paradas` en `gps_actualizar_servicio`, con cada posición y antes del límite de frecuencia: a 300 m o menos anota `llego`, a más de 500 m anota `salio` (`paradasEst`). `gps_dist_m` calcula la distancia (haversine).
- **Detalle:** `parEstadoHtml` muestra ✓ llegó y salió con los minutos, ⚠ si pasó del tiempo permitido, «pendiente», o «sin coordenadas».
- Pruebas `v1925_paradas.php` (8/8) y `v1925_paradas_ui.js` (9/9).

**Reporte de la sala (pedido del dueño):**
- la botonera de GPS del reporte (`gpsBotonesHtml`) ahora sale también con un solo GPS y reemplaza el botón suelto «Ubicación del GPS», igual que en la revisión;
- antes solo salía con 2 GPS o más;
- `v1922_varios.js` pasó a 12/12.

**Pendiente:** alerta en la campana cuando se pasa del tiempo en una parada (hoy se ve en el detalle); parada no programada como alerta propia.

---

## 1.9.24 · 17 de noviembre de 2026 (Claude) — Licencia vitalicia

**Pedido del dueño:** vender una licencia vitalicia que no dependa del panel, atada a un solo dominio, con actualizaciones para siempre.

**Qué se hizo:**
- **Panel:**
  - en el cliente, «Tipo de licencia» (membresía o vitalicia); la vitalicia exige el dominio;
  - al guardar, `lic_vit_emitir` firma con Ed25519 (`lic_par`) el cuerpo `{t:"vit", emp, dom, off:[funciones apagadas], em, n}` → clave `VIT-<b64url cuerpo>.<b64url firma>`, que se muestra para copiar;
  - `lic_estado`: una vitalicia nunca vence (solo puede quedar suspendida);
  - `descargar.php` acepta también la clave vitalicia.
- **Instalación:**
  - `licencia_estado`: con una clave `VIT-` llama a `licencia_vitalicia`, que verifica la firma con la clave pública fija (`config` → `lib/licencia_pub.php` → base de datos), el dominio (también subdominios y `www`) y las funciones apagadas, sin red;
  - `licencia_clave_cfg` conserva las mayúsculas y minúsculas de la vitalicia (antes todo pasaba a mayúsculas).
- **Instalador:**
  - `inst_clave` e `inst_vit`: no pasa la clave a mayúsculas y la comprueba con `lib/licencia_pub.php`;
  - la URL del panel queda opcional.
- Prueba `v1924_vitalicia.php` (11/11).

**Limitación:** una vitalicia no se puede suspender a distancia; suspenderla en el panel solo corta las actualizaciones.

---

## 1.9.23 · 17 de noviembre de 2026 (Claude) — Teclado, ingreso con código y aviso de vencidos

**Problemas del dueño (app móvil):**
- el teclado se cerraba solo al escribir en un formulario;
- al validar el código de verificación volvía a pedir el usuario;
- el aviso de documentos vencidos tocaba los botones en los modos de vista.

**Causas y arreglos:**
- **Teclado:** `render()` reemplaza el DOM. Con una sincronización o una señal del GPS mientras se escribe, Android cierra el teclado aunque el foco se restaure.
  - Ahora, en pantallas táctiles y dentro de un `<form>`, si hubo tecleo en los últimos 3 s el redibujo espera (`TECLEO`, `escribiendo()`). Se hace al dejar de escribir o al salir del campo.
  - Los buscadores (fuera de formularios) siguen al instante.
- **Ingreso:** `rcc-offline.js` → `pedirIngreso` se llamaba en cada sincronización con 401 y recreaba la pantalla de ingreso, con el estado en blanco. Ahora no hace nada si `#rcc-login` ya existe.
- **Aviso de vencidos:** `.venc-ini` en bloque, máximo 2 líneas, sin desbordarse.
- Prueba `v1923_teclado_ingreso.js` (6/6).

**Nota:** «elegir la ubicación más reciente, la del custodio o la del chofer» al hacer el reporte desde la sala ya está en 1.9.22 (botones en el bloque principal). La captura del dueño era de un servidor en 1.9.20.

---

## 1.9.22 · 17 de noviembre de 2026 (Claude) — Ajustes de uso con capturas del dueño

**Pedidos:**
- el chofer con 2 custodios solo veía uno;
- «Pantalla encendida» asustaba (parecía que agotaba la batería);
- no había aviso sin señal;
- la barra del teléfono quedaba oscura en el ingreso;
- el precinto no debía estar en la entrega y debía ir aparte de las fotos;
- el contenido se veía cortado bajo el encabezado;
- en la lista, la ruta debía ir al lado de la hora;
- dónde quedan las descargas en las apps; copiar y pegar no funcionaba;
- la entrega desde la sala debía tener los botones de GPS de la revisión.

**Qué se hizo:**
- `filaContacto`: lista a todos los custodios (`escolta`, `escolta2`); el custodio ve también a su compañero. Etiqueta «Custodios» o «Chofer y custodios».
- `gtSinRed` cuenta los puntos pendientes del GPS nativo. Sin señal siempre hay aviso: con SMS «se envía sola por SMS cada N minutos»; sin SMS «se guardan y se envían al volver». La versión web dice «GPS en vivo…».
- Barra de estado: `capacitor.config.json` → `plugins.SystemBars.style = "DARK"`, y `rcc-offline.js` llama a `SystemBars.setStyle({style:"DARK"})` al abrir y al volver.
- Reporte: «Fotos (opcional)» y «Cambio de precinto (solo si lo cambió)» separados; la entrega no tiene precinto. `gpsBotonesHtml` pone un botón por GPS en el bloque principal (reporte y entrega) y reemplaza la lista desplegable.
- Encabezado: `--rjh` (alto de la barra de la hora) más `--hdrh`; `.sala.stk` y `.md-l` se pegan debajo de ambas (antes `70px` fijos se montaban con el encabezado alto de la app). Se agregaron `scroll-padding-top` y una sombra bajo la barra de la hora.
- Lista: la ruta abreviada va en la fila de la fecha, junto a la hora (columna 2, con espacio).
- Descargas:
  - `downloads.save`: en Android usa `RccGps.guardarArchivo` (MediaStore → Descargas/Custodiapp); en iPhone, `navigator.share` con el archivo;
  - `bajarBlob` reúne el CSV y «Mis datos»;
  - Electron: `will-download` guarda en Descargas con una notificación que abre la carpeta.
- Portapapeles: menú «Edición» en Electron (en Mac, sin él, Cmd+C y Cmd+V no funcionan) y permiso `clipboard-read`.
- Prueba `v1922_varios.js` (11/11). Se ajustaron `v1918_vistas.js` (ruta junto a la hora) y `v1920_formularios.js` (11/11).

**Pendiente:**
- recompilar las apps (Android: `guardarArchivo` y SystemBars; escritorio: menú Edición y descargas);
- paradas mejoradas y licencia vitalicia;
- reportes por Telegram (propuesta al dueño).

---

## 1.9.21 · 17 de noviembre de 2026 (Claude) — Volver de «Destinatario» en Nuevo usuario; app de Mac firmada ad hoc

**Problema del dueño:** en Usuarios → Nuevo usuario, al tocar «Destinatario» se abría el formulario de destinatarios y no había forma
de volver a Operador o Coordinador. Además, la app de Mac aparecía como «dañada».

**Qué se hizo:**
- `invRoles()` e `invRolSeg()` comparten los botones de rol.
  - `destForm` los muestra cuando se llegó desde «Nuevo usuario» (`dest.desdeUsr`) y no al editar un destinatario.
  - Al tocar otro rol se vuelve a `inv` con el nombre, el correo, el teléfono y el Telegram ya escritos.
- `escritorio/package.json`: `mac.identity = "-"` (firma ad hoc).
  - Sin firma, macOS en Apple Silicon marca la app como dañada.
  - Para que abra sin ninguna advertencia hace falta Developer ID y notarización (cuenta de Apple Developer).
- Compilación de las apps lanzada sin dirección de servidor (run 44148736289).
- Prueba `v1920_usuario_rol.js` (5/5).

**Pendiente:** paradas mejoradas y licencia vitalicia (1.9.22).

---

## 1.9.20 · 17 de noviembre de 2026 (Claude) — Formularios ordenados, chat con todos y servidor fijo en las apps

**Pedidos del dueño:**
- reordenar «Nuevo servicio» (destinatarios al final);
- simplificar «Ingresar reporte» uniendo evento y detalle con la ubicación;
- ordenar «Registrar entrega»;
- que la sala pueda abrir un chat con cualquier custodio o chofer (el buscador «no funcionaba»);
- que las apps pidan el servidor una sola vez, sin poder cambiarlo y comprobando que está conectado.

**Qué se hizo:**
- `ubiForm`:
  - **Reporte normal:** bloque «Reporte» abierto (ubicación, estado, GPS, evento, detalle). Cerrados: «Más datos (opcional)» (velocidad, vía, hora y GPS a usar) y «Precintos y fotos (opcional)».
  - **Entrega:** «Quién recibe» → «Firma y fotos» → «Ubicación y evento» → «Más datos». `firmaHtml` se separó en `firmaCanvasHtml` y `recibeHtml`.
- **Nuevo servicio:** Servicio, Carga y programación, Camión, Chofer, Custodio, Precintos (ahora marca «Pendiente»), Paradas, Mercancía, Fotos, Observaciones y Destinatarios. Los destinatarios van cerrados, con un resumen como «2 destinatarios · correo, Telegram».
- **Chat:** la lista solo tenía a quienes estaban en ruta o ya tenían conversación, por eso el buscador no encontraba a los demás.
  - `escChatsC` agrega a todos los custodios y choferes con acceso a la app (invitaciones con `escoltaId`, fichas activas).
  - El buscador mira nombre, tipo, documento, placa y guía.
- **Apps:**
  - la última compilación se lanzó con la dirección del servidor escrita, por eso no la preguntó;
  - ahora, compiladas sin dirección, la piden una vez y exigen que responda como Custodiapp (`estado` con versión) e instalado;
  - escritorio: se quitó «Cambiar servidor…» y `rcc:guardar` no reemplaza una dirección ya guardada. «Servidor y conexión…» solo la muestra y comprueba la conexión;
  - móvil: se quitó `?cambiar`;
  - si al abrir no hay internet, igual abren: trabajan con los datos guardados y muestran «Sin conexión».

**Pruebas nuevas:** `v1920_formularios.js` (9/9), `v1920_chat_contactos.js` (9/9), `v1920_apps_servidor.js` (10/10).

**Pendiente (aprobado por el dueño, siguiente versión):**
- paradas mejoradas: catálogo con buscador, hora y tiempo permitido, cumplidas con GPS, alertas;
- licencia vitalicia: clave firmada atada al dominio, actualizaciones para siempre.

---

## 1.9.19 · 17 de noviembre de 2026 (Claude) — Pendientes de seguridad

**Pedido del dueño:** «has lo que queda pendiente» (lista de seguridad que se le dio después de la 1.9.18).

**Qué se hizo:**
- **Doble factor fuerte para coordinadores** (`config/general.seguridad.adminFuerte`; `dos_fuerte_*` en `lib/auth.php`; ingreso en `api/index.php`):
  - con la opción encendida, el coordinador que tiene app o passkey solo puede entrar con ellas (no se aceptan códigos por correo, SMS, WhatsApp ni Telegram);
  - quien no tiene ninguna dispone de 7 días (`fuerte_plazo:<uid>`; `yo` devuelve `fuerte_dias` y la app muestra el aviso). Vencido el plazo, no entra (403) hasta que el coordinador principal le restablezca la verificación;
  - no puede quitar su último método fuerte. Un equipo de confianza ganado con un código por correo no se salta la app (`2fa_dispF`);
  - quien enciende la opción debe tener ya app o passkey, para no quedar por fuera. Emergencia: `'dos_fuerte_off' => true` en `config.local.php`.
- **Aviso de equipo nuevo** (`lib/avisos.php`):
  - huella del equipo más los 3 primeros bloques de la IP; se guardan las últimas 20 por usuario en `av_eq:<uid>`;
  - con una huella nueva, el aviso va en rojo y queda en la bitácora (`ingreso_equipo_nuevo`). Si es un coordinador, también le llega al coordinador principal;
  - la primera vez de todas no cuenta como «nuevo».
- **Clave de firma de licencias separada:**
  - `servidor/lib/licencia_pub.php` (fuera del manifiesto de integridad) lleva la clave pública del panel. Al publicar, el panel la escribe en el ZIP (`lic_zip_fijar_pub`), y `empaquetar.py` la toma de `marca/licencia_pub.txt` si existe;
  - con esa clave, `licencia_firma_ok` solo acepta Ed25519: una respuesta hecha con el HMAC de la clave de licencia, o firmada con otra llave, se rechaza;
  - el panel muestra la clave pública en «Cómo conectar una instalación».
- **CSP:**
  - el instalador manda su política con nonce y sus `onclick`/`onchange` pasaron a `data-*` con delegación; `.htaccess` quita la política general solo para él;
  - el `.htaccess` del panel de licencias usa `setifempty` y ya no permite scripts en línea (antes pisaba la política con nonce de `index.php`).
- El mensaje del servidor por documentos vencidos sale en el idioma de quien envía (`fichas_vencidas($s, $idioma)`).
- `HARDENING.md` §8 al día; traducciones en/pt.

**Pruebas nuevas:** `v1919_dos_fuerte.js` (10/10), `v1919_equipo_nuevo.php` (9/9), `v1919_licencia_pub.php` (9/9), `v1919_csp.js` (6/6);
`v1918_vencidos.js` pasó a 9/9.

**Reportes a 20 o más destinatarios** (pedido del dueño):
- Antes, un reporte salía como un solo correo con todos los destinatarios a la vista en «Para».
- Ahora `correo_procesar_cola`:
  - limpia la lista (sin repetidos ni inválidos; tope `CORREO_MAX` = 200);
  - envía en grupos de `CORREO_GRUPO` = 40 con copia oculta (SMTP: el «Para» muestra al remitente; `mail()`: encabezado Bcc; Brevo y Resend: campo `bcc`);
  - anota en `carga._ok` a quién ya le llegó, para que el reintento de un grupo fallido no repita.
- Con un solo destinatario se envía igual que antes.
- Prueba `v1919_correos_muchos.php` (8/8), con un SMTP simulado.

**Carrera en correos duplicados:** la batería completa falló una vez («8 envíos simultáneos del mismo correo: 2 en la cola»).
- Antes se encolaba el correo y después se registraba la operación.
- Ahora se reserva primero la operación (clave única) y solo quien la gana encola. Si el encolado falla, se libera la reserva y se responde
  «reintentar».
- `v1915_duplicados_gps.js` pasó 5 veces seguidas.

**Hallazgo:** el ingreso «sin clave» pone siempre `$sinClave = true`, así que los «equipos de confianza» nunca se saltan la verificación. No se
cambió (es más seguro así); la regla nueva solo protege si algún día se vuelven a recordar equipos.

**Pendiente:** licencia vitalicia (propuesta al dueño, sin construir); nginx: excluir `instalar.php` de las cabeceras del sitio o instalar antes.

---

## 1.9.18 · 17 de noviembre de 2026 (Claude) — Fichas por id, documentos vencidos, GPS de todos y Telegram 403

**Pedidos del dueño:** (1) la lista de En Ruta y Entregados en celular: la hora de 12 h se montaba sobre la ruta; (2) en la app de
Android la pantalla de ingreso quedaba debajo de la barra del teléfono; (3) Telegram: «Wrong response from the webhook: 403 Forbidden»;
(4) al cambiar el nombre de un custodio o chofer, los servicios (también los entregados) y el GPS seguían con el nombre viejo;
(5) botón «Guardar todo» en los formularios por módulos; (6) no dejar iniciar un servicio con seguro o permisos vencidos; (7) ciudades
con estado o referencia para ubicarlas bien, y editar y eliminar rutas habituales, ciudades y puntos; (8) con 2 custodios y chofer,
tomar la ubicación más reciente de los tres, y al revisar un reporte poder traer la de cualquiera; (9) buscador al habilitar custodio o chofer.

**Qué se hizo:**
- Lista en celular (`app/rastreo.html`, regla `@container (max-width:760px)` de `.srow.lst`): guía y empresa juntas arriba, estado a la
  derecha; abajo, fecha y hora a la izquierda (con puntos suspensivos si no cabe) y la ruta a la derecha.
- Ingreso en la app (`servidor/rcc-offline.css`): `#rcc-login` deja el alto de `env(safe-area-inset-top)` y lo pinta con el color del
  encabezado. Los modales (`.pmodal`) también respetan las zonas seguras.
- Telegram (`servidor/lib/telegram.php`, `servidor/api/index.php`):
  - Causa probable: al reinstalar se escribe un `config.local.php` nuevo sin `telegram_secreto` (o con otro), pero el webhook sigue
    registrado con la clave anterior; el sistema responde 403 a cada mensaje.
  - El sistema anota sus propios rechazos (`tg_wh_rechazo_anotar`). Si Telegram informa 403/401 y el sistema rechazó algo en las últimas 48 h,
    `tg_webhook_reparar` vuelve a registrar el webhook con la clave vigente (y crea una si falta). Lo hace el diagnóstico y, como máximo cada 10
    min, la lectura periódica.
  - Si el sistema no rechazó nada, el 403 lo dio el servidor web: el diagnóstico culpa al cortafuegos (aaPanel WAF/anti-CC, Cloudflare,
    ModSecurity), da las IP de Telegram y propone «Usar sin webhook», que ya no se reactiva solo (`tg_wh_off`).
  - Un error de hace más de una hora ya no se muestra como falla actual.
- Fichas por id (`servidor/lib/docs.php` → `fichas_propagar`, llamada en `sync` después de guardar):
  - Al cambiar `escoltas/X`, `conductores/X` o `camiones/X` se copian **solo los campos que cambiaron** a todos los servicios que lo llevan
    (escolta, escolta2 o conductor por `escId`/`conId`; camión por `camId` o, en servicios viejos, por la placa anterior).
  - Se renombra el GPS asignado (`gps_dispositivos.asig_nombre`) y el chat con la sala. Queda en la auditoría.
  - Los servicios ahora guardan `camId` cuando el camión se eligió de la lista.
- Documentos vencidos (`fichas_vencidas` en `docs.php`; `vencInicio` en la app):
  - Licencia, SOAT, tecnomecánica y porte de arma (si es armado) del custodio y del custodio 2; licencia y certificado médico del chofer;
    SOAT y tecnomecánica del camión.
  - El servidor rechaza el reporte «Inicio de ruta» de un servicio sin iniciar, también si viene del teléfono del custodio. La app avisa en el
    formulario del reporte y en Itinerario.
- «Guardar todo» en las fichas de custodio y chofer: guarda todos los módulos (los datos de los módulos cerrados ya estaban en el borrador)
  y cierra. Se conservan los botones de cada módulo.
- Habilitar custodio o chofer: el `<select>` se cambió por el buscador `pkHtml` (nombre, documento o placa; marca quién ya tiene acceso).
- GPS de todos:
  - `gpsDelServicio` incluye al custodio 2. En la revisión hay un botón por cada GPS más «Más reciente», y la posición guarda de quién es.
  - Servidor: `gps_servicio_persona` reconoce al custodio 2 y al chofer por su id. Antes, al teléfono del custodio 2 se le pedía apagar el
    GPS (`X-RCC-Detener`) porque no figuraba como activo.
- Rutas y ciudades:
  - Editar ruta habitual (en su lugar, sin duplicar).
  - Editar y eliminar ciudades, también las predefinidas: se ocultan con `catalogo.ciudadesOcultas` y, si se editaron, queda la versión
    corregida.
  - El nombre nuevo llega a las rutas (origen, destino y paradas) y a los servicios.
  - El estado o referencia se usa al geocodificar y se busca también al escribirlo.
  - Los puntos de control ya tenían Editar y Eliminar.
- Traducciones en/pt de todo lo nuevo; reglas en `i18n_extra.py` para los textos con nombres y fechas.

**Pruebas nuevas** (en `herramientas/pruebas_todas.py`):
- `v1918_vistas.js` (21/21): lista en 360, 412 y 1366 px con hora de 12 h; ingreso con zona segura.
- `v1918_telegram_webhook.php` (12/12): Telegram simulado.
- `v1918_fichas.js` (11/11): propagación por id, entregados, placa vieja, GPS y lo corregido a mano.
- `v1918_vencidos.js` (8/8): servidor y pantalla.
- `v1918_ui.js` (22/22): Guardar todo, buscador, GPS de los tres y rutas y ciudades.

**Problemas encontrados:**
- El servidor de pruebas sirve una copia de `servidor/`: hay que volver a copiar los archivos PHP cambiados antes de correr una prueba
  suelta (`pruebas_todas.py` lo prepara limpio).
- El nombre de las ciudades predefinidas incluye el estado («Caracas (Distrito Capital)»).

**Pendiente:**
- El detalle del documento vencido en el mensaje del servidor queda en español (va con el nombre de la persona). La pantalla sí lo traduce
  ítem por ítem.
- Sin cambios nativos en esta versión: no hace falta recompilar la app para lo de esta entrega. La zona segura del ingreso sí se ve en la
  app al actualizar el servidor, porque la app carga el CSS del servidor.

---

## 1.9.17 · 17 de noviembre de 2026 (Claude) — Barra de estado del teléfono legible

**Problema del dueño** (captura en Android): la barra de arriba, con la hora y las notificaciones, no se distinguía: íconos negros sobre el azul oscuro del encabezado. Preguntó además si el aviso verde del GPS estaba cortado. No lo estaba: la pantalla estaba desplazada y el comienzo del aviso quedaba bajo la barra superior fija.

**Causa:**
- La app apunta al SDK 36. Android 15+ obliga a dibujar de borde a borde, así que el encabezado `#16202b` queda detrás de la barra de estado.
- El tema de Capacitor (`Theme.AppCompat.DayNight.NoActionBar`) pone íconos oscuros cuando el teléfono está en modo claro.
- En iPhone, la plantilla deja `UIViewControllerBasedStatusBarAppearance = true` con el estilo por defecto, que es texto oscuro.

**Qué se hizo:**
- `movil/configurar-nativo.js`:
  - Android: `windowLightStatusBar=false` y `statusBarColor` en `AppTheme.NoActionBar`. No se usa `windowLightNavigationBar`, que exige API 27 cuando el mínimo es 24;
  - iPhone: `UIViewControllerBasedStatusBarAppearance=false` y `UIStatusBarStyle=UIStatusBarStyleLightContent`;
  - idempotente: correrlo dos veces no duplica nada.
- `RccGpsPlugin` (Android): `load()` y `handleOnResume()` aplican `setAppearanceLightStatusBars(false)` y lo mismo a la barra de navegación (`WindowInsetsControllerCompat`).
- Prueba `pruebas/v1917_barra_estado.js`, sobre copias reales de las plantillas de Capacitor 8 en `pruebas/datos_v1917`: 10/10.
- **Error de compilación encontrado en GitHub:** `getActivity()` del complemento devuelve `AppCompatActivity`, que no está entre las dependencias del complemento («cannot access AppCompatActivity»). Se cambió por `getContext()` usado como `android.app.Activity`, y la prueba ahora lo vigila.

---

## 1.9.16 · 17 de noviembre de 2026 (Claude) — Ícono de las apps desde un solo archivo

**Pregunta del dueño:** cómo poner el ícono o logo en las apps de Windows, Mac, Android e iPhone. Mandó su logo, un escudo blanco con pin y señal.

**Lo que había:**
- Windows y Mac usaban `escritorio/build/icon.png`.
- Android copiaba `servidor/icons/icon-512.png` en todas las densidades. En el ícono adaptable (Android 8+) eso no deja zona segura y la plantilla de Capacitor deja el fondo blanco: logo recortado sobre blanco.
- iPhone copiaba ese mismo ícono de 512 px a `AppIcon-512@2x.png`, donde Apple exige 1024 × 1024 sin transparencia.
- Todos esos archivos eran el logo viejo «RCC», no el escudo de Custodiapp. El escudo está solo en el servidor del dueño (subido desde el panel).

**Qué se hizo:**
- `herramientas/iconos_apps.py` (Pillow), desde `marca/icono.png` (o `servidor/icons/icon-1024.png` si no existe):
  - Android: `ic_launcher`, `ic_launcher_round` e `ic_launcher_foreground` en 5 densidades, con el logo dentro de la zona segura de 66 dp, y `values/ic_launcher_background.xml` con el color elegido;
  - iPhone: 1024 × 1024 RGB;
  - escritorio: 1024 × 1024.
  - Color de fondo: `marca/icono-fondo.txt`, el color de las esquinas del logo si es opaco, o #16202b.
- `instaladores.yml`: las 4 apps usan el generador (Windows y Mac con `setup-python`).
- `marca/LEEME.md` con los pasos, también para subir el archivo desde el celular.
- Prueba `pruebas/v1916_iconos.py`: 10/10. Necesita Pillow: en el Mac, `pip3 install pillow`; en GitHub se instala sola.
- Se intentó usar `@capacitor/assets`, pero el sistema de permisos no dejó descargarlo; se hizo propio para no depender de él.

**Pendiente del dueño:** subir el logo a `marca/icono.png`. La imagen del chat no llegó como archivo a este entorno, y el servidor `app.custodiapp.tech` no es accesible desde aquí. Después, compilar en GitHub (Actions → Instaladores).

---

## 1.9.15 · 17 de noviembre de 2026 (Claude) — Revisión general: errores encontrados y lo que faltaba

**Pedido del dueño:** «haz todo lo que falta sin romper y sin sobrescribir; revisa todos los errores».

**Revisión hecha:**
- Sintaxis de todo el PHP (`php -l`) y el JavaScript (`node --check`): sin errores.
- Batería completa registrando cada aviso de PHP en un archivo: ningún «Warning», «Undefined» ni «Deprecated».
- **Barrido nuevo** (`pruebas/barrido.js`):
  - recorre 36 pantallas como coordinador, 11 como operador, 3 como custodio y 3 como visitante, en 375, 768 y 1366 px, en modo claro y oscuro;
  - busca errores de JavaScript, desbordes a lo ancho y pantallas vacías;
  - resultado: 954/954. Se comprobó que detecta fallas sembradas a propósito.

**Errores encontrados y corregidos:**
1. **Reportes que se podían perder** (`api/index.php`, `rcc-offline.js`).
   - Problema: ante un error pasajero de la base (bloqueo de SQLite, deadlock o espera de MySQL), el servidor marcaba la operación como «rechazado» en `ops`. El teléfono la sacaba de la cola y descartaba el cambio, y un reenvío se tomaba como duplicado.
   - Arreglo:
     - `sync_error_temporal()` reconoce esos errores;
     - el servidor reintenta 2 veces y, si sigue, responde `retry:true` sin marcar nada;
     - el cliente deja el cambio en la cola;
     - los avisos SMS/WhatsApp de un intento deshecho se descartan (`$eventos`).
2. **Mismo cambio enviado dos veces a la vez** (reintentos con mala señal).
   - Problema: la segunda petición chocaba con `UNIQUE ops.op_id`, avisaba un error crítico a los coordinadores, y al registrar «rechazado» chocaba otra vez (error 500 en la sincronización). En los correos quedaba el mismo correo varias veces en la cola.
   - Arreglo: se responde como duplicado (`ok`, `dup`), sin auditoría, y se deja un solo correo.
3. **GPS: lectura de todos los servicios en cada posición**, dos veces: en `gps_persona_activa` y en `gps_actualizar_servicio`.
   - Arreglo: `gps_servicio_persona()` recuerda el servicio en `gps_dispositivos.srv_cache` y lo comprueba por su clave. Si terminó, busca de nuevo con las mismas reglas de antes.
   - No recuerda «sin servicio»: así un servicio recién asignado no provoca un «detener» por error.
   - Se probó y se descartó filtrar por texto (`"estado":"entregado"` dentro del JSON), porque un dato interno podía excluir un servicio en curso.
4. **La política de seguridad (CSP) no permitía LocationIQ** en `.htaccess` ni en la guía de nginx: se agregó `https://us1.locationiq.com`.

**Lo que faltaba (pedido o aprobado):**
- **Excel** (`xlsxPro`):
  - en cada hoja de datos, encabezado con empresa y RIF, título y fecha, franja «CONFIDENCIAL · Uso interno de …» y «Generado el … por <nombre> (<rol>)», con la hora de la empresa;
  - logo de la empresa (imagen PNG en `xl/media`, precargada en `xlsLogoPrep`; si no carga, el Excel sale sin logo);
  - pie de impresión con el autor; autor, «Confidencial» y descripción en `docProps/core.xml`;
  - se comprobó que el archivo se abre (openpyxl) con y sin logo y con gráficos.
- **Sesiones** (Mi empresa → Seguridad):
  - `sesionDias`, que lee `sesion_dias()` (1 a 365; si no se elige, el valor del archivo de configuración);
  - `inactividadMin`: cierre por inactividad en el navegador o escritorio para coordinadores, operadores y visitantes, con aviso 1 minuto antes y mensaje en la pantalla de ingreso.
- **Direcciones:**
  - caché de 30 días por punto (~11 m, máximo 300);
  - una consulta cada 1,1 s (regla de uso de OpenStreetMap);
  - proveedor LocationIQ con clave (Integraciones → Mapas).
- **GitHub:**
  - `.github/workflows/pruebas.yml` corre `pruebas_todas.py` en cada subida;
  - `preparar_servidor_local.sh` usa el PHP del equipo (antes, la ruta fija de Homebrew).
- **Guía del VPS paso a paso** (aaPanel) en `docs/HARDENING.md` §1.9.15: token de Telegram, SSH con llave, firewall, MySQL local, fail2ban, SPF/DKIM/DMARC, respaldos fuera y comprobación.

**Pruebas nuevas:**
- `v1915_duplicados_gps.js`: 16/16. Con el servidor anterior da 1/10: error 500, 2 reportes perdidos, 3 correos iguales y 4 alertas falsas.
- `v1915_excel_sesion.js`: 18/18.
- `barrido.js`: 954/954.

**Pendiente del dueño:** los pasos del VPS (no hay acceso desde aquí), probar las apps en teléfonos reales y, si se quiere, la firma del APK en los secretos de GitHub.

---

## 1.9.14 · 17 de noviembre de 2026 (Claude) — Ventana de permisos del GPS en segundo plano y app compilada

**Pedido del dueño:** al abrir la app del custodio o chofer, una ventana que pida los permisos de batería y lo necesario para que la app siga enviando la ubicación en segundo plano, y generar la app con esos cambios.

**Lo que había:** al iniciar, Android pedía ubicación, notificaciones y SMS. Si faltaba algo, un aviso fijo mostraba pasos, pero no pedía «Permitir todo el tiempo» ni la batería sin restricciones, que son justo lo que mantiene el GPS en segundo plano. En iPhone no había nada.

**Hallazgo:** el trabajo «iphone» de `.github/workflows/instaladores.yml` no corría `configurar-nativo.js`. El proyecto de Xcode generado no tenía `NSLocationAlwaysAndWhenInUseUsageDescription` ni `UIBackgroundModes: location`, así que iOS cortaba el GPS al salir de la app.

**Qué se hizo:**
- `app/rastreo.html`:
  - `permFalta` y `permModalHtml`: ventana «Active el GPS en segundo plano» con un paso y un botón por permiso que falta (Android: ubicación, «Permitir todo el tiempo» y batería; iPhone: «Siempre» y ubicación exacta);
  - obligatoria con un servicio en curso; sin servicio, «Más tarde»;
  - aviso «Listo» una sola vez al quedar todo concedido;
  - botones `pmUbic`, `pmSiempre`, `pmRev` y `pmLuego`. Con un APK anterior (método no implementado) abren Ajustes;
  - en la app web, el aviso del GPS recomienda la app nativa para el segundo plano;
  - estilos `.pmodal` y textos en los 3 idiomas.
- Complemento:
  - Android: permiso `background` (`ACCESS_BACKGROUND_LOCATION`) y `pedirSegundoPlano()`, que primero pide la ubicación normal;
  - iPhone: `pedirSiempre()` (`requestAlwaysAuthorization` o Ajustes).
- Workflow: `node configurar-nativo.js` antes de `npx cap sync` en Android y en iPhone.
- Prueba nueva `pruebas/v1914_permisos.js` (complemento simulado, incluido un APK viejo): 15/15.

**Pendiente:**
- Probar en teléfonos reales.
- El código nativo no se compila en este contenedor: se compila en GitHub Actions («Instaladores»).

**Compilación en GitHub** (17-nov, ejecución 44078620484, servidor `https://app.custodiapp.tech/`):
- La primera ejecución falló en Android e iPhone. El workflow usaba Node 20 y Capacitor 8 exige Node 22 (error que venía de antes: los APK anteriores se compilaban en el Mac). Se pasó a Node 22.
- Con Node 22 compilaron Android (APK de depuración, `assembleDebug`), iPhone (proyecto de Xcode verificado), Windows y Mac.
- El APK sale sin firmar con la llave de la empresa porque el repositorio no tiene los secretos `ANDROID_KEYSTORE_*`. Si el teléfono tiene un APK firmado en el Mac, hay que desinstalarlo antes de instalar este.
- El APK sale firmado solo si el repositorio tiene los secretos de la firma; si no, sale de depuración (instalable a mano).

---

## 1.9.13 · 17 de noviembre de 2026 (Claude) — Itinerario en el celular, hora en las listas, «Eliminar» y aviso del GPS

**Pedido del dueño** (capturas en el celular):
1. Itinerario, vista grande: la fecha se veía mal («14/11/202 / 6») y los botones quedaban muy separados del texto.
2. Itinerario, vista mediana: no aparecía la fecha.
3. En Ruta y Entregados en lista: no aparecía la hora.
4. El botón «Suprimir datos personales (eliminar de raíz)» debe decir solo «Eliminar».
5. El aviso del GPS del custodio parecía cortado y debía nombrar a la sala de control.

**Causas:**
- La columna de la fecha del itinerario (72 px) partía «14/11/2026».
- La regla de celular `.fids.fcomp .fd{display:none}` ocultaba la fecha en la vista mediana, y la columna de la hora y el estado no tenía ancho fijo, así que la ruta se corría según el largo de la etiqueta.
- `@container (max-width:760px) .srow.lst .l-t .muted{display:none}` ocultaba la hora en las listas. Es una consulta de contenedor, así que también ocultaba la hora en computador, donde la columna de la lista es angosta.

**Qué se hizo** (`app/rastreo.html`):
- Bloque CSS 1.9.13 al final de la hoja principal:
  - vista grande: columna de 92 px, fecha sin cortes y botones a 6 px del texto;
  - vista mediana: fecha visible en la zona «d» y columna fija de 86 px;
  - listas: la hora siempre visible y columna de 104 px.
- Botón «Eliminar» en custodios y choferes. Se mantienen el título (Ley 1581 / RGPD) y la confirmación que explica que borra de raíz.
- `gtChip`: «GPS activo: la sala de control de <empresa> recibe su ubicación cada N min…». La app web pide no cerrarla y la nativa aclara que sigue en segundo plano y, en Android, el SMS. Reglas de traducción en EN y PT.
- Prueba nueva `pruebas/v1913_vistas.js`, en celular de 412 px y computador de 1366 px: 15/15. Con el código anterior da 5/15 (reproduce los 5 problemas).
- Se revisaron con capturas las tres vistas del itinerario y las listas en celular y en computador.

---

## 1.9.12 · 17 de noviembre de 2026 (Claude) — Panel de licencias: «Undefined array key "t"» y límites de consultas

**Problema del dueño:** en el panel de licencias (servidor real) aparecía «Warning: Undefined array key "t" in licencias/index.php on line 159».

**Causa:** `$d['intentos']` guarda dos cosas distintas:
- los intentos de ingreso del panel (`index.php`): lista de `['ip' => …, 't' => …]`;
- los límites de `api.php`, `contacto.php`, `pago.php` y `mp.php`: claves de texto (`api:<md5 ip>`…) con una lista de horas.

`index.php` filtraba toda la lista como si fueran intentos de ingreso: aviso por cada límite (no tienen `t`) y, al guardar tras un ingreso fallido, los límites se borraban, así que se reiniciaban.

**Qué se hizo:**
- `licencias/index.php` separa las dos cosas. Filtra solo las entradas numéricas con `ip` y `t` (últimos 15 min), conserva tal cual las de clave de texto y cuenta los intentos solo entre las de ingreso.
- Prueba nueva `pruebas/v1912_lic_intentos.sh`, con un servidor propio con `display_errors=1` como el del dueño: 5/5. Con el `index.php` anterior da 2/5 (reproduce el aviso y el borrado de los límites). Se agregó a `pruebas_todas.py`.

**Para el dueño:** subir el panel de licencias actualizado (`licencias/index.php`).

**Pendiente** (esperando visto bueno): Excel con logo, franja de confidencialidad en cada hoja y «Generado el … por <nombre> (<rol>)».

---

## 1.9.11 · 16 de noviembre de 2026 (Claude) — Ubicación del reporte: punto a 200 m o dirección exacta

**Problema del dueño:** en el reporte del custodio o chofer, «Ubicación actual» decía «Vía Calle 1 N, cerca de Villa del Rosario» estando dentro de Villa del Rosario. Pidió que, a unos metros de un punto de referencia (por ejemplo 200 m), se escriba el nombre exacto del punto y, si no, la ubicación exacta.

**Causas encontradas:**
1. `viaCercana` (Nominatim, zoom 16) armaba siempre «Vía <calle>, cerca de <pueblo>», aunque OpenStreetMap ubica el punto dentro del pueblo.
2. `puntoCercano` daba el nombre exacto hasta 800 m y luego «A x km de», y la dirección se consultaba solo a más de 3 km.

**Qué se hizo** (`app/rastreo.html`):
- `RADIO_PUNTO_KM = 0.2`: a 200 m o menos, `puntoCercano` devuelve el nombre exacto (`exacto: true`) y no se consulta la dirección.
- `viaCercana` (zoom 18) arma «calle, sector, pueblo o ciudad» (en zona rural, «municipio X»), sin «cerca de» ni «Vía».
- `ubiTexto(dirección, punto)` agrega el punto como referencia si está a menos de 5 km («· a 610 m de Peaje …»).
- Menos de 1 km se muestra en metros.
- Se aplica en «Ubicación del GPS» del custodio o chofer y del operador.
- Prueba nueva `pruebas/v1911_ubicacion.js` (Playwright, Nominatim simulado): 10/10.

**Pendiente:** el radio de 200 m es fijo en el código; si el dueño lo quiere configurable, se puede llevar a Mi empresa.

---

## 1.9.10 · 16 de noviembre de 2026 (Claude) — GPS del teléfono en segundo plano y frecuencia desde el panel

**Problema del dueño:** con la app nativa (Android y iPhone) en segundo plano, a veces el teléfono dejaba de mandar la ubicación y tampoco salían los SMS, aunque tenía los permisos. Pidió GPS cada 5 min, SMS cada 30 min y poder configurarlos desde el panel del operador o del coordinador, para cada teléfono.

**Causas encontradas:**
1. **Android:** `LocationRequest` con `setMinUpdateDistanceMeters(30)`. Con el vehículo detenido no llega ninguna posición nueva, y el envío y el SMS (`smsSinRed`) solo corrían al llegar una. Resultado: ni GPS ni SMS mientras el camión está parado o en una alcabala.
2. **Android:** no había un temporizador propio. En reposo profundo (Doze) Android retrasa la ubicación y nada volvía a intentar.
3. **iPhone:** `distanceFilter = 30`, el mismo efecto con el vehículo detenido. Además el servidor no le podía decir que parara (`X-RCC-Detener` solo lo leía Android).
4. **iPhone:** con permiso «Mientras se usa», iOS corta el GPS al salir de la app, y la app no lo avisaba (la revisión de permisos era solo de Android).
5. El registro del teléfono (`gps_app_equipo`) forzaba `intervalo=1` en cada ingreso, y el aviso del custodio decía siempre «cada 15 minutos».

**Qué se hizo:**
- **Android** (`RccGpsService`, `RccGpsBoot`, `RccGpsPlugin`):
  - sin distancia mínima;
  - latido cada minuto (HandlerThread + `PARTIAL_WAKE_LOCK` renovado): pide la ubicación si pasó el intervalo (`getCurrentLocation`), reintenta lo pendiente y, sin datos ni wifi, manda el SMS;
  - alarma `setAndAllowWhileIdle` (no necesita permiso de alarmas exactas) que despierta el servicio en Doze por medio de `RccGpsBoot` (acción `LATIDO`);
  - un punto por intervalo;
  - lee `X-RCC-Cfg` (seg y sms), vuelve a pedir la ubicación con el nuevo intervalo y actualiza la notificación con los minutos reales;
  - el tope de SMS depende de los minutos;
  - `estado()` devuelve `segundos` y `smsMin`.
- **iPhone** (`RccGpsPlugin.swift`):
  - `kCLDistanceFilterNone` y un envío por intervalo;
  - reintento de lo pendiente cada 60 s;
  - lee `X-RCC-Cfg` y `X-RCC-Detener`;
  - métodos nuevos `estadoPermisos` («Siempre», ubicación exacta, actualización en segundo plano, modo de ahorro) y `ajustesApp`.
- **Servidor:**
  - columna `sms_min`;
  - `gps_app_def()` con el valor de la empresa (ajuste `gps_app_def`, 5 y 30 min);
  - `gps_app_equipo` ya no pisa la frecuencia;
  - el receptor `r=gps` envía `X-RCC-Cfg` a los teléfonos `app-…`;
  - `gps_app` y `gps_sms_clave` devuelven la frecuencia;
  - ruta nueva `gps_frecuencia` (coordinador y operador; un teléfono o `todos`; rangos 1–60 y 10–240; solo equipos `app`; auditada);
  - `gps_dispositivos` lista `sms_min` y `app_def`;
  - la posición en vivo del servicio de un teléfono se renueva al ritmo configurado (antes cada 14 min).
- **Panel** (`app/rastreo.html`):
  - Mapa de GPS → detalle del teléfono → «Frecuencia del teléfono» (`gpsFrecHtml`), con la casilla «Aplicar a todos los teléfonos»;
  - el custodio ve los minutos reales;
  - aviso de permisos para iPhone.
  - Textos en los 3 idiomas.
- Prueba nueva `pruebas/v1910_gps_frecuencia.js`, agregada a `pruebas_todas.py`.

**Pendiente:**
- **Compilar el APK y la app de iPhone 1.9.10.** El código nativo no se pudo compilar aquí (no hay Android SDK ni Xcode): revisar los errores al compilar y probar en teléfonos reales con la app en segundo plano, la pantalla apagada 30 min, el vehículo detenido y en modo avión (SMS).
- En Xiaomi, Huawei, Oppo y Samsung puede hacer falta «Inicio automático» y batería «Sin restricciones» en los ajustes del fabricante.
- iPhone no puede enviar SMS solo (límite de Apple).

---

## 1.9.9 · 16 de noviembre de 2026 (Claude) — Informe y cumplido en PDF: hoja carta, sin cortes y con logo

**Problema del dueño** (capturas desde el iPhone): al descargar el cumplido o el informe en PDF, a veces no se veía el logo ni parte de la información porque se salía del margen. Pidió hoja carta sin letras cortadas; sospechaba del modo claro/oscuro.

**Causas encontradas:**
1. `pdfDesdeHtml` armaba el documento dentro de la misma página y copiaba los **estilos calculados de la pantalla** de quien descargaba. En el teléfono entraban las reglas `@media (max-width:…)` y en modo oscuro las del tema. La rejilla del historial solo existía en `@media print`, así que en pantalla quedaba una tabla que se desbordaba y se cortaba a la derecha.
2. **Safari (iPhone)** dibuja la primera vez un SVG con `foreignObject` sin sus imágenes, por eso el logo, la firma y las fotos salían en blanco «a veces».
3. El logo usaba `height` fijo con `object-fit:contain`, que no se respeta al dibujar, y por eso se recortaba.
4. La hoja era A4 y se cortaba cada página a altura fija, aunque partiera una línea a la mitad.

**Qué se hizo** (`app/rastreo.html`):
- `pdfMarco(816)`: el documento se arma en un **iframe aparte de 816 px** (ancho carta a 96 ppp) con las mismas hojas de estilo, `data-theme="light"` fijo y sin las clases del `body` de la pantalla. Las reglas de celular y del modo oscuro ya no lo tocan. El iframe se quita al terminar.
- CSS `.pdfdoc …`: la misma rejilla del historial que en la impresión, columnas `minmax(0,…)` y `overflow-wrap:anywhere`, así nada pasa del margen.
- `pdfTraducir`: aplica el idioma a mano, porque el traductor de la pantalla (MutationObserver del `body`) no ve el iframe.
- `pdfDibujar`: dibuja el SVG tres veces (0, 300 y 450 ms) para que Safari incluya las imágenes.
- `pdfCortes` y paginación: corta entre filas, cuadros y líneas (`tr`, `.ibox`, `dt`, `p`…). Margen de 34 px arriba y abajo en cada página.
- `pdfArmar`: hoja **carta 612 × 792 pt** y desplazamiento superior por página. `@page` de la impresión de respaldo también en `letter`.
- `cabBrandDoc`: el logo usa `width/height:auto` con `max-height`/`max-width` (proporción real, sin recorte).
- `pdfClonarEstilos` calcula los estilos con la ventana del iframe.
- Prueba nueva `pruebas/v199_pdf_carta.js` (Playwright + Chromium, sin servidor PHP): emula un iPhone en modo oscuro y un computador en modo claro. Comprueba que nada pase del margen derecho, el tema claro, la proporción de un logo 4:1, el PDF carta válido, la rejilla del historial y las varias páginas. Resultado: 24/24. Se agregó a `herramientas/pruebas_todas.py`.

**Pendiente:**
- Probar en un iPhone real. Chromium no reproduce la falla de las imágenes de Safari: el redibujado es la solución conocida, pero no se pudo verificar aquí.
- El GPS en PDF (`gpsPdf`), la ficha del perfil y la de la cámara usan el mismo `pdfDesdeHtml`, así que también pasan a carta. No se revisaron una por una.

---

## 1.9.8 · 15 de noviembre de 2026 (Claude) — Notificaciones de Android en 3 idiomas, guía al día y GitHub

**Qué se hizo:**
- **Plugin Android:** `RccGpsService.tr(es, en, pt)` elige el texto por `Locale.getDefault()`. Se usa en el canal y título del servicio en curso, el texto normal, el aviso sin señal (último SMS) y el canal «Avisos de la sala de control» de Firebase. El texto del SMS («CU1 …») no se traduce: es el protocolo que lee el servidor.
- **Guía de la otra IA** (`docs/GUIA-CUSTODIAPP-2-TYPESCRIPT.md`):
  - sección 5.3 (1.9.1 a 1.9.8);
  - lecciones 17 a 22;
  - estado al 15 de noviembre.
- **GitHub:** el dueño pidió subir el proyecto para editarlo desde el celular sin el Mac.
  - Repositorio **privado**.
  - Quedan fuera `config.local.php`, `datos/`, las bases de datos y `node_modules`.
  - `licencias/desarrollador.json` (datos de contacto del dueño) sí va: por eso el repositorio es privado.

**Remote Control:** activado en la sesión del Mac. Deja de verse en el celular cuando el Mac se apaga (normal): para trabajar sin el Mac, usar el repositorio.

---

## 1.9.7 · 14 de noviembre de 2026 (Claude) — Push en la app Android con Firebase y permisos al iniciar

**Problemas del dueño:**
1. Al enviar una push salía «Enviada a 0 de 1 personas. 1 sin avisos activos».
   - Causa: la vista web de Android (Capacitor) no admite Web Push, así que el teléfono nunca se suscribía.
2. Pidió Firebase Cloud Messaging, configurable desde el panel.
3. La app debe pedir todos los permisos al iniciar.
4. El permiso de SMS no se podía activar.
   - Causa: desde Android 13, el sistema bloquea el permiso de SMS («ajuste restringido») en apps instaladas fuera de Play Store. No se puede saltar: se habilita a mano en Ajustes de la app → ⋮ → «Permitir ajustes restringidos».

**Qué se hizo:**
- **`lib/fcm.php`:**
  - `fcm_leer_google_services` toma proyecto, número de remitente, appId y apiKey del cliente con el paquete `com.rastreocargacritica.app`.
  - `fcm_leer_cuenta` valida la cuenta de servicio y su clave privada. Se guarda cifrada como secreto `fcm_cuenta` (`RCC_SECRETOS`).
  - `fcm_acceso`: JWT RS256 → `oauth2.googleapis.com` (fijo; nunca el `token_uri` del archivo subido). El token se guarda cifrado unos 55 min.
  - `fcm_enviar`: API v1 con mensaje de datos de prioridad alta. 404 o UNREGISTERED → 404, y el teléfono se borra.
  - `RCC_FCM_OAUTH` y `RCC_FCM_BASE` solo se usan en pruebas.
- **`push.php`:** los endpoints `fcm:<token>` se envían por Firebase.
- **API** (licencia `push`):
  - `push_fcm_cfg` (coordinador): estado, guardar, probar y quitar.
  - `push_fcm_app`: solo los datos públicos.
  - `push_fcm_registrar`: guarda el token del teléfono.
- **Android** (plugin `rcc-gps`):
  - Dependencia `firebase-messaging`.
  - `pushRegistrar` arranca Firebase en tiempo de ejecución con `FirebaseOptions` que entrega el servidor (sin `google-services.json` en el APK: un APK para todas las empresas) y devuelve el token.
  - `RccFcmService` muestra el aviso (canal «Avisos de la sala de control»), también con la app cerrada.
  - `pedirPermisos()` pide ubicación, notificaciones y SMS de una vez (no se llama `permisos`: ese nombre ya lo usa el callback interno de `start`); `estadoPermisos`, `ajustesApp` y `sinOptimizar`.
  - Manifiesto: `ACCESS_BACKGROUND_LOCATION` y `REQUEST_IGNORE_BATTERY_OPTIMIZATIONS`.
- **App web:**
  - `pushNativo()` registra el teléfono en la app nativa.
  - `permIniciar()` pide los permisos al entrar el custodio. `permHtml()` lista lo que falta con pasos (ubicación «Permitir siempre», notificaciones, SMS con «ajustes restringidos», batería) y los botones «Abrir ajustes de la app», «Quitar ahorro de batería» y «Pedir permisos otra vez». Se revisa al volver a la app.
- **Integraciones:** tarjeta «Notificaciones push en la app Android» con los pasos, la subida de los dos .json, «Probar conexión con Google» y «Quitar».

**Prueba nueva:** `v197_push_fcm.js` (20), con un Google simulado. Comprueba que el JWT se verifica con la clave pública y que la clave privada nunca vuelve al navegador.

**Sin probar:** con un proyecto real de Firebase y en un teléfono.

**APK:** 1.9.7.

---

## 1.9.6 · 14 de noviembre de 2026 (Claude) — Aviso de GPS cada 15 min y SMS cada 30 min, también con la app cerrada

**Pedido del dueño:**
- El aviso debe decir que la ubicación por GPS se envía cada 15 min y por SMS cada 30 min.
- Todo debe ser automático aunque la app esté cerrada.

**Aclaración:**
- El teléfono sigue tomando un punto cada 30 s: recorrido completo y alertas de velocidad y desvío.
- La posición en vivo del servicio, la que ve la sala, se renueva cada 15 min (`gps_actualizar_servicio`).
- El servicio nativo ya funcionaba con la app cerrada (servicio en primer plano, `stopWithTask=false`, `START_STICKY`, arranque al encender el teléfono).

**Qué se hizo:**
- **`gtChip`:** el texto dice «la sala de control la ve actualizada cada 15 minutos; sin señal, sale sola por SMS cada 30 minutos».
- **Plugin Android:**
  - La notificación fija usa `BigTextStyle` con el mismo texto.
  - Al enviar un SMS cambia a «Sin señal… Último SMS: hh:mm».
  - Al volver la señal regresa al texto normal (`avisoTexto`).
  - La notificación nativa está solo en español (como antes).

**Archivos:** `app/rastreo.html` y `RccGpsService.java`. APK 1.9.6.

---

## 1.9.5 · 14 de noviembre de 2026 (Claude) — Panel del custodio sin botones de más

**Pregunta del dueño:** ¿hace falta «Mantener GPS activo» y el botón de SMS en la app del custodio, si sin servicio no se envía nada?

**Qué se hizo** (en `gtChip`):
- Sin servicio en curso (`gtDebe()` falso) no se muestra nada.
- En la app de Android (motor «propio») ya no aparece el botón «Enviar ubicación por SMS».
- Pedido del dueño: al perder la señal, aparece solo «Sin señal: su ubicación se está enviando por SMS (cada 30 minutos) · último SMS hh:mm».
  - El aviso se redibuja con los eventos `online` y `offline`.
  - La hora sale de `RccGps.estado().ultimoSms`, que se consulta cada 60 s.
- En la app web siguen el botón de SMS y «Mantener GPS activo», porque el navegador no puede enviar SMS ni mantener el GPS con la pantalla apagada.

**Archivos:** `app/rastreo.html`.

**No requiere un APK nuevo:** la app carga las pantallas desde el servidor.

---

## 1.9.4 · 14 de noviembre de 2026 (Claude) — Android: SMS automático sin señal; GPS y SMS solo con servicio en curso

**Pedido del dueño:**
- En la app de Android, sin datos ni wifi, los SMS con la ubicación deben salir solos cada 30 min.
- Sin servicio activo, la app no debe enviar ni SMS ni GPS.

**Qué se hizo:**
- **Plugin `rcc-gps` (Android):**
  - Permiso `SEND_SMS` y método `smsConfig({numero, eid, sk, minutos})`.
  - El servicio llama a `smsSinRed()` cuando falla el envío por red. Solo envía si:
    - no hay internet validado;
    - el servicio está activo;
    - hay permiso;
    - el corte dura 30 min o más;
    - pasaron 30 min desde el último SMS;
    - van menos de 48 SMS en este corte.
  - El SMS usa el mismo formato y la misma firma HMAC que la app web («CU1 equipo lat lon hora firma»). Comprobado: un SMS armado en Java fue aceptado por `gps_sms_procesar`.
  - `detener()`: si la respuesta trae `X-RCC-Detener: 1`, apaga el servicio, vacía la cola y deja `activo=false`.
- **Servidor:**
  - `gps_persona_activa($imei)` revisa si el dueño del equipo `app-…` tiene un servicio que no esté ni entregado ni programado.
  - `r=gps` agrega `X-RCC-Detener: 1` cuando no lo tiene. Un equipo sin dueño (GPS de un camión) nunca se corta.
- **App web:** `gtSmsNativo()` pasa al plugin el número y la clave (intervalo de 30 min) al arrancar el GPS nativo y al cargar la clave SMS. Ya existía `gtDebe()`, que arranca y detiene el GPS según los servicios en curso.

**Prueba nueva:** `v194_gps_detener.php` (6).

**Sin probar:** en un teléfono real (corte de datos, envío del SMS, apagado al entregar).

**Nota:** con `SEND_SMS`, Google Play no aceptará la app tal cual. Para publicarla habría que quitar esta parte en esa compilación.

---

## 1.9.3 · 14 de noviembre de 2026 (Claude) — Firma y foto en el correo de entrega; sesión del custodio sin vencimiento

**Pedidos del dueño:**
1. En el reporte de entregado, debajo del mapa, la firma de quien recibe con fecha, hora y ubicación.
2. La foto de entrega si el custodio la tomó (la posición la elegí yo).
3. Que en la web app (Android, iPhone, Windows y Mac) la sesión del custodio o chofer no se cierre: sin datos en la vía no podrían volver a entrar.

**Qué se hizo:**
- `imgsCorreo`: en la entrega publica también la firma (`r.firma`) y la primera foto del reporte en `pubImgs` del servicio. Así se ven en el correo con el enlace público del servicio, que el servidor solo sirve si el id está en esa lista.
- `firmaMailHtml`, insertado justo después del mapa: firma, nombre y documento, fecha y hora, ubicación con coordenadas y quién la tomó; debajo, la foto de la entrega.
- `sesion_ms($rol)`: el rol `escolta` (custodio y chofer) recibe 3650 días también en el navegador. La regla de 90 días sin uso se mantiene.
- `rcc-offline.js`: «Recordarme» desmarcado ya no borra la sesión del custodio al cerrar el navegador.

**Prueba nueva:** `v192_sesion_escolta.php` (3).

**Sin probar:** el correo de entrega con una firma y una foto reales (requiere un envío real con Gmail o SMTP).

**APK de Android (prueba):** `entregas/Custodiapp-Android-1.9.3-prueba.apk`, firmado con la clave de depuración; sirve para instalarlo directo en el teléfono, no para Play Store.
- Cómo se compiló: copia de `movil/`, luego `node preparar.js`, `npx cap add android`, `node configurar-nativo.js` y `npx cap sync android`.
- Herramientas: SDK `platforms;android-36` y `build-tools;36.0.0`, y **Java 21** (Capacitor 8 no compila con Java 17). Comando: `JAVA_HOME=…openjdk@21 ./gradlew assembleDebug`.
- Sin `RCC_SERVIDOR`, la app pregunta la dirección del servidor al abrir.
- Para Play Store falta firmarlo con una clave de publicación (keystore) del dueño y armar un AAB con `bundleRelease`.

**iPhone:** no se puede compilar aquí: este Mac no tiene Xcode y hace falta una cuenta de Apple Developer.

**Pendiente:**
- Notificaciones push nativas (Firebase).
- Captura del menú en Destinatarios.

---

## 1.9.2 · 14 de noviembre de 2026 (Claude) — CRM de WhatsApp, Moderna beta y fotos del PDF

**Pedido del dueño:** CRM de WhatsApp en el panel (aprobado con la API oficial de Meta, no con WhatsApp Web, que arriesga el bloqueo del número).

**Qué se hizo:**
- `lib/wa_crm.php`:
  - Tablas `wa_contactos` (tel, nombre, perfil, etiquetas, asignado, nota, estado, ultimo, ultimo_in, no_leidos, resumen) y `wa_mensajes` (dir in/out, tipo, texto, t, wamid, estado, autor).
  - `wa_crm_registrar` (lo llama el webhook firmado): guarda los mensajes que entran (texto, botones, ubicación, contacto, archivos como texto con ícono), sin duplicar por `wamid` (Meta reintenta), y los estados enviado, entregado, leído y fallido, que nunca retroceden. Si el contacto escribe, la conversación se reabre sola.
  - `wa_crm_enviar_texto`: solo dentro de las 24 h desde `ultimo_in`.
  - `wa_crm_enviar_plantilla`: valida el nombre de la plantilla y hasta 10 parámetros.
  - `wa_graph`: Graph API, con `RCC_WA_BASE` solo para pruebas.
  - `wa_crm_conocidos`: nombre por número desde destinatarios, clientes, custodios, choferes y perfiles.
- Las respuestas del bot (`bot_wa_enviar`) también quedan en la conversación (autor «bot»).
- API (coordinador y operador, licencia `wa_crm` con 402): `wa_crm_lista` (filtros), `wa_crm_chat` (marca leído), `wa_crm_enviar`, `wa_crm_plantilla` (también a un número nuevo) y `wa_crm_contacto` (nombre, etiquetas máx. 8, asignado solo a coordinador/operador, nota y estado). Límite de 40 envíos por minuto por usuario; queda en la bitácora de seguridad.
- Pantalla «WhatsApp (conversaciones)»:
  - lista y chat lado a lado en PC; en el celular, uno u otro con «←»;
  - se actualiza cada 8 s;
  - si falta configurar, muestra el aviso con la dirección del webhook.
- Licencia: función nueva `wa_crm` en Comunicación, incluida en Empresarial (25) y Total (31).
- **Moderna (beta)** en el selector y aviso en Configuración.
- **PDF:** `pdfImgUna` carga cada imagen con `new Image()` (usa la cookie de fotos, igual que la pantalla), la reduce a 1400 px con canvas y, si falla, intenta con fetch.
  - Causa probable del cumplido sin fotos ni logo: antes se usaba solo fetch, y si fallaba o la foto era muy pesada quedaba un GIF transparente.
  - **Falta confirmarlo con un cumplido real con fotos.**

**Prueba nueva:** `pruebas/v192_wa_crm.js` (26), que usa un Meta simulado y webhooks firmados con HMAC.

**Pendiente:**
- Firma con fecha, hora y ubicación bajo el mapa, y foto de entrega en el correo de «entregado».
- App nativa / APK de Android.
- Captura del menú en Destinatarios.

---

## 1.9.1 · 14 de noviembre de 2026 (Claude) — Editar sin duplicar, mismo orden en los formularios y lista del celular

**Reportes del dueño:**
1. Al editar un visitante (u operador) se agregaba uno nuevo.
2. En Destinatarios, «nuevo usuario» escondía el menú.
3. Los formularios de personas deben tener el mismo orden (memoria muscular del operador).
4. Celular, Custodios en vista de lista: el teléfono no estaba en el margen del documento.

**Causas y arreglos:**
- **(1)** El botón «Editar» de un visitante abría el formulario de **destinatario** (`visEditDest`); si el correo no coincidía con un destinatario, o se cambiaba, se abría como destinatario nuevo y al guardar creaba otro visitante. Se quitó `visEditDest`: «Editar» abre siempre «Editar datos» (`usuario_editar`, que ya editaba bien) y luego `visDestSync` actualiza el destinatario con el correo anterior (nombre, correo, teléfono, Telegram y clientes = empresas). Probado en el navegador: se renombró el visitante y el total de usuarios no cambió. Los operadores ya usaban «Editar datos».
- **(2)** No se reprodujo: en celular y PC el formulario «Agregar destinatario» se abre como los demás (Choferes, Custodios). Se pidió una captura al dueño.
- **(3)** Orden único: Nombre · Usuario · Documento · Correo · Teléfono · Telegram · (Cargo/Empresa/horario). Aplica a operador, coordinador y visitante (`invForm`), «Editar datos» (`editUsrForm`), custodio (`escForm`), chofer (`conForm`) y destinatario (`destForm`; el usuario de acceso pasó justo después del nombre: `destUsrInp`).
- **(4)** En filas con placa, una regla dejaba el teléfono con 0 px de sangría. Regla más específica (`tr:has(.pcell)>td:nth-child(3)`, 46 px, avatar 36 + 10) solo en vista de lista ≤ 700 px.

**Archivos:** `app/rastreo.html`, docs.

**Pendiente:**
- CRM de WhatsApp (aprobado por el dueño; se hace a continuación).
- Captura del problema del menú en Destinatarios.

---

## 1.9.0 · 14 de noviembre de 2026 (Claude) — Planes redistribuidos, bot de Telegram propio por empresa, listas push y cierre de sesiones

**Pedidos del dueño:**
1. El selector de plantilla del menú se veía como si le faltara un botón.
2. Cada empresa cliente debe tener su propio bot de Telegram, con la configuración de la empresa.
3. Cambiar el nombre «Centro de mando» (elegido: «Moderna»).
4. Listas propias en notificaciones push y envío a un solo custodio.
5. Que el coordinador pueda cerrar sesiones para evitar fugas de información.
6. Celular: teléfono, correo y GPS desalineados en Choferes, Custodios y Clientes.
7. Redistribuir los planes (Empresarial era casi igual a Total) y que las funciones que active o desactive en el panel de licencias funcionen de verdad.

**Qué se hizo:**
- **Menú:** el selector usa columnas iguales y el renglón `.mi-sel` ocupa todo el ancho (`grid-template-columns:minmax(0,1fr)`); antes la columna medía lo del contenido (130 de 256 px).
- **Bot por empresa** (`lib/telegram.php`: `tg_empresa`, `tg_perfil_textos`, `tg_personalizar`): nombre, descripción corta y larga con contactos; borra los comandos; se aplica al guardar el token, con el botón «Bot con los datos de su empresa» y en el cron cuando cambian los datos (huella `tg_perfil_hash`). `RCC_TG_BASE` permite un Telegram simulado en pruebas.
- **Push:**
  - tabla `push_listas` (esquema «2»);
  - `push_lista_guardar` y `push_lista_borrar` solo aceptan ids de custodios/choferes activos;
  - `push_enviar` acepta `grupo:'lista'`;
  - en la pantalla: buscador, «Mis listas», editar y borrar.
- **Sesiones:** `centro_sesiones_cerrar_otras` (solo coordinador, POST) borra todas las sesiones menos la propia y queda en la bitácora de seguridad; botón «Cerrar todas las demás sesiones (N)» en el Centro de seguridad.
- **Celular:** en la cuadrícula se quitó la sangría de 46 px del teléfono/correo (la foto va arriba del nombre); en tarjetas el teléfono, el correo y el GPS empiezan en la columna del nombre; cada dato del cliente en su línea.
- **Planes** (`licencias/lib.php`):
  - Básico 9 · Profesional 19 · Empresarial 24 · Total 30;
  - Total suma Modo TV, Moderna, alertas de GPS, bot, API externa y auditoría.
- **Funciones nuevas de la licencia:** `push`, `difusion` y `centro_seguridad`, en grupos del panel. El servidor las cumple: la API responde 402 y el cron no envía difusión si está apagada. La app oculta el menú y redirige la vista. La baja de push o de difusión siempre se permite.
- Las funciones ya existentes se revisaron: cada una oculta su parte en la app (`nof-*`, `VISTA_LIC`) y las que tocan datos sensibles también se bloquean en el servidor.

**Archivos:**
- `app/rastreo.html`
- `servidor/lib/telegram.php`, `servidor/lib/bot.php`, `servidor/lib/push.php`, `servidor/lib/centro.php`
- `servidor/api/index.php`, `servidor/api/extra.php`, `servidor/cron.php`
- `licencias/lib.php`
- i18n
- docs

**Pruebas nuevas** (en `pruebas_todas.py`):
- `v190_telegram_bot.php` (10)
- `v190_push_listas.js` (8)
- `v190_sesiones_otras.js` (12)
- `v190_licencia_funciones.js` (20)

**Ojo al editar clientes:** un cliente Empresarial guardado antes conserva Modo TV y Moderna hasta que se edite su ficha; al guardarla, el plan fija las funciones nuevas (perdería esas dos). Si no se quiere, use «A medida».

**Pendiente:**
- CRM de WhatsApp (propuesto, sin aprobar).
- Lo de 1.8.9: revocar el token de Telegram pegado en el chat, endurecer el VPS, configurar SPF/DKIM/DMARC y S3.

---

## 1.8.9 · 14 de noviembre de 2026 (Claude) — Instalador: la app de códigos se guarda al comprobarla y prueba de Telegram con diagnóstico claro

**Problemas reportados por el dueño:**
1. **App de códigos:** al terminar el formulario del instalador salía «El código de la app de códigos no coincide…» aunque el código estaba bien.
   - **Causa:** el código de 6 dígitos dura unos 30 a 90 segundos y el instalador lo volvía a comprobar al final, cuando ya había vencido.
2. **Prueba de Telegram:** decía «@usuario todavía no inició el bot» aunque sí lo había iniciado.
   - **Causas:** Telegram no entrega los mensajes del bot si este tiene un **webhook** activo (el bot del dueño está conectado a `app.custodiapp.tech`) y no guarda mensajes de más de 24 horas. Además, solo se miraban los mensajes escritos, no los toques de botones.

**Qué se hizo:**
- **App de códigos:**
  - **Se guarda al comprobarla:** al tocar «Probar código de la app», **al escribir los 6 dígitos** (se comprueba sola) o al tocar «Guardar» del bloque Coordinador, se comprueba y, si está bien, queda guardada en la sesión del instalador (`inst_totp_ok`, ligada a ese QR). El bloque queda «Guardado y comprobado».
  - **Al instalar** ya no se vuelve a exigir el código: el coordinador se crea con la app vinculada.
  - **Seguridad:** sin comprobar antes, un código equivocado se sigue rechazando, y la comprobación sirve solo para el mismo QR.
- **Prueba de Telegram:**
  - si el bot tiene webhook, dice que el token es válido, a qué servidor está conectado y que el bot ya funciona allí;
  - si no hay mensajes recientes, pide escribir /start y explica el límite de 24 horas;
  - reconoce al usuario también por toques de botones y sin importar mayúsculas;
  - acepta el **número de chat (ID)** en lugar de @usuario;
  - con todo bien dice «Todo bien: bot @… conectado y mensaje de prueba enviado».
  - `RCC_TG_BASE` permite apuntar a un Telegram simulado (solo pruebas).

**Archivos:** `servidor/instalar.php`, `pruebas/v189_instalador_totp.sh` (nuevo), `herramientas/pruebas_todas.py`, `herramientas/i18n_auto.json`, `herramientas/i18n_extra.py`.

**Pruebas:**
- **`v189_instalador_totp.sh` 10/10:** es una instalación completa con un panel de licencias de prueba y un Telegram simulado.
  - **App de códigos:** comprobada → instalación con el código vencido sin error → coordinador creado con la app vinculada. Un código equivocado sin comprobar se rechaza y la comprobación no sirve para otro QR.
  - **Telegram:** webhook, toque de botón, sin mensajes, número de chat y número que no inició el bot.
- **Navegador:** al escribir los 6 dígitos apareció «✓ Código correcto…» y el bloque quedó «Guardado y comprobado».
- **Corrida completa:** `pruebas_todas.py` (ver `pruebas/ultimo_resultado.json`).

## 1.8.8 · 14 de noviembre de 2026 (Claude) — Documentación al día (manual, guía de la otra IA, API y seguridad)

**Qué se hizo (pedido del dueño: «las indicaciones para que la otra AI no tenga que pensar sino que sepa lo que hay»):**
- **`docs/GUIA-CUSTODIAPP-2-TYPESCRIPT.md` (para la otra IA):**
  - **Sección 5.2 nueva:** todo lo agregado entre 1.7.8 y 1.8.7, escrito como reglas concretas:
    - el nombre coordinador;
    - Centro de seguridad, Difusión con listas automáticas y selección de la base;
    - notificaciones push;
    - fotos solo de cámara con sello y firma apaisada con sello;
    - bot sin teclado viejo y plantilla Centro de mando;
    - destinatarios al elegir cliente;
    - instalador, deshacer actualización, respaldos externos e iconos.
  - **Modelo de datos:** tablas nuevas.
  - **Calidad:** pruebas obligatorias.
  - **Lecciones:** de la 6 a la 14 (SSRF por lectores de URL, alarmas falsas, pruebas honestas, carrera de sesión…).
  - **Sección 11 nueva:** estado y pendientes al día.
- **`docs/MANUAL.md` (manual 1.7):**
  - **Secciones nuevas:** 11.7 Difusión, 11.8 Notificaciones push y 17.1 Centro de seguridad.
  - **Secciones ampliadas:** 9.5 Entrega (fotos y firma con sello) y 18 Mantenimiento (deshacer actualización, respaldos fuera, pruebas).
  - **Otros cambios:** nota en 8 sobre el nombre «Coordinador», índice con enlaces y «coordinador» en el cuerpo (22 cambios). El historial (§23) se dejó como estaba, porque registra cómo se llamaba en cada época.
- **Otros documentos:**
  - **`docs/API.md`:** 22 acciones nuevas con método y permiso, número de incidente en errores, baja pública e íconos.
  - **`docs/HARDENING.md`, `docs/SEGURIDAD.md` y `docs/RESPALDOS.md`:** secciones 1.8.x (auditoría interna, copia externa, prueba de restauración, tareas abiertas del dueño).
  - **`docs/ARQUITECTURA.md`:** sección 12 (bibliotecas, tablas, archivos y herramientas nuevas).
  - **`CLAUDE.md`:** reglas de «coordinador», pruebas obligatorias, herramientas npm y actualizar la guía de la otra IA.
- **PDF del manual:** regenerados con `herramientas/gen_pdf_manual.py` (estaban del 9 de noviembre).

**Pruebas:** `pruebas_todas.py`, ver el resultado en `pruebas/ultimo_resultado.json`. En esta versión el código no cambió, solo los documentos y la versión.

## 1.8.7 · 14 de noviembre de 2026 (Claude) — Auditoría interna de seguridad de lo agregado en 1.7.8–1.8.6

**Alcance:** todo lo nuevo que no había pasado por las auditorías externas:
- Centro de seguridad;
- Difusión (sistema y panel) y listas automáticas;
- notificaciones push;
- respaldos externos y prueba de restauración;
- deshacer actualización;
- prueba del código en el instalador.

Se revisaron permisos por rol, método, inyección SQL, XSS, CSRF, SSRF, inyección de cabeceras de correo, rutas trampa en zip, enlaces públicos y fuga de detalles en errores.

**Hallazgos y correcciones:**
1. **SSRF en suscripciones push (corregido).**
   - **Problema:** `parse_url` y otros lectores de direcciones no siempre coinciden. Con `https://malo.com\@fcm.googleapis.com/` PHP veía Google como destino; además se aceptaban puertos (`:8080`).
   - **Arreglo:** `push_host_ok()` exige un formato estricto (sin `@`, `\`, `#`, espacios ni puerto) y que el host escrito sea el mismo que lee PHP. Siguen aceptadas las direcciones reales de Google, Mozilla, Apple y Windows (con su `?token=`).
2. **Falsa alarma diaria de integridad (corregido).** El instalador se borra solo al terminar y `config.ejemplo.php` se puede borrar por seguridad. La revisión diaria los habría reportado como «faltan» y habría mandado un aviso crítico cada día. Ahora esos dos son opcionales: si están se revisan, y si faltan no es alarma.
3. **Nombre del remitente sin comillas en los correos (mejorado).** No había inyección de cabeceras, pero un nombre con `:` o `@` podía confundir a clientes de correo estrictos. Ahora va entre comillas y sin `" \ < >`.

**Verificado sin fallas:**
- Las 15 acciones de coordinador responden 403 a operador, visitante y custodio, y 401 sin sesión.
- Push: visitante y custodio no ven el panel ni envían.
- Las acciones que cambian datos rechazan GET (405).
- Diez direcciones trampa de SSRF fueron rechazadas (incluida la de metadatos de la nube 169.254.169.254) y ninguna quedó guardada.
- HTML inyectado en asunto, título, mensaje y botón no se ejecuta en la vista previa del correo; Telegram solo deja `<b>` y `<a>`; los botones con `javascript:` o `data:` se rechazan.
- Los tokens trampa en la baja pública (comillas, `%`, `_`, `../`) no dan de baja a nadie.
- Cerrar sesiones con comodines `%` y `_` se rechaza sin borrar nada.
- Push a «personas» con el id de un coordinador no llega a nadie.
- Un token falso responde 401 sin detalles internos.
- Saltos de línea en asunto, remitente y destinatario no crean cabeceras: el destinatario trampa se descarta.
- Deshacer con un zip trampa (`../`, rutas absolutas) no escribe ni borra fuera del sistema.
- Panel de licencias:
  - sin sesión no se crean listas ni campañas, aun con token CSRF válido;
  - `?difusion` y `?enviando` muestran el ingreso;
  - sin CSRF responde 400;
  - la baja pública rechaza tokens trampa;
  - el HTML inyectado no se ejecuta en la lista de campañas, el editor ni las vistas previas.

**Limitaciones conocidas (no son fallas del servidor):**
- **«Solo cámara» y GPS del sello:** dependen del teléfono. Alguien con conocimientos técnicos podría falsificar la fecha del archivo o usar un GPS simulado.
- **Bloqueo en la baja del panel:** cada intento usa el bloqueo de datos; con tokens de formato válido un atacante podría hacer muchas peticiones (impacto bajo).

**Archivos:**
- Corregidos: `servidor/lib/push.php`, `servidor/lib/centro.php`, `servidor/lib/correo.php`.
- Pruebas nuevas: `pruebas/v187_auditoria.js`, `pruebas/v187_auditoria.php`, `pruebas/v187_lic_auditoria.sh`. También se actualizó `herramientas/pruebas_todas.py`.

**Pruebas:** `pruebas_todas.py`, **197/197**. Ataques a la API 16/16, correo, integridad y deshacer 7/7, panel 7/7, y todas las anteriores.

## 1.8.6 · 13 de noviembre de 2026 (Claude) — Lo que faltaba de las auditorías: deshacer actualización, respaldos fuera, compatibilidad y pruebas automáticas

**Qué se hizo (el dueño aprobó «continúa con todo» sobre la lista de pendientes de las auditorías):**
- **Aviso `curl_close` de PHP 8.5:** las 13 llamadas solo se hacen en PHP anterior a 8 (en PHP 8+ no hacen nada).
- **Deshacer actualización con un clic:**
  - **Punto de regreso:** antes de instalar, `act_punto_crear()` guarda en `datos/versiones/` un zip con los archivos que se van a reemplazar, más un manifiesto (versión anterior y nueva, archivos nuevos). Se guardan los 2 últimos.
  - **Falla a la mitad:** si la instalación falla, se vuelve sola al estado anterior.
  - **Botón:** «Deshacer actualización» en Mi membresía → Actualizaciones. Pide el código de confirmación y llama a `actualizacion_deshacer`, que repone los archivos, borra los nuevos y vuelve a la versión anterior.
  - **Datos:** no se tocan (queda el respaldo «antesactualizar»). El endpoint `act_estado` informa el punto.
- **Respaldos fuera del servidor y prueba de restauración:**
  - **Copia externa:** `respaldo_externo()` sube cada respaldo automático, ya cifrado, a «respaldos/» del almacenamiento compatible con S3 configurado (S3, R2, Wasabi…).
  - **Prueba de restauración:** `respaldo_probar()` abre el último respaldo, lo descifra y cuenta registros, servicios y usuarios sin tocar la base. Corre cada semana sola y también con el botón «Probar restauración». Si falla, queda como evento crítico.
  - **Centro de seguridad:** tarjetas «Copia fuera del servidor» y «Prueba de restauración», y botones «Probar restauración» y «Copiar fuera ahora».
- **Matriz de compatibilidad:**
  - **Documento:** `docs/COMPATIBILIDAD.md` (PHP 8.1 a 8.5, MySQL 5.7+ / MariaDB 10.3+ / SQLite 3.31+, servidores web, extensiones y navegadores).
  - **Mínimo PHP 8.1:** el código usa `array_is_list`.
  - **Revisión automática:** `centro_compat()` compara el servidor con la matriz y el Centro de seguridad muestra la tabla.
- **Pruebas automáticas antes de cada versión:** `herramientas/pruebas_todas.py` arma servidores limpios (sistema y panel), captura correos y códigos, corre las 13 pruebas y deja `pruebas/ultimo_resultado.json`. `empaquetar.py` se niega a empaquetar si ese resultado no es de la versión actual o tiene fallas.

**Archivos:**
- `servidor/lib/licencia.php`, `servidor/lib/respaldo.php`, `servidor/lib/centro.php`, `servidor/api/index.php`, `servidor/api/extra.php`, `servidor/lib/*.php` y `licencias/seguridad.php` (curl_close), `app/rastreo.html`.
- `herramientas/pruebas_todas.py` (nuevo), `herramientas/empaquetar.py`, `docs/COMPATIBILIDAD.md` (nuevo).
- Pruebas nuevas `pruebas/v186_deshacer.php` y `pruebas/v186_respaldo.php`; `pruebas/v181_push.js` corregida.

**Pruebas:**
- **`pruebas_todas.py`: 167/167 comprobaciones en 28 s.** Incluye sesiones 5/5, permisos 8/8, GPS 8/8 y 14/14, datos ajenos y concurrencia 16/16, Centro 24/24, Difusión 21/21, listas 15/15, push 15/15 (con Google), cifrado 7/7, deshacer 9/9, respaldos 9/9 y panel 16/16.
- **Deshacer:** repone el archivo cambiado, borra el nuevo y vuelve a la versión anterior. No se puede deshacer dos veces y el punto no incluye `datos/`.
- **Respaldos:** contra un «S3 de mentira» local que exige firma AWS4 y comprueba el hash:
  - la copia es idéntica y sigue cifrada;
  - si el almacenamiento rechaza, queda el error;
  - el respaldo automático diario también se copia;
  - un respaldo dañado se detecta.
- **Navegador:** el Centro de seguridad muestra la tarjeta de respaldos, el aviso de que no hay copia externa y la tabla de compatibilidad.

**Problemas encontrados:**
- La primera corrida automática encontró que mi prueba de push limpiaba la tabla de suscripciones antes de que existiera en un servidor nuevo (era un error de la prueba, no del sistema). Se corrigió.
- Una comprobación de la prueba de deshacer era un `true` fijo y la de respaldo diario leía el código en lugar de probarlo. Ambas se cambiaron por comprobaciones reales.

**No verificado:**
- MySQL/MariaDB real, PHP 8.1 a 8.4 y Nginx: en esta máquina solo hay PHP 8.5 con SQLite.
- Una cuenta S3 real (se probó con un servidor S3 simulado).
- El botón «Deshacer actualización» en la pantalla (solo aparece en la instalación con licencia; las funciones se probaron directo).

## 1.8.5 · 13 de noviembre de 2026 (Claude) — Mapa bajo la barra superior y fecha vacía en el panel del custodio

**Qué se hizo (detalles encontrados en el recorrido por roles, aprobados por el dueño):**
- **Mapa de GPS, Monitoreo y mapa del Dashboard en el celular:**
  - **Problema:** al desplazarse, los botones «Puntos de interés», «Rutas» y el zoom pasaban por encima de la barra superior. Leaflet usa z-index de 400 a 1000 y la barra tiene 5.
  - **Arreglo:** el recuadro del mapa queda en su propia capa (`isolation:isolate`, salvo en pantalla completa) y ahora se mete por debajo de la barra.
- **Panel del custodio:** bajo «Última ubicación» aparecía una raya «—» sola cuando el servicio no tenía fecha de actualización. Ahora la fecha solo se muestra si existe.

**Archivos:** `app/rastreo.html`.

**Pruebas (navegador a 375 px, coordinador):** con el mapa desplazado bajo la barra, el punto donde quedan los botones de zoom (y = 31, la barra llega a 55) muestra la barra encima. Compilación minificada y traducciones completas.

## 1.8.4 · 13 de noviembre de 2026 (Claude) — Sello en la firma de entrega

**Qué se hizo (pedido del dueño):**
- **Sello en la firma:** la firma de quien recibe lleva debajo, sin taparla, una franja con:
  - «Firma tomada por: nombre · Custodio / Chofer» (o Operador / Coordinador si la registra la sala);
  - fecha y hora en la zona de la empresa;
  - ubicación GPS con su precisión, o «Ubicación no disponible (GPS apagado)».
- **Dónde se aplica:** se sella justo antes de subirla (`firmaSellada()`), tanto al registrar la entrega o un reporte como al editarlo. La firma sellada es la que aparece después en el informe y en el cumplido.
- **Paquete:** `empaquetar.py` ahora se niega a empaquetar si `app.js` no está minificado. Por eso, la 1.8.3 salió sin minificar: se borró la carpeta temporal con terser y la app quedó un 12 % más pesada, aunque funciona igual.

**Archivos:** `app/rastreo.html`, `herramientas/empaquetar.py`, `herramientas/i18n_auto.json`.

**Pruebas:**
- Página de prueba con las funciones reales de la app, a 375 px, como chofer: firma de 600×200 → imagen de 600×281 con la firma intacta arriba y la franja con «Hugo Chofer · Chofer», la fecha y hora y la ubicación.
- El navegador de pruebas no tiene GPS: tardó los 9 s de espera máxima y escribió «no disponible».
- Compilación minificada: `app.js` de 911 KB en 2 líneas.

**No verificado:** las coordenadas reales en la franja (se necesita un teléfono con GPS).

## 1.8.3 · 13 de noviembre de 2026 (Claude) — Fotos solo de cámara con sello, prueba del código en el instalador y «coordinador»

**Qué se hizo (pedidos del dueño):**
- **Fotos de custodios y choferes:**
  - **Solo cámara:** el campo abre la cámara directo (`capture="environment"`) con el botón «📷 Tomar foto». Además se rechaza una foto tomada hace más de 3 minutos, porque viene de la galería: «Tome la foto con la cámara en este momento…».
  - **Sello:** cada foto lleva una franja con el nombre (y si es custodio o chofer), la fecha y hora en la zona de la empresa, y la ubicación GPS con su precisión. Si el GPS está apagado, dice «Ubicación no disponible (GPS apagado)».
  - **Funciones:** `fotoPos()` y `fotoSellada()`.
  - **Operadores y coordinadores** siguen pudiendo adjuntar desde archivos.
- **Instalador:**
  - El bloque «Super administrador» ahora es «Coordinador».
  - Nuevo botón **«Probar código de la app»** junto a «Guardar» (acción `probar_totp`): confirma si el código de 6 dígitos de la app de códigos coincide antes de instalar.
- **«Administrador» → «Coordinador»** en todo lo que se ve: app, mensajes del servidor, correos, instalador y textos del panel sobre los usuarios de cada instalación.
  - **Cambio:** 191 textos y 74 traducciones nuevas (en: coordinator, pt: coordenador). El rol interno sigue siendo `admin`, así que las instalaciones actuales no cambian.
  - **No se tocó:** «superadministrador» (dueño del panel de licencias), «administrador de archivos», «administrador del servidor» y «administrador de Microsoft 365».
- **PHP 8.5:** el instalador usaba `$http_response_header`, que ahora es obsoleta; se cambió por `http_get_last_response_headers()` cuando existe.

**Archivos:**
- `app/rastreo.html`, `servidor/instalar.php`, `servidor/api/index.php`, `servidor/api/extra.php`, `servidor/lib/*.php` (textos), `servidor/rcc-offline.js`, `servidor/cron.php`.
- `licencias/index.php`, `licencias/pago.php`.
- `herramientas/i18n_auto.json`, `herramientas/i18n_extra.py`.

**Pruebas:**
- **Navegador (custodio, 375 px):**
  - el campo trae `capture=environment` y el botón «📷 Tomar foto»;
  - una foto «de galería» (de hace 2 días) se rechazó con el aviso;
  - una foto recién tomada se aceptó con la franja: «Carlos Pérez · Custodio», «13/11/2026, 04:00:10 p. m.» y «Ubicación no disponible (GPS apagado)». El navegador de pruebas no tiene GPS; en el teléfono saldrán las coordenadas.
- **Instalador:** código correcto → «Código correcto…», código errado → «El código no coincide…», vacío → pide el código. En pantalla: «Su empresa y el coordinador», bloque «Coordinador» con «Guardar» y «Probar código de la app».
- **Regresión:** v178 24/24, listas 15/15, push 15/15, Difusión 21/21, v176 5/5, v175 8/8, v1686 8/8, v1687 14/14, v1680 16/16.

**No verificado:** las coordenadas reales en el sello (se necesita un teléfono con GPS).

## 1.8.2 · 13 de noviembre de 2026 (Claude) — Elegir contactos de la base de datos, iconos y recorrido por roles

**Qué se hizo (pedidos del dueño):**
- **Difusión, listas propias armadas desde la base de datos:**
  - **Cómo se usa:** al crear una lista se abre «Elegir de la base de datos» con casillas, pestañas por tipo (Destinatarios, Custodios, Choferes y Clientes), buscador y «Marcar todos los visibles». Quien ya está en la lista aparece marcado y bloqueado.
  - **Por dentro:** endpoint `difusion_base` (solo administrador) y `difusion_contactos_agregar` con `seleccion`. No repite contactos.
- **Iconos (pack web, manifest, favicon):**
  - **Seguimiento público:** la página de seguimiento no tenía favicon ni ícono de iPhone; ahora los tiene.
  - **Ícono de iPhone:** sin ícono propio de la empresa salía de 192 px con fondo transparente (iOS lo pinta negro). Ahora sale de 180 px real con fondo.
  - **Manifest:** con ícono propio, la versión «maskable» (Android) ahora tiene el margen seguro de 10 % (antes repetía el normal y Android le cortaba los bordes). Se agregó el tamaño de 180.
  - **Favicon:** favicon PNG de 192 de respaldo en `index.html` y en el seguimiento.
  - **Panel de licencias:** ícono por defecto (rombo) cuando no se subió favicon. Va en línea, sin archivos nuevos.
- **Recorrido como operador** (celular 375 px):
  - El nombre de la empresa en el encabezado tenía 32 px de los 94 que necesita y se veía «C…». Ahora en el celular con sesión iniciada queda solo el logo o el rombo.
  - Texto del buscador acortado («Guía, placa, precinto o cliente…»), antes se cortaba.
- **Recorrido como custodio:** en Centro de mando el botón **Pánico** salía blanco porque la regla general de botones le quitaba el rojo. Ahora es rojo con texto blanco.
- **Recorrido como cliente** (enlace de seguimiento): se ve completo y con la marca; no hubo cambios aparte del favicon.

**Archivos:** `app/rastreo.html`, `servidor/api/index.php`, `servidor/api/extra.php`, `servidor/seguimiento.html`, `herramientas/construir_app.py`, `licencias/index.php`, `herramientas/i18n_auto.json`, `herramientas/i18n_extra.py`, `pruebas/v181_listas_auto.js`.

**Pruebas:**
- **Listas automáticas y base de datos 15/15:** la base trae cada tipo, un operador no la ve, solo se agregan los elegidos sin repetir y en una lista propia se puede quitar a alguien.
- **Regresión:** push 15/15, Difusión 21/21, panel 16/16, v176 5/5, v175 8/8, v1686 8/8, v1687 14/14, v1680 16/16.
- **Iconos:** `?r=icono` entrega 180×180 RGB, 192, 512 y 512 «maskable». El panel muestra el favicon por defecto.
- **Navegador a 375 px:**
  - selector de contactos sin desplazamiento lateral;
  - encabezado del operador con solo el rombo;
  - Pánico rojo (rgb 198,40,40) con texto blanco;
  - seguimiento público con favicon.

**Problemas encontrados (en mis pruebas):**
- El ingreso del custodio de prueba fallaba porque el campo de usuario recordaba el valor anterior y lo que escribía se sumaba al final. No es un error del sistema.
- Mi token de prueba tenía letras no válidas.

**Pendiente:** compilar las apps nativas para capturas reales de Android y iPhone.

## 1.8.1 · 13 de noviembre de 2026 (Claude) — Notificaciones push, listas automáticas, Difusión en el panel y firma horizontal

**Qué se hizo (pedidos del dueño):**
- **Notificaciones push a custodios y choferes** (Más → Notificaciones push; administrador y operador).
  - **Envío:** a «Custodios y choferes», «Solo custodios», «Solo choferes» o «Elegir personas», con título y mensaje. Llegan aunque la app esté cerrada. El panel muestra quién tiene la app con avisos activos y el historial de envíos.
  - **Activación:** el teléfono del custodio o chofer se suscribe solo al aceptar «Permitir notificaciones» (`pushSuscribir`).
  - **Cómo funciona por dentro** (`lib/push.php`, sin librerías):
    - firma VAPID ES256 (RFC 8292) y cifrado aes128gcm (RFC 8291) con OpenSSL;
    - claves VAPID creadas una vez y guardadas en `ajustes`;
    - suscripciones solo hacia servicios push conocidos (FCM, Mozilla, Apple, Windows), lo que evita SSRF;
    - la suscripción vencida (404/410) se borra.
  - `sw.js` muestra la notificación y la abre al tocarla.
  - Tablas nuevas `push_subs` y `push_envios`.
- **Difusión, listas automáticas** (el dueño pidió que los contactos salgan de destinatarios, choferes, escoltas y clientes):
  - **Las 4 listas:** «Destinatarios de reportes», «Custodios», «Choferes» y «Clientes». La de clientes toma el correo de la ficha más los contactos guardados de cada cliente.
  - **Actualización:** se llenan solas desde los registros cada vez que se abre Difusión o se envía. Quien entra aparece y quien se borra o desactiva sale. Quien se dio de baja sigue de baja.
  - **Bloqueo:** no se borran ni se editan a mano.
- **Difusión en el panel de licencias** (Comunicación → Difusión):
  - **Listas:** lista automática «Todos los clientes» (contacto y correo de cada licencia) más listas propias para pegar contactos.
  - **Campañas** con la plantilla de correo del panel. Tienen vista previa de correo y de Telegram, prueba y confirmación obligatoria para enviar.
  - **Envío por tandas:** la página se recarga sola hasta terminar y al final muestra los errores.
  - **Baja pública** con `?baja=` y enlace único.
  - **Dónde vive:** datos en `datos/difusion.php` (con prefijo que impide descargarlo). Va en archivos existentes (`lib.php`, `index.php`): no crea archivos nuevos, por el problema de permisos del servidor del dueño.
- **Firma de entrega horizontal:**
  - **Causa:** con el teléfono vertical y el giro automático bloqueado, la persona giraba el teléfono, la pantalla no giraba y la firma quedaba vertical.
  - **Cambio:** con el teléfono vertical el recuadro se dibuja girado 90° (apaisado), así la firma siempre queda a lo ancho. Además se recorta el blanco para que llene el recuadro del formulario.

**Archivos:**
- Nuevos: `servidor/lib/push.php` y las pruebas `v181_push.js`, `v181_push_cripto.php`, `v181_listas_auto.js` y `v180_lic_difusion.sh`.
- Modificados: `servidor/api/extra.php`, `servidor/lib/difusion.php`, `servidor/sw.js`, `app/rastreo.html`, `licencias/lib.php`, `licencias/index.php`, `herramientas/i18n_auto.json`, `herramientas/i18n_extra.py`, `herramientas/i18n_ignorar.txt`.

**Pruebas reales:**
- **Cifrado push 7/7.** El «navegador» simulado descifra el mensaje y otra clave no puede. La firma VAPID se verifica con la clave pública. Solo acepta servicios push conocidos.
- **Google (FCM):**
  - Con la firma VAPID real respondió 410 («la suscripción no existe», es decir, la firma es válida).
  - Con la firma alterada respondió 403 «invalid JWT».
- **API push 15/15:**
  - permisos: un custodio no ve el panel; el operador sí;
  - rechaza endpoints internos y claves inválidas;
  - «Solo choferes» va solo a choferes;
  - borra la suscripción vencida, deja el historial y el custodio puede quitar su teléfono.
- **Listas automáticas 11/11.**
- **Panel de licencias, Difusión 16/16:** lista automática de clientes, baja pública, prueba, confirmación obligatoria, envío por tandas con un error simulado, sin reenvío.
- **Regresión:** Difusión 21/21, v176 5/5, v175 8/8, v1686 8/8, v1687 14/14, v1680 16/16.
- **Firma (navegador a 375×812):** el recuadro se gira y un trazo «a lo ancho» quedó de 585×29 px en el formulario.

**Problemas encontrados:**
- `b64u_dec` ya existía en `seguridad.php` (se reutilizó).
- PHP 8.5 marca obsoleto el largo en `openssl_pkey_derive` (se quitó).
- `DELETE … ORDER BY … LIMIT` no existe en SQLite (se cambió por MIN(id)).
- En la prueba del panel, la página de Difusión sin campañas no trae token CSRF (la prueba lo toma de Listas).

**No verificado:**
- La notificación llegando a un teléfono real (el navegador de pruebas no tiene servicio push).
- La pantalla de Difusión del panel en el navegador: la sesión del panel está atada al equipo; sí se probó por HTTP.
- Las apps nativas (Capacitor) no reciben Web Push: para ellas hace falta Firebase (pendiente si el dueño lo pide).

**Pendiente:**
- Revisión de iconos (favicon, manifest, apps).
- Recorrido como operador, escolta y cliente.

## 1.8.0 · 13 de noviembre de 2026 (Claude) — Difusión por correo y Telegram, bot sin teclado viejo, logo y colores en Centro de mando

**Qué se hizo (pedidos del dueño):**
- **Difusión por correo y Telegram** (Más → Difusión, solo administrador). Es el «panel de Email Service Provider y Telegram Service Provider» pedido para Custodiapp.
  - **Listas:** se crean, se borran y se les pegan contactos (una persona por línea: nombre, correo, @telegram o teléfono; acepta columnas copiadas de Excel). No repite contactos. También importa los destinatarios del sistema o las personas que ya escribieron al bot.
  - **Campañas con formato ya definido:** asunto, título, mensaje (**negrita**, {nombre}, enlaces automáticos), botón opcional y canal (correo, Telegram o ambos).
  - **Herramientas de la campaña:** vista previa del correo con la plantilla de la empresa y vista previa de Telegram, envío de prueba, envío a la lista por tandas con barra de avance (lo continúa el cron si se cierra la pantalla), duplicar y borrar.
  - **Privacidad y baja:** cada persona recibe su propio mensaje con su enlace de baja público (`?r=difusion_baja&t=…`, página en es/en/pt).
  - **Datos:** tablas nuevas `dif_listas`, `dif_contactos`, `dif_campanas` y `dif_envios`, creadas al primer uso (`dif_esquema`).
  - **Envío:** el correo sale por `enviar_correo` y Telegram por el bot (`tg_api`, respeta el plan).
- **Bot de Telegram:** quita el teclado fijo de versiones anteriores («1 2 3 4 5 Menú»), que Telegram conserva en el teléfono. Se hace una vez por chat con un mensaje `remove_keyboard` que se borra enseguida. Quedan solo los botones dentro de los mensajes.
- **Centro de mando, logo blanco sobre encabezado blanco:** si no se subió «logo para fondo claro», el logo va sobre una placa oscura redondeada.
- **Centro de mando, combinaciones listas:**
  - **Causa:** sí cambiaban el color principal, pero el color de barra no se veía en ningún lado porque el encabezado de esta plantilla siempre era blanco (menú arriba).
  - **Cambio:** con colores de Personalización el encabezado toma el color de barra de la empresa (nombre, buscador, iconos y pestañas con tinta que contrasta). Sin colores sigue blanco. Los menús desplegables no cambian.
- **Vista de Telegram en Difusión:** muestra el texto como llega al teléfono (antes se veía escapado dos veces).

**Archivos:**
- Nuevos: `servidor/lib/difusion.php`, `pruebas/v180_difusion.js`.
- Modificados: `servidor/api/extra.php`, `servidor/cron.php`, `servidor/lib/bot.php`, `app/rastreo.html`, `herramientas/i18n_auto.json`, `herramientas/i18n_extra.py`.

**Pruebas reales:**
- **`v180_difusion.js`: 21/21.** Cubre:
  - un operador no puede entrar (403);
  - contactos pegados: 4 agregados y 2 omitidos (repetido y sin datos); la fila de títulos de Excel no cuenta;
  - reconoce `@luisg`;
  - el enlace de baja funciona sin sesión y uno falso no da de baja a nadie;
  - el botón con `javascript:` se rechaza;
  - la vista previa escapa `<script>`;
  - la prueba llega solo a quien se indica;
  - envío a la lista: 3 mensajes (sin el dado de baja), 2 entregados y 1 con error simulado;
  - un correo por persona, con {nombre} y enlace de baja propio;
  - una campaña enviada no se edita ni se reenvía.
- **Regresión:** v178 24/24, v176 5/5, v175 8/8, v1686 8/8, v1687 14/14, v1680 16/16.
- **Navegador:**
  - Difusión: lista de campañas, editor y vista previa del correo con la marca.
  - Logo blanco con placa en el encabezado blanco.
  - Combinación «Azul» en Centro de mando: encabezado azul marino y menú ⚙ legible.

**Problemas encontrados:**
- En mis pruebas hice clics con la escala equivocada (página de 1024 px contra captura de 800 px) y creí que las combinaciones no respondían. Lo verifiqué de nuevo y sí responden.
- El título no reemplazaba {nombre} (corregido).

**No verificado:** el envío real por Telegram (no hay bot en el servidor de prueba) y el retiro del teclado viejo en un teléfono real.

**Pendiente (pedido por el dueño en esta tanda):**
- Difusión en el panel de licencias.
- Panel de notificaciones push para choferes y custodios.
- Revisión de la app como operador, escolta y cliente.
- Revisión de favicon, iconos del manifest e iconos de app.

## 1.7.9 · 13 de noviembre de 2026 (Claude) — Destinatarios del cliente al crear servicio, lista de GPS e icono

**Qué se hizo (pedidos del dueño):**
- **Nuevo servicio → destinatarios del cliente:** al elegir el cliente se agregan y quedan marcados sus destinatarios (los que tienen ese cliente asignado en Destinatarios y los que el sistema recordó de servicios anteriores), además de los de «todos los servicios». **Causa:** `aplicarCliDest()` solo se llamaba desde el antiguo campo de texto `srv.cliente`; cuando el cliente pasó a ser un selector con búsqueda (`PKS.s_cli`) dejó de llamarse. Ahora `PKS.s_cli` la llama. Si se cambia de cliente, se quitan los destinatarios que se habían agregado solos por el cliente anterior (`r._cliAuto`, no se guarda en el servicio); los agregados a mano se conservan.
- **Mapa de GPS, vista Lista:** el nombre va arriba y «Guía · origen → destino» abajo, en 12 px y recortado con «…» dentro del margen (antes iba en la misma línea y se salía).
- **Icono de «Centro de seguridad»** en el menú Más (escudo con visto, `IC.centro`).

**Archivos:** `app/rastreo.html`.

**Pruebas (navegador, servidor local, 375 px):**
- Cliente Demo marcó a Sala de control y a Ana (aviso «1 correo(s) de Cliente Demo agregados automáticamente»).
- Al cambiar a Otro Cliente se fue Ana, entró Luis y Sala de control siguió marcada.
- GPS en Lista: guía a 29 px debajo del nombre, en 12 px, dentro del ancho de la lista (20–355 px).
- El icono se ve en Más.

**Aclaraciones al dueño:**
- «Tarea programada: Nunca» = el cron de `cron.php` nunca ha corrido en su servidor (falta crearlo en aaPanel → Tareas programadas, cada 5 minutos).
- «Integridad: Sin revisar» = todavía no se ha hecho la primera revisión (botón «Revisar ahora», o la hace el cron una vez al día).

**Pendiente:**
- Capturas del panel del custodio: el código del ingreso de custodio no se guarda en el servidor de prueba.
- El dueño pidió un panel de envío de correos (listas, edición, plantilla definida). Antes de construirlo hay que confirmar dónde va.

## 1.7.8 · 13 de noviembre de 2026 (Claude) — Centro de Seguridad y Estado del Sistema

**Qué se hizo (pedido del dueño, «Recomendaciones adicionales»):** nueva pantalla de administrador **Más → Centro de seguridad** (pestaña `centro`, vista `vCentro()`). No cambia la arquitectura: lee las tablas que ya existen (`auditoria`, `sesiones`, `ajustes`) y reúne lo que estaba disperso.
- **Estado del sistema:** base de datos, PHP, disco, RAM, carga de CPU, cron, último respaldo, correos atascados, licencia, HTTPS, integridad y bitácora sellada, más los avisos de `monitor_revisar()`. Cada tarjeta en verde, amarillo o rojo.
- **Actividad sospechosa (7 días):** códigos incorrectos, captcha, custodios rechazados, sesiones rechazadas, GPS y SMS rechazados. Muestra las IP con 3 o más intentos, los usuarios que entraron desde 3 o más IP y los eventos críticos.
- **Sesiones abiertas:** usuario, equipo, IP y último uso. Botón para cerrar una sesión sola: el id es de 12 caracteres de la huella y nunca se expone el token. Para cerrar todas las de un usuario sigue `sesiones_cerrar` en Usuarios.
- **Integridad de archivos (SHA-256):** `herramientas/integridad.py` genera `servidor/lib/integridad.json` (38 archivos) al empaquetar. `centro_integridad()` compara los archivos instalados y detecta los cambiados, los que faltan y un manifiesto alterado (su huella se fija en `ajustes` la primera vez que se ve cada versión). El cron lo revisa una vez al día y avisa por Telegram y correo (evento crítico `integridad_alterada`, máximo 1 cada 12 h). Se excluyen `datos/`, `config.local.php` y `lib/version.php`, que el actualizador reescribe.
- **Errores con número de incidente:** el manejador de excepciones de `api/index.php` genera `E-AAMMDD-XXXX`. El número va en la respuesta (`incidente`), en la bitácora y en el log de PHP con archivo:línea. La app lo muestra en el mensaje («Error interno del servidor. Código: E-…») y el Centro lista los últimos 30.
- **Endpoints nuevos** (solo admin): `centro_seguridad` (GET), `centro_integridad` (POST), `centro_sesion_cerrar` (POST).

**Archivos:** `servidor/lib/centro.php` (nuevo), `servidor/api/extra.php`, `servidor/api/index.php`, `servidor/cron.php`, `servidor/rcc-offline.js`, `app/rastreo.html`, `herramientas/integridad.py` (nuevo), `herramientas/empaquetar.py`, `herramientas/i18n_auto.json`, `herramientas/i18n_extra.py`, `pruebas/v178_centro.js` (nuevo).

**Pruebas reales:**
- `v178_centro.js`: **24/24**. Cubre permisos (admin 200, operador 403, sin sesión 401), 4 códigos incorrectos detectados y agrupados por IP, cierre de una sesión (la cerrada da 401 y la propia sigue), id inválido 400, integridad (archivo cambiado, archivo faltante, manifiesto alterado y restaurado) y error inyectado en la copia de prueba (500 con E-…, sin detalle interno, visible en el Centro y en el log).
- Regresión: v176 5/5, v175_permisos 8/8, v1686 8/8, v1687 14/14, v1680 16/16.
- `cron.php`: «Integridad: sin cambios (38 archivos)», y detectó 2 archivos copiados sin regenerar huellas.
- Pantalla revisada en escritorio y celular (375 px, sin desplazamiento lateral). «Revisar ahora» funciona.

**Problemas encontrados:** en las pruebas, opcache del servidor PHP local guarda los archivos 2 s, así que la prueba espera 3 s tras inyectar el error. Mis primeras pruebas usaban «contraseña incorrecta», pero el sistema no usa contraseñas; se cambió a códigos incorrectos.

**Panel de licencias (mensaje del dueño):** el error «No se pudo escribir historial.json (… archivo no existe, carpeta 0755, usuario PHP www)» sale porque en su servidor sigue el actualizador anterior a 1.7.6. Hay que subir a mano `licencias/seguridad.php` una vez, o dar la carpeta `licencias` al usuario `www` (755) en aaPanel.

**Pendiente:** si un administrador cambia a propósito un `.htaccess` u otro archivo, el Centro lo marcará como alterado (es lo esperado). Quedan para después (propuestas, no pedidas una a una): rollback de actualizaciones con un clic, matriz de compatibilidad y respaldos inteligentes fuera del servidor.

## 1.7.7 · 10 de noviembre de 2026 (Claude) — «Esto está tardando», aviso de GPS duplicado y ajustes del celular

**Hallazgo importante:** la pantalla «Esto está tardando más de lo normal» era un error real: `rcc-offline.js` resolvía la sesión (`arrancar()`) antes de que `app.js` llamara a `sesionLista()` cuando había datos guardados y el servidor respondía rápido; el aviso se perdía y `init()` esperaba para siempre. Ahora `arrancado` recuerda que ya arrancó. Probado: 6 de 6 recargas seguidas abren bien (antes se atascaba).
**Aviso de seguridad del correo** (`Duplicate entry 'app-…' for key`): el teléfono pedía `gps_app` y `gps_sms_clave` a la vez y ambos insertaban el equipo. `gps_app_equipo()` atrapa el duplicado (23000) y actualiza.
**Celular (pedidos del dueño):** Intinerario (hora y AM/PM en una línea, columna de hora `max-content` y 12 px de separación para «Demorado», fecha `dd/mm/aaaa` en el celular); listas de En ruta y Entregados con columna de guía de 118 px recortada con «…» (Entregados usa la misma fila que En ruta en las tres vistas); Entregados en lista (`entlx`) igual; Camiones en lista (`tr:has(.plate)`: placa, tipo y marca a la izquierda, botones a la derecha; quitada la sangría de 46 px heredada de custodios); Clientes en vista media (teléfono y correo apilados; la tarjeta pasó de 812 a 257 px de alto); Cumplido PDF a fila completa como Informe PDF, Cumplido con el color principal e Informe en azul suave.
**Firma en pantalla completa** (`firmaGrande()`): botón «⤢ Firmar en pantalla completa», lienzo de casi toda la pantalla (351×688 px en un teléfono de 375×812), Borrar/Cancelar/Listo; al terminar se copia ajustada a la firma del formulario. Probado con trazo simulado.

## 1.7.6 · 10 de noviembre de 2026 (Claude) — segunda auditoría externa (P0, P1 y pruebas obligatorias)

**Reglas recibidas:** no reconstruir, no cambiar arquitectura ni rutas, no quitar funciones, compatibilidad con instalaciones actuales, probar cada corrección, no inventar resultados.
**Además (reporte del dueño):** al actualizar el panel salió «No se pudo escribir historial.json (… carpeta 0755, usuario PHP www)». Causa: desde 1.7.4 el actualizador instala archivos nuevos y la carpeta es de otro usuario. `lic_instalar()` ahora omite los archivos nuevos que no puede crear (los existentes sí se actualizan) y avisa cuáles subir a mano. Probado con carpeta 0555: actualizó y listó 8 archivos. **El panel ya instalado usa su actualizador viejo: esta vez hay que subir a mano `seguridad.php` (o el ZIP completo).**

| Punto | Estado antes | Acción |
|---|---|---|
| P0-1 datos/ del panel | Hecho en 1.7.4 | Probado con **Apache 2.4 real**: `datos/actualizacion.zip`, `.json`, `licencias.php`, `clave.php`, `.tmp`, `lib.php`, `seguridad.php`, `historial.json`, `.htaccess` → 403; sistema: SQLite, `.clave_maestra`, respaldos, fotos, `config.local.php`, `lib/` → 403. Temporales y copia del panel ahora terminan en `.php` con prefijo de salida (protegidos aun sin `.htaccess`/Nginx). |
| P0-2 CSRF instalador | **No había** | Token por sesión en todos los formularios y en las pruebas por fetch + origen del mismo sitio. |
| P0-3 bloqueo del instalador | Hecho (1.6.49) | Nuevo: con `config.local.php` y la base caída, el instalador no deja reconfigurar (503); reinstalar exige `datos/reinstalar.txt`. |
| P1-4 bloqueo de licencias | Fallaba en silencio | `lic_bloquear()` se detiene si no puede bloquear; `lic_leer()` bloquea siempre (cubre `pago.php`, `contacto.php`, `mp.php`, `api.php`); `lic_guardar()` comprueba escritura, temporal único y copia `.bak`. |
| P1-5 Mercado Pago | Mayoría en 1.7.4 | `x-request-id` obligatorio, cuenta receptora (`collector_id` = usuario del token), registro de cada aviso. |
| P1-6 cifrado de credenciales | `cfg_guardar` ya cifra secretos; `RCC_CLAVE_MAESTRA` | Sin cambios: el instalador guarda la clave de la base en `config.local.php` (protegido); rotación de llaves queda como mejora. |
| P1-7 estado público | Hecho en 1.7.4 | — |
| P1-8 claves de licencia | Hecho en 1.7.4 | — |
| P1-9 sesiones del teléfono | 10 años sin control de inactividad | Caducan tras 90 días sin uso; revocar = acceso denegado. |
| P1-10 límites | Ingreso, GPS, SMS, pagos ya limitados | Panel: 120 consultas de licencia/min por IP. |
| P1-11 TLS | `extra.php` desactivaba la verificación | Activada (VERIFYPEER + VERIFYHOST 2). |
| P2-12 a 15 | Hechos en 1.7.5 | — |
| P2-16 registros | Bitácora del sistema encadenada (1.6.65); actividad del panel | Sin cambios. |
| P2-17 actualizaciones | SHA-256 dentro de la respuesta firmada Ed25519, rutas validadas, respaldo previo | Probado: ZIP manipulado → «no coincide con la huella publicada», nada instalado. |

**Pruebas obligatorias (tabla 18), resultados reales:** acceso directo a datos/ → 403 (Apache); ZIP de actualización → 403; POST sin CSRF → 403 (también con token de otra sesión u otro origen); reinstalación → 404/403 tras instalar y 503 con base caída; firma de webhook incorrecta → 401; pago duplicado → `ya`; clave de licencia en GET → ya no viaja (registro: `POST /api.php?dominio=…`); sesión revocada → 401; datos ajenos → 403 (permisos 8/8, IDOR 16/16); archivo no autorizado → rechazado (tipo por contenido, 1.6.x); solicitudes excesivas → 5 de 125 limitadas (429); certificado TLS inválido → rechazado (curl 60); 40 escrituras simultáneas → 40/40 sin pérdida; actualización ZIP manipulada → rechazada. Regresión: GPS 8/8, SMS 14/14, sesiones 5/5, respaldo 6/6.
**Pendiente:** compatibilidad PHP 8.2–8.4/MySQL/Nginx en el VPS real; Nginx necesita reglas manuales (HARDENING.md); en PHP 8.5 aparece un aviso de `curl_close()` obsoleto (sin efecto).

## 1.7.5 · 10 de noviembre de 2026 (Claude) — auditoría externa, puntos 6 a 10

**§6 Permisos y roles:** inventario de los 67 puntos de entrada de `api/index.php` y `api/extra.php` (todos piden sesión o clave salvo ingreso y recepción GPS/webhooks firmados). Fallas encontradas y corregidas: `gps_ruta` dejaba a un destinatario ver el recorrido de cualquier equipo (ahora solo admin/operador); `panico` lo podía activar cualquier usuario sobre cualquier servicio y con el nombre que mandara (ahora solo el custodio/chofer asignado o la sala, nombre del perfil, límite 6/10 min, 404 si el servicio no existe).
**§7 Archivos, fotos, GPS:** revisado sin cambios: tipo por contenido, 12 MB, nombres generados, permiso por foto, WhatsApp con firma, GPS con clave por equipo.
**§8 SSRF:** ya había validación (webhooks https públicos; pasarelas sin redes reservadas ni metadatos). Nuevo `url_ip_fija()` (`lib/seguridad.php`): resuelve una vez, valida y fija la IP con `CURLOPT_RESOLVE` en `http_post` (pasarelas) y `webhook_enviar` (que ahora revalida al enviar).
**§9 Respaldos:** `pruebas/v175_respaldo.php` 7/7 (cifrado, daño de 50 servicios, restauración exacta de 497 documentos, 6 usuarios y 123 servicios, respaldo alterado rechazado).
**§10 Acceso cruzado:** `pruebas/v175_permisos.js` 8/8 y `v1680_idor_concurrencia.js` 16/16. Falta repetirlo en el VPS real.

## 1.7.4 · 10 de noviembre de 2026 (Claude) — correcciones de la auditoría externa

**Origen:** el dueño trajo una revisión estática de otra evaluación (instalador y panel de licencias). Verificado punto por punto:
| Hallazgo | Verificación | Acción |
|---|---|---|
| 1. ZIP del panel sin `.htaccess` | Cierto (`empaquetar.py` lo excluía) | Se incluyen `.htaccess` y `datos/.htaccess`; `lic_datos_proteger()` lo recrea en cada petición si falta. **Además:** `LIC_ARCHIVOS` solo tenía 7 archivos → el actualizador no instalaba `mp.php`, `pago.php`, `contacto.php`, `logo.php`, `i18n_correo.php`, `rcc-i18n.js`, `geo.json`, `historial.json`. Corregido (15 archivos, máx. 4 MB c/u). |
| 2. `r=estado` migra sin autenticación | Cierto (migración «sin claves») | Movida a `migrar_sin_claves()` (`lib/auth.php`), llamada por `cron.php` y al crear sesión de un administrador. `estado` solo lee. |
| 3. Instalador expuesto tras instalar | Ya resuelto desde 1.6.49 (bloqueo `datos/.instalado` + autoborrado) | Sin cambios. |
| 4. Firma de Mercado Pago opcional | Cierto | Firma obligatoria, antigüedad ≤ 30 min (segundos o milisegundos), activar exige token + clave secreta. Idempotencia ya existía (`mp_hechos` + cobro pendiente bajo bloqueo). |
| 5. Llaves maestras junto a los datos | Sistema ya admitía `RCC_CLAVE_MAESTRA`; el panel no | `RCC_LIC_LLAVE` en el panel; procedimiento de copia y recuperación en `HARDENING.md`. |
| Clave de licencia en registros HTTP | Cierto (GET `?clave=`) | `licencia_estado()` usa POST + `X-Licencia`; `api.php` acepta POST/encabezado (GET solo para instalaciones antiguas). |
**Pruebas:** licencia por POST → activa (registro de acceso sin clave); `estado` OK; Mercado Pago: sin firma, otra clave y vencida → 401, vigente → registrado, repetido → ignorado, milisegundos → OK, sin clave secreta → 401; actualizador lee 15 archivos del ZIP; `datos/.htaccess` recreado; GPS 8/8, SMS 14/14, IDOR y concurrencia 16/16.
**Pendiente de la auditoría externa (puntos 6–10, no hechos):** revisión de permisos y roles completa, endpoints de GPS/fotos/documentos/almacenamiento, SSRF en integraciones externas, prueba real de respaldos, pruebas cruzadas entre empresas en una instalación real.

## 1.7.3 · 10 de noviembre de 2026 (Claude) — historial completo en el panel Actualizar

**Pedido del dueño:** en el panel de Actualizar, el historial de versiones completo con todo lo que se hizo, con paginación.
**Hecho:** `herramientas/historial_json.py` genera `licencias/historial.json` desde `docs/MANUAL.md` §23 (ordenado por número de versión, la más nueva primero) y `empaquetar.py` lo ejecuta en cada paquete. `licencias/index.php` (Actualizar): tarjeta «Historial de versiones» con buscador (`hq`), paginación `lic_pag` de 12 y negritas/código del manual (texto escapado). Probado: 205 versiones, página 17, búsqueda «Mercado» → 2.

## 1.7.2 · 10 de noviembre de 2026 (Claude) — la auditoría en el historial de versiones

**Pedido del dueño:** poner en el historial de versiones lo que se hizo de las auditorías.
**Hecho:** `docs/seguimiento/versiones.html`: `DATOS.auditoria` (7 puntos + refuerzos posteriores, versión, qué se hizo, resultado de pruebas) y `auditoriaPendiente`; sección «Auditoría de seguridad y calidad» antes de «Pendientes abiertos». Comprobado que la página dibuja los 8 bloques. Sin cambios de código del sistema.

## 1.7.1 · 10 de noviembre de 2026 (Claude) — guía de Custodiapp 2 al día

**Pedido del dueño:** actualizar las indicaciones para la otra IA.
**Hecho:** `docs/GUIA-CUSTODIAPP-2-TYPESCRIPT.md`: nueva sección 5.1 (todo lo de 1.6.85–1.7.0 que Custodiapp 2 también debe tener) y sección 10 «Lecciones de la versión PHP». Sin cambios de código.
**Riesgos abiertos (conocidos):** GPS nativo sin compilar; Mercado Pago sin probar con cuenta real; la causa de «Esto está tardando» en pruebas no se reprodujo (se agregó aviso de base bloqueada); la app del navegador no puede enviar GPS con la app cerrada.

## 1.7.0 · 10 de noviembre de 2026 (Claude) — pendientes que dependían de Claude

**Pedido del dueño:** hacer todo lo pendiente que depende de Claude.
**Hecho:**
- `docs/MANUAL.md` §3.1: ajustes de PHP (`memory_limit` 256M, OPcache…), PHP-FPM (`pm.max_children` 10…), MySQL (`innodb_buffer_pool_size` 2G…) y cron para un VPS de 2 vCPU/8 GB, y valores para 1 vCPU (prometido en la conversación del VPS y no hecho).
- `rcc-offline.js` `idbOpen`: `onblocked` avisa «Cierre las otras pestañas…» y `onversionchange` cierra la conexión vieja. Causa posible de las pantallas «Esto está tardando» vistas en pruebas; no se pudo reproducir de forma segura.
- GPS nativo: los 3 archivos Java pasan un analizador de sintaxis (`java-parser`); Swift pasa `swiftc -parse` y se agregó `import UIKit`. Sigue sin compilarse con los SDK de Android/iOS.
- Íconos tenues en modo oscuro: revisado con medición de contraste en En ruta (0 íconos bajo 3:1); lo había resuelto la 1.6.90.
**Sigue dependiendo del dueño:** revocar el token de Telegram, instalar en el VPS y aplicar §3.1, compilar las apps, SPF/DKIM/DMARC, pruebas con teléfonos y cuentas reales.

## 1.6.99 · 10 de noviembre de 2026 (Claude) — guía con la abreviatura del cliente

**Pedido del dueño:** que la guía automática lleve 2 o 3 letras del cliente antes de los números (se aprobó la propuesta ACM-AAMMDD-NNN).
**Hecho (`app/rastreo.html`):** `abrevAuto()` (iniciales de las 3 primeras palabras si hay 3 o más; si no, las 3 primeras letras; ignora S.A., C.A., SAS, SRL, LTDA…), `abrevCliente()` (usa `abrev` del catálogo de clientes si existe), `nuevaGuia(cliente)` con consecutivo diario de 3 cifras que continúa también las guías del formato anterior del mismo día. `newSrv`/`duplicarSrv` guardan `guiaAuto`; `saveSrv` pone las letras del cliente elegido solo si la guía no se editó. Ficha del cliente: campo «Abreviatura para la guía» (máx. 4, se muestra la automática de ejemplo).
**Nota:** `licencias/desarrollador.json` ya tiene los datos de contacto del dueño (correo, teléfono, WhatsApp, Telegram); el pendiente anotado en 1.6.4x quedó resuelto. Mercado Pago (1.6.98) y el grupo piloto (1.6.97) salieron de la lista de mejoras propuestas por Claude en 1.6.85; el dueño pidió «continúa con todo» y eligió Mercado Pago, pero no pidió cada función por separado.
**Probado (node):** Acme Logística → ACM-261110-010, Transportes del Caribe → TDC, Custodias C.A. → CUS, Seguridad Vial Express S.A. → SVE, 3M Colombia → 3MC, abreviatura fijada EAN respetada, sin cliente → 261110-NNN.

## 1.6.98 · 10 de noviembre de 2026 (Claude) — pago en línea con Mercado Pago

**Pedido del dueño:** cobro con pasarela: Mercado Pago. También preguntó si custodios y choferes pueden tener 2 GPS (la app y Traccar).
**Hecho:**
- `licencias/mp.php` (nuevo): `a=crear` (POST con la clave de licencia; límite por IP; moneda soportada por Mercado Pago; monto del plan × 1/3/6/12 meses; `external_reference` cliente|meses|aleatorio; vuelta solo al dominio https del cliente; guarda el cobro pendiente) y `a=webhook` (firma `x-signature` HMAC con la clave del webhook; consulta el pago en la API de Mercado Pago; solo «approved», con cobro pendiente y mismo monto y moneda; sin duplicados por id de pago; `lic_registrar_pago` + factura + aviso).
- `licencias/index.php`: Pasarelas → «Cobro en línea · Mercado Pago» (activar, Access Token y clave cifrados, dirección del webhook, quitar), con la misma ventana de 30 min tras ingresar que las demás pasarelas. `api.php`: `pago_online` cuando está activo, la moneda sirve y el plan tiene monto.
- `servidor`: `r=pago_online` (solo administrador; pide el enlace al panel; solo acepta enlaces de mercadopago.*); `licencia_publica` incluye `pago_online`; Mi membresía con «Pagar en línea» (meses + botón).
- GPS: con varios equipos por persona se toma el de señal más reciente (`rvGpsBtns`, `rvGpsTraer`); el mapa ya mostraba todos.
**Probado (servidor simulado de Mercado Pago):** cobro de 3 meses = 297 USD con vuelta y webhook correctos; firma falsa → 401; aprobado → pago registrado, vencimiento +3 meses, factura emitida; aviso repetido → ignorado; monto distinto → no se registra. La instalación recibe `pago_online: true`.
**Pendiente:** probar con una cuenta real de Mercado Pago (primero con credenciales TEST-).

## 1.6.97 · 10 de noviembre de 2026 (Claude) — panel de licencias: ficha con pestañas y actualizaciones por grupos

**Hecho:** `licencias/index.php`: la ficha (editar cliente) muestra una sección a la vez con pestañas generadas de sus títulos y un acceso a «Pagos y facturas»; si un campo obligatorio falla, salta a su pestaña; recuerda la última pestaña. Campo `grupo` del cliente («Piloto» o todos) en la pestaña Instalación (más versión instalada y última conexión). Al publicar una actualización, casilla «Publicar primero solo para el grupo piloto» (`actualizacion.piloto`) y botón «Liberar para todos». `api.php` y `descargar.php` respetan el grupo. Probado: con piloto, el cliente piloto ve 9.9.9 y descarga (200); el normal no la ve y recibe 403; liberada, la ven los dos. Pestañas probadas en el navegador.
**Pendiente:** usuarios del panel con permisos (cambia el ingreso y la verificación en dos pasos del panel: se hará aparte con sus pruebas); cobro con pasarela (requiere elegir proveedor según el país: Stripe, Mercado Pago, PayPal…); portal del cliente (hoy Mi membresía muestra plan, pagos e informa pagos).

## 1.6.96 · 10 de noviembre de 2026 (Claude) — servicio GPS nativo propio

**Pedido del dueño:** servicio propio (en vez del plugin comercial) para que la app siga enviando el GPS con la app cerrada, como Traccar.
**Hecho:** plugin local `movil/plugins/rcc-gps` (dependencia `file:`): Android Java (`RccGpsPlugin` start/stop/estado/bateria con permisos de ubicación y notificaciones; `RccGpsService` en primer plano tipo location, `stopWithTask=false`, `START_STICKY`, FusedLocation 30 s/30 m, cola de 500 puntos en SharedPreferences, envío por HttpURLConnection, 401 → `clave_mala`; `RccGpsBoot` al reiniciar o actualizar). iOS Swift con SPM (`Package.swift`): `allowsBackgroundLocationUpdates`, sin pausa automática, cambios significativos, cola en UserDefaults, envío con tarea en segundo plano. `app/rastreo.html`: motor «propio» (prioridad sobre el plugin comunitario y el navegador), revisa el estado cada minuto y renueva la clave si el servidor la rechazó; aviso «también con la app cerrada» y botón de batería en Android.
**Verificado:** sintaxis Swift (`swiftc -parse`); `npm install` con el plugin local: 0 vulnerabilidades.
**No verificado:** compilación Android/iOS (no hay Android Studio, JDK ni Xcode completo en este equipo) y funcionamiento en teléfonos reales.

## 1.6.95 · 10 de noviembre de 2026 (Claude) — plantilla de la empresa en todo el sistema

**Pedidos del dueño:** al cambiar la interfaz a Centro de mando debe cambiar todo el sistema (custodios, choferes, operadores, visitantes, ingreso y correos); Entregados sin separar por mes en ninguna vista; (ofrecido) ocultar «Tengo un código de invitación».
**Hecho:**
- `app/rastreo.html`: `tplEmp()` lee `config/general · marca.plantilla`; `tplSel()` la usa sobre la elección del equipo y guarda `rcc_tple`; los selectores por equipo se ocultan cuando la fija el administrador. Personalización: tarjeta «Plantilla de la interfaz para toda la empresa» (Cada equipo elige / Clásica / Centro de mando, esta última con la función `plantillas`) y tarjeta «Pantalla de ingreso» (casilla del enlace de invitación, `marca.sinInvitacion`).
- `servidor/api/index.php` `estado`: `plantilla` y `sin_invitacion`; `rcc-offline.js` aplica `tpl-mod` en la pantalla de ingreso (también antes de cargar, con `rcc_tple`) y oculta el enlace con `rcc_noinv`.
- `lib/correo.php` `marca_paleta()`: con Centro de mando y sin colores propios, acento #4f46e5 y barra #1f1d4e, fondo #f4f5f9, bordes redondeados; la usan `correo_plantilla`, el correo de reportes (`api/index.php`) y la página pública de seguimiento.
- `vEntregados`: una sola lista/tabla en las tres vistas (título solo con mes elegido).
**Probado:** `estado` devuelve `plantilla: moderna`; el correo de prueba sale con los colores de Centro de mando; en el navegador la app aplica la plantilla de la empresa aunque el equipo no la eligió; Entregados sin títulos por mes.

## 1.6.94 · 10 de noviembre de 2026 (Claude) — funciones completas en Mi membresía, Usuarios en lista, mensajes del panel en ventana

**Pedidos del dueño:** ¿están completas las funciones del plan en Mi membresía? deben salir en todos los planes; Usuarios en lista en el celular debe ser una lista real (distinta de las 2 vistas de tarjeta); en el panel de licencias los mensajes de contacto en lista y al abrirlos una ventana con la información.
**Hecho:** `app/rastreo.html` `FN` con las 27 funciones (faltaban dashboard, carga_detalle, entrega_pactada, alertas_gps, visitantes, bot, api_externa, plantillas, auditoria); ayuda con los 5 planes. Usuarios ≤700 px: contenedor único con borde, filas con línea divisoria, sin contacto ni texto de sesión, botones pequeños. `licencias/index.php` «Mensajes»: tabla (punto de no leído, de, extracto, motivo, empresa, fecha) y `<dialog>` por mensaje (datos, texto, Responder por correo, Marcar leído, Borrar); se cierra con ✕ o tocando fuera. Probado en el navegador (ventana abierta con los datos). `LIC_VERSION` 1.6.94.

## 1.6.93 · 10 de noviembre de 2026 (Claude) — Monitoreo, Entregados, Modo TV y Usuarios en el celular

**Pedidos del dueño:** botones de vista de Monitoreo a la derecha en el celular; rutas abreviadas desalineadas; Entregados en lista se veía en módulos por mes (debe ser uno solo y filtrar por mes); Modo TV en el celular con Ampliar y Salir separados y la fecha muy grande; Usuarios en lista en el celular solo mostraba botones.
**Hecho (`app/rastreo.html`):** `.toolbar:has(>.vsel)` sin salto de línea y `.vsel` con `margin-left:auto`; clase `.rab` (y `.mapa-l .l-r`) con letra monoespaciada para que «CCS → MYC» y «MAR → CCS» midan igual; `vEntregados` en lista usa una sola `entTabla(list)` (título solo si hay mes elegido); Modo TV ≤700 px: `#tvFs` y Salir en posición absoluta arriba a la derecha, hora 15 px; Usuarios ≤700 px (filas sin `.pcell`): nombre | estado, contacto, botones con salto de línea.
**Medido en el navegador (375 px):** vista x=239–355 (a la derecha), flechas de 5 filas en x=148, Entregados en lista 1 tabla; Modo TV y Usuarios revisados en captura.
**Nota de pruebas:** el servidor PHP de pruebas atiende de a una petición y la espera en vivo bloqueaba la carga; se arranca con `PHP_CLI_SERVER_WORKERS=4`. En el navegador de pruebas el service worker no se registra, y con la versión guardada distinta la app se queda en «tardando» hasta borrar `rcc_ver` (no pasa con el service worker activo).

## 1.6.92 · 10 de noviembre de 2026 (Claude) — orden del detalle del servicio

**Pedidos del dueño:** en el celular, «Ingresar reporte» y «Registrar entrega» cada uno en una línea, «Ver en el mapa» y «Aviso en la vía» juntos, «Informe PDF» en una sola línea; y en En ruta y Entregados, «Ubicación actual» debajo de los precintos y la guía.
**Hecho:** `app/rastreo.html`: `%%NOW%%` se inserta justo después de `.dh2` (guía + precintos) en vez de antes de `.dact`; regla para `max-width:700px` (`.btn.primary`, `#regEntrega` y `[data-inf]` ocupan toda la fila). Medido en el navegador (375 px): reporte y=272 ancho completo, entrega y=324 completo, mapa y aviso juntos (y=381, 149 px cada uno), Editar/Duplicar juntos, Informe PDF completo; orden guía/precintos → ubicación actual → botones.
**Pendiente:** servicio GPS nativo propio (el dueño lo eligió frente al plugin comercial).

## 1.6.91 · 10 de noviembre de 2026 (Claude) — sesión permanente en las apps del teléfono

**Pedidos del dueño:** en las apps de Android e iOS la sesión no debe caducar (el custodio abre la app y ya está dentro); el botón «Mantener pantalla encendida» asusta por la batería: cambiarlo por algo como «Mantener GPS activo». También preguntó si se puede pedir permiso para que la app web no se cierre, como Traccar.

**Hecho:**
- `rcc-offline.js` `esAppMovil()` (Capacitor nativo, o PWA en modo standalone en Android/iPhone): envía `X-RCC-App: 1` y nunca descarta el token guardado. `lib/auth.php` `sesion_app()`/`sesion_ms()`: esas sesiones duran 3.650 días con renovación deslizante; en el navegador siguen los 30 días de `sesion_dias`. Probado: navegador 29 días, app del teléfono 3.649 días. Salir, «Sesiones y dispositivos» y desactivar al usuario siguen cerrándola.
- Botón «📍 Mantener GPS activo» (Wake Lock) y estado «📍 GPS activo».
- Regresión: `v1687_gps_sms.js` 14/14 y `v1686_gps_app.js` 8/8 en un servidor de pruebas nuevo (el espacio temporal se había borrado).

**Respuesta sobre Traccar:** un navegador no permite GPS con la app cerrada (ni con permisos). Traccar es una app nativa con un servicio propio en segundo plano. La app compilada de Custodiapp ya usa un servicio en primer plano (sigue con la pantalla apagada); para seguir aun si el custodio la cierra deslizándola falta un servicio nativo propio o el plugin comercial de Transistorsoft (envío nativo con la app cerrada y al reiniciar el teléfono).

## 1.6.90 · 10 de noviembre de 2026 (Claude) — Centro de mando: textos invisibles en modo claro

**Reporte del dueño:** en modo claro algunos botones salen con texto blanco (o se vuelven blancos al pasar el mouse); en el menú «Más» no se ven los íconos ni «Español».
**Causa:** en la 1.6.85, al hacer personalizable Centro de mando, se quitó `--bar:var(--hdr);--bar-ink:var(--ink)` de `body.tpl-mod`; todo lo que usa la tinta de la barra (`.tab`, engranaje, idioma, pestañas dentro del menú «Más») volvió a ser claro sobre fondo claro.
**Hecho:** `body.tpl-mod` vuelve a fijar `--bar`/`--bar-ink` al encabezado claro y `--acc-bar` al acento legible; los colores de la empresa para el menú lateral viajan en `--c-bar`, `--c-bar-ink`, `--c-acc-bar` (los fija `aplicarColores()` y los recuerda `rcc-offline.js`). Reglas de respaldo: pestañas dentro de modales/menús con tinta del panel, botones normales con tinta del panel y acento al pasar el mouse, primarios siempre con `--accent-ink`. Auditoría automática de contraste (letras e íconos visibles con contraste < 2,2) en Dashboard, En ruta, Itinerario, Entregados, Reportes, Monitoreo, Clientes, Custodios, Usuarios y menú «Más», en claro y oscuro: 0 casos (solo íconos decorativos de 2,2 en oscuro). Botón «Mantener pantalla encendida (opcional)».

## 1.6.89 · 10 de noviembre de 2026 (Claude) — pánico: «Revisar» no mostraba nada

**Reporte del dueño:** el custodio activó el pánico, le llegó al operador, pero al darle «Revisar» no salió nada.
**Causa:** `autoPanico()` aprueba solo la propuesta de pánico y la guarda como reporte crítico del servicio; el botón de la alerta llevaba a «Reportes por aprobar» (`data-go="aprobar"`), donde ya no está.
**Hecho:** `app/rastreo.html` `alarmHtml`: para pánico el botón es «Ver el servicio» (`alarmGoP`), que apaga la alarma, va a En ruta y abre el servicio. Los demás reportes siguen con «Revisar ahora».
**Pendiente:** probarlo con un pánico real desde el teléfono.

## 1.6.88 · 10 de noviembre de 2026 (Claude) — sin formulario de identificación al ingresar con cédula

**Reporte del dueño:** al escribir el usuario (cédula) de un custodio aparecía el formulario de identificación.

**Causa:** `rcc-offline.js` pasaba a `modo="escolta"` y el `pinta(null,true)` del envío dibujaba la pantalla «Tipo de documento» mientras se pedía el código; ante cualquier error (límite de códigos, red) se quedaba ahí. Además, tras «Volver» el primer intento podía mandar la cédula vacía («Ingrese su número de documento»).

**Hecho:** `modo "escolta"` usa la misma pantalla de «Usuario o documento» y el título «Ingreso al sistema»; en error vuelve a `modo "clave"`; la cédula se toma también de `rl_u`. Probado en el navegador (observador de cambios del DOM): nunca aparece «Tipo de documento».

**Pendiente:** revisar el reporte de pánico «Revisar no muestra nada» (siguiente versión).

## 1.6.87 · 10 de noviembre de 2026 (Claude) — GPS en la app web y ubicación por SMS sin internet

**Pedidos del dueño:** el GPS es para custodios y choferes y debe funcionar en la app que se instala desde el navegador, identificándose al iniciar sesión; si no hay internet, que la app mande la ubicación por SMS y se vea en el sistema.

**Hecho:**
- `app/rastreo.html` módulo GT: dos motores, «web» (`navigator.geolocation.watchPosition` mientras la app está abierta; botón Wake Lock «Mantener pantalla encendida») y «nativo» (plugin de segundo plano). Registro al iniciar sesión con servicio en curso (`gps_app`). Limitación honesta: un navegador no da GPS con la app cerrada o pantalla apagada.
- SMS: `r=gps_sms_clave` (escolta) entrega número y clave SMS estable por persona (`smsk:<id>`) y asegura el equipo `app-<id>` sin cambiar su clave (`gps_app_equipo`). La app firma «CU1 <id> <lat> <lon> <hora36> <HMAC 10 hex>» con WebCrypto y abre `sms:` con el texto listo cuando lleva 5 min sin enviar o sin red. `r=sms_entrante&t=<clave>` (pasarela Android JSON, `{payload:{message}}`, Twilio `Body/From` con TwiML, o lista) → `gps_sms_procesar()`: firma, hora (máx. 7 días, sin futuro), anti-repetición (`smst:<id>`), guarda con fuente «sms» y actualiza el servicio. `r=gps_sms_cfg` (admin) y pantalla en Integraciones → «Ubicación por SMS». `lib/gps.php`: `gps_punto()` compartido por HTTP y SMS.
- Pruebas: `pruebas/v1687_gps_sms.js` 14/14 (chofer, número y clave estable, pasarela JSON, posición en el servicio con fuente sms, repetido y firma falsa rechazados, Twilio, dirección sin clave 403, el GPS por internet sigue) y `v1686_gps_app.js` 8/8 tras el cambio.

**Pendiente:** probar en teléfonos reales (permiso de ubicación en la app web, SMS en Android e iPhone, pasarela real).

## 1.6.86 · 10 de noviembre de 2026 (Claude) — GPS del teléfono en la app y funciones nuevas del panel de licencias

**Pedido del dueño:** integrar en las apps de Android/iPhone un rastreo tipo Traccar/OwnTracks: el custodio solo inicia sesión, la app pide permisos y queda configurada. Y agregar al panel de licencias las funciones propuestas, funcionando.

**Hecho:**
- `servidor/api/extra.php` `r=gps_app` (solo rol escolta, requiere función GPS): crea o actualiza el equipo `app-<escoltaId>` (protocolo `app`, asignado a custodio o chofer, intervalo 1 min) con clave nueva en cada registro y devuelve imei, clave y URL. Prueba `pruebas/v1686_gps_app.js`: 8/8 (registro, 403 para admin, posición aceptada, clave mala 401, la posición llega al `gpsVivo` del servicio del custodio, asignación correcta, la clave vieja deja de servir).
- `app/rastreo.html`: módulo `GT` (`gtSync` en cada `render`): solo en la app nativa con el plugin, rol escolta, función GPS y un servicio en curso; `addWatcher` con notificación fija y `distanceFilter` 40 m, un punto cada 20 s como mínimo, cola en `localStorage` (`rcc_gtq`, máx. 500) enviada en orden; 401 → se registra de nuevo; sin permiso → aviso con «Abrir ajustes». Aviso de estado arriba del panel del custodio.
- `movil/`: `@capacitor-community/background-geolocation` 1.3.1 (0 vulnerabilidades); `configurar-nativo.js` agrega permisos de Android (ubicación, servicio en primer plano, notificaciones) y textos/`UIBackgroundModes` de iOS sin duplicar (probado sobre proyectos de ejemplo; `plutil -lint` OK). Guía en `docs/APPS-NATIVAS.md`.
- `licencias/index.php`: Resumen con «Métricas del negocio» (ingreso mensual recurrente, proyección anual, promedio por cliente, tasa de bloqueo, en prueba, instalaciones desactualizadas e ingreso por plan); casilla «Prueba gratis de 14 días» al crear cliente (se quita al registrar un pago; chip «Prueba»); versión instalada en la lista con chip «Desactualizada»; «Exportar (Excel)» (CSV con BOM y `;`, celdas que empiezan con = + - @ neutralizadas) e «Importar» (CSV `;` o `,`, máx. 1.000 filas, omite repetidos, plan válido o Básico). Probado: exportación 200, importación 2 nuevos/1 omitido, cliente con prueba vence a 14 días, métricas correctas.

**Pendiente:** compilar las apps y probar el GPS en teléfonos reales (Android e iPhone); ficha del cliente con pestañas, cobro automático por pasarela, portal del cliente, equipo de usuarios del panel y actualizaciones por grupos.

## 1.6.85 · 10 de noviembre de 2026 (Claude) — Centro de mando personalizable, planes escalonados y panel de licencias

**Pedidos del dueño:** la barra flotante de Centro de mando no se veía; la plantilla debe ser personalizable; revisar y mejorar el panel de licencias; redistribuir los 4 planes (Empresarial era igual a Total); en «Requieren atención» quitar la placa y mostrar guía/precinto.

**Hecho:**
- `app/rastreo.html`: la pestaña activa de la barra flotante tenía texto índigo sobre fondo índigo → reglas propias de `nav-dock` (fondo del panel, ícono gris, activa con acento). Los valores índigo solo aplican sin colores propios (`html:not([data-bar])`); con Personalización el menú lateral usa `--bar`/`--bar-ink` y el acento de la empresa (especificidad `html:root[data-bar]`, porque `:root[data-theme]` ganaba). `navModo()` marca `navMElegido` si hay `rcc_nav` guardado (antes Centro de mando volvía a «lateral» al recargar). «Requieren atención»: sin placa; guía y hasta 2 precintos. `tplSel()` y los selectores respetan `lic("plantillas")`; el botón «Verificar integridad» respeta `lic("auditoria")`.
- `servidor/api/extra.php`: `auditoria_verificar` exige la función `auditoria` (402). Las funciones nuevas quedan encendidas en licencias existentes (si no están en la ficha se consideran incluidas).
- `licencias/lib.php`: funciones `plantillas` y `auditoria` (grupo «Marca y seguridad»); «visitantes» → «destinatarios»; PLANES: Básico (8), Profesional (16), Empresarial (24), Total (todas). `LIC_VERSION` 1.6.85.
- `licencias/index.php`: lista de clientes con columna Plan (y monto), clave oculta con botón Copiar (portapapeles), acciones: Registrar pago, Editar, «N por aprobar» si hay, Reactivar si está bloqueado, y ⋯ con Pagos/Suspender/Nueva clave/Eliminar; indicadores del Resumen en una fila de 6; barra del menú fina.

- Dos logos (pedido del dueño: el logo blanco no se veía en modo claro): `licencias/index.php` campo `logo_claro` (subir/quitar en los dos formularios de marca), `licencias/api.php` lo envía, `servidor/lib/licencia.php` `marca_sistema()` lo valida y entrega, `app/rastreo.html` `marcaSis()`/`sysBrand()` pintan los dos (`lg-osc`/`lg-cla`) y el CSS muestra el claro cuando el encabezado es claro (Centro de mando en modo claro o barra clara en Personalización). `logo.php?c=1` y `lic_correo_html()` usan el logo claro si la barra del correo es clara.

**Atención:** los clientes con plan Empresarial conservan sus funciones hasta que se edite y guarde su ficha; al guardarla se aplica el plan nuevo (pierden alertas de GPS y API externa si no se pasan a Total o «A medida»).
**Pendiente:** más mejoras del panel propuestas al dueño (ver respuesta de esta versión).

## 1.6.84 · 10 de noviembre de 2026 (Claude) — guía para Custodiapp 2 (TypeScript)

**Pedido del dueño:** no empezar la migración; dejar anotadas las indicaciones para otra IA que hará el sistema de nuevo en TypeScript/framework, para clientes nuevos y sin errores.

**Hecho:** `docs/GUIA-CUSTODIAPP-2-TYPESCRIPT.md`: producto nuevo desde cero (la versión PHP y `ts/` no se tocan), reglas de trabajo del dueño, tecnología decidida (Node 22, NestJS + Fastify, PostgreSQL + PostGIS, Drizzle, Redis/BullMQ, Socket.IO, Next.js 16 + React 19, Tailwind + shadcn/ui, PWA sin conexión con Dexie, Capacitor 8, Vitest/Playwright/k6, Docker + Caddy + GitHub Actions), arquitectura multiempresa con RLS, modelo de datos relacional, lista de funciones a igualar con las lecciones ya aprendidas (GPS 1.6.83, sincronización 1.6.74/1.6.82, ingreso sin contraseña 1.6.79), requisitos de calidad, 9 fases con criterio de cierre y definición de «terminado». Sin cambios de código.

## 1.6.83 · 10 de noviembre de 2026 (Claude) — plantilla «Centro de mando» y bloqueo de GPS

**Pedido del dueño:** la plantilla moderna casi no se diferenciaba de la clásica y tenía detalles feos; proponer y poner otra. Además: el sistema avisaba «Demasiados intentos (gpsd)» de un GPS que no actualizaba su ubicación.

**Hecho:**
- `app/rastreo.html`: se borraron todas las reglas `body.tpl-mod` anteriores y se escribió la plantilla «Centro de mando» (misma clave interna `moderna`, así quien la tenía elegida pasa a la nueva): menú lateral índigo con nombres fijos desde 1280 px (224 px; en tableta sigue abriéndose al pasar el mouse), encabezado del color del panel, indicadores con ícono en recuadro arriba a la derecha y etiquetas que bajan de línea (antes se partían en pastillas), franja de estado a la izquierda de cada servicio, botones con borde fino, tablas con encabezado gris y filas alternas, acento índigo #4f46e5 (#6c63ff en oscuro). Revisado en PC claro/oscuro y celular. Textos nuevos en `i18n_auto.json`.
- GPS (`api/extra.php`, `lib/seguridad.php`): la causa del aviso era el límite por equipo (300 envíos / 10 min = uno cada 2 s): un equipo que envía cada segundo o que vacía su memoria al recuperar señal quedaba bloqueado, y los que fallan la clave reintentan en bucle. Nuevo `limite_contar()`. Ahora: equipo válido hasta 600 envíos / 10 min y el exceso se responde «[]» (200) y se descarta, sin bloqueo; solo las claves equivocadas cuentan para el bloqueo (20 en 10 min → 429). Prueba: 650 envíos válidos → 650 × 200; 25 con clave mala → 20 × 401 y 5 × 429; el equipo válido siguió funcionando.

**Pendiente:** revisar la plantilla en tableta real.

## 1.6.82 · 10 de noviembre de 2026 (Claude) — sincronización liviana, webhook de Telegram automático, apps nativas al día

**Pregunta del dueño:** ¿por qué no se activaron los webhooks de Telegram, ni se redujo la primera sincronización, ni se actualizaron las apps nativas?

**Respuesta y hecho:**
- Webhook: se activa en el servidor real (https + token del bot); desde aquí no hay acceso al VPS. Ahora `tg_webhook_al_dia()` lo activa solo si hay https y no hay webhook (crea `telegram_secreto` si falta), salvo que el administrador lo haya apagado (`tg_wh_off`).
- Sincronización (`api/index.php`, `sync` de administradores y operadores): no se envían reportes con `actualizado` de más de 60 días. Nuevo `r=reportes_servicio` (respeta `puede_leer`); `rcc-offline.js` `traerReportes()` los guarda en el equipo; `app/rastreo.html` `traerViejos()` los pide al abrir un servicio sin reportes locales. Prueba: 200 servicios / 2.000 reportes con 1.110 viejos → un equipo nuevo bajó 1.094 documentos (antes 2.204); `reportes_servicio` devolvió los 10 reportes del servicio viejo.
- Apps nativas (`movil/`): Capacitor 6.2 → **8.6.0** con `package-lock.json` (0 vulnerabilidades); `cleartext` y `allowMixedContent` apagados (solo https). No hay proyectos nativos guardados (se generan al compilar), así que no hubo migración de código. Guía: `docs/APPS-NATIVAS.md`. La compilación y firma se hacen con Android Studio / Xcode.

## 1.6.81 · 10 de noviembre de 2026 (Claude) — última prueba antigua portada (auditoría §7 completa)

**Hecho:** `pruebas/dos_pasos.js` portada al ingreso sin clave (usa `login_paso` + `paso`, `metodo` para elegir la app o la passkey como alternativa, y quitar una passkey se confirma con código en vez de clave). Los canales SMS/WhatsApp/Telegram se omiten si el servidor de pruebas no los tiene configurados. Resultado: **40/40** (correo, app de códigos con no reutilización del código, passkeys ES256 y RS256: origen falso, firma falsa, contador repetido, llave no registrada y desafío viejo rechazados). `_entrar.js` reinicia también el límite de 3 códigos.

**Estado de la auditoría:** puntos 1 a 7 hechos. Pruebas: bitácora 18/18, licencias 11/11, proxies 9/9, instalable 15/15, conflictos 13/13, monitoreo 8/8, IDOR y concurrencia 16/16, API 33/33, contacto 14/14, seguridad 60/60, sync_conflictos 11/11, usuario_editar 6/6, dos_pasos 40/40.

**Pendiente fuera de la auditoría:** probar con equipos y cuentas reales (instalación de la app con https, botones del bot de Telegram y WhatsApp, correos con la imagen del mapa); repetir concurrencia en el VPS; reducir la primera sincronización con mucho historial; apps nativas (Capacitor 8) cuando se compilen.

## 1.6.80 · 10 de noviembre de 2026 (Claude) — zoom en mapas y en la imagen del correo, botón Salir, pruebas de IDOR y concurrencia (auditoría §7)

**Pedidos:** al seleccionar un servicio, ruta o punto en el mapa debe hacerse zoom (rutas cortas); la ruta en los correos de inicio y entrega debe verse en todo el espacio; ¿dónde poner «Cerrar sesión» para que se vea?; seguir con la auditoría.

**Hecho (`app/rastreo.html`):**
- `pintarMapa`: con servicio elegido `fitBounds` hasta zoom 16 y relleno 24 px (antes máx. 9). Probado: Caracas → Los Teques pasa de zoom 6 a 11 y ocupa el mapa. Puntos de interés: al tocarlos se acerca a zoom 15. Dashboard: tocar un camión acerca a origen–posición–destino.
- `rutaPng`: además del zoom entero, escala proporcional hasta 1,9× (`K`) y margen 36 px: la ruta llena la imagen (antes podía ocupar la mitad).
- Marcadores de origen/destino: si la sigla coincide (CCS/CCS) se muestra el nombre de la ciudad.
- Botón «Salir» (`#hdrSalir`) en la barra superior con confirmación; en el celular solo el ícono. El «Cerrar sesión» del menú sigue.
- Prueba `pruebas/v1680_idor_concurrencia.js`: **16/16** — custodio solo ve y toca sus servicios; destinatario solo su empresa y sin escritura; operador sin perfiles ajenos, sin usuario_editar, bitácora ni respaldos; 40 cambios simultáneos sin errores; la misma operación 10 veces se registra una vez; bitácora íntegra tras 30 escrituras en paralelo; 20 códigos malos a la vez sin entrar y con límite. Nota: el servidor local de PHP atiende una petición a la vez; la concurrencia real conviene repetirla en el VPS.

**Pendiente (auditoría §7):** portar `dos_pasos.js` (gestión de métodos de verificación).

## 1.6.79 · 10 de noviembre de 2026 (Claude) — ingreso sin enumeración de usuarios, límite de códigos, cédula sin pantalla intermedia

**Pedidos:** límite de reenvío de códigos (más de 3 → esperar); ¿funciona «Tengo un código»?; al ingresar la cédula se ve otra pantalla unos segundos; no anunciar que un usuario no existe.

**Hecho:**
- `lib/seguridad.php`: `dest_generico()`, `envio_limite()` (3 códigos / 15 min por usuario o cédula, mensaje con los minutos que faltan) e `ingreso_senuelo()` (misma respuesta y demora que un usuario real; no envía nada).
- `api/index.php`: `login_paso` responde `metodos:["correo"]` también a usuarios inexistentes y trata como custodio cualquier texto con forma de cédula; `login` y `login_escolta` usan el señuelo para usuarios/cédulas inexistentes o inactivos y el destino genérico («su correo registrado») en vez del correo enmascarado. Antes: inexistente → «Vuelva a escribir su usuario» / «Documento no habilitado» (permitía saber qué usuarios y cédulas existen).
- `rcc-offline.js`: con la cédula se llama directo a `login_escolta` (sin dibujar la pantalla de custodio).
- Probado por la API: respuestas idénticas para usuario real, inexistente y cédula no registrada (pedir 3 veces, cuarto bloqueado, código malo). «Tengo un código de invitación» probado en el navegador: activa y entra.

- «Misma ruta ×N» pasa al lado de la ruta (pedido del dueño): detalle (`dh-names`), ficha del reporte (`idc2`), vista media (`c2`) y «Requieren atención».

**Nota:** quien escriba mal su cédula ya no ve «Documento no habilitado»: verá que se envió un código que no le llega (es el costo de no revelar qué cédulas existen).

## 1.6.78 · 10 de noviembre de 2026 (Claude) — botones del bot de Telegram, Entregados en tabla, plantilla en toda la interfaz, pruebas portadas (auditoría §7)

**Pedidos:** «los botones del bot de Telegram no funcionan del todo bien»; «la plantilla logística moderna prácticamente no hace nada, solo cambia el Dashboard; quiero que cambie toda la interfaz»; «el formato de Servicios en ruta · avance adaptarlo a los Entregados en lista»; auditoría §7.

**Telegram (`lib/bot.php`, `lib/telegram.php`):** causa principal: los webhooks registrados antes de la 1.6.69 solo pedían `message`, así que Telegram no enviaba los toques. `tg_webhook_al_dia()` (una vez, desde `tg_actualizar`) los vuelve a registrar con `callback_query`. Al tocar un botón: `answerCallbackQuery` inmediato y `editMessageText` del mismo mensaje (antes un mensaje nuevo por toque); si Telegram rechaza el HTML, se reenvía en texto simple. Sin webhook (sin https) el toque se atiende cuando alguien usa el sistema o corre el cron: se recomienda activar el webhook. Probado con Telegram simulado.

**Entregados en lista:** `entTabla()` (misma tabla `.davt` que el Dashboard) por mes; con consultas de contenedor oculta Duración/Estado en columnas angostas y Cliente en muy angostas; filas abren el servicio.

**Plantilla:** bloque CSS «1.6.78» con `body.tpl-mod`: letra Inter (Google Fonts), superficies sin borde con sombra (tarjetas, listas, tablas, formularios, avisos, menús), botones de relleno suave, segmentos, campos con fondo y anillo de foco azul, píldoras de estado suaves, paleta azul marino en oscuro.

**Pruebas (auditoría §7):** `pruebas/_entrar.js` (ingreso sin clave). Portadas: `contacto.js` 14/14 (cambio de contacto con código), `seguridad.js` 60/60, `sync_conflictos.js` 11/11 (ahora espera el rechazo de la 1.6.74), `usuario_editar.js` 6/6. `preparar_servidor_local.sh` crea también `vis1` (visitante). Falta portar `dos_pasos.js` y agregar pruebas específicas de acceso a datos ajenos (IDOR) y concurrencia.

**Incidente:** al cambiar el día se borró la carpeta temporal (servidores de prueba y herramientas de compilación); se reinstalaron terser/clean-css. El proyecto y las entregas no se afectaron.

## 1.6.77 · 9 de noviembre de 2026 (Claude) — monitoreo y limpieza del historial GPS (auditoría §6), fondo del ícono de la app

**Pedidos:** auditoría §6; «el logo de la aplicación no se ve porque es en blanco, prevenir esto configurando el fondo del ícono de la app en el panel de licencias».

**Hecho:**
- `servidor/lib/monitor.php` (nuevo): `monitor_revisar()` (cada 30 min desde `cron.php` y al terminar una sincronización): disco (< 2 GB o < 8 %), respaldo de más de 48 h, ≥ 5 correos sin enviar > 1 h, ≥ 10 errores del sistema en 1 h, cron sin correr > 3 h (`cron_ultimo`), memory_limit < 256M; registra `monitor_*` en la bitácora y avisa con `aviso_critico` (máx. 1 cada 12 h por tema). `gps_purgar_auto()`: una vez al día borra posiciones GPS más viejas que `gps_dias` (mín. 7) en tandas de 5.000, aunque la limpieza general esté en «manual» (antes el historial crecía sin límite).
- `lib/db.php`: índice `gps_pos_t` (esquema 8, también en instalaciones existentes). `api/index.php`: `uso_servidor` devuelve `mon`; «Servidor y recursos» muestra «Monitoreo: todo en orden» o la lista de problemas.
- Ícono: `icono_fondo()` en `api/index.php` (color de `app_icono_fondo` o, si el logo es claro sobre transparente, fondo #16202b automático); manifiesto con `background_color`; panel de licencias → Marca: color y casilla «Fondo transparente»; el paquete de íconos para apps nativas usa el mismo fondo.
- Prueba `pruebas/v1677_monitor.php`: 8/8.

**Pendiente (auditoría):** 7) pruebas antiguas restantes + IDOR/concurrencia. Escala: primera sincronización con mucho historial.

## 1.6.76 · 9 de noviembre de 2026 (Claude) — dependencias (auditoría §5), plantilla moderna visible, GPS alineado

**Pedidos:** seguir con la auditoría; «la plantilla de logística moderna o no funciona o no la implementaste»; «el espacio entre el GPS y la identificación no tiene que haber, alinear con el texto (custodios y choferes)».

**Dependencias (auditoría §5):**
- `escritorio/`: Electron 33.2.1 → **45.2.3**, electron-builder 25.1.8 → 26.18.0; nuevo `package-lock.json`. `main.js` ya usaba contextIsolation, sandbox y sin nodeIntegration: sin cambios de código. `npm audit`: 6 moderadas de `minimatch` dentro de electron-builder (solo al compilar el instalador).
- `ts/backend/`: multer 1.4.5-lts → **2.5.0**, @types/multer 2.3.0, express 4.22.3, nodemailer 6.9.16 → **10.4.0** (había una vulnerabilidad alta hasta la 10.1.3), mysql2 3.24.6, tsx 4.23.15, @types/nodemailer 8.0.2. `tsc --noEmit` sin errores; `npm audit`: 0.
- `ts/frontend/`: Next.js 14.2.35 (vulnerabilidad crítica) → **16.4.6**, React 19.3.1; `tsc` y `next build` correctos; `npm audit`: 0. `tsconfig.json`/`next-env.d.ts` actualizados por Next.
- Sin cambiar: `movil/` (Capacitor 6.2 → la 8 es un salto mayor que exige recompilar en Android Studio/Xcode; pendiente cuando se compilen las apps nativas).

**Plantilla:** la de 1.6.72 solo cambiaba fondo/sombras (casi no se notaba) y el selector estaba solo en «Vista del menú». Ahora: selector también en Menú → Preferencias; con «Logística moderna» el menú pasa a lateral de íconos (salvo que la persona elija otro); en modo claro barra y menú blancos con texto oscuro y la sección activa en azul; indicadores con ícono (`.kic`) y subtítulo en etiqueta; tarjetas 14 px de radio sin borde; encabezados de tabla suaves; acento azul (botones, barras, ruta del mapa).

**GPS de custodios/choferes:** en la tabla de PC se mantenía el salto de línea y el margen del chip; ahora igual que en tarjetas (sin hueco, alineado con el texto).

## 1.6.75 · 9 de noviembre de 2026 (Claude) — espacios en custodios/choferes, usuarios y vista media

**Pedido (con capturas):** espacios y márgenes en Choferes, Custodios y Usuarios; en Usuarios (vista del medio) «Activo» y «Sesión abierta» arriba a la derecha; en la vista media de En Ruta y Entregados falta la fecha, la placa sobra, ajustar espacios.

**Hecho (`app/rastreo.html`, bloque CSS «1.6.75»):** foto de 36 px alineada arriba con nombre + documento (18 + 17 px), GPS 3 px debajo, teléfono/correo en la columna del texto (46 px); usuarios: `td.ust` en posición absoluta arriba a la derecha de la tarjeta; `srowComp`: fecha y hora (`cfh`) en lugar de la placa, relleno 7/10 px (89 px de alto).

## 1.6.74 · 9 de noviembre de 2026 (Claude) — conflictos de sincronización sin sobrescritura (auditoría §4) y revisión de interfaz por dispositivo

**Pedidos:** auditoría §4; «échale un ojo a las versiones web, tablet, móvil y laptop … ya sabes cómo quiero las cosas»; pregunta del dueño sobre su VPS (1 vCPU, 4 GB, 50 GB NVMe) para 3000 servicios/mes.

**Hecho:**
- `servidor/api/index.php` (`sync`): cada registro de servicios, catálogo, conductores, escoltas, camiones, config e invitaciones guarda `_c` = {campo: [ms, usuario]} con el último cambio por campo (lo pone solo el servidor; el que manda el cliente se descarta). Una operación vieja (hecha antes, p. ej. sin conexión) que cambia un campo que **otra persona** cambió después se rechaza con la versión vigente y el mensaje «conflicto: otra persona cambió «…» mientras usted lo editaba…»; se registra `conflicto_sync` en la bitácora (fuera de la transacción). Campos de resumen (ubicación, estado, actualizado, último reporte, GPS…) de un reporte viejo simplemente no se aplican, sin error. Antes: se aplicaba igual y solo se avisaba (y la detección marcaba también campos que nadie más había tocado).
- `lib/docs.php`: `_c` excluido del antes/después de la bitácora. `rcc-offline.js`: mensaje de rechazo menciona «cambiado por otra persona».
- Prueba `pruebas/v1674_conflictos.js`: 13/13 (también API 33/33 y bitácora 18/18).
- Interfaz: barrido automático en 375 / 768 / 1366 / 1600 px de Dashboard, Itinerario, En Ruta y Entregados (3 vistas), Monitoreo, GPS (3 vistas), Reportes en ruta, Clientes, Choferes, Custodios, Camiones (3 vistas), Usuarios, Minutas y detalle: sin desbordes horizontales. Corregido: en la vista media del celular el «atrasado» quedaba oculto; ahora se recorta la ubicación y el atraso siempre se ve.

**VPS del dueño (1 vCPU, 4 GB RAM, 50 GB NVMe):** según la prueba de carga, para 3000 servicios/mes la base crece ~16 MB/mes y las consultas tardan 10–20 ms: la RAM y el disco alcanzan (las fotos son lo que más ocupa). El punto justo es 1 vCPU con muchos usuarios a la vez (sincronización cada 20 s + GPS); recomendado 2 vCPU.

**Pendiente (auditoría):** 5) dependencias; 6) alertas de monitoreo y purga/índices del historial GPS; 7) pruebas antiguas restantes + IDOR/concurrencia.

## 1.6.73 · 9 de noviembre de 2026 (Claude) — la app no se podía instalar (manifiesto) y licencia sin guardar en el equipo

**Reporte del dueño:** en Android, al instalar, «no se puede instalar esta app»; debe instalarse en Mac, Windows, Android e iPhone desde Chrome u otro navegador.

**Causa (error introducido en 1.6.68):** en `servidor/api/index.php` (manifiesto) un comentario `// 1.6.68 …` quedó en la misma línea antes de `$base = …`, que quedó comentado: el manifiesto salía con `start_url`, `scope` e `id` en `null` y Chrome no permite instalar así. Mismo error en `servidor/rcc-offline.js` (`licencia()`): el comentario anuló `localStorage.setItem("rcc_lic", …)` y `notify()` (la licencia no se guardaba en el equipo).

**Hecho:** ambos comentarios pasados a `/* … */`; revisión con script de todas las líneas con comentarios de las versiones 1.6.64–1.6.72: no hay más casos. Nueva prueba `pruebas/v1673_instalable.js` (manifiesto completo, íconos 192/512 PNG del tamaño declarado, ícono y modo app de iPhone, service worker con `fetch`): 15/15.

**Nota:** el navegador integrado de pruebas no permite service workers (ni uno mínimo); en Chrome/Edge/Safari reales con https sí. **Lección:** no agregar comentarios `//` en medio de una línea de código.

## 1.6.72 · 9 de noviembre de 2026 (Claude) — plantilla «Logística moderna», avance en el Dashboard, proxies de confianza (auditoría §3)

**Pedidos:** plantillas de estilo inspiradas en la interfaz de logística que envió el dueño (sin dañar ni quitar lo que existe); mejoras al Dashboard; «todo debe quedar compacto, no abusar de espacios ni tamaños»; auditoría punto 3.

**Hecho:**
- `app/rastreo.html`: `tplSel()` (localStorage `rcc_tpl`), selector en el modal «Vista del menú» (Clásica / Logística moderna); `body.tpl-mod` cambia solo fondo, superficie, líneas, acento y sombras (mismos tamaños y espacios); la Clásica queda igual.
- Dashboard: `dashAvance()` tabla compacta (filas de 6 px de relleno) con barra de avance por servicio en ruta; filas con `data-sel` abren el servicio (el manejador de clics ahora atiende `tr[data-sel]`).
- Compacto: tarjetas grandes de GPS con relleno 12/14 px; vista media de servicios con relleno 8/10 px.
- Auditoría §3 (`servidor/lib/seguridad.php`): `ip_en_rangos`, `proxies_confianza`, `proxy_confiable`, `ip_cliente` (X-Forwarded-For de derecha a izquierda, CF-Connecting-IP solo desde Cloudflare), `host_peticion`, `es_https` solo cree X-Forwarded-Proto de un proxy de confianza; `url_base`, `wa_host`, `wa_origen_ok`, `auth.php` (cookie segura), `correo.php` (remitente de respaldo) y `apiext.php` (OpenAPI usa `url_base()`). Licencias: `lic_host`, `lic_https`, `lpk_host`, `lpk_origen_ok`, `lic_url_base`. Documentado en `docs/HARDENING.md`.
- Pruebas: `pruebas/v1672_proxies.sh` 9/9; `api_externa.js` 33/33; `v1665_bitacora.js` 18/18.

**Pendiente (auditoría):** 4) conflictos de sincronización; 5) dependencias; 6) alertas de monitoreo y purga/índices del historial GPS; 7) pruebas antiguas restantes + IDOR/concurrencia. De escala: primera sincronización con un año de datos (≈117 MB).

## 1.6.71 · 9 de noviembre de 2026 (Claude) — vista media distinta, vistas en GPS, fecha/hora en monitoreo, tamaño de botones

**Pedido:** la vista del medio casi igual a la lista (En Ruta y Entregados); botones de vista en GPS; en Monitoreo en Vivo (lista) fecha y hora no alineadas; los botones del detalle no deben agrandarse.

**Hecho (`app/rastreo.html`):**
- `srowComp` (vista media) ahora es una tarjeta mediana de 4 líneas: color + guía + placa + estado; cliente + «Misma ruta»; ruta con nombres completos; 📍 última ubicación, hace cuánto y atraso. Medido en PC: tarjetas 205 px, media 103 px, lista 50 px (antes media 53 px y lista 50 px). Entregados usa las mismas filas (187 / 103 / 50).
- GPS: `vistaToggle()` en la lista de equipos (`.gpslist.gv-*`): 115 / 68 / 37 px.
- Monitoreo en Vivo, vista lista: fecha arriba y hora debajo (`.mapa-l .srow.lst .l-t`).
- Detalle: se quitó el estiramiento de 1.6.70 (los botones toman su ancho normal); en el celular, 2 por fila.

## 1.6.70 · 9 de noviembre de 2026 (Claude) — API revisada, prueba de carga, respaldo por partes, capacidad, identificación de servicios y detalle

**Pedidos:** ¿la API externa está bien y funcional, qué mejorarle?; prueba de almacenamiento y consultas con 3000 servicios (mes/año) y mostrar en «Servicios y recursos» si cumple y qué servidor se necesita; identificar el servicio al reportar (atrasados y normal); diferenciar servicios con la misma ruta; en el detalle, «Ubicación actual» encima de los botones y orden de botones.

**API externa:** `pruebas/api_externa.js` portada al ingreso sin clave (era una de las suites antiguas): **33/33** en servidor limpio. Nuevo `GET ?r=v1&p=resumen` (en ruta, detenidos, con novedad, programados, entregados hoy y 7 días) en `lib/apiext.php`, OpenAPI y `docs/API.md`.

**Prueba de carga** (`pruebas/carga_generar.php` y `pruebas/carga_medir.js`, solo en servidor de pruebas; SQLite local):
| Volumen | Base | Sincronización inicial (admin) | API lista | Bot | Lectura de servicios |
|---|---|---|---|---|---|
| 3.000 servicios + 30.000 reportes (1 mes) | 16 MB | 33.003 docs, 9,7 MB | 16 ms | 10 ms | — |
| 36.000 servicios + 360.000 reportes (1 año) | 193 MB | 396.003 docs, 117 MB; entrar en un equipo nuevo tardó 35 s en local | 206 ms | 114 ms | 109 ms |

**Problema encontrado y corregido:** con un año de datos el **respaldo automático agotaba los 256 MB de PHP** (`lib/respaldo.php` armaba todo en memoria) y cortaba la sincronización. Ahora `respaldo_gz_por_partes()` escribe fila por fila a un .gz temporal (MySQL sin búfer); mismo formato (verificado idéntico); con un año: 0,6 s y 19 MB.

**Pendiente de escala:** la primera sincronización de un equipo nuevo de administrador/operador baja todos los documentos (con un año ≈ 117 MB). Propuesta: no enviar en la sincronización inicial los reportes de servicios entregados hace más de 60 días (se consultan al abrirlos). Queda para una próxima versión.

**Capacidad** (`uso_servidor` devuelve `vol`; `volHtml` en «Servidor y recursos»): servicios 30 días / año, lectura en ms, memory_limit, RAM, núcleos y MB de la primera sincronización con semáforo, y servidor recomendado por volumen (hasta 1.000/3.000/10.000/más servicios al mes).

**Identificación:** `srvColor`, `srvDot`, `gemelos`, `gemBadge`, `idCard` (ficha del formulario de reporte); punto de color y «Misma ruta ×N» en En Ruta (tarjetas y lista), detalle y «Requieren atención» (con placa y chofer).

**Detalle:** «Ubicación actual» pasa encima de los botones; `.dact1` (Ingresar reporte, Registrar entrega, Ver en el mapa, Aviso de vía) y `.dact2` (Editar, Duplicar, Informe PDF, Cumplido).

## 1.6.69 · 9 de noviembre de 2026 (Claude) — bot con formato y botones en el mensaje

**Pedido:** «el chat bot de consultas puede tener un mejor formato? … los botones del bot incluirlos en el mensaje».

**Hecho (`servidor/lib/bot.php`, `telegram.php`, `api/index.php`):**
- Respuestas con formato (`*negrita*`, `_cursiva_`), separador, íconos por dato y por estado (`bot_ico`), filas de lista con 2 líneas (`bot_linea`); el detalle incluye la novedad.
- Telegram: `parse_mode=HTML` (`bot_tg_html` escapa y convierte) y `inline_keyboard` (`bot_tg_botones`): hasta 6 guías de la respuesta + 6 opciones. `tg_registrar_update` atiende `callback_query` (responde `answerCallbackQuery` y contesta como si se hubiera escrito). `getUpdates` y `setWebhook` piden `callback_query`. **Hay que volver a guardar el bot de Telegram** (Integraciones) para que el webhook acepte los botones.
- WhatsApp: `bot_wa_cuerpo`: menú como lista interactiva (5 opciones); respuestas ≤ 1000 caracteres con hasta 3 botones (2 guías o En ruta/Entregados + Menú); las más largas, texto. El webhook usa el `id` del botón.
- Probado desde la línea de comandos (menú, En ruta, detalle de guía, botones de Telegram y WhatsApp). Falta probar con cuentas reales.

## 1.6.68 · 9 de noviembre de 2026 (Claude) — «Ver en el mapa», tarjetas y lista en celular, usuarios, minutas, nombre de la app

**Pedidos:** botón «Ver en el mapa» en servicios en ruta con GPS del chofer y del custodio (o el último reporte), ruta y avance; custodios/choferes con hueco entre el nombre y los datos; lista del celular con botones a la derecha; clientes con Teléfono / Correo en 2 columnas; panel de usuarios desalineado y «Visitante» → «Destinatario»; filtro de minutas; botón de compactar; nombre y logo de la app instalada desde el panel de licencias.

**Hecho:**
- `app/rastreo.html`: botón `data-vmapa` en `.dact` del detalle (servicio no entregado, sala de control) → Monitoreo en Vivo ampliado con el servicio. `gpsPanel()` en el panel izquierdo: avance (`mprogHtml`), GPS del servicio (`gpsDelServicio`: custodio, chofer o placa) con «hace N min» y velocidad, aviso si la señal tiene más de 30 min, y «Último reporte»; cada uno centra el mapa (`data-gfoco`). `pintarMapa` dibuja un marcador por GPS (🛡 custodio, 📡 equipo).
- Tarjetas: el salto de línea después del nombre dejaba un renglón vacío; ahora nombre, documento y GPS van juntos y centrados con la foto. Las reglas de 1.6.65 se limitan a tarjetas con foto (`tr:has(.pcell)`), por eso las tarjetas de usuarios ya no se corren.
- Clientes: la celda de contacto lleva `.cv` con etiqueta (`.cvl`): en tarjetas/cuadrícula se ve «Teléfono | Correo» en 2 columnas; en la tabla de PC igual que antes.
- Celular, vista de lista: botones a la derecha (2 columnas en la fila, botones de 28 px).
- Nuevo usuario: opción «Destinatario» (rol `visitante` internamente).
- Minutas: `minOp`/`minTipo`/«Quitar filtros» vuelven a la página 1; el contador muestra turnos; con filtro de tipo se ve solo esa columna.
- Compactar base de datos: probado por la API (responde bien y usa `auditoria_purgar` con ancla).
- Nombre de la app: `licencias/index.php` (Marca → «Nombre de la app instalada», `app_nombre`, máx. 30), `licencias/api.php` lo envía, el manifiesto (`servidor/api/index.php`) lo usa (si no, el nombre del sistema) y `rcc-offline.js` lo pone en `apple-mobile-web-app-title` para iPhone. El ícono ya existía («Ícono de la app en el celular»).

**Problemas:** durante la prueba el mapa caía al esquema sin internet: fue una variable `L` creada por el propio script de prueba en la consola del navegador, no un error del sistema.

**Pendiente (pedidos de esta tanda):** bot con mejor formato y botones en el mensaje; revisar la API para clientes externos; prueba de carga con 3000 servicios y recomendaciones de servidor en «Servicios y recursos»; plantillas de estilo del Dashboard. Auditoría puntos 3 a 7.

## 1.6.67 · 9 de noviembre de 2026 (Claude) — auditoría punto 2: panel de licencias sin clave y sesiones; prueba de la imagen del mapa del correo

**Pedidos:** probar la imagen del mapa de los correos y seguir con la auditoría (punto 2).

**Hecho:**
- Imagen del mapa (`app/rastreo.html`, `rutaPng`): probada con Caracas → Valencia y con una ruta corta (Caracas → Los Teques): ruta real por carretera y zoom ajustado. Arreglos: si origen y destino tienen la misma sigla (CCS / CCS) se escriben los nombres de las ciudades; la imagen sale en JPEG (~185 KB en vez de ~1,2 MB en PNG; `pngDe` acepta el tipo).
- `licencias/index.php` — primer uso sin clave: paso 1 usuario + captcha; paso 2 QR de la app de códigos y código de 6 dígitos (vence en 15 min, máx. 8 intentos). Se crea `admin` con `hash` vacío, `2fa` = app y 8 códigos de respaldo (se muestran una vez en Seguridad).
- Sin clave no se puede quitar el último método de verificación (`dos_quitar`, `dos_quitar_m`). «Mi clave» permite crear una clave sin pedir la actual si la cuenta no tiene (solo dentro de 30 min del ingreso).
- Sesiones: `lic_sesion_nueva()` (en `lib.php`, llamada desde `lic_ingreso_fin` y al crear el superusuario) registra cada sesión en `sesiones` (inicio, última actividad, IP, navegador); se guardan máx. 20 y se olvidan a los 30 días sin uso. En cada solicitud se valida: si la sesión fue cerrada, el equipo sale con «Su sesión se cerró desde otro equipo». Sesiones abiertas antes de actualizar se registran solas. «Salir» borra su registro.
- Seguridad: tarjeta «Sesiones y dispositivos» (`lic_sesiones_html`, `lic_equipo`) con «Cerrar» por equipo y «Cerrar todas las demás sesiones» (`ses_cerrar`, `ses_otras`), registradas en Actividad.
- El aviso de sesión cerrada (por inactividad o desde otro equipo) ahora se ve en la pantalla de ingreso (antes solo después de entrar).
- `licencias/seguridad.php`: interruptor `datos/sin_captcha.txt` (igual que el sistema) para emergencias y pruebas.
- Prueba: `pruebas/v1667_licencias.sh` (11 pasos, todos bien).

**Pendiente (auditoría):** 3) proxies de confianza y `HTTP_HOST` (en licencias `lpk_host` usa `HTTP_X_FORWARDED_HOST`); 4) conflictos de sincronización; 5) dependencias; 6) alertas de monitoreo y purga/índices del historial GPS; 7) pruebas antiguas + IDOR/concurrencia.

## 1.6.66 · 9 de noviembre de 2026 (Claude) — reporte atrasado, fecha/hora de reportes, código en cada ingreso de custodios, celular, aviso de turno, mapa del correo

**Pedidos:** conteo de reporte atrasado que se reinicie con cada reporte; fecha y hora al crear y editar reportes; mapa del Dashboard a la altura de «Requieren atención»; vista de lista en el celular (Clientes, Choferes, Custodios, Camiones); custodios/choferes entraban sin confirmar el código; botones uno encima del otro en sus paneles en el celular; entregados compactos; «Registrar entrega» verde; aviso de inicio y cierre de turno con minuta para el operador; imagen del mapa del correo con la ruta real y zoom.

**Hecho (`app/rastreo.html` salvo indicación):**
- `proxRep` usa `baseRep()`: último envío (`ultimoEnvio`), inicio de ruta o reporte del custodio pendiente (`ultPend`); servicios viejos sin `ultimoEnvio` usan `actualizado`. «Sin reportar hace N min» cuenta desde el último reporte.
- `saveUbi`: campo «Fecha y hora del reporte» (`fhCampo`, `isoAInput`/`inputAIso` en la zona horaria de la empresa). Si se cambia, `rep.t` es esa hora y `rep.cargado` guarda cuándo y quién lo cargó («Cargado después» en la lista). Un reporte con hora anterior al último no cambia la ubicación actual del servicio. No se aceptan horas futuras. `aprobar` y pánico guardan `ultimoEnvio` / `ultimoRep`.
- `repEditForm` / `saveRepEdit`: se puede cambiar el día y la hora; la hora anterior queda en `ediciones[].antes.t`.
- `mapUrl`: acepta coordenadas guardadas como lista (con datos así el detalle del servicio fallaba con «a.trim is not a function»).
- Dashboard: `.dmap .dmbox` flexible; el mapa llena la tarjeta.
- CSS del celular: lista de Clientes/Choferes/Custodios/Camiones (foto + nombre + documento, contacto debajo, botones pequeños); `body.esc-ui` apila los botones de los paneles de custodio y chofer; entregados del custodio en filas de ~80 px (antes ~230); `.btn.okb` verde para «Registrar entrega».
- `servidor/api/index.php` (`login_escolta`): ya no se confía en el equipo; el código se pide en cada ingreso. `servidor/rcc-offline.js`: texto «Por seguridad se pide en cada ingreso».
- Aviso de turno: `turnoAvisoTipo` / `turnoAvisoRevisar` / `turnoAvisoHtml` con el `horario` del perfil del operador (también turnos nocturnos): desde 30 min antes de la entrada si no ha marcado entrada, y desde 10 min antes de la salida (hasta 4 h después) si sigue en turno. «Recordar en 15 min» o abre la minuta. Revisa al entrar y cada 15 s.
- `rutaPng`: pide la ruta real (`osrmP`, espera máx. 8 s), la dibuja continua (punteada solo si no hay ruta) y el encuadre usa toda la ruta con zoom hasta 16, imagen 840×420.
- Traducciones nuevas en `i18n_auto.json` e `i18n_extra.py`.

**Probado en el navegador:** reporte con hora actual (sale de atrasados), reporte con hora anterior (no cambia la ubicación actual), edición de hora, código en cada ingreso del custodio, botones apilados, entregados compactos, botón verde, avisos de inicio y cierre de turno, lista en el celular, mapa del Dashboard.
**Sin probar:** la imagen nueva del mapa en un correo real (se empaquetó a pedido antes de probarla).

**Pendiente:** probar la imagen del correo; auditoría puntos 2 a 7.

## 1.6.65 · 9 de noviembre de 2026 (Claude) — bitácora a prueba de alteraciones (auditoría punto 1), tarjetas alineadas, capas en el mapa del Dashboard

**Pedidos:**
- Auditoría §6.3: bitácora con rol, valor antes/después y protección contra alteraciones.
- «los nombres no se ven alineados con la foto de perfil, el celular a veces se pega» (tarjetas en tablet/PC).
- «los ajustes de los mapas no se ven en el dashboard, colocar botones de rutas y puntos de interés».

**Hecho:**
- `servidor/lib/db.php`: columnas `rol`, `antes`, `despues`, `hash` en `auditoria` (esquema 7). `auditar()` guarda el rol y el antes/después y sella cada registro con SHA-256 del sello anterior + todos los campos; la inserción va en transacción (`BEGIN IMMEDIATE` en SQLite, `FOR UPDATE` en MySQL). `auditoria_sellar_previos()` sella los registros viejos al actualizar; `auditoria_verificar()` detecta registros modificados, borrados o insertados sin sello; `auditoria_purgar()` guarda el ancla `aud_ancla` antes de borrar.
- `servidor/lib/docs.php`: `doc_auditar_cambio()` en `doc_put` para config, perfiles, catálogo, directorio y borrado de servicios. `doc_aud_diff()` compara campo por campo y en las listas empareja por id y solo registra el elemento que cambió, con su nombre («clientes › Empresa A › tel»). Claves, tokens, PIN, etc. salen como •••; fotos como [imagen]. Cambio de rol o empresas = aviso.
- `servidor/api/extra.php`: `auditoria` devuelve rol/antes/después; nuevo `auditoria_verificar` (solo admin; si está rota registra `bitacora_alterada` crítico → Telegram y correo a los administradores). `cron.php`: verificación diaria. `limpieza.php` e `index.php` usan `auditoria_purgar`.
- `app/rastreo.html`: botón «🔒 Verificar integridad», resultado, rol de cada registro y «campo: antes → después».
- Tarjetas (≥701 px): el nombre ocupa la línea de la foto (alto 32 px, centrado con la foto) y la 3.ª celda (teléfono / correo) baja a su propia línea con cada dato en una línea.
- Dashboard: el mapa en vivo lleva `capasHtml()` (Puntos de interés, Rutas); con «Rutas» se dibuja origen → posición → destino punteado.
- Traducciones: «(nuevo)», «(borrado)», «(existía)».
- Prueba: `pruebas/v1665_bitacora.js` (18/18). `preparar_servidor_local.sh` crea `sin_captcha.txt` en el servidor de pruebas.

**Problemas encontrados:**
- El antes/después salía vacío porque los datos del app llegan como objetos: se convierten a arreglo antes de comparar.
- En el catálogo (un solo documento con listas) salía «{…}» en vez del dato: ahora se compara dentro de las listas.

**Pendiente (auditoría, en orden):** 2) panel de licencias: primer registro sin clave y gestión de sesiones/dispositivos; 3) proxies de confianza y `HTTP_HOST`; 4) conflictos de sincronización; 5) dependencias; 6) alertas de monitoreo y purga/índices del historial GPS; 7) pruebas antiguas + IDOR/concurrencia.

## 1.6.64 · 9 de noviembre de 2026 (Claude) — servicio con buscadores y 2.º custodio, ruta real en el mapa, captcha, vistas en celular, PDF

**Pedidos:**
- Nuevo servicio: solo buscador y tarjeta del seleccionado para chofer, custodio y camión;
- segundo custodio;
- buscadores para cliente, rutas guardadas, origen y destino;
- en el ingreso salía otro captcha antes del código;
- el mapa marca una línea recta (se quiere la ruta real, el origen, el destino y dónde va);
- celular: Custodios, Choferes, Clientes y Camiones desordenados; 3 vistas grande / mediana / pequeña;
- botones de vista bien en todos los dispositivos;
- pedidos anteriores: PDF del manual.

**Hecho (`app/rastreo.html`):**

*Formulario de servicio*
- `selCard`, `camBloque`, `conBloque` y `escBloque(r,inp,n)`: tarjeta con «Cambiar» (`data-pkclr`).
- «No está en la lista» (`data-srvman`) abre los campos manuales; «Buscar en la lista» vuelve al buscador.
- `cliPick` (`s_cli`, con «+ Nuevo cliente…»), `ciuPick` (`s_origen` / `s_destino`, con «Otra ciudad…») y `rutaPick` con `pkHtml("s_rut")`.

*Segundo custodio*
- `esc2Id` y `e2_*` en el formulario; `escolta2{…}` en `saveSrv` y al editar.
- `datosBox` muestra «Custodio 2».
- `misServicios` y `docs.php` (`servicios_de_escolta`, `puede_leer`) incluyen `escolta2.escId`: el 2.º custodio ve el servicio en su panel.

*Mapa*
- `pintarMapa` con servicio elegido: `osrmRuta([origen, paradas, destino])` dibuja la ruta real; si OSRM no responde, línea punteada.
- Causa de la línea recta: la CSP (`.htaccess`, `HARDENING.md`) no permitía `router.project-osrm.org`; ahora está en `connect-src`.

*Captcha*
- `rcc-offline.js` no dibuja ni pide captcha mientras verifica (`!busy`); solo reaparece si hubo error.

*Celular (≤700px)*
- Bloque `html body section.uvc.uv-cards` / `uv-grid` / `uv-list`:
  - tarjetas: grandes, 1 por fila, datos con etiqueta en 2 columnas;
  - cuadrícula: mediana, 2 por fila, botones de 28px;
  - lista: 1 línea, botones a la derecha.
- Se quitó la etiqueta encimada sobre el teléfono.

*PDF*
- `herramientas/gen_pdf_manual.py` (Markdown → HTML → Chrome sin ventana) genera:
  - `Manual-Custodiapp.pdf` (37 págs.);
  - `Custodiapp-Manual-de-instalacion.pdf` (14 págs., secciones 1–7 y 21, más RESPALDOS y BOT).
- **Ojo:** el manual de instalación anterior tenía capturas de pantalla; el nuevo es solo texto.

**Probado en navegador:**
- servicio G-777 registrado con buscadores y guardado con `escolta2` (María Ruiz);
- ruta real CCS→VLN (64 puntos, no punteada) con el camión encima;
- captcha: «Verificando… sin captcha»;
- celular: 12 combinaciones vista × catálogo sin desborde ni celdas fuera.

## 1.6.63 · 9 de noviembre de 2026 (Claude) — revisión de paneles, buzón de errores, avisos de seguridad, bot ampliado

**Pedidos:**
- seguir revisando paneles;
- «en Telegram deberían llegar las notificaciones de seguridad, el menú del bot puede tener más cosas»;
- «los botones del dashboard no tienen el mismo tamaño»;
- «en lista de itinerario no salen las fechas»;
- «buzón de errores donde admins y operadores reportan fallas al desarrollador».

**Revisión de paneles** (servidor local, captcha apagado solo ahí con `datos/sin_captcha.txt`):
- Visitante: solo «Buscar servicio» y solo ve sus empresas (ABC110 de Empresa A no aparece; sí la de Empresa B). Sin errores.
- Custodio: ve su servicio y los botones Enviar reporte, Registrar entrega, Pánico y Ver historial. El envío de reporte funciona.
- Chofer: «Chofer · Doc.», su servicio y los mismos botones. Sin errores.
- Lo que parecían fallas eran datos de prueba mal armados (`escolta.escId` / `conductor.conId`, `chofer:true`); la app los envía bien.

**Hecho:**
- `avisos.php`:
  - `av_admins()` reúne a todos los administradores activos;
  - `aviso_ataque` avisa a todos;
  - `aviso_critico` se llama desde `auditar()` cuando el nivel es «crítico»: Telegram y correo, máximo 1 cada 10 min por tipo, se apaga con `seguridad.avisoCritico=false`;
  - críticos nuevos: `respaldo_restaurado`, `fotos_borradas` y `actualizacion_fallida`.
- `bot.php`: opciones 3, 4 y 5, y teclado de Telegram de 2 filas.
- Dashboard: `.dper .btn.sm` con 40px (44px en móvil).
- Itinerario `.flist`: `.fd` visible (en móvil, debajo de la hora).
- Buzón:
  - `fallaHtml` / `enviarFalla` con el modal `falla`, en el menú «Soporte» para operador y administrador;
  - `window.__rccErrs` guarda los últimos errores de JavaScript;
  - se envía por `claude.contacto` → `licencias/contacto.php` (Mensajes).

**Probado:**
- Dashboard: 5 botones de 40px en la misma línea.
- Itinerario lista: muestra las fechas.
- Bot: 3, 4 y 5 por CLI.
- `aviso_critico`: registrado y antirrepetición; el envío real de correo falla en local, como se espera.
- Buzón de punta a punta: el reporte llega al panel de licencias local con licencia, pantalla, pasos y datos técnicos.

## 1.6.62 · 9 de noviembre de 2026 (Claude) — captcha siempre en el ingreso; selector de color en licencias; revisión del panel de operador

**Pedido:**
- «el formulario de ingreso debía llevar captcha v2»: antes solo aparecía con claves de Google configuradas;
- «la selección de colores en el panel de licencias no me gusta»;
- revisar errores en todos los paneles.

**Hecho:**

*Captcha propio (`lib/seguridad.php`)*
- Funciones: `captcha_propio_activo`, `captcha_propio_nuevo` y `captcha_propio_verificar`.
- Código de 5 caracteres en una imagen GD de 150×48 con ruido; si no hay GD, se usa texto.
- Se guarda solo el hash en `ajustes 'capi:<exp>:<id>'`.
- Dura 10 min, es de un solo uso y se purga al crear uno nuevo.
- `exigir_recaptcha` lo usa cuando no hay reCAPTCHA.
- Nueva ruta `r=captcha_img` (limitada) y `estado.captcha_propio`.
- `rcc-offline.js` (`pintarCasilla` / `captcha`): imagen, campo, «↻ Otro código» y token `propio:<id>:<texto>`. También aparece en el ingreso de custodio si no viene del paso unificado.

*Colores (`licencias/lib.php`, `lic_color_js`)*
- Cada `input[type=color]` lleva 12 muestras (acentos o tonos de encabezado), «Otro color» (selector nativo oculto), código y vista previa del encabezado y del botón.
- En Personalización no se duplica la vista previa.

*Revisión del panel de operador*
- 14 pantallas sin errores de JavaScript ni respuestas fallidas del servidor.

**Probado:**
- captcha en navegador: aparece, un código erróneo da error y trae imagen nueva;
- por API: código correcto → 200; reusado → rechazado; sin captcha → rechazado;
- selector de color en el asistente: 26 muestras, vista previa y el clic cambia el valor.

**Pendiente:** paneles de visitante, custodio y chofer.

## 1.6.61 · 9 de noviembre de 2026 (Claude) — fuera ingreso antiguo y «Cambiar clave»; visitante = destinatario; planes con funciones nuevas

**Pedidos:**
- «Sí, bórralos» (pantalla de ingreso antigua y «Cambiar clave»);
- planes del panel de licencias con las funciones nuevas;
- «los visitantes eran los destinatarios, el mismo formulario»;
- revisar errores en todos los paneles.

**Hecho:**

*Código eliminado (`app/rastreo.html`)*
- Funciones: `vLogin` / `doLogin` (clave y PIN), `vRegistro` / `operLogin` / `f_ced`, `claveForm` / `saveClave`, `claveUsrForm` / `saveClaveUsr`, `claveFields`.
- Manejadores `openClave`, `cuser` y `rtab`; modales `clave` y `cu`.
- `rcc-offline.js`: `cambiarClave`, que llamaba a la ruta `clave` inexistente.
- `vLogin` / `vRegistro` quedan como un aviso «Abra el sistema instalado…» (solo si se abre sin `rcc-offline`).
- Respaldo del archivo anterior en el scratchpad (`rastreo_antes_1661.html`).

*Visitante = destinatario*
- `visEditDest()`: `data-uedit` de un visitante abre `st.modal="dest"`.
- Si existe el destinatario, se edita ese; si es un visitante antiguo sin destinatario, se prellena para registrarlo.

*Planes*
- `FUNCIONES` suma `visitantes`, `bot` y `api_externa`, y se agregan a los grupos.
- `PLANES`: Básico + excel; Profesional + visitantes y bot; Empresarial + visitantes, bot y api_externa.
- Servidor:
  - `r=v1` exige `api_externa` (402);
  - `usuario_crear` de visitante exige `visitantes`;
  - `bot_config` exige `bot`;
  - `bot_wa_webhook` y `bot_tg_mensaje` revisan `bot_licencia()`.
- App:
  - `INTEG_LIC` con bot y api;
  - `xlsBtn` según `lic("excel")`;
  - el usuario de visitante y «+ Nuevo visitante» según `lic("visitantes")`.
- Una función sin marcar en la licencia cuenta como permitida (`lic_estado` y `lic()`): los clientes actuales no pierden nada.

**Pruebas automáticas** (servidor limpio cada una):
- v1637 19/19, v1638 11/11 (requiere `telegram_token` en la configuración, como dice el archivo), v1639 11/11, v1640 12/12, v1650 11/11.
- Las 6 suites antiguas (`dos_pasos`, `seguridad`, `usuario_editar`, `sync_conflictos`, `api_externa`, `contacto`) son de cuando había clave (`login` con `clave`, rutas `/tmp/claude-0/…`). No corren y hay que portarlas al ingreso con código (pendiente, va con la auditoría §14).

**Probado en navegador:**
- ingreso con código, Dashboard, Usuarios, Choferes, Integraciones y En Ruta sin errores en la consola;
- «Editar» del visitante pgomez abre «Editar destinatario».

## 1.6.60 · 9 de noviembre de 2026 (Claude) — bot: estado al día; Excel con campos nuevos; correo del desarrollador

**Pedido:** «el bot me pide primero configurar… ya tengo configurado el bot de Telegram». Además: correo del desarrollador en el asistente (aprobado por el dueño: «Sí, ponlo») y pendiente «Excel sin los campos nuevos».

**Causa del bot:**
- `st.botD` se cargaba una sola vez: si la pantalla se abrió antes de poner el token, quedaba el estado viejo.
- El servidor sí respondía `tg_listo:true` (verificado con token de prueba).

**Hecho:**

*Bot*
- `data-integ==='bot'` borra `st.botD` al abrir.
- Botón `#botRefresh` «Volver a revisar».
- Si `getMe` falla se muestra «Bot de Telegram configurado.» en lugar de «@».
- `bot_config` devuelve `wa_motivo` (falta ID o token / apagada / plan).

*Excel*
- Custodios: correo, Telegram, armado (Sí/No), vehículo, modelo, vencimientos de licencia, SOAT, tecnomecánica y porte de arma.
- Choferes: correo, Telegram, licencia y vencimientos de licencia y certificado médico.
- Camiones: vencimientos de SOAT y tecnomecánica.
- Fechas en dd/mm/aaaa.

*Licencias*
- `licencias/desarrollador.json` lleva el correo erickbaezpf@gmail.com.

**Probado:**
- pantalla del bot con token puesto: «Bot de Telegram configurado.» y motivo de WhatsApp;
- exportación del Excel de custodios sin errores en la consola.

## 1.6.59 · 9 de noviembre de 2026 (Claude) — vistas en celular, botones de vista alineados, asistente de licencias prellenado

**Pedidos:**
- Itinerario en móvil: la vista lista igual a la compacta;
- Entregados en lista no compacta en móvil;
- modos de vista mal en cada dispositivo;
- botones de vista no alineados;
- asistente del panel de licencias con datos del desarrollador ya escritos.

**Hecho:**

*Itinerario (≤640px)*
- `.fids.fcomp` reescrito sin `display:contents`: la regla vieja dejaba la ruta en 2 px de ancho y el texto vertical.
- Compacta: 2 líneas y botones apilados a la derecha.
- `.fids.flist`: 1 línea (hora | ruta · cliente · guía | estado | botón).

*Entregados en lista*
- `.entlx` en ≤760: grid de 2 líneas, sin etiquetas.
- Se ocultan información, custodio y precintos (siguen en el Excel).

*Botones de vista*
- 44px junto a Filtros, Ordenar y Programar, y en móvil; 40px en las barras de catálogos.
- Se quitó el margen inferior de `.uvsel`, que lo desalineaba 5px.
- Medido en 375, 768 y 1366: misma altura y misma línea en todas las pantallas.

*Auditoría automática de vistas*
- 25 combinaciones vista/modo en móvil: sin desborde y sin texto aplastado.

*Licencias*
- `lic_desarrollador_def()`: valores fijos más `licencias/desarrollador.json`.
- `lic_leer` los aplica a `proveedor` mientras falte `setup_hecho` (no pisa lo guardado).
- El paso «Super administrador» también se prellena.
- Probado: «Empresa desarrolladora» y «Super administrador» muestran Erick Baez, Custodiapp y el lema.

**Pendiente:** completar correo, teléfono, WhatsApp y Telegram en `licencias/desarrollador.json` (no se pusieron sin confirmación del dueño).

## 1.6.58 · 9 de noviembre de 2026 (Claude) — formato de listas, GPS ampliado con detalle, destinatario = visitante

**Pedidos:**
- vista lista desalineada y apretada; ver más servicios;
- Clientes, Choferes y Custodios desordenados, sin margen, número y correo pegados;
- GPS ampliado: al tocar un equipo, ver trazabilidad, reproducción y PDF, con periodo en calendario compacto o por servicio;
- al agregar un destinatario pedir usuario (es un visitante nuevo).

**Hecho (`app/rastreo.html`):**

*Vista lista*
- `.srow.lst` en contenedor ≤760: columnas `76px 1fr auto` (guía, cliente, estado / fecha, ruta) con elipsis y separación de 4px.

*Clientes, Choferes, Custodios y Camiones*
- `section.uv-list .tusr` vuelve a ser `table`, con `thead` visible y `vertical-align:middle`; en móvil, bloques.
- Tarjetas `.uvc`:
  - margen 14/16;
  - etiqueta `attr(data-l)` en los datos intermedios;
  - los `br` de la 3.ª celda visibles (teléfono / correo).
- `vClientes`: teléfono y correo con `filter(Boolean)` (ya no queda una línea vacía).

*GPS*
- `gpsRango` / `gpsPerTxt` / `gpsPerHtml`: botones `data-gper` y `input#gp_dia`.
- `gpsCargarRuta` usa el periodo (con `hasta`).
- El PDF usa el mismo periodo (se quitó su selector propio).
- Ampliado con equipo elegido: `.gpsbox.big.cside.cdet` en 3 columnas con `<aside class="gdet">`; en ≤1000 y ≤700 se reacomoda.
- El botón «Cerrar» se movió para no tapar «Ver todos».

*Destinatarios*
- `destVisHtml` sin casilla: «Usuario de acceso al panel de visitantes», obligatorio si es nuevo.
- `addDest` crea el visitante (valida usuario, duplicado, clientes, celular y Telegram, que el servidor exige en `contacto_invalido`).
- Alta rápida en el cliente (`cl2_nusr`): `cliDestGuardar` crea el visitante con `empresas:[cliente]`.

**Probado en navegador:**
- Clientes lista, Choferes tarjetas, En Ruta lista;
- GPS ampliado: 3 columnas, «Hoy» redibuja «Trayecto de hoy», reproducir e historial presentes;
- destinatario nuevo con usuario: toast «Acceso de visitante creado: pgomez»; sin usuario: no guarda.

**Pendiente de la auditoría:** igual que en 1.6.57.

## 1.6.57 · 9 de noviembre de 2026 (Claude) — bot de consultas WhatsApp y Telegram

**Pedido:** «chat bot de WhatsApp y de Telegram para cuando los visitantes quieran información… que el cliente lo pueda configurar… que sea gratuito».

**Hecho:**
- `lib/bot.php`:
  - identifica a la persona por los últimos 10 dígitos del teléfono o por el usuario de Telegram;
  - busca en perfiles de visitante activos y, opcionalmente, en `config/general.destinatarios[].clientes`;
  - responde menú, en ruta, entregados 24 h y búsqueda por guía o placa, filtrando por sus empresas (`emp_norm`).
- `telegram.php`: `tg_registrar_update` delega en `bot_tg_mensaje` (teclado 1 / 2 / menu, o «Compartir mi número»).
- Lectura de Telegram sin webhook en `sync` (cada 20 s, en `shutdown`) y en `cron.php`.
- `bot_config` permite activar el webhook (`setWebhook` con `secret_token`).
- WhatsApp:
  - `r=wa_webhook` hace la verificación GET (`hub.verify_token`) y el POST con firma HMAC (`wa_app_secreto`);
  - responde 200 antes de procesar y envía texto libre (`type:text`).
- Pantalla: Integraciones → «Bot de consultas».
- `RCC_SECRETOS` suma `wa_app_secreto` y `telegram_secreto`.
- Documentación: `docs/BOT.md`.

**Probado (servidor local):**
- respuestas: menú, 1, 2, guía, guía sin guion, placa, guía de otra empresa (no la muestra), número no registrado y Telegram por usuario;
- webhook: verificación buena (devuelve el challenge), verificación mala 403, sin firma 403, con firma 200;
- secreto cifrado en `config.local.php`;
- pantalla en el navegador.

**No probado:** envío real a Meta o Telegram (sin credenciales reales).

**Pendiente (pedido nuevo):**
- vista lista de En Ruta y Entregados más angosta y alineada;
- Clientes, Choferes y Custodios: mejorar formato (correo y número pegados), quedar solo con la vista lista o arreglar las otras.

**Pendiente de la auditoría:**
- bitácora con cadena de integridad;
- panel de licencias: registro sin clave y gestión de sesiones;
- lista de proxies confiables y `HTTP_HOST`;
- conflictos de sincronización;
- dependencias;
- monitoreo y purga de GPS;
- más pruebas.

## 1.6.56 · 9 de noviembre de 2026 (Claude) — pliego: instalación prellenada, fotos simples, íconos de la app, panel de licencias

**Hecho:**

*Instalación prellenada*
- `licencias/api.php` con `datos=1` agrega `cliente {nombre, contacto, correo, telefono}` dentro del cuerpo firmado.
- `instalar.php` `probar_licencia` lo pide y lo devuelve.
- El JS `instLlenar()` llena solo campos vacíos: `empresa`, `admin_nombre`, `admin_correo`, `emp_correo` y `admin_tel_num`.
- Si el teléfono viene con «+», detecta el indicativo y fija `admin_tel_cc`, `pais` y los demás `_cc` vacíos.
- El módulo «Licencia» se mueve al principio del formulario.
- Probado con panel local (8096) e instalador limpio (8097): se llenó «Transportes Andinos SAS / María Pérez / correo / 310 555 1234 +57 / Colombia».

*Fotos simples*
- `fotoSlot`: vacía = `<label class="th vacio fsadd">` con input oculto («＋ Agregar foto»).
- Con foto: miniatura, ✕ y `<label class="fscam">Cambiar</label>`.
- Probado con subida real en Camiones; la miniatura no carga en el servidor de pruebas porque falta el service worker que sirve el BLOB.

*Íconos de la app*
- Ya existía «Ícono de la app en el celular» (PWA: manifest e `icono` de la API).
- Nuevo `?iconos_app=1` (solo con sesión): zip con `android/res/mipmap-*/ic_launcher*.png`, `play-store-512.png`, `ios/AppIcon.appiconset` (1024 sin transparencia y `Contents.json`) y `LEEME.txt`.
- Probado: 19 archivos.

*Panel de licencias*
- Tabla de clientes con avatar de inicial, contacto en una línea y clave en chip.
- «Suspender» pasa a «Más»; «Reactivar» queda visible; «Pagos» resaltado si hay por aprobar.

*Tablet*
- `.fids .fru{min-width:0;overflow:hidden}` y `.fcli` con elipsis en la vista lista (salían 36 px a 768).
- Revisadas las vistas principales a 768 y 1024: sin desborde.

*Globo GPS*
- Ya quedó con el nombre de la ciudad (cambio global de 1.6.52).

**Pendiente:**
- chatbot de WhatsApp y Telegram para visitantes (pedido nuevo, 1.6.57);
- captcha condicional tras intentos fallidos (sugerido, sin confirmar).

## 1.6.55 · 9 de noviembre de 2026 (Claude) — vista lista: Guía, Fecha, Cliente, Ruta, Estado

**Pedido:** la vista de lista de En Ruta, Monitoreo y Entregados «no convence, esa placa no me gusta». Debe llevar guía, fecha, cliente, ruta y estado.
**Hecho:** `srowLista(c)` reescrita:
- columnas `.l-g` (guía), `.l-t` (fecha y hora: `entregadoEn` si está entregado; si no, `inicioRuta`, `salidaProg` o `actualizado`), `.l-e` (cliente), `.l-r` (ruta) y `.pill` (estado);
- sin placa ni chofer ni custodio;
- grid ancho `96px 128px 1.4fr 1.2fr auto`;
- en contenedor ≤760px: 2 líneas (guía, cliente, estado / fecha, ruta).
**Probado en navegador:** En Ruta (columna angosta) y Monitoreo (ancho).
**Pregunta del dueño sobre captcha en el ingreso:**
- ya existe: `login_paso` llama `exigir_recaptcha` (v2 casilla o v3 invisible) cuando hay claves en Integraciones, y aplica `limite('lp:'+IP, 30, 15)`;
- recomendado: activarlo con claves propias de Google.
**Pendiente del pliego:** instalación prellenada, logo de la app, formulario de fotos simple, panel de licencias más profesional, márgenes en tablet, globo GPS «· →».

## 1.6.54 · 9 de noviembre de 2026 (Claude) — «Visitante» en Nuevo usuario abre el formulario de destinatario

**Pedido:** en el panel de nuevo usuario, cambiar el visitante por el formulario de destinatario («el visitante es el mismo destinatario»).
**Hecho:** handler `data-ivrol`: con `visitante` abre `st.modal="dest"` con `{vis:true, clientes:[]}`. Conserva nombre, correo y teléfono si ya se habían escrito. El resto de roles no cambia.
**Probado en navegador:** Usuarios → + Nuevo operador → Visitante → «Agregar destinatario» con la casilla de acceso marcada.

## 1.6.53 · 9 de noviembre de 2026 (Claude) — actualización con código, borrar fotos en lote, botones de vista

**Pedidos:**
- al actualizar, la ventana se salía antes de escribir el código;
- seleccionar todas las fotos de una sección y borrarlas;
- botones de vista de distinto tamaño o desalineados; Itinerario: la 1.ª y la 3.ª vista eran iguales; la última vista de Rutas/Entregados más compacta;
- alerta GPS en modo oscuro; vistas en Clientes; tarjetas de choferes y custodios más compactas;
- Entregados en lista: botones uno al lado del otro.

**Hecho:**

*Actualización*
- `actIniciar` ya no abre el modal `act` ni la consulta cada 2,5 s hasta que se escribe el código.
- `rcc-offline.js` `api(..., {alConfirmar})` avisa tras `pedirConf`; `claude.actualizar(clave, alConfirmar)`.
- Si se cancela el código, vuelve sin abrir nada.

*Fotos*
- `fotos_borrar` (api/index.php): hasta 600 ids, `confirmar_accion` (código), borra archivo o S3 y la fila, y audita `fotos_borradas`.
- Cliente: `assets.deleteMany(ids)`.
- `almSel()`, `almSelBar()`, casillas `data-almck` (escucha `change`, porque el `click` de la app solo resuelve `button`), `#almTodas`, `#almBorrarSel` con 2 toques.
- Avisa cuántas están en uso en servicios.

*Vistas*
- `.vsel` 40px, alineado al centro.
- `.fids.flist` (vista lista del Itinerario).
- `.srow.lst` en columna angosta: 2 líneas.
- `vClientes` con `uvToggle()` y `tbl stk tcards tusr`.
- Tarjetas `.uvc .tusr` más compactas: nombre 55%, datos a izquierda y derecha, acciones a la derecha.
- `.entlt .fbar2:has(#openSortE)` en fila (la regla `:has(#openSortE){display:grid}` ganaba por especificidad).

*Alertas GPS*
- `.gpsal` usa `--bad-bg`, `--panel` y `--warn-bg`.

**Probado en navegador** (servidor local):
- código pedido antes del avance (`alConfirmar` llega tras escribirlo);
- carpeta Custodios: 4 fotos borradas con código, Camiones intactas;
- Itinerario lista, Entregados en lista, Choferes en tarjetas y cuadrícula, Clientes en tarjetas, alerta GPS oscura.

**Ojo (pruebas):** `php -S` sin `PHP_CLI_SERVER_WORKERS` se quedó colgado con una petición. Usar `PHP_CLI_SERVER_WORKERS=4`.

**Pendiente del pliego:**
- instalación prellenada;
- logo de la app Android/iOS;
- formulario de fotos más simple;
- panel de licencias más profesional;
- márgenes en tablet;
- globo GPS «· →».

## 1.6.52 · 9 de noviembre de 2026 (Claude) — panel lateral en Mapa de GPS; empresas del visitante sincronizadas

**Hecho (`app/rastreo.html`):**
- `gpsSide(L)` (lista `.mside` con `#gps_q2`, mismo `st.gpsQ`) dentro de `.gpsbox.big.cside` del Mapa de GPS.
- Elegido con `.msi.on` (otro toque o «← Ver todos» → `data-gpsver=""`); bordes por estado `.gpsm-ok/warn/off`.
- `visSync(list)` tras `saveDests` (solo admin, instalado):
  - por cada destinatario con correo de un visitante (`visDeCorreo`) y clientes distintos de sus empresas, llama `editarUsuario({uid, empresas})`;
  - con 0 clientes no toca al visitante.
- Ruta con nombre de ciudad cuando no hay abreviatura (antes salía «· →»).
- Textos traducidos.

**Problema encontrado:** 1.6.50 y 1.6.51 se empaquetaron **sin minificar**: `NODE_PATH` apuntaba a la carpeta global sin terser. Funcionan igual, solo pesan más. Usar `NODE_PATH=<scratchpad>/npm/node_modules`; `construir_app.py` lo avisa con «Sin minificar».

**Probado:** Mapa de GPS ampliado con 9 equipos, en escritorio y móvil. La sincronización de visitante no se probó en el navegador; usa `usuario_editar`, ya probado en `v1640_visitantes.js`.

**Pendiente:**
- tooltip del marcador GPS muestra «· →» si la ciudad no tiene abreviatura;
- pedido nuevo de botones de vista (1.6.53).

## 1.6.51 · 9 de noviembre de 2026 (Claude) — Monitoreo: lista lateral fija; rutas de entregados más pequeñas

**Pedido:** al elegir un servicio en la lista del mapa ampliado la lista se cerraba y no se podía elegir otro. ¿Se ve bien en móvil/tablet? Rutas de «Servicios entregados» del panel de custodios/choferes muy grandes.

**Hecho (`app/rastreo.html`):**
- `mapSide()` ya no se oculta con `st.mapSel`.
- `.gpsbox.big.cside` siempre que esté ampliado.
- `.msi.on` resalta el elegido; botón `#mapBack` «← Ver todos en el mapa».
- Tocar el mismo servicio lo deselecciona (solo ampliado).
- `render()` conserva el `scrollTop` de `.mside` y, si el elegido queda fuera de vista, lo centra (`.mside` con `position:relative` para `offsetTop`).
- Móvil (≤700px): fila 34%, `padding-top:44px` para no quedar bajo «Cerrar», tarjetas compactas sin saltos de línea.
- Rutas de `.entx`: `.iata` 22/18/17px → 13/12.5px; `.entx .sroute` 14px.

**Probado en navegador** (servidor local, 12 servicios): escritorio 1280, tablet 768 y móvil 375. La lista sigue abierta y el elegido está visible y resaltado. Entregados: comprobado con una fila de muestra con las mismas clases (no hay vista previa de custodio para el admin).

## 1.6.50 · 9 de noviembre de 2026 (Claude) — auditoría §7: respaldos cifrados

**Decisión del dueño:** custodios sin PIN: «Queda el código» (documento + código por correo/Telegram/WhatsApp, ya obligatorio desde 1.6.37). Auditoría §4 cerrada así.

**Hecho:** `lib/respaldo.php` cifra los respaldos nuevos con AES-256-GCM:
- formato `RCCENC1` + iv + tag + gzip cifrado, con AAD `RCCENC1`; extensión `.rccenc`;
- clave `hmac_sha256('custodiapp-respaldo-v1', clave_maestra())`;
- `respaldo_glob()` lista `.json.gz` (antiguos) y `.rccenc`;
- `respaldo_leer_gz` descifra si ve la marca, y falla con mensaje claro si la clave es otra o el archivo está alterado;
- descarga y adjunto del correo como `application/octet-stream`;
- texto de la pantalla de copias avisa de la clave; `accept=".rccenc,.gz,.json"`.
Documentación: `docs/RESPALDOS.md` (formato, custodia de la clave, restaurar en servidor nuevo).
Prueba: `pruebas/v1650_respaldo_cifrado.js` (11/11 en servidor limpio: crear, no legible, restaurar, alterado, otra clave, antiguos).

**Ojo:** si se pierde `datos/.clave_maestra` (o `RCC_CLAVE_MAESTRA`), los `.rccenc` no se pueden abrir. Al migrar de servidor hay que copiar la clave antes de restaurar.

**Pendiente del pliego** (pedido antes de la auditoría; siguiente entrega 1.6.51):
- panel lateral en Mapa de GPS;
- instalación prellenada;
- logo app Android/iOS desde licencias;
- fotos más simples;
- licencias e interfaz más profesionales;
- márgenes en tablet;
- sincronizar las empresas del visitante al cambiar los clientes del destinatario.

## 1.6.49 · 9 de noviembre de 2026 (Claude) — auditoría externa: diagnóstico y primeras correcciones

**Hecho:** `exigir_recaptcha` falla cerrada (503 + auditoría crítica; escape `recaptcha_falla_abierta`). `instalar.php` se borra con
`register_shutdown_function` cuando `instalado()` y el bloqueo existe (probado en servidor local: se borra y queda `datos/.instalado`).
Ojo: cada paquete de actualización trae `instalar.php` de nuevo; el bloqueo lo deja desactivado (404) y se vuelve a borrar al abrirlo.
Botón «Instalar Custodiapp» en `noInstalado()` (`rcc-offline.js`).

### Diagnóstico de la auditoría externa (estado real del código, verificado con grep/pruebas)
| Sección | Estado | Detalle |
|---|---|---|
| 2 Panel de licencias sin clave | Parcial | 1.6.43: ingreso usuario+captcha+código (correo/Telegram/SMS/WA/app) o passkey; TOTP y passkey existen. Falta: registro inicial sin clave (hoy pide clave y la usa de respaldo si no hay verificación), gestión de dispositivos/sesiones del panel. |
| 3 Instalador | Hecho 1.6.49 | Bloqueo + autoborrado + botón. Falta: verificación explícita de permisos de escritura en la pantalla final (ya revisa PHP/extensiones al inicio). |
| 4 Custodios con PIN | Distinto | Desde 1.6.37 el custodio NO entra solo con la cédula: documento + código por correo/Telegram/WhatsApp (obligatorio) y equipo de confianza. El PIN pedido sería un factor adicional: decisión del dueño. |
| 5 Aislamiento de roles | Mayormente | Permisos en servidor (`docs.php`); visitante por empresa (1.6.40, probado); custodio solo sus servicios. Falta: batería de pruebas IDOR completa. |
| 6.1 Sesiones | Hecho | Token Bearer (no cookies → CSRF no aplica al API), sesión única, expiración, cierre remoto, revocación al restablecer. |
| 6.2 Archivos | Hecho | Fotos en `datos/` con .htaccess + endpoint autenticado `foto` con permiso por documento; tipo por contenido; límites. Nginx: reglas en HARDENING.md. |
| 6.3 Auditoría | Parcial | Tabla `auditoria` con usuario, acción, IP, nivel. Falta: rol, valores antes/después, cadena de integridad (hash encadenado). |
| 7 Respaldos | **Falta (alto)** | Respaldos .gz **sin cifrar** y se envían por correo. Hay que cifrarlos (AES-256-GCM) y documentar la clave. |
| 8 VPS | Documentado parcial | `docs/HARDENING.md` (nginx, PHP). Falta guía paso a paso completa para VPS limpio. |
| 9 Monitoreo | Parcial | «Limpieza, optimización y uso» y bitácora de seguridad. Faltan alertas automáticas (disco, fallos de respaldo, caídas). |
| 10 Sincronización | Parcial | Idempotencia por id de operación (tabla `ops`) y aviso de conflicto; política «gana el último» (la auditoría pide no sobrescribir en silencio). |
| 11 GPS | Parcial | 1.6.44 límite por equipo; falta purga/agregado de posiciones históricas e índices revisados. |
| 12 Vulnerabilidades | Parcial | Captcha fail-closed (1.6.49); proxy: `confiar_proxy` confía en cualquier X-Forwarded-For (falta lista de proxies); URL pública canónica `url_publica` existe pero quedan usos de `HTTP_HOST` (licencia, correo, apiext). |
| 13 Dependencias | **Falta** | Electron 33.2.1 sin lockfile; rama TS con multer 1.x (no va en el instalador, sí en el zip del proyecto). |
| 14 Pruebas | Parcial | `pruebas/v1637…v1640` (≈53 casos). Falta ampliar a IDOR, CSRF/XSS, respaldo/restauración, concurrencia. |

## 1.6.48 · 9 de noviembre de 2026 (Claude) — guía de salida y visitantes como destinatarios

**Hecho:** `.entlt` (Filtros, Ordenar y Excel en una fila). `guiaSalida(id)`: `informeHtml(s, [primer reporte])` con encabezado «Guía de salida»,
botón `data-guia` junto al informe PDF si `s.inicioRuta`. Destinatario → visitante: `destVisHtml()` (casilla `d_vis` + usuario) y en `addDest`
`crearUsuario({rol:'visitante', empresas: clientes del destinatario, correo, tel, telegram})`; si ya existe un visitante con ese correo se
avisa y no se duplica. «+ Nuevo visitante» (`data-newu=visitante`) abre el formulario de destinatario.
**No probado en navegador** (solo compilación e i18n). Pendiente: al cambiar los clientes de un destinatario que ya es visitante, sus empresas de
visitante no se sincronizan solas (se cambian en Usuarios); panel lateral del Mapa de GPS; instalación prellenada; logo de app; fotos simplificadas;
panel de licencias e interfaz más profesionales.

## 1.6.47 · 9 de noviembre de 2026 (Claude) — mapas, buscador y listas compactas

**Hecho:** `capaOn(k)`/`capasHtml()` (localStorage `rcc_capas`), `ptsCatalogo` y las líneas punteadas de ruta respetan las capas; `mapSide()` panel
lateral con buscador `_mapQ` cuando `st.mapBig` (Monitoreo). `buscaGlobal`: prioridad exacta > prefijo > parcial en guía/placa/precinto > nombres
(≥4 letras), máx. 12. `.srow.lst` compacto con container queries y filas fijas; Monitoreo: «comp» usa `srowComp`.
**Probado** en navegador: lista compacta en En Ruta a 1366 px y 375 px (sin desborde), panel lateral y capas en Monitoreo ampliado.
**Pendiente:** panel lateral en Mapa de GPS (solo tiene las capas), guía PDF de salida, instalación prellenada, logo de app, fotos simplificadas,
panel de licencias e interfaz más profesionales, revisión de márgenes en tablet.

## 1.6.46 · 9 de noviembre de 2026 (Claude) — ingreso único

**Pedido:** unificar los 3 ingresos (usuario, custodio, chofer). **Hecho:** `rcc-offline.js` sin la barra de pestañas; etiqueta «Usuario o
documento». `login_paso`: si no hay usuario con ese nombre, busca una invitación de custodio/chofer con `doc_norm(entrada,'')` o `'PA'` y responde
`{paso, escolta:true, tipo}`; el cliente pasa al modo custodio, llena el documento y envía `login_escolta` con `paso` + `usuario` (sin captcha:
`paso_valido`). Riesgo aceptado: responder `escolta:true` revela que ese documento está habilitado (igual que el mensaje que ya daba `login_escolta`).
**Probado:** API (documento → escolta, código, entra; documento desconocido y usuario normal sin cambios) y navegador (custodio entra con su
documento desde el campo único).

## 1.6.45 · 9 de noviembre de 2026 (Claude) — pliego 6, tanda 2

**Hecho:** `fechaHora(id,clave,etiqueta,r)` reemplaza los `datetime-local` del servicio (salidaProg, ventHasta, ventDesde): `input date` + `select`
de horas cada 15 min; evento `data-dth` combina en `AAAA-MM-DDTHH:MM` (si falta la hora, 08:00). Buscadores `.pk`: al elegir se quita el foco
(antes `render()` devolvía el foco y `focusin` reabría la lista). Vista «lista» de servicios: `srowLista()` + botón en `vistaToggle()`; diseño con
container queries (`.rows/.srows/.mapa-l`) para que en la columna estrecha (maestro-detalle) se apile. Monitoreo en Vivo usa `vistaToggle()`.
Custodios/Choferes/Camiones: `uvToggle()` y clases `uvc uv-*` + `tcards tusr` (las mismas tarjetas de Usuarios).
**Probado** en navegador a 1280 px: lista en En Ruta (columna estrecha) y tarjetas en Custodios. No probado: móvil/tablet de estas vistas,
Monitoreo con lista, el nuevo campo de fecha y hora.

## 1.6.44 · 9 de noviembre de 2026 (Claude) — pliego 6, tanda 1

**Hecho:** GPS (`api/extra.php` `case 'gps'`): límite por equipo `gpsd:<id>` 300/10 min y por IP 20000/10 min (antes 600/10 min por IP →
Traccar con muchos equipos se bloqueaba). Correo del reporte (`enviarCorreo`, filas Placa/Chofer/Custodio) con datos del camión
(`camById(s.camId)`), del chofer (`conById`) y «Armado/No armado». «Acerca de»: `window.__rccVer` y sin «Empresa». `fecha()` dd/mm/aaaa
y `fv()` de la membresía. `perfilPdf`: foto de perfil a la izquierda y fotos con `object-fit:contain` (también `camPdf`). Modo nocturno:
`.gpsal` y `pedirConf()` en `rcc-offline.js` con variables del tema.
Clientes (`cliDestHtml`): nuevo destinatario con WhatsApp/SMS (`nuevoTel`) y Telegram (`nuevoTg`), guardados al crear el destinatario.
**Pasarelas de pago:** no existe integración con pasarelas de pago en línea; `pago.php` solo recibe el aviso de pago manual del cliente
(«Registrar pago» en Mi membresía) y queda pendiente de aprobación. Integrar Wompi/Mercado Pago/PayPal sería función nueva (requiere cuenta).
**No probado en navegador** (sin pestaña de pruebas): todo compila, «i18n OK», PHP y JS sin errores de sintaxis.
**Sigue pendiente del pliego 6:** puntos 6–15 (mapas, guía PDF de salida, vistas de lista, instalación prellenada, fotos simplificadas,
buscador con muchos servicios, logo de la app, panel de licencias profesional, interfaz profesional). Luego: auditoría que enviará el dueño.

## 1.6.43 · 9 de noviembre de 2026 (Claude) — ingreso al panel de licencias

**Pedido:** ingreso al panel sin contraseña ni «otro método», con captcha v2; luego se aclaró: confirmación por correo, passkey y Telegram,
y que sistema y panel no salgan en buscadores. Se advirtió al dueño que solo captcha dejaría el panel abierto; eligió confirmación.

**Qué se hizo** (`licencias/index.php`, `licencias/seguridad.php`)
- Ingreso: si hay verificación en dos pasos (`admin.2fa`), `entrar` acepta usuario + captcha sin clave y pasa al paso 2 existente (código por
  el método elegido —correo, Telegram, SMS, WhatsApp, app— o passkey). Sin verificación configurada se sigue pidiendo la clave (respaldo).
- reCAPTCHA v2: `lic_rc()`, `lic_rc_verificar()` (siteverify por curl); `lic_captcha_html/ok` usan Google si hay claves en `d.seg.recaptcha`
  (tarjeta nueva en Seguridad, acción `recaptcha`), si no el código en imagen. CSP ampliada a google.com/gstatic.com.
- Acciones sensibles (`dos_quitar*`, `dos_respaldo`, `pasarelas`, `panel_actualizar/restaurar`, `recaptcha`): ya no piden `clave`; se permiten
  si `$_SESSION['ok_t']` (hora del ingreso verificado) tiene ≤ 30 min. Causa del «Guardar y enviar no hace nada» en pasarelas: pedía la clave.
- `X-Robots-Tag: noindex` desde PHP (sirve en nginx). Sistema: ya tenía `robots.txt` (Disallow /) y meta noindex en `index.html` y `seguimiento.html`.

**Cómo se probó:** copia local del panel (`php -S`): sin 2FA muestra «Clave» y «Entrar»; con 2FA + claves reCAPTCHA no hay campo clave,
aparece `data-sitekey` y «Continuar»; cabeceras CSP y X-Robots-Tag presentes. **No probado:** el envío real del código ni reCAPTCHA real
(requieren correo/Telegram configurados y claves de Google).

**Aviso:** las sesiones abiertas antes de esta versión no tienen `ok_t`: para guardar pasarelas habrá que cerrar sesión y volver a entrar.

## Pliego 6 (recibido 9 nov 2026) — PENDIENTE, por prioridad sugerida

Ya resuelto antes (decírselo al dueño): visitante anclado a su empresa (1.6.40); destinatarios + buscador en el formulario de clientes (1.6.42).
1. **GPS bloqueado por muchas peticiones** (límite de peticiones `limite()` / proveedor): revisar `api/index.php?r=gps`, ampliar el límite por
   equipo y agrupar posiciones; documentar frecuencia recomendada. Alta prioridad.
2. **Pasarelas de pago** del panel: revisar `pago.php` (no se revisó; las «pasarelas» de mensajes se arreglaron en 1.6.43).
3. **Fechas dd/mm/aaaa** en todo el sistema (salvo la barra del reloj).
4. **PDF de custodio/chofer:** foto de perfil a la izquierda; fotos legibles y sin cortes.
5. **Alertas de GPS ilegibles en modo oscuro** (panel GPS).
6. **Mapas:** botón para mostrar/ocultar puntos de interés y rutas; al ampliar el mapa, panel lateral con servicios en ruta y buscador
   (Monitoreo en vivo y Mapa de GPS).
7. **Guía en PDF** al marcar la salida (primer reporte) con toda la información.
8. **Vistas de lista** en En ruta, Entregados, Monitoreo en vivo, Choferes, Camiones y Custodios.
9. **Instalación:** prellenar Configuración de la empresa; dejar solo lo necesario para el primer ingreso.
10. **Fotos del formulario:** el dueño aún no está conforme; simplificar (p. ej. una sola zona «Subir fotos» con etiquetas).
11. **Buscador con 100+ servicios:** limitar resultados (prioridad a guía/precinto/placa exacta, atajos; chofer/custodio solo con nombre completo).
12. **Acerca de:** muestra versión 1.5.0 y el nombre de la empresa; corregir.
13. **Logo de la app (Android/iOS):** apartado en el panel de licencias para subirlo (revisar si ya existe «Ícono de la app» desde 1.6.5).
14. **Panel de licencias más profesional** y datos de la empresa desarrolladora prellenados en contacto/soporte.
15. **Interfaz más profesional** en general y revisión en móvil, tablet, laptop y web.

## 1.6.42 · 9 de noviembre de 2026 (Claude) — pliego de ajustes 5

**Pedido:** fotos desalineadas y el formulario se mueve al subir; teclado del móvil que no se cierra; custodios y choferes por módulos
(acordeón, guardar y abrir el siguiente); destinatarios con buscador en el formulario de clientes; PDF por camión; revisar móvil, tablet,
web y laptop. Durante el trabajo: entregados en lista con buscador, filtro, ordenar y Excel; Analítica con Filtros/Ordenar «en la mitad»
y calendario muy grande; «Restablecer verificación» no funciona; recordatorio de custodio armado en el servicio (ya existía desde 1.6.37).

**Causas encontradas**
- Salto al subir foto: `render()` reemplaza todo el HTML y el contenedor `.mbg` (la ventana) volvía a `scrollTop 0`. Ahora se guarda y se restaura.
- Teclado: `render()` devolvía el foco al campo en cada redibujo; en Android eso reabre el teclado aunque la persona lo haya cerrado. Ahora en
  pantallas táctiles solo se devuelve si el teclado sigue abierto (`visualViewport` más bajo que `innerHeight` por >120 px).
- «Restablecer verificación»: el botón llamaba `rccTr(...)`, que no existe en español → error de JavaScript antes de llegar a la API
  (la API sí funcionaba, por eso la prueba de 1.6.39 pasó). Se llama `confirm()` con el texto directo.

**Qué se hizo** (`app/rastreo.html`)
- `accHtml(k, módulos)`: acordeón numerado (✓ completo / pendiente); `data-acc` abre/cierra; `data-accsave` llama `saveEsc(sig)`/`saveCon(sig)`
  que guardan, dejan el formulario abierto, fijan `d.id` si era nuevo y abren el módulo `sig`. Si faltan datos obligatorios vuelve al módulo 1.
- `fotoSlot` rehecho: casilla fija (etiqueta de 2 líneas, imagen 110 px / 92 px en móvil, «✕» sobre la foto, «Subir foto/Cambiar» a lo ancho);
  `st.fotoPBusy` ahora indica qué casilla sube.
- Clientes: `cliDestHtml`/`cliDestGuardar` (elegidos con «Quitar», `mqBox("empclid")`, nuevo correo); al guardar se actualiza `clientes` de cada
  destinatario y se quitan los desmarcados (`quitarCliDest`); maneja el cambio de nombre del cliente.
- `camPdf(id)` y botones PDF en la lista y el formulario de camiones.
- Entregados en lista: `entlDatos()` (filtros `st.F` y orden `st.sortE`, compartidos con Entregados) y `entlFila()`; `xlsExport("entl")` exporta lo
  filtrado en el orden de la pantalla.
- CSS: `.acc*`, `.fslot/.fsimg/.fsx`, `.sthd .fbar2` (Analítica), `.mpop .mpg/.mpdb` (calendario 4 columnas de meses y días más bajos).
- Atajos del buscador sin tildes (`sinTilde`).

**Cómo se probó**
- Navegador (servidor local): módulos del custodio (guardar módulo 1 abre el 2, etc.); subir foto con la ventana desplazada → no se mueve
  (507 → 507); fotos alineadas por fila; móvil 375 px: dos fotos por fila, formulario de cliente con destinatarios (agregar existente + nuevo →
  quedan en Destinatarios con la empresa); camiones con PDF (`Camion_XYZ987.pdf`, %PDF-1.4); 8 vistas sin desborde horizontal en 375 px.
- **No probado en el navegador** (la pestaña de pruebas se cerró al final): el arreglo de «Restablecer verificación», filtros/ordenar/Excel de
  Entregados en lista y el nuevo diseño de Analítica y del calendario. Compila sin errores y con «i18n OK». Tablet y laptop no se revisaron con
  capturas; solo móvil y escritorio.

**Pendiente (pedido del dueño, sin hacer)**
- «El formulario de licencias debe ser mejor; no debe pedir contraseña ni otro método de verificación; ponerle captcha v2». Falta aclarar a qué
  formulario se refiere (¿ingreso al panel de licencias? ¿«Mi membresía»/pago en el sistema del cliente?). Ojo: quitar la contraseña y la
  verificación del panel de licencias dejaría el panel del superadministrador protegido solo por un captcha.

## 1.6.41 · 8 de noviembre de 2026 (Claude)

**Pedido del dueño:** quitar el campo «Clave» del alta de usuarios (aprobado tras señalarlo en 1.6.40).

**Qué se hizo** (`app/rastreo.html`): fuera `inp("clave",…)` de `invForm` y la validación `claveDebil(clave)` de `saveInv`; textos del formulario
y de `codeModal` sin clave; `copyCode` copia solo el usuario. El servidor ya ignoraba la clave (`usuario_crear` guarda `clave_hash` vacío).
El modo prototipo (sin servidor) sigue llamando `pbk(usuario, "")` para el id de la invitación; no afecta a la versión instalada.

**Cómo se probó:** navegador (servidor local): nuevo visitante sin campo «Clave», con empresa → se crea (`usuario_crear` 200) y la ventana
muestra solo el usuario. Regresión `v1640_visitantes.js` (12/12) y `v1639_restablecer.js` (11/11) en servidores limpios.

## 1.6.40 · 8 de noviembre de 2026 (Claude) — pliego de ajustes 4

**Pedido del dueño:** que el buscador de operadores y administradores también tenga accesos directos a funciones; que los visitantes solo
puedan buscar/ver los servicios de su empresa; en el formulario de destinatario, los clientes con un buscador igual al de destinatarios del servicio.

**Hallazgo de seguridad:** hasta la 1.6.39 el servidor enviaba a **cualquier visitante todos los servicios en ruta de todas las empresas**
(`puede_leer`: solo ocultaba los entregados). No existía relación visitante ↔ empresa.

**Qué se hizo**
- Buscador (`gsHtml`): lista `ATAJOS` [vista, nombre, palabras clave, soloAdmin]; `atajosDe(q)` filtra por rol; botón `data-gsgo` cierra el
  buscador y hace `go(vista)`. Solo operador/administrador (el visitante no tiene este buscador; busca en su panel).
- Visitantes: `perfiles/<uid>.empresas` (lista de nombres de cliente). Se pide al crear (`usuario_crear`) y al editar (`usuario_editar`); también
  se copia desde una invitación. `docs.php`: `visitante_empresa()` / `emp_norm()` (minúsculas y espacios) / `emp_lista()`; `puede_leer` para
  visitante: servicio en ruta de sus empresas, y reportes (`servicios/<id>/...`) solo si el servicio padre es de sus empresas (caché por petición).
  `proteger_perfil` protege `empresas` (el visitante no se las puede cambiar por `sync`). En la app, `srvFiltro()` filtra también lo que ya estaba
  guardado en el equipo (sin esto, un equipo que antes recibió todo lo seguiría mostrando).
- Selector común `empSel(k, lista, …)`: elegidas con «Quitar» + `mqBox("emp"+k)` con «+ Empresa» (como `correosFS`). Lo usan Destinatarios
  (`destCliHtml`) y Visitantes (`empChecks`). `mqBox` muestra siempre el buscador para ids `emp…`.

**Cómo se probó**
- `pruebas/v1640_visitantes.js` (12/12): el visitante recibe solo su empresa (y sus reportes), no la otra ni los entregados (nombre con otras
  mayúsculas/espacios), no puede agregarse empresas, el administrador se las cambia y el operador sigue viendo todo.
- Regresión en servidores limpios: 1637 (19/19), 1638 (11/11), 1639 (11/11).
- Navegador: «custo» → Custodios y lo abre; «almac» → Almacenamiento (solo admin); selector con buscador en destinatario (buscar «and» → 2
  resultados, agregar, guardar) y en el alta de visitante.

**Avisos / pendientes**
- **Cambio de comportamiento:** los visitantes que ya existen **no verán ningún servicio** hasta que el administrador les asigne sus empresas
  (Usuarios → Editar datos).
- La activación por código de invitación (`activar`) convierte cualquier rol que no sea admin en operador (código previo). En la versión
  instalada los visitantes se crean directo (`usuario_crear`), así que no aplica; revisar si se usa la invitación para visitantes.
- El formulario de alta de usuario aún muestra un campo «Clave» de la época con contraseña (el servidor no la usa). Pendiente de limpiar.
- Algunos atajos no tienen icono propio (p. ej. «Mi membresía»).

## 1.6.39 · 8 de noviembre de 2026 (Claude) — pliego de ajustes 3

**Pedido del dueño:** al editar ver las empresas vinculadas y poder quitarlas o agregarlas; un servicio de una empresa nueva debe quedar
registrado de una vez para recibir reportes; ¿funciona «Restablecer verificación»?; ¿«Suprimir datos» y «Eliminar usuario» no hacen lo
mismo?; paneles blancos en modo nocturno (y el cuadro del código salió blanco al actualizar); un menú con icono de entregados en lista
(guía, empresa, información, fecha, ruta, chofer, escolta, precintos).

**Interpretación:** «usuario» con empresas = **destinatario** (los usuarios del sistema no tienen empresas; los destinatarios sí desde 1.6.37).
**Confirmado por el dueño** (8 nov 2026): se refería a los destinatarios.

**Qué se hizo**
- `sumarDests(L, cliente)`: al guardar un servicio (o agregarle un correo) cada correo queda en Destinatarios con la empresa del servicio en
  `clientes` (salvo los «automáticos»). Para destinatarios de `config/general` solo persiste si guarda un administrador (los operadores no
  pueden escribir la configuración); igual quedan en el mapa `directorio/clientes` (`recordarCliDest`).
- `registrarEmpresa()`: una empresa nueva usada en un servicio se agrega sola a Clientes (`catalogo/general.clientes`).
- Editar destinatario: el formulario marca la unión de `clientes` + las empresas aprendidas (`clientesDeCorreo`). Al guardar, `quitarCliDest()`
  borra el correo de las empresas desmarcadas en `directorio/clientes`; también al quitar el destinatario.
- Usuarios: quitado el botón «Suprimir datos» de la lista (la API `suprimir_datos` y `usuario_eliminar` llaman ambas a `purgar_persona`).
  Nota: `suprimir_datos` pedía un código de confirmación y `usuario_eliminar` solo la confirmación del navegador. Se mantiene «Suprimir datos
  personales» en los formularios de Custodios y Choferes (allí borra el registro de la base, no un usuario).
- «Restablecer verificación» (`usuario_dos_reset`, `api/extra.php`): ya funcionaba; ahora tiene prueba.
- Modo nocturno: `--card` y `--panel2` se usaban sin definir (caían en `#fff`); definidos en `:root` y en los dos bloques oscuros; `--blue`
  apunta a `--info`. `.gpsal .gal` sin color de texto sobre blanco. `rcc-offline.css` trae sus propios colores oscuros y `rcc-offline.js`
  aplica `data-theme` al cargar (antes dependía de que app.js ya estuviera cargado).
- **Corrección pedida por el dueño:** en 1.6.37 las fotos del vehículo (adelante, atrás, lados) se pusieron solo en custodios; ahora también en
  camiones (`FOTOS_CAM` incluye `vehF vehA vehI vehD`, grupo «Fotos del camión»). Probado: la foto sube a la carpeta `camiones` y el camión la guarda.
- Instalador (`instalar.php`): el error de WhatsApp inválido decía «ej. +58 414 000 0000»; ahora es genérico. El panel de licencias no tenía
  textos visibles ligados a un país (solo comentarios y la zona horaria predeterminada).
- Vista nueva `entlista` («Entregados en lista», grupo Operación, icono de lista con checks): `vEntLista()`; la guía abre el servicio (`data-gs`).

**Cómo se probó**
- Navegador (servidor local, modo nocturno): tarjetas de usuarios oscuras; sin «Suprimir datos»; servicio con empresa nueva → «Empresa
  registrada en Clientes» y el correo en Destinatarios con esa empresa; editar → marcada; cambiarla por otra → queda solo la nueva y la vieja
  no reaparece; «Entregados en lista» con las 8 columnas y la guía abre el detalle.
- `pruebas/v1639_restablecer.js` (11/11). Regresión `v1637_documentos.js` (19/19) y `v1638_telegram_fotos.js` (11/11), cada una en servidor limpio.

**Pendiente**
- El cuadro blanco al actualizar no se pudo reproducir exactamente (depende de la caché del navegador del dueño); se corrigió la causa probable.
- «Entregados en lista» no tiene aún descarga a Excel.

## 1.6.38 · 8 de noviembre de 2026 (Claude) — pliego de ajustes 2

**Pedido del dueño:** si los usuarios pueden verificarse con Telegram, pedir Telegram al registrarlos; ayudas y textos genéricos de los
formularios sin anclarse al país de la empresa; comprimir toda foto que se suba.

**Qué se hizo**
- Telegram: los usuarios (admin, operador, visitante) ya lo tenían en la invitación. Faltaba en **custodios y choferes**: campo nuevo
  `telegram` en sus formularios y documentos, se envía en `habilitarEscolta` y `escolta_habilitar` lo guarda en la invitación.
  `login_escolta` ahora pasa `['telegram' => …]` a `dos_canales`, `dos_enviar` y `dos_destino` (antes pasaba `[]`, y Telegram solo
  funcionaba si el bot conocía el teléfono). Ayuda en «Verificación de ingreso»: la persona debe abrir el bot y pulsar «Iniciar».
- Textos genéricos (`app/rastreo.html` y `api/index.php`): placeholders sin números de Venezuela (`584141234567`, `0414-…`, `0212-…`,
  `+58 …`, `V-12345678`, `J-00000000-0`) → «Código de país + número», «Número de documento», «Número»; ayuda del selector de teléfono
  sin «Recomendado +58»; ejemplos de Configuración (`CFG_EJ`) sin Caracas/Distrito Capital/Los Ruices; «RIF» → «Identificación fiscal» /
  «ID fiscal»; «C.C.» → «Doc.»; ~45 textos con «cédula» → «documento» (con concordancia). Se mantienen los nombres de tipos de documento
  (Cédula venezolana, Cédula de ciudadanía, …) porque son tipos reales, y los datos de ejemplo.
  Además se corrigieron textos que decían que custodios/choferes entran «solo con su cédula» o «no usan este paso» (desde 1.6.37 usan código).
- Compresión: `comprimirLogo()` (máx. 800 px; PNG/WebP siguen en PNG). Servidor `foto_subir`: comprime toda imagen > 100 KB (antes 250 KB),
  GIF se deja igual (animación); PNG/WebP de fotos → JPEG sobre fondo blanco; PNG de `logos`/`firmas` se mantiene PNG. Se corrigió que el tipo
  pasaba a `image/jpeg` aunque se conservara el archivo original. `optimizar` excluye `logos` y `firmas` y aplana PNG sobre blanco
  (antes un PNG con transparencia quedaba con fondo negro).
- 49 traducciones nuevas + regla «ID fiscal %». «i18n OK» (2882 textos).

**Cómo se probó**
- `pruebas/v1638_telegram_fotos.js` (11/11, servidor limpio): custodio solo con Telegram → la invitación guarda el Telegram, pide código
  por Telegram y entra; PNG grande en custodios → JPEG de 1280 px; el mismo PNG como logo → sigue PNG.
- Regresión `pruebas/v1637_documentos.js` (19/19, servidor limpio).
- Las pruebas comparten base: correrlas siempre sobre un servidor recién preparado (`pruebas/preparar_servidor_local.sh`).
  Para simular Telegram: `'telegram_token' => '123:prueba'` en `config.local.php` del servidor de pruebas.

**Pendiente / avisos**
- No se probó en el navegador esta vez (solo API y compilación); los cambios de interfaz son textos y un campo nuevo.
- El selector de código de país del teléfono sigue arrancando en el país de la empresa (es la opción por defecto, no un texto).
- Los datos de ejemplo siguen con números venezolanos.

## 1.6.37 · 8 de noviembre de 2026 (Claude) — pliego de ajustes 1

**Pedido del dueño (textual, resumido):** destinatarios relacionados con un cliente; dos pasos para custodios y choferes;
custodio armado (en custodios y en servicios); modelo exacto y fotos del vehículo del custodio (adelante, atrás, lados);
botón de PDF por custodio/chofer con datos y fotos; fotos en carpetas por sección (para Optimización de fotos);
foto de licencia adelante/atrás; foto de tarjeta de propiedad; seguro (SOAT) y revisión tecnomecánica en custodios y camiones;
mostrar vencidos (licencia, tecnomecánica, SOAT) en custodios y choferes.

**Qué se hizo y dónde**
- `app/rastreo.html` (bloque nuevo antes de `vEscoltas`): `FOTOS_ESC/CON/CAM`, `fotosDe`, `carpetaDe`, `diasA`, `vencTxt`, `docsChips`,
  `fotoSlot`, `fotosGrupo`, `armadoHtml`, `perfilPdf`, `destCliHtml`, `CARPETAS`, `almCarpHtml`. CSS nuevo al final del primer `<style>`
  (`.vchip`, `.fslot`, `.fgrp`, `.dclis`, `.almc`, `.ex.armado`).
- Custodios (`escoltas/<id>`): campos nuevos `vehModelo`, `armado`, `soatVence`, `tecnoVence` y fotos `licF licT vehF vehA vehI vehD tarjF tarjT soatF tecnoF`
  (ids de la tabla `fotos`). Choferes (`conductores/<id>`): input de `correo` (antes existía en el documento pero no en el formulario) y fotos `licF licT`.
  Camiones (`camiones/<id>`): `soatVence`, `tecnoVence`, fotos `tarjF tarjT soatF tecnoF`. Para choferes el seguro/tecnomecánica va en el camión
  (el chofer no tiene vehículo fijo) — interpretación de «en choferes y custodios o camiones».
- Servicios: `escolta.armado` (casilla `s_e_armado`; se copia del custodio al elegirlo en las 3 rutas de selección: `selEsc`, `s_escsel`, buscador).
  Distintivo «Armado» en el detalle (`kv` y `datosBox`).
- Vencimientos: chips en las listas (vencido = rojo «venció», ≤15 días = naranja); `docsVencen()` suma SOAT/tecnomecánica de custodios y camiones.
- PDF: `perfilPdf("esc|id"|"con|id")` usa `pdfGuardar` existente (A4, imágenes por `BLOB()`); botones `data-perfpdf` en lista y formulario.
- Destinatarios: campo `clientes: [nombres]` en cada destinatario (en `config/general.destinatarios` o `directorio/destinatarios`).
  Obligatorio salvo «asignar a todos los servicios nuevos» (que ahora viene desmarcado por defecto). `aplicarCliDest()` agrega también
  los destinatarios con ese cliente. Las 3 funciones que reconstruyen la lista conservan `clientes`.
- Fotos por carpeta: `st.assets.upload(blob, carpeta)` en todas las subidas (custodios, choferes, camiones, clientes, servicios, reportes,
  firmas, logos, chat). `rcc-offline.js` guarda la carpeta en la cola y la envía en `foto_subir`. Servidor: columna `fotos.carpeta`
  (migración `esquema_v` 6 en `lib/db.php`), clave `fotos/<carpeta>/AAAA/MM/<id>`, lista blanca `RCC_CARPETAS_FOTOS` (inválida → `general`;
  audio → `chat`). `fotos_lista` filtra por carpeta y devuelve conteos; `optimizar` acepta `carpeta`. Fotos viejas = «anteriores».
- Dos pasos obligatorios (`api/index.php`, `login_escolta`): sin ningún canal disponible ahora responde 403 con mensaje claro
  (antes dejaba entrar solo con el documento). El formulario avisa cuando la persona no tiene correo.
- 37 traducciones nuevas en `i18n_auto.json` + regla «vence en # días» en `i18n_extra.py`. «i18n OK» (2882 textos).

**Cómo se probó**
- Se instalaron Node 26 y PHP 8.5 con Homebrew; terser y clean-css en una carpeta temporal (`NODE_PATH`). `construir_app.py` compila y minifica.
  Nota: con esta versión de terser el `app.js` sale ~3 KB distinto del anterior aunque el código fuente sea igual (normal).
- `pruebas/v1637_documentos.js` (19/19): ingreso del admin, custodio sin medio → 403, custodio con correo → código, fotos en carpetas
  (ruta en disco, carpeta inválida → general), lista y conteo por carpeta, compresión por carpeta, descarga de la foto.
- Migración: base creada con 1.6.36 + foto vieja → al actualizar el código se agrega la columna, `esquema_v`=6 y la foto sale en «anteriores».
- Navegador (servidor local): formulario de custodio, foto de licencia, guardar → «Licencia venció», «SOAT vence en 6 días», modelo y «ARMADO»;
  PDF generado (1 página, 170 KB, `%PDF-1.4`); destinatario sin cliente rechazado y con cliente guardado; al crear servicio con ese cliente
  se agrega el correo solo; elegir custodio armado marca la casilla; Almacenamiento muestra carpetas y filtra; chofer y camión OK.
- Servidor de pruebas: el script está en `pruebas/` como ejemplo de uso en el encabezado de `v1637_documentos.js`.

**Problemas / avisos**
- **Cambio de comportamiento**: custodios y choferes sin correo y sin WhatsApp/Telegram activos **ya no pueden entrar**. Antes de actualizar,
  revisar que todos tengan correo registrado (el formulario ahora lo pide y avisa).
- Los destinatarios existentes quedan «Sin cliente» hasta que se editen; siguen funcionando como antes.
- Si se renombra un cliente, los destinatarios conservan el nombre viejo (igual que el mapa aprendido `directorio/clientes`). Pendiente.
- Las fotos anteriores no se movieron de carpeta (quedan en «Anteriores»).
- Las pruebas viejas de `pruebas/` (dos_pasos.js, etc.) usan ingreso con clave y ya no aplican desde 1.6.33; no se actualizaron.
- La descarga de Excel de custodios/choferes/camiones no incluye aún los campos nuevos.
- Con PHP 8.5, `instalar.php` línea 639 da un aviso «Deprecated» por `$http_response_header` (anterior a esta versión; no rompe nada en PHP 8.1–8.4).

## 1.6.36 · 8 de noviembre de 2026 (Claude)

Entrega pedida por el dueño para tener el paquete completo con la infraestructura de trabajo. **Sin cambios en el funcionamiento del sistema.**

**Qué se hizo**
- Versión: `RCC_VERSION` 1.6.36, `sw.js` VER `rcc-app-v234` (los equipos toman la caché nueva), fila v234 en MANUAL §23.
- El paquete se generó por primera vez con `herramientas/empaquetar.py` y ahora incluye `BITACORA.md` en la raíz.
- Página de seguimiento de versiones actualizada (ver regla 7).

**Problemas**
- GitHub sigue sin conectar: se instaló `gh` 2.103.3 con Homebrew; el primer `gh auth login --web` falló (el dueño no pudo copiar el error,
  la pestaña se cerró). Se dejó para después a pedido del dueño. Al retomarlo: `gh auth login --hostname github.com --git-protocol https --web`,
  dejar abierta la pestaña si falla para leer el mensaje; antes de subir, revisar qué hay en el repositorio `custodiapp` y no pisar su historial.

**Pendiente**: lo mismo que en 1.6.35 (compilar y verificar con Node, probar en servidor, PDF, pantalla de ingreso antigua).

## 1.6.35 · 8 de noviembre de 2026 (Claude, sesión de revisión)

**Qué se hizo**
- Mensajes del servidor que aún decían «Ingrese con su clave» (el sistema no usa claves desde 1.6.33):
  `servidor/api/index.php` → passkey no registrada y «sin método de verificación». Comentario del ingreso con passkey actualizado.
- Ingreso del custodio: «Cédula no habilitada» → «Documento no habilitado» (`api/index.php`). Ese mensaje no tenía traducción; ahora sí.
- Ayuda (preguntas frecuentes): «Olvidé mi clave» → «No me llega el código de ingreso» (`app/rastreo.html` y `servidor/app.js`).
- 5 filas nuevas en `herramientas/i18n_auto.json`; `rcc-i18n.js` (servidor y licencias) regenerados con `gen_i18n.py`.
- Versión: `RCC_VERSION` 1.6.35, `sw.js` VER `rcc-app-v233`, fila v233 en MANUAL §23.
- Infraestructura de trabajo: `docs/BITACORA.md`, reglas en `CLAUDE.md`/`AGENTS.md`, `herramientas/empaquetar.py`, página de versiones (`docs/seguimiento/`), repositorio git local; `.gitignore` excluye los `*.zip` de entrega.

**Problemas / cómo se resolvió**
- En la máquina de trabajo **no había Node ni PHP**: `construir_app.py` y `verificar_i18n.py` no se pudieron correr.
  Se aplicó el mismo cambio literal en `app/rastreo.html` y en el `servidor/app.js` ya minificado (el literal es idéntico)
  y se recalculó a mano la huella `app.js?v=` de `servidor/index.html` (sha256[:10], igual que `construir_app.py`).
  Antes se comprobó que `gen_i18n.py` sin cambios reproduce byte a byte los `rcc-i18n.js` existentes.
- **GitHub**: en este Mac no hay `gh`, ni llave SSH para GitHub, ni credenciales guardadas; el repositorio quedó listo en local (commit inicial) y falta conectarlo para subirlo.
- **Pendiente de verificar**: correr `construir_app.py` + `verificar_i18n.py` con Node y probar el ingreso en un servidor de pruebas.

**Encontrado y no tocado (decisión del dueño)**
- `app/rastreo.html` → `vLogin()` todavía tiene «Clave de acceso», «Defina su clave de acceso» y «¿Olvidó su clave?».
  En el sistema instalado el ingreso real lo dibuja `servidor/rcc-offline.js` (`login_paso` → `login`), así que parece
  código del modo prototipo; no se borró sin confirmación. También quedan `cambiarClave`, `claveAdmin` (`usuario_clave`)
  en `rcc-offline.js` y los formularios «Cambiar clave» en `rastreo.html`, que apuntan a acciones que la API ya no tiene.
- `rcc-offline.js` (activación de invitación) aún valida «La clave debe tener al menos 10 caracteres…» en un paso que puede ser inalcanzable.
- «Cédula» se sigue usando en otros mensajes (registro de choferes/custodios). Es una decisión de nombres, no un error.
- `api/index.php` `restablecer`: comentario y mensaje («no tiene clave») de la época con clave.

## 1.6.34 (paquete corregido) · 8 de noviembre de 2026 (Claude, sesión de revisión)

Solo documentación y empaquetado; el código del servidor no cambió.

**Qué se hizo**
- `docs/MANUAL.md`: el historial (§23) estaba partido — las filas v125–v232 habían quedado **después de los apéndices** (§24),
  fuera de la tabla. Se reunieron en §23 y se ordenaron de antigua a nueva (había tramos invertidos). Se fundieron las filas
  repetidas v185 y v188 y se corrigió la fila v232 (tenía una columna de más). Versión del manual, nombres de paquetes
  (`custodiapp-proyecto.zip`, `Custodiapp-vX.Y.Z.zip`), «v1.6.x» bajo el logo, «Suprimir datos» (código, no clave) y cifrado.
- `docs/API.md`: quitadas `olvido`, `clave`, `usuario_clave` (ya no existen); añadido el ingreso en dos pasos `login_paso` → `login`.
  La copia de `API.md` en la raíz del paquete estaba más vieja que la de `docs/`; ahora se copian desde `docs/`.
- `LEEME.txt` (decía 1.5.0), `README.md`, `ARQUITECTURA.md`, `CHECKLIST-1.4.md`: versiones y títulos al día.
- `licencias/index.php`: el mensaje de error fatal pedía subir un `.htaccess` que el zip no trae (desde v188 va aparte como `licencias-htaccess.txt`).
- Limpieza: fuera `herramientas/__pycache__/` y la carpeta `undefined/` (3 capturas PNG sin referencias, probablemente creadas
  por un script con una ruta sin definir). Las capturas se guardaron en `docs/capturas-sueltas/`. `.gitignore` ampliado.
- `docs/Manual-Rastreo-Carga-Critica.pdf` (viejo, 3 nov) reemplazado por `docs/Manual-Custodiapp.pdf` (7 nov).

**Pendiente**
- Los PDF (`Manual-Custodiapp.pdf`, `Custodiapp-Manual-de-instalacion.pdf`) no se regeneraron: no reflejan estas correcciones.
  No se sabe con qué herramienta se generan; documentarlo aquí cuando se sepa.
- Faltan filas en el historial para v104, v133 y 1.6.13 (puede ser intencional).
- No existía un script de empaquetado (los zip se armaban a mano). Se agregó `herramientas/empaquetar.py` (ver arriba).
