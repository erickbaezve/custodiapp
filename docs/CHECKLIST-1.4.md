# Lista de control de lo pedido (versiones 1.4 y 1.5)

> Documento histórico: lo pedido después de la 1.5 está en el historial de versiones del manual (`docs/MANUAL.md` §23).

Cada punto de la lista del cliente. [x] hecho · [~] parcial o base lista (explicado) · [ ] pendiente.

## Generales
- [x] «Escolta» → **Custodio** en todo el sistema (pantallas, correos, avisos, instalador, panel de licencias)
- [x] Actualizaciones: no tardan 6 h (eso era la 1.2.0); revisión cada 5 min
- [x] Botón «Buscar actualización ahora»
- [x] Sesión única: si está abierta en otro dispositivo, debe cerrarla primero
- [x] Ubicación más próxima (puntos de control con coordenadas) editable + referencia de kilómetro
- [x] Velocidad en el mismo botón de ubicación
- [x] 2 pasos: arreglar código por correo; app de códigos (TOTP); SMS/WhatsApp con proveedor; para administradores, operadores y visitantes
- [x] Sección de Ayuda (problemas frecuentes) y «Acerca de» (sistema y creador)
- [x] Copyright del desarrollador visible con contacto (botones)
- [x] Rutas con paradas al crear servicio (origen, paradas, destino)
- [x] Reporte con parada no autorizada, punto de control, parada de abastecimiento
- [x] Tiempos de permanencia / demoras excesivas en paradas, enviados en el reporte
- [x] Avisos de vía de la sala a servicios en curso (información adelante en la ruta)
- [x] Salidas programadas: pestaña propia antes de «En Ruta» (ruta, fecha y hora estimada); al «Iniciar ruta» pasan a En Ruta
- [x] Encuesta de satisfacción 1-5 estrellas + comentario al entregar; visible en el detalle
- [x] Ubicación en vivo tipo Rappi: OwnTracks / Traccar Client envían GPS continuo; el enlace público muestra «Ubicación en vivo»
- [x] QR en la prueba de entrega
- [~] IA: propuesta (resumen de turno, redacción de novedades, detección de riesgos con su clave de API); fase siguiente
- [x] Nombres técnicos: Monitoreo en Vivo, Tipo de Evento, Alertas y Eventos en Ruta, Informe de Cumplimiento de Ruta, Analítica

## 1. Servicios, precintos y compartir
- [x] Precinto agregado no se guardaba (corregido)
- [x] Precintos más visibles que la placa; guía más visible que la placa
- [x] Opción «Sin precinto» en servicio y actualizar precintos desde el reporte (colocados en ruta)
- [x] Compartir / enlace público / WhatsApp / Telegram solo con iconos
- [x] Botón copiar junto a la guía (teléfonos ya lo tienen)
- [x] Menús: «Reportes de Custodio» y «En Ruta»

## 2. Mapa y Modo TV
- [x] Mapa: empresa destacada, ruta y guía (más visible que la placa)
- [x] Modo TV: guía y empresa en lugar de placa; ruta abreviada (destacada) y completa

## 3. Analítica, Excel y horarios
- [x] Custodios: paradas, accidentes y fallas
- [x] Operadores: inicio y entrega de turno (puntualidad / salidas anticipadas)
- [x] Filtros y ordenar debajo del selector de tipo, encima de imprimir
- [x] Calendario: rango personalizado, año completo, varios meses
- [x] Excel con formato profesional y gráficos
- [x] Horario de turno (entrada/salida) al registrar operador

## 4. Chat, notificaciones y minuta
- [x] Notificaciones push del chat
- [x] Notas de voz: reproducción
- [x] Chat operador ↔ administración independiente por administrador
- [x] Minuta compacta / en modal

## 5. Usuarios y custodios
- [x] Sección administradores con el mismo diseño de listas
- [x] Editar custodio no duplica en usuarios
- [x] Paginación en lista de custodios
- [x] Tipo de identificación (Cédula, Pasaporte, Cédula de Extranjería, …) en ingreso y formularios

