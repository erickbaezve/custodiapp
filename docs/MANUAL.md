# Manual de Custodiapp – Control en cada kilómetro

**Versión del manual:** 1.6 (paquete 1.6.49, actualizado el 8 de noviembre de 2026)
**Autor y soporte:** Erick Baez · erickbaezve@gmail.com
© 2026 Erick Baez · Desarrollador

Custodiapp es un sistema privado de monitoreo y custodia de carga crítica. Se instala en el servidor de cada empresa (cPanel, VPS, Google Cloud o Amazon), se maneja desde el navegador y funciona también sin internet: guarda los cambios en el equipo y los sincroniza al volver la señal.

---

## Índice

1. [Cómo está organizado el sistema](#1-cómo-está-organizado-el-sistema)
2. [Paquetes y archivos](#2-paquetes-y-archivos)
3. [Requisitos del servidor](#3-requisitos-del-servidor)
4. [Panel de licencias (superadministrador)](#4-panel-de-licencias-superadministrador)
5. [Instalar el sistema de un cliente](#5-instalar-el-sistema-de-un-cliente)
6. [Actualizar a una versión nueva](#6-actualizar-a-una-versión-nueva)
7. [Primeros pasos y configuración de la empresa](#7-primeros-pasos-y-configuración-de-la-empresa)
8. [Roles y accesos](#8-roles-y-accesos)
9. [Operación diaria](#9-operación-diaria)
10. [Monitoreo en Vivo, Modo TV y Mapa de GPS](#10-monitoreo-en-vivo-modo-tv-y-mapa-de-gps)
11. [Comunicación con el cliente](#11-comunicación-con-el-cliente)
12. [Catálogos y datos base](#12-catálogos-y-datos-base)
13. [GPS en vivo](#13-gps-en-vivo)
14. [Analítica, informes y Excel](#14-analítica-informes-y-excel)
15. [Mensajes, notificaciones, minutas y asistencia](#15-mensajes-notificaciones-minutas-y-asistencia)
16. [Integraciones y sistema](#16-integraciones-y-sistema)
17. [Seguridad y privacidad](#17-seguridad-y-privacidad)
18. [Mantenimiento](#18-mantenimiento)
19. [Marca y personalización](#19-marca-y-personalización)
20. [Trabajo sin conexión, sincronización y apps](#20-trabajo-sin-conexión-sincronización-y-apps)
21. [Errores frecuentes y cómo resolverlos](#21-errores-frecuentes-y-cómo-resolverlos)
22. [Preguntas frecuentes](#22-preguntas-frecuentes)
23. [Historial de versiones](#23-historial-de-versiones)
24. [Apéndices](#24-apéndices)

---

## 1. Cómo está organizado el sistema

| Pieza | Qué es | Quién la usa |
| --- | --- | --- |
| **Sistema del cliente** | La aplicación web (PHP + MySQL) instalada en el servidor de la empresa | Administrador, operadores, custodios, choferes, visitantes |
| **Panel de licencias** | Aplicación aparte (PHP, sin base de datos) del dueño del sistema: clientes, planes, funciones, pagos, dominio, actualizaciones, mensajes, marca | Superadministrador (usted) |
| **Apps** | Windows, Mac, Android e iPhone: son clientes del mismo servidor | Todos los roles |
| **Enlace público** | Página de seguimiento para el cliente final, sin usuario ni clave | Cliente final |

Flujo general: el superadministrador crea al cliente en el panel de licencias y le entrega la clave; el cliente instala su sistema; el sistema consulta el panel cada 5 minutos para verificar licencia, funciones, marca y actualizaciones.

## 2. Paquetes y archivos

| Archivo | Para qué sirve | Dónde va |
| --- | --- | --- |
| `rastreo-instalador.zip` | Instalar o **actualizar** el sistema de un cliente | Hosting del cliente, o panel de licencias → Actualizaciones |
| `rastreo-licencias.zip` | Panel del superadministrador | Su propio hosting, carpeta `licencias` |
| `rastreo-apps.zip` | Apps de Windows, Mac, Android e iPhone y `docs/API.md` | GitHub (genera los instaladores) |
| `custodiapp-proyecto.zip` | Proyecto completo (incluye la versión TypeScript en desarrollo, carpeta `ts/`) | Su computador o GitHub |
| `docs/MANUAL.md` | Este manual | — |

Todos estos archivos se entregan juntos en un solo paquete con la versión en el nombre, por ejemplo `Custodiapp-v1.6.34.zip`. El panel de licencias viene sin `.htaccess` (para que actualizar un panel antiguo no falle); en instalaciones nuevas copie `licencias-htaccess.txt` como `licencias/.htaccess`.

**Archivos del sistema del cliente** (carpeta `servidor/`): `index.html`, `app.js`, `app.css` (la aplicación), `rcc-offline.js` y `rcc-offline.css` (trabajo sin conexión y sincronización), `seguimiento.html/.js/.css` (enlace público), `sw.js` (caché y modo sin conexión), `api/` (API PHP), `lib/` (librerías), `cron.php`, `instalar.php`, `.htaccess`, `robots.txt`, `manifest.webmanifest`, `icons/`.

**Archivos que nunca se pisan al actualizar:** `config.local.php`, `lib/version.php` y la carpeta `datos/` (base interna, fotos, respaldos, clave maestra). La carpeta `licencias/` tampoco la toca el actualizador del sistema.

## 3. Requisitos del servidor

| | Mínimo (hasta ~30 camiones) | Recomendado (100+ camiones, varias salas) |
| --- | --- | --- |
| Servidor | cPanel compartido o VPS 1 vCPU · 1 GB RAM | VPS 2 vCPU · 4 GB RAM |
| Disco | 10 GB SSD | 40 GB SSD (fotos) o almacenamiento S3 / Cloud Storage |
| Software | PHP 8.1, MySQL 5.7 / MariaDB 10.4, extensiones `pdo_mysql`, `openssl`, `curl`, `gd`, `zip`, `mbstring` (para firmar licencias, `sodium`) | PHP 8.2–8.3 con OPcache, MySQL 8, cron cada 5 min |
| Red | HTTPS obligatorio (AutoSSL / Let's Encrypt) | HTTPS + **Cloudflare** (gratis: oculta la IP, protege de DDoS, firewall) |
| Receptor GPS TCP (Teltonika, Concox) | — | VPS con servidor Traccar (no funciona en cPanel compartido) |

Ejemplos de VPS: Hostinger KVM 2, DigitalOcean 2 GB, Google Cloud e2-small, AWS Lightsail 2 GB.

**Servidor web:** Apache (o LiteSpeed con `.htaccess`) funciona sin más. **Nginx y OpenLiteSpeed no leen `.htaccess`**: hay que añadir a mano las reglas de bloqueo (`datos/`, `lib/`, `config.local.php`, `cron.php`) y las cabeceras de seguridad. Están listas en `docs/HARDENING.md`; el propio sistema las verifica en **Más herramientas → Revisión de seguridad**.

## 4. Panel de licencias (superadministrador)

### 4.1 Instalación del panel
1. Suba `rastreo-licencias.zip` a `https://suempresa.com/licencias/` (PHP 8, sin base de datos).
2. Abra esa dirección: la primera vez crea su usuario y clave de superadministrador (con captcha propio, imagen SVG que genera el panel, sin servicios externos; el código sirve una vez y vence a los 10 minutos).
3. Active la verificación en dos pasos en **Seguridad** (app de códigos recomendada, correo, SMS o WhatsApp) y guarde los 8 códigos de respaldo.

### 4.2 Crear un cliente
**Nuevo cliente**: empresa, contacto, correo, teléfono, **plan**, **funciones habilitadas**, **monto y moneda** (USD, COP, VES, EUR, MXN, PEN, CLP, ARS, BRL, USDT), fecha pagada y días de gracia. Se genera la **clave de licencia**.

### 4.3 Planes y funciones (qué se puede activar o desactivar)
El plan es un punto de partida: al elegirlo se marcan las funciones, y usted puede marcar o desmarcar cualquiera (plan **A medida**). Las funciones son 17:

| Función | Qué habilita | Básico | Profesional | Total |
| --- | --- | :-: | :-: | :-: |
| Envío de correos | Correos al cliente, códigos de acceso | ✔ | ✔ | ✔ |
| Fotos | Fotos en reportes, entrega y logo | ✔ | ✔ | ✔ |
| Panel de custodios | Ingreso y panel del custodio y del chofer | ✔ | ✔ | ✔ |
| Telegram | Bot y avisos por Telegram | | ✔ | ✔ |
| WhatsApp | Compartir y API de WhatsApp | | ✔ | ✔ |
| Analítica | Pestaña y KPI de Analítica | | ✔ | ✔ |
| Descarga de Excel | Excel profesional | | ✔ | ✔ |
| Chat con custodios | Chat y notas de voz | | ✔ | ✔ |
| Monitoreo en Vivo | Mapa de camiones en ruta | | ✔ | ✔ |
| Seguimiento público | Enlace para el cliente y QR de entrega | | ✔ | ✔ |
| Informes PDF | Informe del servicio, PDF de GPS, informe de cumplimiento | | ✔ | ✔ |
| Minutas y asistencia | Minutas de turno, entrada/salida, bitácora de asistencia | | ✔ | ✔ |
| GPS | Equipos y posiciones GPS | | | ✔ |
| Mapa de GPS | Lista de equipos, trayecto y trazabilidad en PDF | | | ✔ |
| Modo TV | Pantalla de sala | | | ✔ |
| SMS automáticos | SMS de salida y entrega | | | ✔ |
| Archivo mensual | Descargar y limpiar meses entregados | | | ✔ |

- Una función **sin marcar** desaparece del menú y los botones del sistema del cliente (y el servidor rechaza el enlace público si está apagado). El cambio llega en unos **5 minutos**.
- Los clientes **creados antes de la v102** conservan las 6 funciones nuevas (Monitoreo, Mapa de GPS, Modo TV, Seguimiento público, Informes PDF y Minutas) **activas**: lo que no está registrado cuenta como activado. Para quitarlas, edite al cliente y desmarque.
- **Qué ve cada plan** (comprobado): **Básico** = Correo, Fotos y Panel de custodios; en Integraciones solo Correo, Seguridad, Bitácora, Apps, Actualizaciones y Copias. **Profesional** añade Telegram y WhatsApp, Analítica, Excel, Chat, Monitoreo, Seguimiento público, Informes PDF y Minutas. **Total** añade GPS, Mapa de GPS, Modo TV, SMS y Archivo mensual.
- **Cómo comprobar qué plan recibió un cliente**: en su sistema, Menú → Más herramientas → **Mi membresía** → «Funciones de su plan» muestra ✓ o ✕ en las 17 funciones. Si todo sale ✓ con un plan Básico, el panel no guardó el plan (suba la versión nueva del panel y pulse Guardar). **No hay que elegir plan al instalar**: el plan lo define la clave de licencia que se escribe en el instalador.
- **El plan manda**: si elige Básico, Profesional o Total y pulsa Guardar, el panel aplica exactamente las funciones de ese plan (aunque las casillas no se hayan marcado en pantalla). Para armar uno distinto, marque o desmarque casillas: el plan pasa a «A medida» y se respetan sus casillas.
- **Cuándo se ve el cambio en el cliente**: el sistema consulta el panel cada ~90 s; el usuario debe **recargar la página (Ctrl+F5)** para que el menú se redibuje. Esto requiere haber subido `rastreo-licencias.zip` (v102 o posterior).
- La tabla de planes es una referencia (constante `PLANES` en `licencias/lib.php`).

### 4.3.1 Precios de los planes (menú **Precios** del panel)
- **Precio mensual de cada plan** (Básico, Profesional, Total) y moneda de la lista.
- **Precio mensual por función** y una **tarifa base** opcional: sirven para cotizar el plan **A medida**, que no tiene precio fijo.
- Al crear o editar un cliente, el **monto mensual** se sugiere solo: el precio del plan elegido, o (en A medida) la tarifa base más la suma de las funciones marcadas. El monto siempre se puede **escribir a mano**; el sugerido solo aparece si el cliente aún no tiene monto o si cambia el plan o las funciones.
- Los precios son privados del panel: no se envían a las instalaciones de los clientes.

### 4.3.2 Qué controla cada función (verificado)
| Función apagada | Se oculta en el sistema | El servidor además… |
| --- | --- | --- |
| Envío de correos | Botón de correo | Rechaza el envío en cola |
| Fotos | Subida de fotos y logo | Rechaza la subida |
| Panel de custodios | Ingreso del custodio y del chofer | Rechaza el ingreso |
| Telegram | Opción en Integraciones, canal por destinatario, campo de usuario | No envía por Telegram |
| WhatsApp | Opción en Integraciones, canal por destinatario | No envía por la API |
| SMS | Opción en Integraciones, canal por destinatario | No envía SMS |
| Celular de destinatarios | Se oculta si no hay WhatsApp ni SMS | — |
| GPS | Equipos GPS, avisos «Sin GPS · activar» y Mapa de GPS | Rechaza posiciones y consultas de GPS |
| Mapa de GPS | Pestaña y menú | (depende de GPS) |
| Monitoreo, Modo TV, Analítica, Excel, Minutas, Archivo, Chat | Pestañas, menús y botones | Chat: rechaza mensajes |
| Seguimiento público | Enlace, QR y botón «Seguir mi carga» | Responde 403 al enlace |
| Informes PDF | Botones de informes y PDF de GPS | — |

### 4.3.3 Avisos al superadministrador y pagos reportados por el cliente
**Avisos** (menú **Avisos** del panel): reciba un correo y/o un mensaje de Telegram (con el bot de **Pasarelas**) cuando:
- un cliente está **por vencer** (usted elige cuántos días antes, de 1 a 30; se avisa una vez al comenzar la ventana, a los 3 días y al día antes);
- un cliente **no ha pagado** (venció) y cuando su sistema queda **bloqueado**;
- se **registra o aprueba un pago**;
- un cliente **reporta un pago** desde su sistema y espera su aprobación.
Cada tipo se activa o apaga por separado, y hay botón **Enviar aviso de prueba**. Los recordatorios se revisan solos como máximo una vez por hora, cuando cualquier sistema de cliente consulta la licencia o usted abre el panel: **no necesita tarea programada**. Si el envío falla (por ejemplo, el hosting no permite `mail()`), se reintenta en la hora siguiente. Si no llega el correo, revise spam o use Telegram.

**Registrar pago (en el sistema del cliente)**: en **Mi membresía**, el administrador del cliente pulsa **Registrar pago** e informa monto, referencia, método, fecha, meses que cubre y una nota. El aviso llega al panel como **Por aprobar** (la lista de clientes muestra «Pagos (n) · 1 por aprobar»). Usted lo revisa en **Pagos** del cliente y pulsa **Aprobar** (puede ajustar los meses; se extiende el vencimiento y el sistema vuelve a estar al día en unos minutos) o **Rechazar** con un motivo que el cliente ve en Mi membresía. Límite: 5 avisos pendientes por cliente. El archivo `pago.php` del panel recibe estos avisos (suba la versión nueva del panel).

### 4.4 Dominio autorizado
La clave queda atada al dominio del cliente en su primera conexión. Si se usa en otro sistema responde «licencia no válida» y el panel muestra **⚠ Uso en otro dominio**. Para mudar al cliente, edite el campo del dominio.

### 4.5 Acciones sobre el cliente
Registrar pago (meses, monto, referencia, método), Pagos (historial), Editar, Suspender / Reactivar, Nueva clave, Eliminar. Las instalaciones consultan el panel **cada 5 minutos**. El administrador del cliente ve un aviso **7 días antes** del vencimiento y el sistema se bloquea al terminar los días de gracia.

### 4.6 Firma de las licencias (Ed25519)
Cada respuesta de licencia va firmada con una clave privada que solo existe en el panel (`licencias/datos/firma.php`, se crea sola la primera vez). Cada instalación verifica con la clave pública, que fija en la primera respuesta válida. Se envía también el HMAC para instalaciones antiguas.
- **Respalde `licencias/datos/firma.php` junto con `licencias.php`.** Si se pierde y se genera otra, las instalaciones que fijaron la anterior rechazarán las respuestas. Para volver a fijarla, borre el ajuste `licencia_pub` en la instalación o defínalo en `config.local.php`.

### 4.7 Marca del programa (Mis datos)
Nombre del programa, lema, **logo** (PNG, JPG o WEBP; se ajusta a 96 px de alto), forma de mostrarlo (**Logo y nombre**, **Solo logo**, **Solo nombre**, con opción de fondo claro), favicon (64 px), datos de contacto y **pie de créditos** (mostrar pie, mostrar en documentos, texto propio con `{año}`, enlaces visibles). Llega a todos los clientes en unos 5 minutos; la pestaña muestra «Nombre – Slogan · Empresa».

### 4.8 Actualizaciones para los clientes
Suba `rastreo-instalador.zip`, indique la **versión** (debe ser **mayor** que la instalada) y una nota, y pulse **Publicar**. Ver sección 6.

### 4.9 Mensajes y contacto
El botón **Contacto** del sistema (pie de página y pantalla de ingreso) abre un formulario. Para «Quiero usar el sistema» o «Demostración» pide empresa, teléfono, país, vehículos, servicios al mes, si usa custodios y dónde lo instalaría. El mensaje llega a **Mensajes** del panel y al proveedor por correo (y Telegram si el bot está configurado en Pasarelas). Si el panel no responde, la instalación lo envía por su propio correo.

### 4.10 Actualizar el panel de licencias
- **Desde la 1.4**: **Actualizar panel** → suba `rastreo-licencias.zip` → escriba su clave → **Actualizar panel**. Se guarda una copia y puede restaurarla desde la misma página. Requiere `php-zip`. Sus clientes, pagos y claves (`datos/`) no se tocan.
- **Si es anterior a la 1.4**: reemplace a mano `index.php`, `api.php`, `lib.php`, `descargar.php`, `seguridad.php`, `.htaccess` y `robots.txt` dentro de `licencias/` (cPanel, FTP/SFTP o `scp`). **No borre `datos/`.**
- **El actualizador del sistema del cliente no actualiza el panel**: cada vez que el zip incluya cambios en `licencias/` (por ejemplo, las funciones nuevas de la v102) suba `rastreo-licencias.zip` al panel.

## 5. Instalar el sistema de un cliente

1. Cree el subdominio (por ejemplo `rastreo.cliente.com`) con HTTPS. Con Cloudflare, modo SSL **Full (strict)**.
2. Suba `rastreo-instalador.zip` a la carpeta del subdominio y extráigalo. Cree una base MySQL con su usuario.
3. Abra `https://rastreo.cliente.com/instalar.php`. El instalador revisa PHP 8.1+, extensiones y permisos y pide: base de datos, empresa, **WhatsApp y Telegram de la empresa**, país, administrador, licencia (dirección `https://suempresa.com/licencias/api.php` y la clave) y correo de salida (prueba obligatoria). Opcional: datos de ejemplo (30 de cada cosa, con chats).
   **Módulos del paso 2:** Empresa, Super administrador, Licencia, Correo, reCAPTCHA, Telegram, SMS, WhatsApp y equipo GPS. Cada uno tiene **Guardar** (valida y bloquea; estado «Guardado»), **Editar** (desbloquea; «Editando») y, en Licencia, Correo, Telegram, SMS, WhatsApp y GPS, **Probar** (prueba real; si sale bien pasa a «Guardado y comprobado»). Los botones Probar **nunca instalan**: la instalación solo ocurre con **Instalar**. Guía completa con capturas: `docs/Custodiapp-Manual-de-instalacion.pdf`.
4. Al terminar, el instalador queda **desactivado** (`datos/.instalado`).
5. **Tarea programada (cron)** cada 5 o 15 minutos: `php /ruta/cron.php`. Envía correos, SMS y WhatsApp en cola, hace el respaldo diario, verifica la licencia y ejecuta la limpieza automática.
6. Entre como administrador y complete **Primeros pasos**.

**Limpieza después de instalar:**

| Archivo | ¿Se puede borrar? |
| --- | --- |
| `instalar.php` | **Sí.** Ya está desactivado; borrarlo elimina el riesgo. Las actualizaciones no lo vuelven a crear si usted lo borró. |
| `config.ejemplo.php` | Sí. |
| `herramientas/` (si la subió) | Sí. |
| `config.local.php`, `datos/` | **Nunca.** `datos/.clave_maestra` descifra las contraseñas guardadas: inclúyala en los respaldos del servidor. |

**Con nginx:** copie las reglas de `docs/HARDENING.md` (bloqueo de `datos/`, `lib/`, `config.local.php`, `cron.php` y cabeceras de seguridad) y recargue nginx.

**Con Docker:** hay `Dockerfile` y `docker/` para Cloud Run, App Runner, ECS o `docker compose` en un VPS.

## 6. Actualizar a una versión nueva

1. Panel de licencias → **Actualizaciones para los clientes** → suba el zip, escriba la versión (mayor que la instalada) y la nota → **Publicar**.
2. En el sistema del cliente: **Más → Integraciones y sistema → Actualizaciones** (o Menú → **Mi membresía**) → **Actualizar ahora** (o **Buscar actualización ahora** para no esperar los 5 minutos).
3. Se abre una ventana con los pasos: verificar versión, descargar, **crear copia de seguridad**, instalar. Al terminar dice **«Actualización completada»** y la página se recarga. Si el servidor corta por tiempo de espera, la ventana sigue consultando el avance. Si algo falla, indica la causa y queda la versión anterior (copia «antesactualizar» en Copias de seguridad).

**Qué instala el actualizador:** todos los archivos del zip (incluidos `app.js`, `app.css`, `rcc-offline.css`, `seguimiento.*`, `.htaccess`, `sw.js`), **excepto** `config.local.php`, `lib/version.php`, `datos/` y `licencias/`. Las tablas nuevas de la base se crean solas al primer uso, sin borrar nada.

**Qué no hace:** no actualiza el panel de licencias (4.10) ni las cabeceras de nginx (se ponen a mano), ni las apps de escritorio y móvil.

**Después de actualizar:** Ctrl+F5 en cada equipo para tomar la versión nueva (el navegador puede conservar la anterior unos minutos). La versión se ve bajo el logo («v1.6.x»).

**Si después de actualizar ve la versión anterior o se queda en «Cargando…»:**
- Menú (engranaje) → **Borrar caché del navegador** (al final del menú): borra los archivos guardados de la aplicación y recarga. **No** borra los cambios pendientes de enviar ni su sesión.
- Si la pantalla se queda en «Cargando…» más de 12 segundos, aparece sola el botón **Borrar caché y recargar**. También sale en la ventana «Actualización completada».
- Desde esta versión, cuando el servidor informa una versión distinta a la que el equipo tenía, el sistema borra la caché y se recarga una sola vez. La primera vez que actualice a esta versión todavía hace falta Ctrl+F5 (la versión anterior no trae esta función).
- Las tipografías de Google ya no bloquean la carga: si esa red no responde, el sistema abre igual.

**Instalación manual (FTP):** suba el zip completo y extraiga, sin tocar `datos/` ni `config.local.php`.


## 7. Primeros pasos y configuración de la empresa

En la pantalla principal, **Primeros pasos** abre cada tarea en una ventana: datos de la empresa (logo, nombre y un medio de contacto), primer operador, primer custodio, primera ruta, primer punto de control, destinatarios y bot de Telegram.

**Configuración de la empresa** (solo datos de la empresa, en acordeón: Identidad abierta; Datos legales, Contacto, Operación y Correo al cliente cerradas). Operación incluye:
- Minutos para marcar «demora excesiva» en una parada.
- Tolerancia de llegada al turno.
- «Mostrar la ubicación en vivo al cliente cuando falten (km)» (30 por defecto).
- «Actualizar el Mapa de GPS automáticamente cada» 1, 2, 5, 10 o 15 minutos (1 por defecto).
- Colores del enlace público y del panel del visitante (**solo el administrador** define colores).

**Integraciones y sistema** (Más → Integraciones y sistema): correo de salida, Telegram, SMS, WhatsApp API, equipos GPS, seguridad de acceso, bitácora, conectar apps, actualizaciones, copias de seguridad y restablecer. Cada opción abre en su ventana con un mini instructivo (sección 16).

## 8. Roles y accesos

| Rol | Entra por | Qué hace |
| --- | --- | --- |
| **Administrador** | Pestaña Usuario | Todo: configuración, usuarios, integraciones, analítica, limpieza, copias, colores. Ve sus chats con operadores. |
| **Operador** | Pestaña Usuario | Todo lo operativo (servicios, reportes, catálogos, monitoreo, minutas); no toca configuración, invitaciones ni perfiles ajenos. Marca entrada y salida de turno. |
| **Custodio (escolta)** | Pestaña Custodio (con su cédula) | Ve solo sus servicios asignados: ingresa reportes, chatea con la sala, registra entrega (la sala valida la firma). |
| **Chofer** | Pestaña Chofer (con su cédula) | Ve los servicios sin custodio en los que figura como chofer; reporta igual que el custodio. Habilitación: Usuarios → Invitar → rol «Chofer» (debe estar registrado con cédula en Choferes). |
| **Visitante** (cliente) | Usuario propio o enlace público | Consulta el avance de sus cargas con los colores que define el administrador. El enlace público no requiere usuario. |
| **Superadministrador** | Panel de licencias | Clientes, planes, funciones, pagos, actualizaciones, marca. |

**Invitar usuarios:** Usuarios → Invitar → rol → se envía un código de invitación (un solo uso). Cada usuario acepta la autorización de datos personales al primer ingreso. **Una sesión por usuario** a la vez (ver sección 17).

## 9. Operación diaria

**Pestañas:** Intinerario · En Ruta · Reportes en ruta (en el celular «Reportes de ruta») · Entregados · Mapa de GPS · Más (Analítica, Monitoreo en Vivo, Modo TV, Clientes, Choferes, Camiones, Custodios, Destinatarios, Rutas y puntos, Minutas, Usuarios). Al abrir sesión, administrador y operador ven primero Salidas; tocar el logo o el nombre vuelve al inicio.

### 9.1 Intinerario
Servicios creados que aún no salen (pueden no tener chofer o custodio; avisa «Falta chofer / custodio»). **🚚 Iniciar ruta** registra la salida: el servicio pasa a **En Ruta** y sale el correo «Vamos en camino con tu carga 🚛». Vista compacta disponible (en móvil el botón queda arriba a la derecha).

### 9.2 Crear un servicio
Formulario en acordeón (cada sección se abre/cierra y muestra su resumen; «Pendiente» si falta un dato obligatorio): guía, cliente, ruta guardada u origen/destino, **paradas programadas** (una por línea), **salida estimada**, camión (se busca por placa o marca; una placa nueva se guarda sola en Camiones), precintos (o **Sin precinto**), conductor y custodio con buscador por nombre, cédula o placa, frecuencia de reporte y destinatarios (correo, Telegram, celular para SMS/WhatsApp). Si cambia la placa de un chofer ya registrado, marque «Actualizar el camión del chofer en su ficha».

### 9.3 Reportes
- **Mi ubicación** (custodio/chofer) toma el GPS del teléfono y escribe el **punto de control más cercano** («A 1,2 km de Punto de control Peracal (Troncal 5)»); si no hay uno cerca, escribe la vía y el pueblo. Siempre se puede corregir.
- **Ubicación del GPS** (operador/administrador): toma la última posición del GPS del **custodio** o del **chofer** del servicio (o del equipo de la placa), **nunca** la del computador de la sala. Indica de quién es, hace cuánto llegó y la velocidad; avisa si tiene más de 30 minutos. Con 2 o más GPS, «GPS a reportar» permite elegir cuál (por defecto el más reciente).
- **Velocidad** y **kilómetro / referencia de vía**.
- **Tipo de evento**: Paso por punto de control, Parada autorizada, Abastecimiento, **Parada no autorizada**, Demora excesiva, Reanuda la marcha, Colocación o cambio de precintos, etc.
- **Permanencia**: al reanudar se agrega «Permanencia: 1 h 05 min en …»; si supera el umbral, **DEMORA EXCESIVA**.
- **Precintos** colocados o cambiados en ruta reemplazan los del servicio.
- El reporte se organiza en acordeón: abiertos «Ubicación y estado» y «Evento y detalle»; cerrados «Velocidad y vía», «Precintos» y «Fotos». El custodio envía y la sala aprueba en **Reportes en ruta**.

### 9.4 Avisos de vía
**⚠ Aviso de vía** en el detalle: informa al custodio lo que viene (protesta, cierre, retén, clima). Queda en el servicio, el panel del custodio, su chat y el Modo TV. Puede enviarse a todos los servicios de la misma ruta.

### 9.5 Entrega
**✅ Registrar entrega**: nombre de quien recibe, **tipo y número de documento**, firma en pantalla y fotos de precintos. Si la registra el custodio, la **sala valida la firma** antes de enviar la confirmación. El correo de entrega lleva un **código QR** (función Seguimiento público) con la prueba de entrega; el cliente puede **calificar de 1 a 5 estrellas** (se ve en el detalle y en Analítica).

### 9.6 Listas, búsqueda y vistas
En **En Ruta** y **Entregados**: buscador, mes, **Tarjetas** o **Vista compacta** (se recuerda en cada equipo), Filtros y Ordenar. Entregados incluye **Archivo mensual** (descargar y limpiar meses; función «Archivo mensual»). Menú principal en computador: **Arriba**, **Lateral** (solo íconos, se despliega al pasar el mouse) o **Barra abajo**, con el botón «Vista del menú» o en Preferencias. En el celular el menú va abajo (Salidas, En Ruta, Reportes, Entregados, Más).

### 9.7 Compartir
Botones con íconos: 🔗 enlace público, correo, WhatsApp, Telegram y SMS. El enlace público (función Seguimiento público) dura hasta 7 días después de la entrega, muestra siglas grandes de la ruta, avance en 3 pasos, precintos y la **ubicación en vivo** cuando el camión tiene GPS y está a menos de N km del destino. **SMS** y WhatsApp/Telegram por API solo van a los destinatarios con ese canal marcado en el servicio.

## 10. Monitoreo en Vivo, Modo TV y Mapa de GPS

### 10.1 Monitoreo en Vivo (función «Monitoreo en Vivo»)
Mapa de todos los camiones en ruta con la empresa destacada, ruta y guía; usa la posición GPS en vivo cuando existe. **Al tocar un camión (en el mapa o en la lista) se muestra solo la ruta de ese servicio**: origen, destino, paradas y camión, con un resumen (placa, chofer, custodio, ubicación, novedad). **«Ver todos los camiones»** vuelve a la vista general; **«Abrir el servicio»** abre el detalle. Sin internet para los mosaicos del mapa, se dibuja un esquema.

### 10.2 Modo TV (función «Modo TV»)
Pantalla de sala: empresa, guía, ruta abreviada grande y completa debajo, «Alertas y Eventos en Ruta» y avisos de vía. Los nombres largos de empresa se cortan en 2 líneas y la guía siempre queda dentro de la tarjeta.

### 10.3 Mapa de GPS (función «Mapa de GPS»; requiere GPS)
Lista de equipos a la izquierda y mapa a la derecha, con buscador (persona, placa, guía o cliente) y paginación. Muestra a quién está asignado el equipo, si está **En línea** (señal de menos de 20 min) y el servicio que lleva. Al elegir uno traza el **trayecto desde la salida** (o las últimas 12 h) con km recorridos, velocidad máxima e **historial de ubicaciones** (📍 ubica el punto; cada punto abre en Google Maps). Colores: verde salida, gris detenido, rojo más de 90 km/h. Se actualiza solo según Configuración → Operación.
**Trazabilidad en PDF** (función «Informes PDF»): periodo (servicio, 24 h, 48 h, 7 días, hoy, un día, rango de fecha y hora), agrupar por hora/día/sin agrupar, detalle (todas o una cada 5/15/30/60 min), velocidad mínima, incluir mapa e historial. El PDF trae encabezado con la marca de la empresa, datos del servicio, totales (distancia, posiciones, velocidades, tiempo en movimiento y detenido), mapa OpenStreetMap con el trazado coloreado por velocidad (requiere internet al imprimir), resumen y listado.

## 11. Comunicación con el cliente

### 11.1 Correos de reporte
Se envían al iniciar la ruta, en los reportes y en la entrega. Llevan el nombre y el logo de la **empresa que paga la membresía** (no «Custodiapp»), asunto cercano, barra de 3 estados (Iniciando ruta → En ruta → Entregado), siglas de la ruta una sola vez arriba, imagen de la ruta con mapa real (OpenStreetMap), botón **Seguir mi carga en vivo** (función Seguimiento público), «Datos del servicio» (placa, chofer, custodio, quién reportó), resumen del viaje en 4 columnas (2 × 2 en celular), precintos y el historial en 5 columnas (Nivel, Hora, Ubicación, Novedad, Reportó) que en el celular pasa a una columna. «Ver en Google Maps» solo aparece si el reporte trae coordenadas. Los textos de inicio y entrega se ven más grandes en la web.

### 11.2 Darse de baja
Todos los correos de reportes llevan en el pie un enlace pequeño **«Darse de baja de estos correos»**. La persona escribe su correo y el sistema lo marca **«Dado de baja»** en todos los servicios donde figura y en las listas de destinatarios automáticos, **sin borrar** nombre, teléfono ni otros datos. Si pide volver a recibirlos, el administrador la marca de nuevo en el servicio (pestaña Destinatarios); al marcarla se quita la baja. Los servicios nuevos ya no la activan por defecto. Los correos enviados antes de la v100 no tienen el enlace.

### 11.3 Destinatarios y canales
Cada destinatario tiene correo, Telegram y un celular (para WhatsApp y SMS) con cuatro botones. Lo marcado en Destinatarios es el predeterminado; en cada servicio se activa o apaga cada canal solo para ese servicio.

### 11.4 Telegram
Bot propio (@BotFather → `/newbot`): token en Integraciones; agregue el bot al grupo de la sala y que cada destinatario escriba `/start`.

### 11.5 SMS
Con su celular Android (app «SMS Gateway for Android», sms-gate.app, línea **prepago dedicada**), Traccar SMS Gateway, TextBee, Twilio u otra pasarela HTTP (cada una muestra su manual al elegirla). Solo se envía SMS en la **salida** y la **entrega**. Protección: espera variable de 10–20 s, tope por hora y **tope diario (150 por defecto)** con contador «SMS hoy: X de 150» que se reinicia a las 12:00 a. m.; los números que fallan 3 veces no se reintentan; botón **Pausar envíos**. Texto de máx. 150 caracteres sin acentos.

### 11.6 WhatsApp API (Meta)
En Meta Business cree la app de WhatsApp, registre el número y apruebe plantillas de categoría «Utilidad» con 4 parámetros (`{{1}}` nombre, `{{2}}` guía, `{{3}}` ruta, `{{4}}` hora): `inicio_servicio`, `entrega_servicio`, `reporte_servicio`; para el código de 2 pasos, `codigo_acceso` en **Autenticación**. Pegue Phone Number ID y token permanente, active cada plantilla y **Enviar prueba**. «Últimos envíos» se muestra por canal.

## 12. Catálogos y datos base

- **Clientes**, **Choferes** (cédula, teléfono; sin placa porque no siempre maneja el mismo camión), **Camiones** (placa, marca, modelo, tipo, color, empresa), **Custodios**, **Destinatarios**, **Rutas habituales** (origen, destino, paradas) y **Puntos de control**.
- En el celular las listas son tarjetas.
- **Custodios (1.6.37)**: marca y modelo exacto del vehículo, «Custodio armado», vencimientos de licencia, SOAT / seguro todo riesgo, revisión tecnomecánica y permiso / porte, y fotos: licencia (adelante y atrás), vehículo (adelante, atrás, lado izquierdo y lado derecho), tarjeta de propiedad (adelante y atrás), SOAT y revisión tecnomecánica. **Choferes**: correo y Telegram (para el código de ingreso) y fotos de la licencia. Los custodios también tienen Telegram (1.6.38). **Camiones**: fotos del camión (adelante, atrás y lados, desde 1.6.39), SOAT, revisión tecnomecánica y sus fotos con la tarjeta de propiedad.
- **Vencimientos a la vista**: en las listas de Custodios, Choferes y Camiones cada documento vencido aparece en rojo («venció») y el que vence en 15 días o menos en naranja; si todo está al día se ve «Documentos al día». También entran en el aviso general de documentos por vencer.
- **Ficha en PDF**: botón «PDF» en cada custodio o chofer (y «Descargar PDF» al editarlo): datos, vencimientos y todas las fotos del perfil, la licencia y el vehículo.
- **Destinatarios por cliente**: cada destinatario se relaciona con uno o varios clientes (obligatorio, salvo que se asigne a todos los servicios nuevos). Al crear un servicio y elegir el cliente, sus destinatarios se agregan solos. Los que no tienen cliente aparecen marcados «Sin cliente».
- **Servicios**: casilla «Custodio armado en este servicio» (se marca sola al elegir un custodio armado) y distintivo «Armado» en el detalle.
- **Fotos por carpetas**: cada foto se guarda en la carpeta de la sección donde se subió (custodios, choferes, camiones, reportes, servicios, clientes, firmas, logos, chat, general). En Almacenamiento de fotos se filtra por carpeta y «Comprimir fotos guardadas» puede limitarse a la carpeta elegida. Las fotos anteriores a la 1.6.37 quedan en «Anteriores (sin carpeta)».
- **Datos de ejemplo** (instalador o Más herramientas): 30 de cada cosa, 20 camiones, 12 puntos de control, asistencia de 3 operadores (6 días), 3 meses de archivo y chats. «Borrar datos de ejemplo» los quita. Los equipos GPS no se simulan.
- **Suprimir datos** de una persona (Usuarios, Custodios, Choferes): pide un código de confirmación al administrador.

## 13. GPS en vivo (función «GPS»)

Integraciones → **Equipos GPS** → Registrar equipo (identificador, nombre, tipo y la persona: chofer o custodio por cédula). Se muestra la **clave una sola vez** y el manual del tipo elegido, con botón Copiar:
- **OwnTracks** (Android/iPhone): Modo HTTP · URL `https://su-sistema/api/index.php?r=gps` · Usuario = identificador · Clave.
- **Traccar Client**: Servidor `https://su-sistema/api/index.php?r=gps&k=CLAVE` · identificador · frecuencia **900 s (15 min)**.
- **GPSLogger** (15 min), **Teltonika** (900 s) y **Concox** (`TIMER,900#`): TCP hacia un **servidor Traccar** en un VPS con reenvío a `…?r=gps&k=CLAVE`.
- **GPS de otra plataforma** (Wialon, GPS Gate, Navixy, Satrack, Detektor, Cartrack…): escriba la plataforma y pegue su enlace de seguimiento; aparece «Abrir en (plataforma)». Si la plataforma reenvía posiciones (webhook), el punto también se ve en el mapa de Custodiapp.
- El GPS queda anclado a la **persona** (cédula), no al camión: su posición aparece en el servicio que tenga en ruta con cualquier camión. «Cambiar camión» se hace desde Equipos GPS.
- Cada posición se guarda en el historial; el servicio se actualiza como máximo cada 2 minutos. El reporte toma posición y velocidad del GPS si tiene menos de 15 minutos («Posición del GPS de: Chofer/Custodio Nombre»).
- Permiso de ubicación «Siempre» y sin ahorro de batería en el teléfono. Sin señal, el equipo guarda y reenvía.

## 14. Analítica, informes y Excel

### 14.1 Analítica (función «Analítica»)
Pestañas **Servicios, Operadores, Custodios, Choferes, Clientes, Camiones y Rutas**; a la derecha, en la misma línea, **Filtros** y **Ordenar**. En todas menos Servicios hay un **buscador** para ver la estadística individual de un camión (placa), custodio, chofer, ruta o cliente. Calendario: mes, día, **arrastrar sobre los días para un rango**, año completo, últimos 3/6/12 meses o Desde–Hasta. KPI: entregas dentro del tiempo estimado, prueba de entrega (POD), satisfacción, novedades críticas, tiempo de viaje. Custodios: paradas, accidentes y fallas. Operadores: **puntualidad de turnos**.

### 14.2 Excel (función «Descarga de Excel»)
**Descargar Excel** genera un archivo profesional con encabezados, filtros, fila fija y gráficos.

### 14.3 Informes PDF (función «Informes PDF»)
- **Informe del servicio**: encabezado de la empresa, franja «Iniciando ruta → En ruta → Entregado», siglas grandes, precintos bajo la ruta y tabla de historial ajustada a A4.
- **Informe de cumplimiento de ruta** (botón bajo los filtros de Analítica).
- **PDF de trazabilidad GPS** (sección 10.3).

## 15. Mensajes, notificaciones, minutas y asistencia

- **Chat con custodios** (función «Chat con custodios»): texto y **notas de voz**; permita el micrófono (en iPhone quite el modo silencio). El operador tiene un chat independiente con cada administrador, y cada administrador ve solo los suyos.
- **Notificaciones** del sistema: se pide permiso en el primer toque; Preferencias permite apagar push, reporte atrasado y avisos del custodio.
- **Minutas y asistencia** (función «Minutas y asistencia»): el botón de turno marca **▶ Entrada / ■ Salida** (entrada en verde, salida en rojo); la minuta de turno se lista de forma compacta y **Ver** la abre completa. La **Bitácora de asistencia** filtra por operador y por periodo (24 h, 7 días, 30 días).
- **Sincronización** (sección 20).

## 16. Integraciones y sistema

| Integración | Instructivo corto |
| --- | --- |
| **Correo (SMTP)** | Elija proveedor; Gmail/Yahoo exigen contraseña de aplicación (con verificación en dos pasos); con correo propio use el SMTP de su proveedor (por ejemplo `mail.su-dominio.com`, puerto 465 SSL). En Google Cloud o Amazon el puerto 25 suele estar bloqueado: use 465 o 587. Guarde y envíe una prueba. |
| **Telegram** | Sección 11.4. |
| **SMS** | Sección 11.5. |
| **WhatsApp API** | Sección 11.6. |
| **Equipos GPS** | Sección 13. |
| **Seguridad de acceso** | Tiempo de liberación de sesión inactiva (desde 5 minutos hasta 8 horas), verificación en 2 pasos. |
| **Bitácora de seguridad** | Tarjetas con nivel (info/aviso/crítico), evento, fecha, detalle, usuario e IP; filtros Ver todo, Avisos, Críticos. |
| **Actualizaciones** | Sección 6. |
| **Copias de seguridad** | Respaldo diario automático (cron) y manual; se conserva la cantidad que defina en Limpieza. |
| **Conectar apps** | Dirección del servidor para las apps. |

**Menú → Más herramientas → Limpieza, optimización y uso:** comprimir fotos, limpieza de archivos viejos, compactar base, **Revisión de seguridad** y uso del servidor. Las fotos se comprimen también al subirlas según la calidad elegida (el logo PNG conserva transparencia).

## 17. Seguridad y privacidad

- **Indexación bloqueada**: `robots.txt`, `X-Robots-Tag: noindex, nofollow` y meta robots. Todo exige sesión, salvo el enlace público con código secreto.
- **Verificación en dos pasos** para administradores, operadores y visitantes: app de códigos (QR), SMS, WhatsApp, Telegram o correo; cada usuario elige «¿Dónde recibir el código?» en Menú → Seguridad de mi cuenta. Opción «pedir el código siempre».
- **Una sesión por usuario**: para entrar en otro equipo hay que cerrar la actual. El administrador puede **Cerrar sesiones** (y quitar la app de códigos) desde Usuarios. Una sesión sin uso se libera sola (5 min a 8 h, configurable).
- **Cifrado**: códigos de verificación (y la clave del panel de licencias) con bcrypt; secretos (correo, Telegram, WhatsApp, SMS, base) con AES-256-GCM; la clave maestra está en `datos/.clave_maestra`.
- **Licencias firmadas** con Ed25519 (sección 4.6) y **CSP sin `unsafe-inline`** en scripts: la interfaz está en `app.js`/`app.css`; un script inyectado no se ejecuta.
- **Cabeceras**: HSTS, CSP, X-Frame-Options DENY, nosniff, Cross-Origin, cookies HttpOnly + Secure + SameSite=Strict, redirección a HTTPS, sin `X-Powered-By`.
- **Datos personales** (Ley 1581 de 2012 / RGPD): autorización informada al primer ingreso, descarga de mis datos y **Suprimir datos**.
- **Permiso por foto** según el rol y límite de subidas masivas.
- **Revisión de seguridad**: comprueba desde el servidor que `config.local.php`, `lib/`, `cron.php`, `datos/` y la base no se puedan descargar, HTTPS, `display_errors`, `expose_php` y versión de PHP; muestra las reglas de nginx.
- **Pagos**: el sistema no procesa ni guarda tarjetas (PCI-DSS en la pasarela).
- **Baja de correos** pública (11.2): solo marca la baja; no expone datos.

Detalle técnico: `docs/HARDENING.md` y `docs/SEGURIDAD.md`.

## 18. Mantenimiento

- **Cron** cada 5 o 15 minutos: `php /ruta/cron.php` (cola de correos/SMS/WhatsApp, respaldo diario, licencia, limpieza automática).
- **Limpieza de archivos viejos**: frecuencia **solo manual**, **cada mes** o **cada 90 días**; plazos para fotos y firmas (3/6/12/24 meses), notas de voz, posiciones GPS, bitácora y copias a conservar. Muestra qué se borraría y cuánto libera; «Limpiar ahora» pide confirmación. **Nunca** se tocan servicios, reportes escritos, informes, usuarios ni el logo.
- **Rendimiento**: respuestas gzip (110 KB → 15 KB); en nginx agregue `gzip on; gzip_types text/css application/javascript application/json;`. Interfaz minificada si hay Node con `terser` y `clean-css` al construir. Sincronización incremental (el custodio solo descarga sus servicios). Íconos en caché 30 días; la app se revalida en cada carga.
- **Respaldos del servidor**: incluya `datos/` y `config.local.php`; en el panel, `licencias/datos/` (incluida `firma.php`).
- **Fotos**: la dirección es `api/index.php?r=foto&id=…` (no depende de reglas `.htaccess`). Si no se ven: suba de nuevo el logo, verifique que el plan incluya Fotos y que `datos/` tenga permiso de escritura.

## 19. Marca y personalización

**Paletas (v110).** Menú → Más herramientas → Personalización ofrece 22 combinaciones (oscuras, claras y de color) y selectores libres para el color principal y la barra superior. Si la barra es clara, el sistema pone texto, iconos y menús en oscuro automáticamente. El logo del encabezado y de «Acerca de» se muestra sobre un recuadro oscuro (o blanco si activó «fondo blanco» en el panel de licencias) para que un logo blanco se vea en cualquier tema.

- **Marca del programa** (panel → Mis datos): nombre, lema, logo, forma de mostrarlo y favicon; se aplica al sistema y al panel. El logo se ve sin deformar (alto 38 px, ancho hasta 170 px) y «Acerca de» lo muestra. La instalación refresca su caché cada 90 s y se redibuja sola (consulta cada 2 min); recargue para verlo de inmediato.
- **Marca de la empresa cliente**: logo y nombre en informes, PDF, correos y página pública. El crédito de la app va abajo, pequeño; el superadministrador lo edita o quita en **Pie de créditos**.
- **Colores**: los define solo el administrador (enlace público y panel del visitante). Hay tema claro/oscuro y barras de desplazamiento con el estilo del sistema.
- **Título de la pestaña**: «Nombre – Slogan · Empresa».
- **Ingreso**: muestra logo, nombre, lema, versión y pie del desarrollador; con reCAPTCHA activo la tarjeta se ajusta a los 304 px de la casilla y la deja centrada. Tres pestañas: Usuario | Custodio | Chofer.

## 20. Trabajo sin conexión, sincronización y apps

- La interfaz guarda todo en el equipo (IndexedDB) con una cola de cambios y sincroniza con `api/index.php?r=sync` al volver la señal. El indicador inferior muestra «Sincronizado» o «N cambios por enviar · Sincronizar ahora» (Menú → 🔄).
- Al cerrar sesión solo se avisa si hay reportes, fotos, chats o servicios sin subir; se envían los pendientes en varias rondas.
- Al abrir con sesión guardada, primero se valida con el servidor (4 s); sin conexión se usa la caché.
- El audio funciona offline gracias al soporte de rangos de bytes (206) del service worker.
- **Apps** de Windows, Mac, Android e iPhone: son clientes del servidor, piden la dirección la primera vez, y se generan en GitHub → Actions → Instaladores. El rastreo continuo en segundo plano se logra con OwnTracks o Traccar Client.

## 21. Errores frecuentes y cómo resolverlos

### 21.1 Acceso y sesión
| Síntoma | Causa probable | Solución |
| --- | --- | --- |
| «Ya tiene una sesión abierta» | Sesión única por usuario | Cierre sesión en el otro equipo; o el administrador usa Usuarios → **Cerrar sesiones**; o espere el tiempo de liberación. |
| No llega el código de 2 pasos | Spam, canal no configurado, hora del teléfono | Revise spam; elija otro canal en «¿Dónde recibir el código?»; use la app de códigos (hora automática en el teléfono); en Telegram abra el bot y comparta su número. |
| Perdí el teléfono de la app de códigos | — | El administrador entra a Usuarios y quita la app de códigos; en el panel de licencias use un código de respaldo. |
| Sistema bloqueado / «licencia no válida» | Licencia vencida, suspendida o usada en otro dominio | Registrar pago o reactivar en el panel; si cambió de dominio, edite el campo **dominio** del cliente. |
| Licencias rechazadas tras restaurar el panel | Se perdió `licencias/datos/firma.php` | Restaure ese archivo; o borre el ajuste `licencia_pub` en la instalación (4.6). |
| Captcha del ingreso desalineado o no carga | Caché antigua o sin acceso a Google | Ctrl+F5; verifique que el servidor del cliente llegue a google.com/recaptcha. |
| Pantalla del panel «ERR_FAILED» | Caché del navegador (sistema y panel en el mismo dominio) | Ventana de incógnito; abra el sistema y Ctrl+F5; si persiste, Configuración del sitio → Borrar datos. |

### 21.2 Instalación y actualización
| Síntoma | Causa | Solución |
| --- | --- | --- |
| Actualizar no ofrece la versión | El número publicado no es **mayor** que el instalado | Publique con versión mayor; use «Buscar actualización ahora». |
| La actualización se corta | Tiempo de espera del servidor | La ventana sigue consultando; si falla queda la versión anterior (copia «antesactualizar»). Suba `max_execution_time`. |
| Tras actualizar se ve la versión vieja o queda en «Cargando…» | Caché del navegador / service worker | Menú → **Borrar caché del navegador**; o Ctrl+F5. |
| Las funciones nuevas no aparecen en el panel de licencias | El actualizador no toca `licencias/` | Suba `rastreo-licencias.zip` (4.10). |
| Se perdió la configuración tras subir el zip | Se pisó `config.local.php` o `datos/` | Restaure desde su respaldo; nunca los incluya al subir manualmente. |
| `instalar.php` responde «Instalador desactivado» | Es lo normal tras instalar | Bórrelo. Para reinstalar borre `datos/.instalado` (solo instalaciones nuevas). |
| 404 o 403 en `/api/` o `/datos/` visibles | nginx no lee `.htaccess` | Copie las reglas de `docs/HARDENING.md`; use la Revisión de seguridad. |
| «Registrar pago» no llega al panel | El panel de licencias no tiene `pago.php` o no responde | El aviso queda guardado en el sistema y se reintenta solo cada minuto; a partir del segundo intento también se envía por correo. Suba `rastreo-licencias.zip` al panel. |
| Pantalla en blanco | PHP < 8.1 o extensión faltante | Revise requisitos (sección 3) y el log de errores del servidor. |

### 21.3 Comunicaciones
| Síntoma | Solución |
| --- | --- |
| No llegan correos | Integraciones → Correo → **Probar y guardar**; revise spam, puerto 465/587, contraseña de aplicación y que el cron esté activo. Función «Envío de correos» habilitada en el plan. |
| El correo no trae logo | Suba el logo en Configuración de la empresa; verifique función «Fotos». |
| Un destinatario no recibe correos | Puede haberse dado de baja (11.2): marque de nuevo en Destinatarios del servicio. |
| Telegram no envía | El destinatario debe abrir el bot y pulsar **Iniciar**; revise el token y que el bot esté en el grupo. |
| SMS no salen | Revise el contador diario (tope 150), «Pausar envíos», señal/saldo del teléfono pasarela, que el destinatario tenga celular y canal SMS marcado. Los números con 3 fallos se descartan. |
| WhatsApp API no envía | Plantillas aprobadas y activas, Phone Number ID y token permanente; use **Enviar prueba**. |
| Notas de voz no suenan o no graban | Permita el micrófono; en iPhone quite el modo silencio; recargue con Ctrl+F5. |
| El enlace público dice «no disponible» | La función Seguimiento público está apagada en la licencia, el servicio lleva más de 7 días entregado, o el código es incorrecto. |

### 21.4 GPS y mapas
| Síntoma | Solución |
| --- | --- |
| El equipo no aparece o está «Sin señal» | Verifique URL y clave del equipo, frecuencia (15 min), permiso «Siempre» y sin ahorro de batería. En línea = señal de menos de 20 min. |
| La posición no se pega al servicio | El GPS debe estar asignado a la persona (cédula) que figura en el servicio en ruta. |
| El reporte no toma la ubicación | Posición con más de 15 min o equipo de otra plataforma sin reenvío: escriba la ubicación o ábrala con «Abrir en (plataforma)». |
| Mapa en blanco o solo esquema | Sin acceso a OpenStreetMap/Leaflet desde el navegador; se dibuja el esquema. En el PDF GPS necesita internet. |
| Equipos Teltonika/Concox no conectan | Necesitan un servidor Traccar (VPS); no funcionan en cPanel compartido. |
| El cliente no ve la ubicación en vivo | Debe estar a menos de N km del destino (Operación) y tener GPS activo. |
| GPS o Mapa de GPS no aparecen | Función apagada en la licencia (sección 4.3). |

### 21.5 Datos y operación
| Síntoma | Solución |
| --- | --- |
| «N cambios por enviar» no baja | Sin conexión o sesión vencida; pulse **Sincronizar ahora**; ingrese de nuevo. No cierre sesión sin enviar. |
| Fotos que no se ven | Sección 18; confirme función Fotos y permisos de `datos/`. |
| Subida de fotos rechazada | Suba `upload_max_filesize` y `post_max_size` del hosting. |
| No puedo borrar un cliente o ruta | Tiene servicios asociados; edítelos o archívelos. |
| Falta espacio en disco | Más herramientas → Limpieza y uso; comprimir fotos; reducir plazos. |
| El administrador no ve un módulo | Función apagada en la licencia: aparece oculto, no es un error. Consulte a su proveedor. |
| Analítica sin datos | Ajuste el periodo del calendario y limpie el buscador. |
| El PDF sale cortado | Imprima en A4 sin márgenes extra; en móvil use la versión web. |

### 21.6 Panel de licencias
| Síntoma | Solución |
| --- | --- |
| No cambia la función de un cliente | Llega en unos 5 minutos; recargue con Ctrl+F5 en el cliente. |
| «Uso en otro dominio» | La clave se usó en otro sitio; si es legítimo cambie el dominio autorizado; si no, **Nueva clave**. |
| Actualizar panel falla | Falta `php-zip`; o suba los archivos a mano sin tocar `datos/`. |
| No entra al panel por captcha | El código sirve una vez y vence a los 10 minutos: pida otra imagen. |

## 22. Preguntas frecuentes

**¿Las actualizaciones borran mis datos?** No. Se crea una copia y no se tocan `datos/`, `config.local.php` ni la base. Las tablas nuevas se crean solas.

**¿Puedo vender solo algunas funciones?** Sí: en el panel marque o desmarque las 17 funciones de cada cliente (sección 4.3). Lo desmarcado desaparece de su sistema en unos 5 minutos.

**¿Un cliente antiguo pierde algo con la v102?** No. Las funciones nuevas quedan activas hasta que usted las desmarque.

**¿Funciona sin internet?** Sí, guarda y sincroniza al volver la señal; los mapas con mosaicos necesitan internet.

**¿Cuántos usuarios simultáneos?** Depende del servidor (sección 3); cada usuario tiene una sola sesión.

**¿Dónde se guardan las fotos?** En `datos/` del servidor, o en S3 / Cloud Storage si se configura.

**¿Puedo usar mis propios GPS?** Sí: OwnTracks, Traccar Client, Teltonika, Concox o plataformas de terceros (sección 13).

**¿Cómo doy de alta a un chofer?** Choferes (con cédula) → Usuarios → Invitar → rol Chofer.

**¿Se puede quitar el crédito del desarrollador?** El superadministrador lo edita en Mis datos → Pie de créditos.

## 23. Historial de versiones

| Versión | Cambios principales |
| --- | --- |
| 1.4 | Compresión gzip, sincronización incremental, actualizador del panel de licencias. |
| 1.5 | Nombre Custodiapp, Integraciones y sistema, sesión única, GPS por placa/cédula, Camiones, Mapa de GPS, canales por destinatario, marca configurable, menú lateral, limpieza de archivos. |
| v74–v97 | Correos y enlace público rediseñados, SMS por pasarela, PDF GPS con mapa, selector de GPS en reporte, ajustes móviles, hardening, licencias firmadas Ed25519, CSP sin `unsafe-inline`. |
| v98 | Correos de inicio y entrega: bloque de color y texto más grandes en web. |
| v99 | Modo TV con nombres largos; Monitoreo con ruta del servicio seleccionado y botón atrás; Analítica con Camiones, Rutas y buscador; alineación de calendario/Excel y botones. |
| v100 | Enlace «Darse de baja» en los correos. |
| v101 | Ingreso con reCAPTCHA: formulario ajustado a 304 px. |
| **v102** | **Todos los módulos son vendibles**: 6 funciones nuevas en el panel (Monitoreo en Vivo, Mapa de GPS, Modo TV, Seguimiento público, Informes PDF, Minutas y asistencia) → 17 funciones. El servidor rechaza el enlace público si está apagado. Clientes existentes conservan todo activo. **Requiere subir `rastreo-licencias.zip`.** |
| **v103** | El plan manda las funciones al guardar. La interfaz oculta lo que el plan no incluye: en **Integraciones y sistema** desaparecen Correo, Telegram, SMS, WhatsApp y Equipos GPS según la función; también el menú Mapa de GPS (que exige GPS), Monitoreo, Modo TV, Analítica, Minutas, Archivo y Chats, y los avisos «Sin GPS · activar» en Choferes y Custodios. |
| **v105** | Los canales por destinatario (Telegram, WhatsApp, SMS) y sus campos de ingreso (usuario de Telegram, celular) se ocultan en servicios y en Destinatarios si el plan no los incluye. «Mi membresía» lista las 17 funciones con ✓/✕. |
| **v106** | Panel de licencias: menú **Precios** (precio por plan y por función; el monto se sugiere solo y se puede escribir a mano; «A medida» sin precio fijo). El servidor rechaza consultas de GPS si el plan no lo incluye. |
| **v107** | Avisos al superadministrador por correo y Telegram (por vencer, sin pago/bloqueo, pago registrado, pago reportado). Botón **Registrar pago** en Mi membresía del cliente; el panel lo recibe como «Por aprobar» y se aprueba o rechaza. Los pagos manuales y aprobados usan la misma regla de vencimiento. |
| **v108** | Botón **Borrar caché del navegador** (menú y ventana de actualización); limpieza automática de caché al cambiar de versión; aviso con botón si queda en «Cargando…»; tipografías sin bloqueo; «Registrar pago» usa el correo como respaldo si el panel no responde y explica el error. |
| **v109** | «Registrar pago» ya no falla: el aviso se guarda primero en el sistema del cliente y se envía al panel con reintentos automáticos (cada minuto), con correo de respaldo; el panel evita duplicados. Revisión de formularios del sistema y del panel sin errores. |
| **v110** | Corrección: el enlace público mostraba «Vehículo [object Object]» (la marca del sistema pisaba la marca del camión). «Acerca de»: logo a la izquierda y nombre/eslogan a la derecha, respetando «solo logo / solo nombre / ambos» del panel de licencias; el logo va sobre un recuadro oscuro para verse en modo claro. Personalización: 14 combinaciones nuevas, varias con encabezado claro; con encabezado claro, texto, iconos y menús pasan a oscuro solos. Panel del visitante sin botón «Buscar». Panel de custodio y chofer: «Chat con la sala» integrado en la tarjeta de la sala (a la derecha en web, debajo en móvil), menos espacio entre iconos y nombre, orden «Reportes enviados» → «Servicios entregados» con buscador propio y paginación; el chofer ve el tipo de vehículo y la placa del custodio. Ayuda actualizada (planes, pagos, borrar caché, colores, baja de correos). |
| **v111** | Panel de custodio y chofer: se quitó el buscador general y la barra inferior «Mis servicios»; los servicios activos llevan el título «Servicios en ruta» y el único buscador es el de «Servicios entregados». |
| **v112** | Nombres: «Salidas programadas» pasa a **Intinerario** y «Reportes de custodio / de ruta» pasa a **Reportes en ruta** (pestañas, títulos, avisos y ayuda). Reportes en ruta por aprobar: dos columnas en pantallas anchas (una en móvil). |
| **v113** | El nombre de la pestaña pasa a escribirse «Intinerario», como lo pidió el administrador. |
| **v114** | **Administradores:** solo el primer administrador (el más antiguo, de mayor jerarquía) puede quitar el acceso o eliminar a otros administradores; los demás ven un aviso. «Quitar acceso» ahora se refleja en la lista («Sin acceso») y aparece «Eliminar administrador». Cambiar la clave de un usuario le devuelve el acceso. **Notificaciones:** la campana abre un popup con los reportes en ruta por aprobar (en móvil, una hoja ancha bajo el encabezado). **Web:** pestañas del encabezado solo con iconos (el nombre aparece al pasar el cursor). **Mensajes (web):** lista de conversaciones a la izquierda y la conversación a la derecha; en móvil sigue abriéndose en ventana. **Mapa de GPS:** botón «Ampliar mapa» (pantalla casi completa; Esc o «Cerrar» para volver). |
| **v115** | **Contraste de colores:** el texto se calcula siempre para que se lea sobre cada color (botones, barra superior, pestaña activa y resaltados); si el color principal se parece al de la barra, el resaltado se aclara u oscurece solo. Personalización: 10 colores sólidos nuevos (rojo, naranja, verde, azul, morado, turquesa, amarillo, rosa, negro y amarillo, blanco y rojo) y selectores de **color del texto del encabezado** y **del texto de los botones** (con «Automático»; un color propio que no contraste se ignora). |
| **v116** | Corrección de la v114: en web las pestañas del encabezado vuelven a mostrar su nombre, ahora con iconos más grandes y el título debajo (como en la «vista del menú»); solo los botones de la esquina (notificaciones, mensajes, turno) quedan con icono. La «vista del menú» flotante ahora usa los colores elegidos en Personalización (fondo, texto y pestaña activa). |
| **v117** | **Colores en correos, PDF y Excel:** los correos al cliente y los del sistema (código, clave, pánico) usan el color principal y la barra elegidos en Personalización, con texto que siempre contrasta; los informes PDF (cumplimiento de ruta y trazabilidad GPS) también; el Excel usa la barra elegida en los encabezados de cada hoja. Corregido un encabezado del Excel («Céduel chofer» → «Cédula chofer»). |
| **v118** | **Página de baja y pantalla de carga con el estilo del sistema; menú personalizable; estado real del envío:** la página pública «Darse de baja» ahora usa los colores y el logo de la empresa (antes salía sin formato porque la política de seguridad bloqueaba los estilos; tiene su propia política estrecha); la pantalla «Cargando…» muestra al instante el logo, el nombre y los colores guardados en el equipo, con un indicador de carga; en Personalización → «Menú del encabezado» el administrador elige cuántos botones son principales y su orden (el resto va en «Más»); al enviar un reporte aparece un aviso corto con lo realmente enviado: correo, WhatsApp, SMS y Telegram. |
| **v119** | **Auditoría de seguridad:** informe completo en `docs/SEGURIDAD.md`. Correcciones: `cron.php` ya no acepta una clave por defecto por web, límite de intentos al cambiar la clave, protección contra SSRF en pasarelas SMS/WhatsApp, cierre de sesión con las banderas de la cookie. (El `.user.ini` se retiró en v123: el hosting lo administra y bloqueaba la actualización.) |
| **v120** | **Ingreso con los colores de la empresa y personalización del panel de licencias:** la pantalla de ingreso (y la de «Cargando…») ya usa los colores que eligió el administrador, antes de iniciar sesión (el servidor publica solo los colores, ningún dato de la empresa). En el panel de licencias, «Programa y datos del desarrollador» → «Colores del panel»: color principal, barra superior y texto de botones y barra (automático por defecto, con contraste garantizado); se puede volver a los originales. |
| **v121** | **Notificaciones en el celular y buscadores:** la ventana de notificaciones (campana) ya no se sale del margen en pantallas pequeñas (queda fija dentro de la pantalla). Los buscadores de listas con mensajes sin leer (por ejemplo «Chats con operadores») ahora filtran de verdad: antes los elementos con mensajes sin leer se mostraban siempre aunque no coincidieran. |
| **v122** | **Ciudades por país, reloj del país y eliminar salidas:** al elegir el país de la empresa (instalador o Configuración) las listas de ciudades, los códigos de ruta (aeropuerto/ciudad) y las coordenadas para estimar km y horas pasan a ser las de ese país (20 países: América y España; Venezuela mantiene su catálogo). Fuente: `herramientas/paises.json` → `python3 herramientas/gen_paises.py` (se ejecuta solo al construir). Nueva franja con la **fecha y la hora del país**, tomadas de la hora del servidor (no del reloj del equipo). En el Itinerario cada salida tiene su botón **Eliminar** (con confirmación). |
| **v123** | **Selector de idioma, «Seguridad de mi cuenta» más clara y reloj sincronizado:** botones Español · English · Português (menú de usuario, pie del ingreso y panel de licencias). Es una traducción por diccionario (`herramientas/i18n_filas.py` → `python3 herramientas/gen_i18n.py`, se ejecuta al construir): traduce menús, botones, etiquetas y buscadores; lo que no esté en el diccionario se ve en español y se agrega en una fila. «Seguridad de mi cuenta» ahora muestra el estado y tres pasos numerados (clave, código extra, mis datos). La hora del reloj sale del servidor, por lo que no depende del reloj del equipo. **Corrección:** se quitó `.user.ini` del paquete (la actualización fallaba con «No se pudo escribir .user.ini» en hostings que lo bloquean) y el actualizador ahora lo ignora. |
| **v124** | **Traducciones revisadas y botón de idioma en «Más»:** ahora Español · English · Português también está dentro del menú «Más». El diccionario creció a ~600 frases: textos largos de ayuda, avisos, datos de ejemplo (almacenes, peajes, empresas, novedades, minutas) y reglas con números («hace 4 días», «1–10 de 10», «3 servicios activos»). Los textos que cambian solos (tooltips) también se traducen. Nombres de personas, ciudades y datos que usted escribe se dejan tal cual. |
| **v125** | **Traducción al 100 % y ajustes visuales:** la interfaz completa (formularios, menús, textos de ayuda, avisos y datos de ejemplo) se traduce a English y Português; el diccionario llegó a ~2.500 frases. Los botones «Ayuda» y «Acerca de» ahora se ven como botones y el selector de idioma queda centrado. Los datos de ejemplo cargan 30 ítems por sección (30 camiones y 30 puntos de control). Los nombres de personas, ciudades y datos que usted escribe se dejan tal cual. |
| **v126** | **Rutas por país, paginación y mapas:** «Rutas habituales», «Rutas usadas en servicios» y «Ciudades y puntos» ahora se paginan (10/25/50/100 por página). Los datos de ejemplo (rutas, ciudades, puntos de control y servicios) se generan con las ciudades del país de la empresa; si elige Colombia ya no aparecen rutas de Venezuela (las rutas de ejemplo de otro país se ocultan). Los formularios «Nueva ruta», «Agregar ciudad o punto» y «Punto de control» muestran un mapa: la ruta dibuja origen, destino y línea; en ciudad y punto se toca el mapa para fijar las coordenadas. |
| **v127** | **Panel de licencias en móvil:** se corrigió el desborde horizontal (cuadro de subida de actualizaciones, campos, tablas y rejillas); en pantallas pequeñas los formularios pasan a una columna y los indicadores a dos. Suba `rastreo-licencias.zip` para verlo. |
| **v128** | **Idioma en todas partes:** selector Español · English · Português en el pie, junto a los derechos, de todas las páginas (aplicación, ingreso, seguimiento público, panel de licencias, instalador y página de baja). La página pública de seguimiento ahora se traduce (y toma el idioma del navegador del cliente). Se tradujeron ~100 mensajes del servidor, la minuta automática, etiquetas de tarjetas en móvil y textos de integraciones. Nueva herramienta `herramientas/verificar_i18n.py` (se ejecuta al compilar) que avisa de cualquier texto sin traducir. |
| **v129** | **Hora fija bajo el encabezado:** la barra con la hora y la fecha del país (según la zona horaria elegida en Configuración) queda pegada debajo del encabezado y no se mueve al hacer scroll. |
| **v130** | **Panel de licencias:** casillas y opciones ya no se estiran (móvil y web); «Registrar pago» guarda y lleva al historial (sin duplicar al recargar); al vencer la membresía (pasados los días de gracia) la empresa queda «Suspendida por vencimiento» hasta registrar el pago o pulsar «Reactivar» (sirve también sin pago); panel completo en español, English y Português (selector en el pie). |
| **v131** | **Correos:** el encabezado del correo de reportes queda en una sola línea en móvil (logo · empresa · guía); el pie muestra cada dato (ubicación, teléfono, WhatsApp, Telegram, correo, web) con su icono (del color del texto) y enlace que se toca, en dos columnas en la web. Los correos del panel de licencias (avisos, códigos de acceso, contacto) llevan ahora el logo, nombre y colores del dueño y salen en el idioma del panel (es/en/pt). |
| **v132** | **Correos más compactos:** hora y ubicación en letra más pequeña (móvil y web); el botón «Ver en Google Maps» ocupa todo el ancho en el móvil; placa, precintos y códigos de acceso sin el espaciado exagerado entre letras (antes usaban fuente monoespaciada). |
| **v134** | **Pantallas en móvil y web:** botones de logo a la derecha; Rutas en 4 acordeones con paginación; Modo TV con vistas Compacta/Normal/Grande; Analítica, historial de pagos y minutas en tarjetas legibles; Seguridad de mi cuenta en tarjetas numeradas; menú del engrane sin línea lateral. **Respaldo semanal:** cada 7 días el respaldo (sin fotos, máx. 8 MB) llega por correo a la dirección «responder a» o remitente de la empresa; se apaga con el ajuste `respaldo_semanal=0`. **Tiempo real:** una consulta larga (`espera`, hasta 15 s) avisa al instante cuando hay mensajes, chats o reportes nuevos; si el hosting limita procesos simultáneos, se apaga con el ajuste `tiempo_real=0` y vuelve a consultar cada 20 s. |
| **v135** | **Rutas** abre cada sección en una ventana (sin acordeones); **Minutas** con margen en el móvil; menú del engrane con «Más herramientas» y «Preferencias» como botones plegables, «Sincronizar ahora» y «Borrar caché» más visibles, «Mi perfil» y «Seguridad de mi cuenta» como botones pequeños; los formularios de fotos muestran formato, tamaño y peso final; las notas de voz se graban en mono a 24 kbps (mucho más livianas). |
| **v136** | **Idiomas y formatos:** fecha y hora siguen el idioma elegido (es/en/pt); nuevo «Formato de hora» (Automático, 12 h, 24 h) con ejemplo en el menú del engrane; Excel/PDF salen en el idioma activo; se tradujeron los tipos de documento y accesos de custodio/chofer; el reloj se alinea con el margen en la web. **Mapas:** en «Configuración → Operación» se elige el mapa de fondo (OpenStreetMap, Carto, Satélite, Relieve) y la app para abrir ubicaciones y rutas (Google Maps, OpenStreetMap, Waze, Apple Maps, Bing); al escribir el nombre de un punto de control o ciudad el sistema busca el lugar, llena las coordenadas y marca el mapa (botón «Buscar en el mapa»); en «Nueva ruta» el mapa dibuja la ruta por carretera con las paradas y llena distancia y tiempo. **Modo TV:** botones de vista con íconos y nueva vista «Itinerario». |
| **v137** | **Panel de licencias reestructurado:** menú lateral agrupado con íconos (Panel · Gestión · Comunicación · Sistema · Configuración; en el móvil, menú desplegable), nueva pantalla **Resumen** (ingresos del mes, clientes, avisos, bloqueados, pagos por aprobar, próximos vencimientos y últimos pagos), nueva pantalla **Pagos** (todos los pagos con filtro por cliente y mes y totales por moneda) y **Clientes** como lista aparte. **Corregido:** al registrar un pago la pantalla ya no se queda cargando: los avisos por correo/Telegram se envían después de responder. Botones «Recargar ahora» y «Borrar caché y recargar» alineados al terminar una actualización. |
| **v138** | **Panel de licencias, segunda pasada:** barra superior y menú lateral fijos (no se mueven al hacer scroll), selector de idioma ES · EN · PT siempre visible arriba a la derecha, nueva sección **Personalización** (tema oscuro/claro/automático, colores principal y de barra con texto automático legible, logo, favicon, vista previa y pie de créditos, cada bloque con su propio botón Guardar), **Mis datos** separado, y **Planes y precios** rediseñado con tarjetas por plan (precio, clientes, funciones incluidas) más tabla de precios por función. Todo traducido ES/EN/PT. |
| **v139** | **Panel de licencias — idioma:** el selector ES · EN · PT recarga el archivo de traducciones sin usar copias viejas del navegador (versión por fecha) y funciona aunque el archivo no haya cargado; traducidos «Pagos», monedas, «al día», precios por plan y textos de Personalización. |
| **v140** | **Licencias:** símbolo de moneda ($, €, Bs…) en todos los precios y montos; secciones en 2 columnas en la web y 1 en el móvil; **botón Eliminar en cada pago** (Historial y Pagos; recalcula el vencimiento); **buscador de clientes**; encabezado móvil corregido. **Itinerario:** la hora en formato 12 h ya no se monta sobre la fecha (AM/PM bajo la hora) y los campos de fecha y hora se ajustan a su columna. |
| **v141** | **Itinerario:** más espacio entre el estado («Programado», «Sin hora») y el botón «Iniciar ruta» en la web. |
| **v142** | **Servicio de mapas** movido a **Más → Integraciones y sistema → Servicio de mapas** (mapa de fondo y aplicación para abrir ubicaciones y rutas). **Rutas habituales:** separación entre «Google Maps» y «Eliminar». |
| **v143** | **Puntos de control y ciudades:** el nombre que escribe es lo que se busca en el mapa (ya no se mezcla con la vía); las coordenadas se llenan solas mientras escribe o con «Buscar en el mapa», y ya no hace falta escribirlas: al guardar sin coordenadas el sistema las busca por el nombre. |
| **v144** | **Mapas:** los puntos de control y referencias del catálogo (con su ubicación) se dibujan siempre en Monitoreo en Vivo y en el Mapa de GPS, aunque el chofer o el custodio no tengan GPS (ícono por tipo y nombre al pasar el cursor). **Modo TV:** nueva vista **Lista (una columna)** con el diseño del Itinerario (estado, ruta, servicio, última ubicación y reporte). |
| **v145** | **Tableta y laptop:** en tableta vertical (hasta 1000 px) la lista de servicios usa una sola columna con el detalle a pantalla completa, como en el celular (antes quedaba la lista cortada junto a un panel vacío); en tableta horizontal y laptop se mantiene la lista con el panel de detalle. Revisado sin desbordes en 768, 820, 1024, 1180 y 1366 px. **Panel de licencias:** pie alineado con el contenido cuando hay menú lateral. |
| **v146** | **Servidor y recursos** (Integraciones y sistema): uso del VPS (CPU, memoria, disco, PHP, base de datos), comparación con los requisitos mínimos y recomendados, veredicto de si el servidor es suficiente, capacidad estimada de usuarios y qué hacer si falta algo. **Modo TV:** botón para pantalla completa. **Menús ordenados:** el engrane se divide en Operación y Sistema, e Integraciones y sistema se agrupa en Mensajes y avisos, Mapas y equipos GPS, Servidor y datos, Seguridad, Aplicaciones y Zona de riesgo, sin perder ninguna función. **Corrección:** guardar el servicio de mapas ya no se mezcla con Telegram. |
| **v147** | **Tableta (700–1000 px):** el buscador pasa a botón con lupa; el itinerario muestra hora, ruta, estado y botones sin apretarse; el menú de Analítica es una fila de pestañas; el Modo TV es más compacto (se oculta la vista de 4 columnas); Destinatarios, Puntos de control y Usuarios se muestran como tarjetas con los botones en horizontal; el selector de posición del menú principal también aparece en tableta. |
| **v148** | **Destinatarios:** los canales (Correo, Telegram, WhatsApp, SMS) se muestran como botones en la tabla y se activan o apagan con un toque, sin entrar a editar. **Idiomas:** corregidos textos que quedaban en español al elegir portugués o inglés (modo TV, sesión, colores, ayudas). **Panel de licencias:** si el navegador o el hosting bloquea el archivo del traductor (`rcc-i18n.js`), el panel lo carga por otra vía y, si no puede, avisa qué archivo subir. |
| **v149** | **Chats con operadores (computador):** la lista queda a la izquierda y la conversación a la derecha, sin abrir ventana aparte; en tableta y celular se mantiene como antes. **Modo TV (computador):** la vista Compacta muestra 4 columnas en lugar de 6. |
| **v150** | **Panel de licencias:** el traductor de idiomas se entrega ahora desde el propio `index.php` (no depende de que el hosting sirva archivos `.js`); si falta el archivo `rcc-i18n.js` o hay un error, el aviso lo indica con claridad. |
| **v151** | **Panel de licencias:** si `rcc-i18n.js` no está junto a `index.php`, el panel lo busca en las carpetas vecinas de la aplicación antes de avisar. |
| **v152** | **Panel de licencias:** Actualizar, Planes y precios, Pasarelas, Avisos y Seguridad se muestran en 2 columnas en computador y laptop (≥1000 px) y en 1 columna en tableta y celular. **Copias de seguridad del panel:** botón Borrar en cada copia; se crean al actualizar o restaurar el panel y se conservan solo las 5 más recientes. |
| **v153** | **Modo TV:** selector «Mostrar: En ruta / Itinerario»; cada uno recuerda su propia vista (Compacta, Normal, Grande o Lista). En computador la vista Compacta muestra 6 columnas y la Normal 4. El Itinerario ahora también tiene vista en Lista. |
| **v154** | Panel de licencias: el filtro de Pagos usa Mes y Año en listas desplegables en lugar del campo de mes del navegador (que algunos navegadores muestran vacío). |
| **v155** | Nuevo **Dashboard** de inicio (cifras clave, mapa en vivo, alertas, estado de flota, entregas por día y empresas). Mapas: nuevos fondos Esri y Google Maps (requiere clave de API de Google, campo en Integraciones › Mapas); Carto Voyager sigue disponible pero puede exigir licencia. |
| **v156** | Dashboard: selector de período (Hoy / 7 / 30 días), comparación con el período anterior, mini-gráfica en Entregados, viaje promedio, medidor de entregas a tiempo y lista «Llegadas esperadas hoy». Dashboard es el primer botón del menú. |
| **v157** | Dashboard: ajuste para tablet y móvil (cifras en 4 y 2 columnas sin huecos). |
| **v158** | Servicio: peso, volumen, bultos, carga peligrosa (HAZMAT, clase/ONU), cadena de frío (rango de temperatura) y entrega pactada (ventana desde/hasta). Se ven en el detalle y en Datos del servicio; el Dashboard avisa «Ventana de entrega vencida» o «En riesgo de llegar tarde». Los servicios existentes no cambian. |
| **v159** | Entrega: estado Completa / Parcial / Con mercancía dañada (con detalle obligatorio), visible en los reportes y en Datos del servicio. Analítica: nuevo indicador OTIF (a tiempo y completa; usa la entrega pactada o el tiempo de la ruta). Nuevos eventos «Cargando en origen» y «Descargando en destino». |
| **v160** | Alertas de GPS: exceso de velocidad y desvío de la ruta planificada (límites en Configuración → Operación; 0 desactiva), visibles en el Dashboard («Requieren atención») y en Datos del servicio. Fotos de soporte indican que sirven para manifiesto, remisión, factura y permisos. |
| **v161** | Menú: el botón Dashboard tiene icono propio y siempre aparece primero, antes de Itinerario, aunque el menú tenga un orden guardado. |
| **v162** | Planes y licencias: 4 funciones nuevas licenciables (Dashboard, Detalle de la carga, Entrega pactada/parcial/OTIF, Alertas de GPS), funciones agrupadas por categoría y plan nuevo «Empresarial» (Básico · Profesional · Empresarial · Total · A medida). Los clientes existentes conservan lo que tenían hasta que se les guarde un plan. |
| **v163** | Verificación en 2 pasos obligatoria e independiente por usuario (correo, SMS, WhatsApp, Telegram, app de códigos, passkey / llave física con WebAuthn); pantalla «Seguridad de mi cuenta» rehecha. Registro obligatorio: correo, teléfono y Telegram (usuarios con clave) y cédula + teléfono (custodio/chofer). «Suprimir datos» y «Eliminar» borran de raíz. El administrador edita datos de operadores, visitantes, custodios y choferes («Editar datos»). En Ruta: Vista/Filtros/Ordenar bajo Analítica y Nuevo servicio; Itinerario móvil con mejor espaciado. |
| **v164** | Auditoría de seguridad (SAST + pruebas de ataque): carpeta `datos/` se bloquea sola (.htaccess + index), protección SSRF reforzada en pasarelas SMS/WhatsApp, correo del proveedor ya no está escrito en el código, cookie segura del panel de licencias detrás de proxy, página pública de baja con traducción habilitada. Traducciones revisadas: «Sin novedad» (EN), portugués de Brasil unificado, «license» unificado. |
| **v165** | Seguridad: (1) corregido un fallo en la sincronización: al actualizar un registro, los campos protegidos del perfil (rol, invitación, id de custodio, horario) podían modificarse; ahora se conservan. (2) Correo, teléfono y Telegram del propio usuario solo se cambian con la clave actual (nuevo campo en «Editar datos»), porque reciben los códigos de 2 pasos. (3) La descarga de actualizaciones envía la clave de licencia por POST/encabezado (el GET sigue aceptándose para instalaciones antiguas). |
| **v166** | Verificación en 2 pasos: los métodos (correo, SMS, WhatsApp, Telegram, app de códigos, passkey) ahora son interruptores; siempre hay uno activo. El passkey avisa que necesita dominio con https (no funciona con IP ni http). |
| **v167** | "Seguridad de mi cuenta" ahora son tarjetas (Mi clave, Método de verificación, App de códigos, Passkey y llaves, Mis datos, Seguridad del sistema); cada una abre su propia pantalla con botón de volver, mostrando menos información a la vez. Revisado en móvil, tablet, laptop y web. |
| **v168** | Panel de Usuarios en tarjetas (administradores, operadores, visitantes, custodios y choferes): cada tarjeta muestra nombre, estado, contacto y sus botones; se adapta a móvil, tablet, laptop y web. |
| **v169** | Entregados: los botones de vista, filtros y ordenar suben justo debajo de Analítica y Archivo mensual (igual que En Ruta). |
| **v170** | Popups se cierran al tocar fuera; Usuarios: selector de vista (tarjetas, cuadrícula, lista), botón Editar en administradores, el administrador puede cambiar el usuario, foto opcional (avatar genérico si no hay) y Mi perfil con Teléfono/WhatsApp, correo y Telegram obligatorios. |
| **v171** | Dashboard: "Requieren atención" y "Llegadas esperadas hoy" paginan de 6 en 6 (si hay más); el mapa en vivo se ajusta al alto de la lista y el gráfico de estado de la flota es más grande. |
| **v172** | Analítica: Ordenar también aplica a las tablas de rutas y operadores. Mapas (Dashboard, Monitoreo y GPS): se muestran los puntos de control y las ciudades configuradas. Corrección: la lista de usuarios ya no falla si el servidor no devuelve sesiones. |
| **v173** | Traducciones: corregidos los textos con cantidades que mostraban «#» en inglés/portugués (en precaución, por salir, más que antes…), más «N por reportar ahora», «Faltan N días» y la nota del código de país. GPS: filtros rápidos Todos / En línea / Sin señal / Con servicio. |
| **v174** | Auditoría de arquitectura (docs/ARQUITECTURA.md): índices nuevos en la base de datos (migración automática), bloqueo anti-pisado en el panel de licencias, documentación de API y del esquema corregida, pruebas de sincronización y de usuarios en `pruebas/`. |
| **v175** | Aviso de conflicto en la sincronización: si un cambio hecho sin conexión reemplaza una modificación reciente de otra persona en el mismo dato, el servidor lo detecta y la app avisa. Pruebas de conflictos en `pruebas/sync_conflictos.js`. |
| **v176** | GPS: franja de alertas (sin señal más de 45 min y exceso de velocidad >100 km/h) para equipos con servicio activo; al tocar una alerta se abre el equipo. Traducida es/en/pt. |
| **v177** | GPS: reproducción del recorrido (botón ▶ y línea de tiempo que mueve el mapa punto a punto) y llegada estimada aproximada según distancia al destino y velocidad. Traducido es/en/pt. |
| **v178** | Menú: botón «Marcar entrada / Marcar salida» (operador) después de los chats; foto del usuario en el menú; chats con custodios en 2 columnas (lista a la izquierda, conversación a la derecha); preferencias (menú principal, formato de hora, apariencia, idioma) ajustadas al margen en todas las pantallas; «Cerrar sesión» como botón rojo. |
| **v179** | Avisos de seguridad: correo con formato y Telegram al usuario cuando alguien inicia sesión en su cuenta (fecha, equipo, IP), y alerta al superadministrador por bloqueos y demasiados intentos (máx. 1 cada 30 min por evento). Se apagan en config/general → seguridad (avisoIngreso / avisoAtaque). Monitoreo en vivo: botón «Ampliar mapa» y redibujado automático cada 30 s (también el mapa del Dashboard). es/en/pt. |
| **v180** | Botón «Marcar entrada / Marcar salida» del operador movido a la barra superior, justo después del botón de chat. Instalación y acceso: el captcha ya no bloquea el ingreso si Google no responde o las claves están mal (queda en bitácora); interruptor de emergencia `datos/sin_captcha.txt`; corregido que la passkey pedía captcha otra vez en el segundo paso; nuevo botón «Restablecer verificación» (usuarios que perdieron teléfono, app o passkey); solo el administrador principal cambia la clave o restablece a otro administrador. |
| **v181** | «Telegram» queda marcado en Primeros pasos y como «Token guardado» en Integraciones si el token se configuró al instalar; «2 pasos activado»; «Mi perfil» abre en ventana emergente; menú de notificaciones con márgenes; botón «Registrar pago» alineado; la compresión de fotos pasó a Almacenamiento de fotos; formulario de teléfono del panel de licencias corregido (selector de país + número). |
| **v182** | Instalador: cada bloque (empresa y administrador, licencia, correo, reCAPTCHA, Telegram) con botones Guardar / Editar y estado; pruebas reales de licencia, envío de correo, claves de reCAPTCHA y token de Telegram (con mensaje a un usuario); borrador guardado en el navegador; instructivos y pasos opcionales de SMS, WhatsApp y GPS; el administrador principal ahora registra documento, teléfono/WhatsApp y Telegram desde la instalación. «Primeros pasos» pasa a una barra compacta desplegable con más pasos (2 pasos, correo, SMS, WhatsApp, GPS). |
| **v183** | Ventanas emergentes: fondo más oscuro y desenfocado para que el contenido de atrás no se mezcle con el formulario (Editar datos y demás). |
| **v184** | Dashboard: nuevas tarjetas de puntualidad por día, servicios creados por día, rutas con más viajes (con horas promedio), carga por operador y desvío del tiempo de ruta. «Entregas a tiempo» ahora muestra cuántas fueron con retraso. El mapa se mantiene. |
| **v185** | Panel de licencias: passkey o llave de seguridad como método de 2 pasos (registro e ingreso, con códigos de respaldo); Resumen con gráfico de ingresos de 12 meses, clientes por plan e instalaciones sin conexión; corregido el error «..htaccess.nuevo» al actualizar el panel (ya no se detiene si no puede escribir .htaccess). Nueva página «Actividad» con el registro de ingresos, intentos fallidos, pagos y cambios. |
| **v186** | Instalador: campos reales de SMS (proveedor, URL, usuario, clave, remitente) y WhatsApp (ID de teléfono y token), con las claves guardadas cifradas. Integraciones: nueva sección «Anti-spam (reCAPTCHA)» para guardar, probar y quitar las claves después de instalar. Choferes, custodios, camiones y clientes: botón «Descargar Excel». Correo: un destinatario rechazado ya no impide enviar a los demás. |
| **v187** | Seguridad: «Seguridad de acceso», anti-spam (reCAPTCHA) y bitácora de seguridad pasan a «Seguridad de mi cuenta» (administrador); interruptores visibles para el aviso de inicio de sesión y la alerta de ataques. Personalización: los botones del menú se ordenan arrastrando, con selector de cuántos botones van en la barra (computadora y teléfono) y «Guardar colores» separado de «Guardar menú». Dashboard en tableta: tarjetas en dos columnas. |
| **v188** | Verificación en dos pasos con varios métodos a la vez, en el sistema y en el panel de licencias: el método principal se usa primero y, si falla, al iniciar sesión se puede elegir cualquier otro ya configurado (app, passkey, correo, SMS, WhatsApp, Telegram); en licencias se pueden añadir y quitar métodos adicionales. Actualización del panel de licencias: si el servidor no deja crear archivos nuevos en la carpeta, se sobrescriben los existentes y .htaccess ya no detiene la actualización. **Si el panel instalado aún es una versión anterior y muestra el error de «.htaccess», suba el ZIP con el Administrador de archivos de su hosting (Extraer sobre la carpeta licencias) en vez de usar «Actualizar panel».** El zip del panel de licencias ya no incluye `.htaccess`; viene aparte como `licencias-htaccess.txt` para instalaciones nuevas. |
| **v189** | Instalador: campos reales del primer equipo GPS (nombre, IMEI, tipo, placa) con clave generada y mostrada una vez; datos de ejemplo con 3 camiones (se borran con «Borrar datos de ejemplo»); gráfico «Estado de la flota» más grande. |
| **v190** | Panel de licencias: la actualización desde el panel ahora prueba varias formas de escribir cada archivo (temporal, sobrescribir, borrar y recrear, sin bloqueo), restaura lo ya cambiado si algo falla y, si el hosting no deja escribir, indica permisos y usuario de PHP exactos. |
| **v191** | API para clientes externos (solo lectura): Más → Integraciones → «API para clientes externos». Claves propias (se guardan cifradas con hash y se ven una sola vez), permisos por clave (servicios, reportes, ubicación), límite por cliente, vencimiento, revocación, límite de 120 peticiones por minuto, descripción OpenAPI (`?r=v1&p=openapi`) y webhooks firmados (HMAC-SHA256) para cambio de estado, reporte nuevo y entrega. Pruebas: `pruebas/api_externa.js`. |
| **v192** | Ayuda: nuevas entradas sobre permisos al instalar/actualizar («No se pudo escribir…», propietario www/root, Nginx y .htaccess), cómo comprobar avisos reales y cómo conectar la API; el panel de licencias muestra la misma guía en «Actualizar este panel» con el usuario de PHP. API: permiso «escritura» (POST servicios y PUT servicio&id= para servicios programados). Traducciones corregidas (Toca reportar, Entregas a tiempo, Ampliar). |
| **v193** | Instalador: datos de empresa y super administrador ordenados en módulos numerados (indicativo telefónico, selector de tipo de documento, Telegram sin repetir), correo de bienvenida al administrador y correo de prueba con el error real. Panel de licencias: **Asistente de configuración** en 8 módulos que se guardan por separado (super administrador, empresa desarrolladora, contacto, logo, colores, correo de salida SMTP/API con prueba, seguridad, cobros), formulario de cliente ajustado, aviso por correo en cada ingreso y cierre por inactividad opcionales. |
| **v194** | Instalador: las pruebas de reCAPTCHA y Telegram ya no se cuelgan (IPv4 forzado, plazos cortos, reintento, mensaje claro si el servidor corta la conexión); SMS, WhatsApp API y primer equipo GPS ahora son módulos con **Guardar / Editar / Probar** (SMS de prueba a su teléfono, comprobación de conexión con Meta, validación del IMEI) y pueden omitirse. Panel de licencias: «Funciones habilitadas» del cliente en 3 columnas por grupo (2 en tablet, 1 en móvil). |
| **v195** | Panel de licencias → Pasarelas: botón «Guardar y enviar prueba» en Correo, Telegram, SMS y WhatsApp (envía un mensaje de prueba a los datos del super administrador y muestra el error real si falla). |
| **v196** | Instalador: pide y guarda **todos** los datos de la empresa (logo, color, eslogan, razón social, identificación fiscal, país → estado/departamento → ciudad con listas, dirección, teléfono, WhatsApp, Telegram, correo y web) en la misma ficha de «Más → Mi empresa»; valida teléfonos con indicativo; se quita el botón de prueba del captcha (no se puede verificar sin una persona); si el sistema ya está instalado, las pruebas responden con un aviso claro en vez de «403»; mensajes del instalador traducidos a EN/PT. Correos: el pie muestra razón social, RIF, dirección, teléfono, WhatsApp, Telegram, correo y web. «Mi empresa» incorpora «Estado / departamento». Panel de licencias → Empresa desarrolladora: listas de país, estado/departamento y ciudad. |
| **v197** | Encabezado de marca configurable (Más → Mi empresa → «Encabezado de correos, PDF y enlace público»): solo logo · logo y nombre · logo, nombre y eslogan · solo nombre, con tamaño pequeño/mediano/grande. Aplica al correo de reportes (rediseñado: logo arriba y guía debajo, se ve bien en móvil), PDF de informe y de GPS, correos del sistema (ahora llevan el logo de la empresa) y enlace público de seguimiento (el logo cabe en el margen). Popup de notificaciones ajustado a pantallas estrechas. |
| **v198** | «Primeros pasos»: corregido el cuadro rojo gigante en móvil (la barra de progreso se estiraba); ahora la barra ocupa el ancho y los botones «Ver pasos» y «Cerrar» quedan lado a lado. En web/laptop sigue en una sola fila. |
| **v199** | **Passkey sin clave:** en el ingreso del sistema y del panel de licencias, escriba el usuario y pulse «Ingresar con passkey» (exige huella, rostro o PIN); si falla, se ingresa con clave + cualquier otro método de dos pasos (app, correo, Telegram, SMS, WhatsApp). **Panel de licencias:** verificación en dos pasos con interruptores (varios métodos a la vez, principal/adicional, hacer principal); pagos, buscador de clientes y avisos rediseñados; «Actualizar» muestra primero el sistema de los clientes y luego el panel (con versión visible, v1.6.0, también en el menú); planes y precios como tarjetas con ventana emergente en móvil y tableta. **Mensajes y avisos:** muestran Habilitado/Desactivado reales (SMS ya no se «desactiva» al guardar; correo, actualizaciones y mapas con estado). **Tableta:** selector de iconos y botón «Vista del menú», listas de camiones, clientes, destinatarios, usuarios (vista de lista por defecto), actividad y dashboard reordenadas; «Registrar pago» con el texto debajo del botón; Formato de hora, Apariencia e Idioma con el mismo ancho. **Instalador:** corregido un error grave (un botón «Probar» podía disparar la instalación completa); verificados Guardar/Editar/Probar de todos los módulos; manual de instalación actualizado con capturas. |
| **v200** | **Verificación en dos pasos (sistema):** los interruptores de «Métodos de verificación» ahora son independientes: puede tener **varios métodos activos a la vez** (correo, SMS, WhatsApp, Telegram, app, passkey), ver cuál es el **principal** y usar «Hacer principal»; siempre debe quedar al menos uno. Al iniciar sesión se usa el principal y, si falla, puede elegir cualquiera de los activos. Cuando un canal no está disponible, la pantalla dice la **razón exacta** (falta el correo o el teléfono en el perfil, SMS o WhatsApp sin habilitar por el administrador, tope diario de SMS, sin bot de Telegram o sin abrir el bot) en vez de «falta su teléfono». |
| **v201** | **Notificaciones:** el panel «Reportes en ruta por aprobar» queda alineado (etiqueta, placa/cliente, ubicación y botón «Revisar») en móvil, tableta y web. **Archivo mensual** con paginación. **Excel** de clientes, choferes, custodios y camiones: descarga con formato (encabezado de color, filtros, anchos) y respaldo en CSV. **Copias de seguridad → Envío automático por correo:** elija semanal, mensual o no enviar, el correo de destino y «Guardar y enviar ahora». **Panel de licencias:** Personalización rediseñada (paletas listas, vista previa en vivo, ajuste fino, tarjetas para subir logo y favicon con vista previa) y formularios alineados al margen de su tarjeta. **Facturas:** cada pago registrado o aprobado emite una factura con número consecutivo y la envía al correo del contacto de la empresa; antes del vencimiento se envía una proforma (aviso previo al cobro). Vista imprimible/PDF, reenvío y emisión manual en el historial del cliente; ajustes en Pagos → Facturas automáticas. |
| **v202** | **Tableta:** el menú lateral ahora se abre con un toque (antes solo con el mouse): el primer toque muestra los nombres y el segundo entra; la barra flotante ya no queda tapada por el aviso de licencia. «Requieren atención» usa 2 columnas en tableta vertical (sin espacio vacío), el tablero de indicadores se acomoda sin tarjetas sueltas y la lista de Destinatarios es compacta, con Editar y Quitar a la derecha. |
| **v203 · 1.6.5** | **Notificaciones y «Reportes en ruta por aprobar»:** ahora muestran cliente, guía, ruta (abreviada y completa), novedad y quién reportó. **Usuarios:** el formulario de nuevo operador, visitante o administrador pedía el correo dos veces; ahora una sola. **Chat de la sala:** una sola conversación por custodio o chofer que ven todos los operadores; cada mensaje muestra qué operador lo envió; el historial se borra solo a las 48 horas (incluye notas de voz). En la lista de chats de la sala cada custodio o chofer muestra guía, empresa, ruta y estado de su servicio. **Panel de custodio y de chofer:** «Servicios entregados» muestra ruta abreviada y completa y el chofer (o custodio) del servicio. **Ícono de la app:** al agregar la app al celular se usa el ícono que el proveedor suba en el panel de licencias (Personalización → Marca y logo → Ícono de la app); sin imagen se usa el de Custodiapp. A partir de aquí la versión sube con cada paquete (esta es la 1.6.5). |
| **v204 · 1.6.6** | **Copias de seguridad:** se corrigió el error que impedía enviar la copia por correo (la dirección se pasaba mal al servicio de correo); ahora, si falla, se muestra el motivo real. Los botones Guardar y «Guardar y enviar ahora» quedan dentro del mismo módulo que la frecuencia y el correo de destino. La lista de copias tiene paginación. Se crea una copia cada día y se conservan 60 días (2 meses); la copia de instalación no se borra. **Confidencialidad:** todo archivo descargado (Excel, CSV, copia de seguridad, «Descargar mis datos») muestra un aviso; los Excel/CSV incluyen una hoja/línea «Confidencial» con el nombre de la empresa y el correo de la copia lo advierte. **Términos y privacidad:** nueva ventana visible en el pie de todas las pantallas (incluido el ingreso) y enlazada desde la autorización de datos. Textos en es/en/pt. |
| **v205 · 1.6.7** | **Notificaciones y «Reportes en ruta por aprobar»:** ya no muestran la placa; ahora van empresa, guía, ruta abreviada (con la completa debajo), novedad, ubicación y quién reportó, con salto de línea entre empresa y ruta; la tarjeta del reporte añade estado del servicio y chofer. **Chats del operador:** cuando el custodio o chofer tiene varios servicios, cada uno se ve como una tarjeta compacta (guía, ruta abreviada, estado y empresa), en móvil y tableta. **Dashboard:** «Requieren atención» muestra guía y ruta abreviada en lugar de la placa; «Llegadas esperadas hoy» queda en una sola columna en tableta. |
| **v206 · 1.6.8** | **Dashboard:** «Llegadas esperadas hoy» también muestra la guía en lugar de la placa, igual que «Requieren atención». |
| **v207 · 1.6.9** | **Avisos al celular y alertas:** cuando llega un reporte de custodio, el aviso del dispositivo ahora dice empresa, guía, ruta abreviada y novedad (antes no se enviaba aviso con datos del servicio). El aviso «Toca enviar reporte» y la ventana de alarma ya no muestran la placa: usan guía, ruta y empresa. La ventana «Revisión» del reporte muestra empresa y guía. |
| **v208 · 1.6.10** | **Paginación en todas las listas:** ahora también paginan las tablas de estadísticas (rutas, operadores, empresas), «Camiones en ruta» del mapa, clientes usados sin registrar, historial de cambios del servicio, equipos GPS, pagos de la membresía y, en el panel de licencias, clientes, pagos, actividad y mensajes. **Revisión de reportes en ruta:** si el custodio o el chofer del servicio tienen GPS asignado, aparecen los botones «Ubicación del custodio» y «Ubicación del chofer» para traer su posición y confirmarla o editarla. **Reporte del custodio:** se quitó «Velocidad y vía» (se toman solas del GPS al enviar o tocar «Mi ubicación»). El paquete ahora se nombra con la versión (Custodiapp-v1.6.10.zip). |
| **v209 · 1.6.10** | **Archivo mensual:** «Descargar Excel» ahora baja directamente el Excel del mes con formato (hojas Resumen, Servicios con guía, fechas, chofer, custodio, ruta, precintos, Reportes y Empresas) en vez de abrir la analítica. **Copia de seguridad por correo:** el correo tiene formato con la marca de la empresa y datos del archivo. **Reportes en ruta por aprobar:** tarjetas más compactas en móvil y tableta. Se verificó que restaurar una copia devuelve el sistema exactamente al estado guardado (servicios, reportes, usuarios y configuración). La versión vuelve a la serie 1.6 (1.6.10). |
| **v210 · 1.6.11** | **Reporte del custodio y del chofer:** ya no muestran velocidad ni vía en ninguna parte (ni el campo ni el aviso al tocar «Mi ubicación»); ambos datos se toman solos del GPS y la sala los sigue viendo. |
| **v211 · 1.6.12** | **Formularios por secciones (nuevo servicio, reportes, configuración):** cada sección tiene un botón «Continuar ›» que la cierra, deja su resumen en el encabezado y abre la siguiente. La última sección no lo muestra: se guarda con el botón de abajo. |
| **v212 · 1.6.14** | **Cumplido de entrega (comprobante PDF):** en el panel del custodio/chofer, cada servicio entregado tiene el botón «Cumplido PDF»; el operador y el administrador lo descargan desde Entregados. Incluye datos del servicio, quién recibió, firma, fecha/hora y tiempos, con código de verificación y aviso de confidencialidad. **Menú móvil:** al abrir «Datos de ejemplo» o «Preferencias» ya no salta al inicio. **Modo TV en móvil:** botones Mostrar/Vista ordenados en cuadrícula. |
| **v213 · 1.6.15** | Botón «Cumplido PDF» ahora en la primera columna (visible en móvil). |
| **v214 · 1.6.16** | **Archivo mensual (Excel) con formato de empresa:** cada hoja lleva banner con el nombre de la empresa, título y fecha de generación, y la hoja «Resumen» incluye razón social, RIF, dirección y contacto. **Planes y funciones (panel de licencias):** nueva función «Cumplido de entrega» (comprobante PDF) incluida en Profesional, Empresarial y Total; el plan Empresarial incorpora también SMS automáticos. Los clientes existentes la reciben activada. |
| **v215 · 1.6.17** | **Corrección urgente:** las versiones 1.6.14 a 1.6.16 no abrían (error de sintaxis en el JS por estilos mal ubicados). Corregido; el generador ahora verifica la sintaxis antes de empaquetar. |
| **v216 · 1.6.18** | **Instalador:** cada módulo es un acordeón numerado (Empresa, Administrador, Licencia, Correo, etc.): se llena, se guarda y se abre el siguiente con «Continuar ›»; el logo se sube con una zona de arrastre y vista previa; el correo de prueba llega con el formato de la empresa (nombre, color, datos de la conexión). **Dominio sin instalar:** muestra «El sistema aún no está instalado» con aviso para contactar al desarrollador, en lugar del formulario de ingreso. |
| **v217 · 1.6.19** | **Corrección grave (primer ingreso tras instalar):** el respaldo diario y el correo del respaldo se hacían dentro de la primera sincronización y, si el correo tardaba, la pantalla se quedaba en «Descargando datos al equipo…»; ahora se hacen después de responder y el correo del respaldo empieza a contar desde la instalación. **Instalador:** logo con caja ajustada; SMS cambia el formulario según el proveedor (Android, Traccar, TextBee, Twilio, HTTP) y trae límites y avisos; WhatsApp API incluye las 4 plantillas (nombre e idioma); GPS incluye todos los tipos (OwnTracks, Traccar Client, GPSLogger, Servidor Traccar, Teltonika, Concox, otra plataforma, webhook) con su guía. |
| **v218 · 1.6.20** | **Cumplido de entrega:** en el panel del custodio/chofer el botón va en la última columna, a la derecha (en móvil, al final de cada tarjeta); para el operador y el administrador está junto al botón «Informe PDF» del servicio entregado. **Modo TV:** al cambiar a «Itinerario» las cifras pasan a Por salir, Próximas salidas, Demorados y Sin hora. |
| **v219 · 1.6.21** | **Servicios entregados del custodio/chofer en móvil:** lista compacta (fecha y hora arriba, ruta con abreviaciones grandes, guía · placa, cliente y chofer) y el botón «Cumplido PDF» a la derecha de cada servicio. |
| **v220 · 1.6.22** | **PDF como archivo:** el cumplido de entrega, el informe del servicio y el informe de GPS ahora se descargan directamente como archivo .pdf (A4, con el formato de la empresa) en lugar de abrir el diálogo de impresión. Si el navegador no puede generarlo, se abre la impresión como respaldo. «Estadísticas → Imprimir» sigue usando la impresión. |
| **v221 · 1.6.23** | Custodio/chofer: botón «Registrar entrega» (queda pendiente de la Sala de Control; al aprobar pasa a Entregados y desaparecen sus reportes enviados); lista de entregados más compacta; se quitan Archivo mensual y Analítica de En Ruta/Entregados y de accesos secundarios (solo menú principal); Analítica móvil con Ordenar/Filtrar a todo el ancho; el menú hamburguesa incluye todos los accesos de «Más» y del encabezado. |
| **v222 · 1.6.24** | Ingreso en dos pasos: 1) usuario + captcha (una sola vez) + «Recordarme»; 2) el sistema muestra clave, código (correo/SMS/WhatsApp/Telegram/app) o passkey según lo que tenga el usuario; ya no se pide captcha en la verificación; se puede entrar sin clave con código o passkey. Lista de entregados del panel de custodios/choferes más compacta. |
| **v223 · 1.6.25** | Ingreso: tras el usuario el sistema envía solo el código por el método principal (orden por defecto: correo, app de códigos, passkey, SMS, Telegram, WhatsApp) y ofrece «Verificar con otro método» (y «Usar mi clave» si la tiene). |
| **v224 · 1.6.26** | Sin claves: se quitan «Cambiar clave» (usuarios y perfil) y «¿Olvidó su clave?»; las invitaciones se activan solo con el código y la persona entra con código (correo, SMS, Telegram, app) o passkey; la clave guardada de cada usuario se borra al primer ingreso verificado sin clave. |
| **v225 · 1.6.27** | Instalación sin clave de administrador (ingresa con código a su correo); se quita «Mi clave» de Seguridad; migración automática que borra las claves guardadas de los usuarios que ya tienen un método de verificación (los demás la conservan hasta configurarlo). |
| **v226 · 1.6.28** | Recomendación de seguridad: el instalador indica que el correo de salida es obligatorio y que se registre un segundo método; el administrador que solo tiene el correo ve un aviso «Agregue un segundo método de verificación» (passkey o app de códigos). |
| **v227 · 1.6.29** | Instalación: el administrador puede registrar de una vez su segunda verificación con app de códigos (QR, clave manual y código de confirmación, opcional). La passkey, SMS y Telegram se agregan al primer ingreso con el aviso. |
| **v228 · 1.6.30** | Corrección: error interno al ingresar en servidores MySQL (clave de ajuste demasiado larga en el paso de usuario). Instalación: el administrador puede registrar una passkey (huella, rostro, PIN o llave) además de la app de códigos. |
| **v229 · 1.6.31** | Instalación: el registro de passkey va debajo del código de la app de códigos, separado para no confundirse con el campo de 6 dígitos. |
| **v230 · 1.6.32** | Custodios y choferes: ingreso con documento + código por WhatsApp, SMS o Telegram (a su teléfono registrado), con «Verificar con otro método»; la sala de control elige los métodos al registrarlos («Verificación de ingreso»); el equipo queda como confiable. Sin canal configurado conserva el ingreso solo con documento. |
| **v231 · 1.6.33** | Sin contraseñas: se eliminan el ingreso con clave, «olvidé mi clave», cambio de clave y claves al crear usuarios; las acciones delicadas (restablecer sistema, restaurar respaldo, actualizar, suprimir datos, cambiar contacto, quitar passkey/app) piden un código de confirmación. Al iniciar sesión, quien no tiene passkey registrada la ve ofrecida cada vez (botón «Más tarde»). |
| **v232 · 1.6.34** | Custodios y choferes: código de ingreso por correo o Telegram (según lo registrado). Nuevo campo correo. SMS solo con pasarela empresarial (Twilio/HTTP). |
| **v233 · 1.6.35** | Textos de la época con clave: el ingreso con passkey y la falta de método de verificación ya no dicen «Ingrese con su clave»; el ingreso del custodio dice «Documento no habilitado» en lugar de «Cédula»; la pregunta «Olvidé mi clave» de la Ayuda pasa a «No me llega el código de ingreso». Manual: historial de versiones reunido en la sección 23 y en orden, versiones y nombres de archivos al día. API.md actualizada al ingreso sin clave. |
| **v234 · 1.6.36** | Mantenimiento interno, sin cambios en el funcionamiento: bitácora de trabajo (`docs/BITACORA.md`) con lo hecho y los problemas de cada versión, empaquetador `herramientas/empaquetar.py` (exige versión nueva en cada entrega) y página de seguimiento de versiones. El paquete incluye `BITACORA.md`. |
| **v235 · 1.6.37** | **Pliego de ajustes 1:** destinatarios relacionados con clientes (se agregan solos al servicio de ese cliente); verificación en dos pasos **obligatoria** para custodios y choferes (sin correo, WhatsApp ni Telegram ya no se entra solo con el documento); custodio armado (en el custodio y en cada servicio); marca y modelo exacto y fotos del vehículo del custodio (adelante, atrás y lados); fotos de licencia (adelante y atrás), tarjeta de propiedad, SOAT y revisión tecnomecánica; SOAT y revisión tecnomecánica también en camiones; vencidos a la vista en las listas; ficha en PDF de cada custodio o chofer; fotos guardadas en carpetas por sección con filtro y compresión por carpeta. |
| **v236 · 1.6.38** | **Telegram al registrar custodios y choferes:** nuevo campo «Telegram (usuario o número)»; el código de ingreso puede llegar por Telegram aunque la persona no tenga correo (antes solo se buscaba por el teléfono). **Textos genéricos:** ayudas y ejemplos de los formularios ya no dependen del país (sin +58, 0414, V-, J-, «RIF» ni «C.C.»): «Código de país + número», «Identificación fiscal», «documento». **Toda foto se comprime:** el logo también se reduce al subirlo (máx. 800 px, PNG conserva transparencia) y el servidor comprime cualquier foto de más de 100 KB (antes 250 KB); los PNG de fotos pasan a JPEG con fondo blanco. «Comprimir fotos guardadas» ya no toca logos ni firmas. |
| **v237 · 1.6.39** | **Destinatarios y empresas:** al editar un destinatario se ven marcadas todas sus empresas (las elegidas y las de sus servicios) y se pueden quitar o agregar; al guardar un servicio, sus correos quedan vinculados de una vez a esa empresa, y si la empresa es nueva se registra sola en Clientes. **Usuarios:** se quitó «Suprimir datos» porque hacía lo mismo que «Eliminar usuario»; «Restablecer verificación» probado (borra el método, los equipos de confianza y cierra sus sesiones). **Modo nocturno:** las tarjetas de usuarios y el fondo de los mapas pequeños salían en blanco (colores sin definir); el ingreso aplica el tema antes de que cargue la app (el cuadro del código salía blanco al actualizar). **Nuevo menú «Entregados en lista»** con icono: guía, empresa, información, fecha de entrega, ruta, chofer, custodio y precintos, con buscador. **Camiones:** fotos del camión (adelante, atrás y ambos lados) además de los documentos. **Instalador:** el mensaje de WhatsApp inválido ya no muestra un ejemplo de Venezuela. |
| **v238 · 1.6.40** | **Buscador con accesos directos:** el buscador de operadores y administradores también encuentra funciones (escriba «custodios», «usuarios», «nuevo servicio»…) y lleva a ellas; las de administración solo aparecen al administrador. **Visitantes por empresa:** al crear o editar un visitante se eligen las empresas que puede ver (obligatorio); el servidor solo le envía los servicios en ruta de esas empresas y sus reportes, así que solo puede ver y buscar esos. El visitante no puede cambiarse sus empresas. **Selector de empresas con buscador** (mismo diseño que los destinatarios del servicio) en Destinatarios y en Visitantes. |
| **v239 · 1.6.41** | **Alta de usuarios sin clave:** se quitó el campo «Clave» del formulario de nuevo usuario (operador, visitante, administrador), que quedaba de la época con contraseña. La ventana final muestra solo el usuario y explica que la persona entra con un código de verificación por correo o Telegram; «Copiar datos» copia el usuario. |
| **v240 · 1.6.42** | **Custodios y choferes por módulos (acordeón):** cada módulo se llena y «Guardar y continuar» guarda y abre el siguiente (custodio: datos personales, vehículo y armamento, licencia y documentos, fotos del vehículo, acceso y verificación; chofer: datos personales, licencia y certificado, acceso). **Fotos alineadas** y sin saltos al subir (la ventana ya no vuelve arriba); dos por fila en el celular. **Celular:** el teclado ya no se reabre solo al cerrarlo. **Clientes:** sus destinatarios de reportes dentro del formulario, con buscador y «Nuevo correo». **Camiones:** botón PDF por camión. **Entregados en lista:** filtros, ordenar y «Descargar Excel» con lo filtrado. **Analítica:** «Filtros» y «Ordenar» junto a las pestañas; calendario del período más compacto. **Usuarios:** «Restablecer verificación» no hacía nada (error en la pantalla); corregido. Buscador: los atajos encuentran sin importar tildes. |
| **v241 · 1.6.43** | **Panel de licencias sin clave:** con la verificación en dos pasos activa, el ingreso pide solo el usuario y el captcha; luego se confirma con el código por correo o Telegram, o con la passkey (sin verificación configurada sigue pidiendo la clave, para no quedar fuera). **Captcha v2:** en Seguridad se guardan las claves de Google reCAPTCHA v2 y el ingreso muestra «No soy un robot» (sin claves usa el código en imagen). **Acciones sensibles** (pasarelas, actualizar el panel, quitar verificación…): ya no piden la clave; se permiten durante 30 minutos después de ingresar con código o passkey (antes, con la clave vacía, «Guardar y enviar» parecía no hacer nada). **Buscadores:** el panel envía `X-Robots-Tag: noindex` también en servidores nginx (ya tenía robots.txt y meta noindex, igual que el sistema). |
| **v242 · 1.6.44** | **GPS:** el límite de peticiones era por IP (600 cada 10 min) y bloqueaba cuando un servidor Traccar o una pasarela envía todos los equipos desde la misma IP; ahora es por equipo (300 cada 10 min) con un tope por IP mucho mayor. **Correo del reporte:** placa con marca/modelo, tipo y color del camión; chofer con documento, teléfono, licencia y empresa; custodio «Armado / No armado», vehículo y teléfono (respeta «Ocultar documentos y teléfonos»). **Acerca de:** muestra la versión real y ya no el nombre de la empresa. **Fechas** en formato dd/mm/aaaa. **PDF de custodio/chofer:** foto de perfil a la izquierda; fotos completas y más grandes (sin recortar). **Modo nocturno:** alertas de GPS y la ventana del código de confirmación (al actualizar) legibles. **Clientes:** el nuevo destinatario también lleva WhatsApp/SMS y Telegram. |
| **v243 · 1.6.45** | **Nuevo servicio:** salida estimada y entrega pactada con fecha (el calendario se cierra al elegir el día) y hora en lista de 15 en 15 minutos; los buscadores de chofer, custodio y camión se cierran al elegir. **Vistas:** En Ruta, Entregados y Monitoreo en Vivo con vista «Lista» (una línea por servicio: guía, empresa, ruta, placa, chofer/custodio, estado y fecha); Custodios, Choferes y Camiones con el selector de vista (tarjetas, cuadrícula, lista). |
| **v244 · 1.6.46** | **Ingreso único:** una sola pantalla con «Usuario o documento» para todos (se quitaron las pestañas Usuario / Custodio / Chofer). Si es un usuario, pide su código o passkey; si es el documento de un custodio o chofer habilitado, le envía el código a su correo, Telegram o WhatsApp sin volver a pedir el captcha. |
| **v245 · 1.6.47** | **Mapas:** botones «Puntos de interés» y «Rutas» para mostrarlos u ocultarlos (Monitoreo en Vivo y Mapa de GPS; se recuerda en cada equipo). Con el mapa de Monitoreo ampliado, a la izquierda aparecen los servicios en ruta con buscador para irlos seleccionando. **Buscador:** con muchos servicios muestra primero las coincidencias exactas de guía, placa o precinto, luego las parciales, y por empresa/chofer/custodio solo con 4 o más letras; máximo 12 resultados. **Vista «Lista»** más compacta (guía, placa y estado arriba; empresa y ruta debajo) en En Ruta, Entregados y Monitoreo; en Monitoreo el botón compacto ya no repite la lista. |
| **v246 · 1.6.48** | **Entregados en lista:** Filtros y Ordenar al lado de «Descargar Excel». **Guía de salida en PDF:** botón 🧾 en el servicio desde que inicia ruta, con toda la información del servicio y el reporte de salida. **Visitantes = destinatarios con acceso:** en el formulario de destinatario, «Darle acceso al sistema como visitante» con su usuario (verá los servicios en ruta de sus clientes); «+ Nuevo visitante» en Usuarios abre ese mismo formulario. |
| **v247 · 1.6.49** | **Seguridad (auditoría, fase 1):** el captcha falla cerrado (si Google no responde o las claves están mal, no deja pasar; emergencia: `'recaptcha_falla_abierta' => true` en config.local.php). El instalador se borra solo al verificar la instalación (además del bloqueo `datos/.instalado`). La pantalla «sistema no instalado» tiene el botón «Instalar Custodiapp». |

## 24. Apéndices

### A. Lista de verificación de entrega a un cliente nuevo
1. Cliente creado en el panel con plan, funciones, monto y días de gracia.
2. Subdominio con HTTPS y base de datos creados.
3. Instalador ejecutado, `instalar.php` borrado.
4. Cron activo y correo de prueba recibido.
5. Revisión de seguridad sin avisos rojos.
6. Logo, WhatsApp, Telegram y colores configurados.
7. Primer operador y custodio creados; equipos GPS registrados.
8. Capacitación al administrador y operadores (módulos de este manual).
9. Respaldo de `datos/` y `config.local.php` programado.

### B. Límites y valores por defecto
| Parámetro | Valor |
| --- | --- |
| Consulta de licencia | cada 5 minutos |
| Aviso de vencimiento | 7 días antes |
| Enlace público tras entrega | 7 días |
| Tope de SMS por día | 150 |
| Espera entre SMS | 10–20 s |
| Actualización de posición del servicio | máx. cada 2 min |
| Frecuencia GPS recomendada | 15 min |
| Equipo «En línea» | señal < 20 min |
| Mostrar ubicación al cliente | a menos de 30 km del destino |
| Mapa de GPS | actualiza cada 1 min (1/2/5/10/15) |
| Sesión inactiva | 10 min (5 min a 8 h) |
| Código de captcha del panel | 1 uso, 10 min |

### C. Glosario
**Guía**: número del servicio. **Custodio/escolta**: persona que acompaña la carga. **Precinto**: sello de seguridad. **POD**: prueba de entrega. **Sala de control**: operadores y administrador. **Función**: módulo que el superadministrador activa o apaga por cliente. **Baja**: marca que detiene los correos a una persona sin borrar sus datos.

### D. Documentos relacionados
`docs/HARDENING.md` (nginx y VPS), `docs/SEGURIDAD.md`, `docs/API.md` (apps), `README.md`.
