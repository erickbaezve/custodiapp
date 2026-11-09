# Bitácora de trabajo de Custodiapp

Registro para quien edite el proyecto después (otra IA o una persona): qué se hizo en cada versión,
por qué, qué problemas aparecieron y qué quedó pendiente. **Cada cambio se registra aquí antes de entregar.**
El historial para el cliente final está en `docs/MANUAL.md` §23; esta bitácora es la versión técnica.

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