## 6. Cierre de sesión y sincronización
- [x] Confirmación de salida solo si hay pendientes, con detalle
- [x] Estado de sincronización en tiempo real + «Sincronizar ahora»

## 7. Visitantes y configuración
- [x] Quitar icono de correo en visitantes; contacto (llamar, WhatsApp, Telegram, copiar) del custodio y del chofer
- [x] Telegram y WhatsApp de la empresa obligatorios en configuración e instalador

## 8. Licencias
- [x] Moneda (USD, COP, VES, EUR…) en el monto; planes a medida por funciones
- [x] Aviso en pantalla al administrador cuando la membresía está por vencer
- [x] Credenciales del cliente atadas a su instancia/dominio

## 9. Entregas, correos y PDF
- [x] Nombre y cédula de quien recibe en campos separados
- [x] Firma del custodio validada por la sala antes de la confirmación al cliente
- [x] Historial del correo en 5 columnas (Nivel, Hora, Ubicación, Novedad, Operador), responsivo, línea de tiempo, «Ver ubicación»
- [x] Imagen de mapa con la ruta en correos de inicio y entrega
- [x] Asunto/inicio con tono cercano + línea de tiempo de 3 estados
- [x] PDF del servicio con historial en 5 columnas

## 10. Primeros pasos y manuales
- [x] Primeros pasos en modales
- [x] Manual general + instructivo de uso + requisitos mínimos/recomendados de VPS

## 11. Actualizaciones y base de datos
- [x] Actualizar núcleo sin tocar base de datos ni configuración (verificar)
- [x] Qué archivos borrar tras instalar (instalar.php)

## 12. Integraciones
- [x] WhatsApp API (inicio, entrega, reenviar) con panel de plantillas activables
- [x] SMS solo en salida y entrega, con panel de activación

## Seguridad (AppSec)
- [x] robots.txt Disallow: / ; X-Robots-Tag noindex,nofollow ; meta robots
- [x] Todo exige sesión (excepto enlace público firmado)
- [x] Revisión SQL: solo consultas parametrizadas
- [x] Sesión, CSRF y permisos por rol en cada acción
- [x] LFI/RFI/deserialización/comandos; XSS
- [x] Bitácora de seguridad (fallos de ingreso, cambios de privilegios, transacciones, errores)
- [x] Cookies HttpOnly, Secure, SameSite=Strict; HSTS, CSP, X-Frame-Options, nosniff; forzar HTTPS
- [x] Consentimiento (Ley 1581 / GDPR), supresión y portabilidad de datos
- [~] PCI-DSS: no se almacenan tarjetas (pagos manuales; pasarela externa si se integra)
- [~] PSR-12 en código tocado
- [x] Archivos sensibles no accesibles; .htaccess reforzados
- [x] Cifrado AES-256-GCM de secretos (SMTP, Telegram, WhatsApp, SMS)
- [~] Cloudflare: recomendado (guía en el manual)

## GPS marca blanca
- [x] Tablas de dispositivos y posiciones + endpoint webhook (Teltonika/Concox vía pasarela); explicación TCP/UDP

## Revisión final (segunda pasada)
- [x] 2 pasos también por WhatsApp (plantilla de Autenticación)
- [x] Suprimir datos personales desde Usuarios, Custodios y Choferes
- [x] Apertura de enlaces de seguimiento: contador en el servicio y KPI en Analítica
- [x] Lista de En Ruta: guía y precintos destacados, placa en gris
- [x] Tipo de documento también en chofer y custodio del formulario de servicio
- [x] Excel con nombre «Informe_Cumplimiento_Ruta»
- [x] Correos del sistema con formato (pánico, código de acceso, restablecer clave, pruebas)
- [x] «Conductor» → «Chofer» en todo el sistema · minutas de entrada y salida en un renglón
- [x] Auditoría de endpoints: todos exigen sesión y rol, salvo ingreso, activación y recuperación (con límites de intentos), enlace público con código y GPS con clave por equipo

