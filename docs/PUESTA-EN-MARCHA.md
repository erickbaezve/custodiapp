# Puesta en marcha con clientes reales

Lista de pasos para pasar de las pruebas a trabajar con clientes reales. Marque cada punto antes de seguir. Versión 1.9.46.

## A. Infraestructura (una vez)

1. **Servidor del panel de licencias** aparte del de los clientes, por ejemplo `licencias.su-dominio.com`, con HTTPS. Instale el panel con `rastreo-licencias.zip` y su `.htaccess` (`licencias-htaccess.txt`).
2. **Servidor de cada cliente** (cada uno en su dominio) según la carga: hasta ~30 servicios al día, VPS 2 vCPU · 8 GB (MANUAL §3.1); ~3.000 servicios al mes con 100 conectados, VPS 4 vCPU · 8 GB (`SERVIDOR-3000.md`).
3. **Dominio y HTTPS** (Let's Encrypt o el de su hosting) y **Cloudflare** delante.
4. **Cron cada minuto** (`cron.php`): sin cron no salen correos ni avisos, no se limpia el GPS y no se hacen respaldos.
5. **Respaldos fuera del servidor** (S3) y una **restauración de prueba** (Más → Respaldos → probar restauración).
6. **Correo de salida** con un proveedor de envío para el volumen real (con 20 destinatarios por servicio, ~600.000 entregas al mes para 3.000 servicios: Amazon SES, Brevo o Resend; no el SMTP del hosting) y registros **SPF, DKIM y DMARC**; envíe un reporte de prueba con 20 destinatarios y revise que no llegue a spam.
7. Con **Nginx**: reglas de `HARDENING.md` y **Revisión de seguridad** en verde.

## B. Panel de licencias

1. Entre al panel con doble factor (app de códigos o passkey) y guarde los **códigos de respaldo** en un lugar seguro.
2. **Mis datos**: nombre comercial, logo, contactos, términos y política de privacidad.
3. **Precios y planes** definitivos.
4. Por cada cliente: crear el cliente, **dominio autorizado**, plan, fecha de vencimiento y la clave de licencia.
5. **Publicar actualización** solo con `rastreo-instalador.zip` (el panel ya rechaza el archivo equivocado). Use el **grupo piloto** para probar una versión con un cliente antes de liberarla a todos.

## C. Instalación de cada cliente

1. Subir `rastreo-instalador.zip` y abrir `instalar.php`: base MySQL, empresa, coordinador con app de códigos, URL y clave de licencia.
2. **Borrar `instalar.php`** al terminar (el sistema avisa si sigue ahí).
3. **Mi empresa**: logo, colores, encabezado de documentos, zona horaria y país.
4. **Integraciones**: correo, bot de Telegram, WhatsApp (Meta o un servidor propio), SMS si aplica, mapas, GPS, Firebase para la app Android y almacenamiento S3.
5. **Seguridad**: doble factor obligatorio para coordinadores, verificación en dos pasos para custodios y choferes, cierre de sesión por inactividad.
6. **Capacidad**: con muchos usuarios, tiempo real solo para la sala (Servidor y recursos).
7. Cargar **clientes, destinatarios, rutas, puntos, custodios, choferes y camiones** (con documentos y fechas de vencimiento).

## D. Apps

1. Compilar el **APK de Android** y la app de **iPhone** con el servidor del cliente (GitHub → Actions → instaladores) y el ícono de la marca (`marca/icono.png`).
2. Probar en **teléfonos reales**: permisos «Permitir todo el tiempo», GPS en segundo plano con la pantalla apagada, vehículo detenido, sin datos (SMS automático en Android) y notificaciones push.
3. iPhone: publicar por TestFlight o App Store (cuenta de Apple Developer); Android: Play Store o APK directo.
4. Escritorio (Windows y Mac) si la sala lo usa.

## E. Prueba piloto (1 a 2 semanas)

1. Un cliente real con 5 a 10 servicios de verdad, en paralelo con su forma de trabajo actual.
2. Comprobar de punta a punta: crear el servicio → salida → reportes con fotos → aviso de vía → pánico de prueba → entrega con firma → informe y cumplido en PDF (también desde un iPhone) → correo al cliente → enlace público → Telegram y WhatsApp.
3. Revisar cada día la **bitácora**, el **Centro de seguridad** y **Servidor y recursos**.
4. Corregir lo que salga y publicar la versión con el grupo piloto antes de liberarla.

## F. Lo que falta probar en real (de la bitácora)

- PDF descargado desde un **iPhone** (logo y código de barras).
- **GPS en segundo plano** en teléfonos reales (Android e iPhone) y SMS sin señal.
- **Firebase** real (push en la app Android).
- **WhatsApp** con un servidor real (OpenWA, WuzAPI, Evolution o Baileys) o con la API de Meta y sus plantillas aprobadas.
- **Telegram con cuenta normal** con un TelegramApiServer real (formato del webhook).
- **Prueba de carga** en el servidor real (`SERVIDOR-3000.md` §7) y la prueba de concurrencia de la auditoría en el VPS.

## G. Legal y soporte

1. **Términos y política de privacidad** visibles (pie de la app y panel), con el tratamiento de ubicación, fotos y datos personales de custodios y choferes, y su consentimiento.
2. **Contrato o acuerdo de servicio** con cada cliente: disponibilidad, respaldos, soporte, precio y vencimiento.
3. **Canal de soporte** (WhatsApp o Telegram del proveedor, ya en el panel) y horario.
4. **Capacitación**: manual (`Manual-Custodiapp.pdf`) y una sesión con coordinadores, operadores, custodios y choferes.