## Futuro (respondido, sin implementar ahora)
- [~] 13 Rastreo en segundo plano (app) · SMS oculto: no posible en iOS, restringido en Android
- [~] 14 Infraestructura escalable
- [~] KPIs: OTD, ETA, permanencia, desviaciones, eventos críticos, uptime, respuesta a alertas, apertura de links, POD

## Ajustes posteriores (3 y 4 de noviembre)
- [x] Salidas programadas: el servicio se edita en una ventana; «Iniciar ruta» exige chofer (nombre, documento, teléfono) y vehículo (placa, marca)
- [x] Paginación en administradores y visitantes
- [x] Optimización: API comprimida (−86 %), sincronización incremental del custodio, app minificada, caché de navegador
- [x] Panel de licencias: cierre de sesión robusto, verificación en dos pasos (app, correo, SMS, WhatsApp) con códigos de respaldo, actualizador con copia y restauración
- [x] Cierre de sesión: una foto rechazada ya no bloquea la cola; ventana propia con «Reintentar envío»
- [x] Teléfono, WhatsApp y Telegram del desarrollador en «Acerca de»; editables en el panel de licencias → Mis datos
- [x] Correo responsive: historial en 5 columnas en web y 1 columna con etiquetas en el celular (sin solapes aunque la app de correo ignore estilos; compatible con Outlook)
- [x] Celular: etiquetas cortas en la barra inferior, alertas solo en pantallas de operación, botones de las ventanas pegados abajo, usuarios como tarjetas, indicador de sincronización solo cuando hay algo pendiente

## Versión 1.5 (4 de noviembre)
- [x] Nombre Custodiapp – Control en cada kilómetro, editable en el panel de licencias → Mis datos
- [x] Integraciones y sistema en Más: correo, Telegram, SMS, WhatsApp, GPS, seguridad, bitácora, apps, actualizaciones, copias, restablecer; cada uno en ventana con mini instructivo
- [x] Menú del engrane simplificado (14 opciones visibles, el resto agrupado) sin perder funciones
- [x] Chat del custodio corregido (los mensajes se borraban al sincronizar); probado con 3 usuarios, texto y voz
- [x] Velocidad y demás datos del custodio en correo, Telegram, WhatsApp y aprobación
- [x] Liberación de sesión a 10 minutos
- [x] Ayuda: 10 problemas frecuentes nuevos
- [x] Datos de ejemplo: 30 de cada cosa y ejemplos en la configuración
- [x] Manual actualizado (instructivos de integraciones y cómo actualizar el panel)
- [x] GPS por placa: ubicación y velocidad automáticas en los reportes
- [x] Canales por destinatario (correo, Telegram, WhatsApp, SMS) en Destinatarios y en cada servicio; inicio y entrega automáticos por WhatsApp y SMS
- [x] Reporte con valores listos para custodio, operador y administrador: «En ruta · Sin novedad» (o «Inicio de ruta» si no ha salido)
- [x] Panel del custodio: teléfono del chofer con botones de llamar, WhatsApp, Telegram y copiar; el servicio se abre solo si es el único
- [x] Minutas de turno: entrada y salida del mismo operador en el mismo renglón (2 columnas), compactas, sin campos vacíos; datos de ejemplo con turnos de 12 h
- [x] Teléfonos con selector de código de país (predeterminado: el país elegido en la instalación) y nota de recomendación para el gateway Android
- [x] Detalle del servicio: pestaña Destinatarios con celular (WhatsApp/SMS), Telegram y botones de canal por persona; agregar y editar con celular
- [x] Ojo para mostrar u ocultar contraseñas en todo el sistema, el ingreso, el instalador y el panel de licencias
- [x] Panel de licencias: aviso claro si falta un archivo o hay un error de PHP; compatible con PHP 7.4
- [x] El service worker del sistema ya no intercepta el panel de licencias ni páginas PHP del mismo dominio (evita ERR_FAILED)
- [x] Cambio de clave de usuarios sin error 404; claves seguras (10+, mayúscula, minúscula, número) en sistema, instalador y panel
- [x] Teclado del celular ya no se abre solo al actualizar la pantalla
- [x] Imágenes del correo incrustadas (se ven aunque el servidor use IP o certificado propio)
- [x] Custodio: historial de servicios entregados; ubicación GPS y velocidad solo con «Mi ubicación»; ayuda propia
- [x] GPS asignado a chofer o custodio (sigue a la persona a su servicio en ruta); «Sin GPS» / «Con GPS en vivo» en los datos del servicio; GPS fuera del formulario de servicio; Mapa de GPS con todos los equipos (cada 60 s)
- [x] Panel de licencias: menú con formato (☰ en celular), ingreso centrado, «Actualizar» con actualizaciones de clientes y del panel, Clientes solo con clientes, Pasarelas separadas (correo, Telegram, SMS, WhatsApp), configuración inicial, selector de país, código por Telegram
- [x] SMS: Traccar SMS Gateway (solo token) y TextBee además de SMS Gateway for Android, Twilio y HTTP
- [x] Choferes y custodios muestran su GPS (o «Sin GPS · asignar»)
- [x] Minutas: texto listo con servicios en ruta, por salir y con novedad (entrada) y entregados del turno (salida); la minuta abre aunque no esté en la lista local
- [x] Enlace público y comprobante de entrega con mejor formato (íconos propios, línea de tiempo, comprobante con check y quién recibió)
- [ ] Panel del chofer (para servicios sin custodio) · siguiente versión
- [ ] Mapa de fondo en la imagen del recorrido del correo · siguiente versión
- [x] Mapa de GPS: ícono, buscador, paginación, servicio que lleva cada GPS (chofer/custodio/placa), trayecto desde la salida trazado en el mapa, km recorridos, velocidad máxima e historial de ubicaciones
- [x] GPS en la ficha del chofer y del custodio: «Activar GPS del teléfono» con identificador automático y único, datos para Traccar Client u OwnTracks y envío por WhatsApp; registro manual con identificador y nombre automáticos
- [x] Lista de servicios con vista Tarjetas / Compacta (En Ruta y Entregados)
- [x] Actualizador con pasos, confirmación «Actualización completada» y recarga
- [x] Formulario de contacto → panel de licencias (Mensajes) + correo/Telegram al proveedor
- [x] Marca (nombre, lema, logo, modo logo/texto/ambos, fondo claro) desde el panel de licencias, en sistema y panel
- [x] Menú principal en computador: arriba, lateral o barra flotante abajo
- [x] Mapa de GPS en el menú principal después de Entregados
- [x] Mapa de GPS: selector a la izquierda; puntos del historial marcados en el mapa
- [x] SMS y GPS: campos y manual propios para cada proveedor/tipo (GPSLogger y servidor Traccar agregados)
- [x] Seguridad de acceso dentro de «Seguridad de mi cuenta» (admin); sesión desde 5 min
- [x] Asistencia: filtros por operador y periodo
- [x] Minutas: entrada verde, salida roja
- [x] GPS de otra plataforma (equipo independiente) con enlace de seguimiento, desde la ficha del chofer/custodio
- [x] Aviso de configuración GPS se limpia al cambiar el tipo
- [x] Bitácora de seguridad legible (tarjetas) en Ver todo / Avisos / Críticos
- [x] Reporte desde la sala: «Ubicación del GPS» toma el GPS del custodio/chofer, no el del operador
- [x] GPS cada 15 min (guías, mapa con «Actualizar ahora», enlace del cliente, posición en vivo)
- [x] Botón visible «Vista del menú» para elegir arriba / lateral / barra abajo
- [x] Revisión de seguridad: límites del formulario de contacto, validación de enlaces y logos
- [x] Documentos con nombre/logo de la empresa; crédito de la app pequeño abajo, editable o removible por el superadmin (panel → Pie de créditos)
- [x] Buscador (nombre, cédula, placa) al elegir chofer/custodio en el servicio y al asignar el GPS; al asignar se llenan nombre y placa
- [x] Cambio rápido de camión del chofer: casilla en el servicio, en el registro del GPS y botón «Cambiar camión» en la tabla de equipos (actualiza la ficha del chofer)
- [x] GPS: intervalo de actualización por equipo (1–60 min, 15 por defecto) y trazado azul que une los puntos de cada equipo en el mapa
- [ ] Panel del chofer / formulario de ingreso del chofer para servicios sin custodio (pendiente)
- [x] Seguridad de mi cuenta reordenada: canal del código (automático, correo, SMS, WhatsApp, Telegram o todos) con botón Guardar, protección de datos y, al final, app de códigos (QR)
- [x] Código de verificación también por Telegram (si el usuario compartió su número con el bot); el usuario elige el canal
- [x] Quitado el campo «Código telefónico» de Configuración de la empresa (se deduce del país)
- [x] SMS Traccar: modo «Nube» (solo token) o «Red local» (IP + token); botón «Guardar configuración de SMS» junto a la prueba
- [x] Uso del servidor: CPU (carga y núcleos), memoria RAM, ancho de banda actual y acumulado, tiempo encendido (si el alojamiento lo permite)
- [x] Eliminar usuario (operador/visitante/custodio) de la base de datos con confirmación; «Quitar acceso» también confirma
- [x] Formulario de destinatario del servicio: campo de teléfono con indicativo bien acomodado (PC y móvil)
- [x] Visitante: contactos de chofer y custodio solo en «Datos del servicio»; mapa dentro del sistema (sin ir a Google); ubicación en vivo solo cuando faltan ≤ N km del destino (Configuración de la empresa → «Mostrar la ubicación en vivo… km», 30 por defecto)
- [x] Enlace público: íconos de contacto corregidos, mapa propio y colores del administrador (acento y barra)
- [x] Título de la pestaña: «Nombre – Slogan · Empresa» y favicon; ambos editables por el superadmin (panel de licencias → Mis datos → Favicon)
- [x] Panel del chofer: el administrador lo habilita en Usuarios → «+ Habilitar chofer»; entra con su cédula por la pantalla del custodio y ve los servicios sin custodio donde figura (reporta, chat, pánico)
- [ ] Sin sesión válida (token vencido) no se ve el sistema ni un instante: solo el formulario de ingreso.
- [ ] Cambiar logo/favicon/lema en el panel de licencias y ver el cambio en el sistema en ≤ 2-3 min (o al recargar).
- [ ] El correo de inicio/entrega muestra la ruta sobre mapa real (o esquema si no hay internet).
- [ ] Menú Camiones: registrar, editar, eliminar; el servicio permite buscar camión; la ficha del chofer no tiene placa; el recuadro del GPS recién registrado sale bajo el formulario.
- [ ] Ingreso con logo/lema/pie/versión; mapa GPS se refresca solo; listas en móvil como tarjetas; buscador en panel custodio/chofer; informe PDF con encabezado y sin cortes.
- [ ] Enlace público: encabezado con logo y nombre de la empresa (sin repetir «Seguimiento»).
- [ ] Correo: guía a la derecha del encabezado; botón de mapa solo si el reporte trae coordenadas; precintos resaltados y sin repetir datos (empresa, servicio, ruta); «Reportes anteriores» sin el actual.
- [ ] Correo móvil: en el historial la fecha y hora van a la derecha del nivel; en web siguen las 5 columnas.
- [ ] Móvil: tarjetas de Clientes/Choferes/Camiones/Custodios compactas, etiqueta a la izquierda y dato a la derecha.
- [ ] Salidas programadas: botón de vista compacta (una línea por salida).

- [ ] Login: pestaña «Chofer» visible, título «Ingreso de chofer», entra con cédula habilitada.
- [ ] Salidas programadas (móvil): vista compacta con selector pequeño y botón junto a cada fila.
