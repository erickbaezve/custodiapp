# -*- coding: utf-8 -*-
"""Genera docs/flujos/flujos.html: el flujo paso a paso de cada función de Custodiapp (quién, plan, dónde, diagrama y pasos).
Uso: python3 herramientas/gen_flujos.py   (vuelva a correrlo cuando agregue o cambie una función)"""
import html, pathlib, re
R = pathlib.Path(__file__).resolve().parents[1]
VER = re.search(r"RCC_VERSION\s*=\s*'([\d.]+)'", (R / "servidor/lib/version.php").read_text(encoding="utf-8")).group(1)

PLAN = {"todos": "Todos los planes", "B": "Básico", "P": "Profesional", "E": "Empresarial", "T": "Total", "dueño": "Solo el dueño"}
# (módulo, id, nombre, quién, plan, dónde, mermaid, [pasos], nota)
F = [
# ---------------- Acceso ----------------
("acceso", "ingreso", "Ingreso de coordinadores, operadores y visitantes", "Coordinador · Operador · Visitante", "todos", "Pantalla de ingreso",
 """flowchart LR
A["Escribe su usuario"] --> B{"Captcha y límite de intentos"}
B -->|ok| C["El sistema ofrece sus métodos:<br/>app de códigos, passkey, correo, Telegram, SMS, WhatsApp"]
C --> D["Recibe y escribe el código<br/>(o usa la passkey)"]
D --> E{"¿Código correcto?"}
E -->|sí| F["Sesión abierta<br/>(token en el equipo)"]
E -->|no| G["Intento fallido<br/>5 → bloqueo 5 min"]
F --> H["Aviso si es un equipo nuevo"]""",
 ["Escribe su usuario; el captcha y los límites de intentos frenan los robots.",
  "El sistema muestra sus métodos de verificación. A un usuario que no existe le muestra una lista parecida, para no revelar quién existe.",
  "Recibe el código por el medio elegido (o usa la passkey con huella o rostro) y lo escribe.",
  "Si es correcto, se abre la sesión. Los coordinadores deben usar app de códigos o passkey.",
  "Si entra desde un equipo nuevo, el coordinador recibe un aviso."], ""),
("acceso", "ingreso-custodio", "Ingreso de custodios y choferes", "Custodio · Chofer", "B", "Pantalla de ingreso → documento",
 """flowchart LR
A["Escribe su cédula"] --> B{"¿Está habilitado por el coordinador?"}
B -->|sí| C["Código por su medio registrado"]
C --> D["Entra a su panel"]
D --> E{"¿Documentos vencidos?"}
E -->|sí| F["No puede iniciar servicios"]
E -->|no| G["Ve sus servicios del día"]
B -->|no| H["Misma respuesta que un documento válido<br/>(no revela cédulas)"]""",
 ["El coordinador lo invita desde Custodios o Choferes (queda «habilitado»).",
  "Escribe su número de documento y recibe un código por su medio registrado.",
  "Su sesión dura hasta 180 días aunque no tenga señal, pero se cierra tras 30 días sin uso.",
  "Si tiene documentos vencidos (licencia, seguro…), el sistema no lo deja iniciar servicios."], ""),
("acceso", "sesiones", "Sesiones, cierre y revocación", "Todos · Coordinador revoca", "todos", "Menú → Salir · Centro de seguridad → Sesiones",
 """flowchart LR
A["Sesión abierta"] --> B["Cada 7 días: token nuevo<br/>(el anterior vale 3 días)"]
B --> C["Uso normal"]
C --> D{"¿Salir, revocar o tope de días?"}
D -->|sí| E["Se revoca toda la familia de tokens"]
E --> F["Si alguien reutiliza un token revocado:<br/>rechazo + auditoría"]""",
 ["El token se renueva solo cada 7 días; la app guarda el nuevo y el anterior sirve 3 días para lo que estaba en cola.",
  "Tope absoluto: 180 días en el teléfono, 90 en el navegador.",
  "Salir, cerrar la sesión desde Centro de seguridad, desactivar al usuario o cambiar su contacto revoca todos sus tokens de esa familia.",
  "Un token revocado nunca vuelve a servir y su reutilización queda en la auditoría."], ""),
# ---------------- Operación ----------------
("servicios", "crear-servicio", "Crear y programar un servicio", "Coordinador · Operador", "todos", "Itinerario → Nuevo servicio",
 """flowchart LR
A["Elige cliente, ruta, camión, chofer y custodio"] --> B["Carga: guía, precintos, peso,<br/>cadena de frío, manifiesto"]
B --> C["Destinatarios del cliente<br/>(se agregan solos)"]
C --> D["Guardar"]
D --> E["Queda en Itinerario"]
E --> F["Custodio y chofer lo ven en su panel"]""",
 ["Elige cliente, ruta, camión, chofer y custodio (con buscador; avisa si algún documento venció).",
  "Completa la carga: guía y precintos (con escáner en el teléfono), peso, carga peligrosa, cadena de frío y manifiesto de artículos.",
  "Los destinatarios del cliente se agregan solos para recibir los reportes.",
  "El servicio queda en Itinerario y aparece en el panel del custodio y del chofer."], ""),
("servicios", "iniciar-ruta", "Iniciar la ruta", "Custodio · Chofer", "B", "Panel del custodio → Iniciar servicio",
 """flowchart LR
A["Custodio toca Iniciar"] --> B["Revisa guía y precintos<br/>(escáner)"]
B --> C["Foto de salida + ubicación"]
C --> D["Servicio en Ruta"]
D --> E["GPS del teléfono empieza a enviar"]
D --> F["Correo/Telegram/WhatsApp<br/>de inicio al cliente"]""",
 ["El custodio confirma guía y precintos (puede escanearlos con la cámara).",
  "Toma la foto de salida; queda sellada con quién, dónde y cuándo.",
  "El servicio pasa a «En Ruta» y el GPS del teléfono empieza a enviar la posición.",
  "El cliente recibe el aviso de inicio por los canales de su plan."], ""),
("servicios", "reporte", "Reporte en ruta", "Custodio · Chofer → Sala", "B", "Panel del custodio → Reportar · Sala: Reportes en Ruta",
 """flowchart LR
A["Custodio: novedad, fotos, ubicación"] --> B{"¿Hay señal?"}
B -->|no| C["Queda en la cola del teléfono"]
C --> B
B -->|sí| D["Llega a la sala:<br/>Reportes en Ruta"]
D --> E{"Operador aprueba o corrige"}
E --> F["Correo + Telegram/WhatsApp<br/>a los destinatarios"]""",
 ["El custodio escribe la novedad (o elige una), toma fotos y el sistema agrega la ubicación.",
  "Sin señal, el reporte se guarda en el teléfono y se envía solo cuando vuelve la conexión.",
  "Llega a «Reportes en Ruta»: el operador lo revisa y lo aprueba (con permiso para aprobar).",
  "Se envía a los destinatarios con el mismo formato por correo, Telegram y WhatsApp."], ""),
("servicios", "convoy", "Convoy: un reporte para todos los camiones", "Custodio → Sala", "P", "Panel del custodio → Reporte para todo el convoy",
 """flowchart LR
A["Servicios con el mismo convoy"] --> B["Custodio envía UN reporte<br/>para todo el convoy"]
B --> C["Se crea uno por cada servicio"]
C --> D["Sala aprueba todos de una vez<br/>(app o Telegram)"]""",
 ["Los servicios que viajan juntos comparten el mismo nombre de convoy.",
  "El custodio envía un solo reporte y el sistema lo copia a cada servicio del convoy.",
  "La sala los aprueba de una vez desde la app o desde Telegram."], ""),
("servicios", "paradas", "Paradas programadas", "Coordinador → Custodio", "todos", "Servicio → Paradas",
 """flowchart LR
A["Coordinador define paradas<br/>y tiempo permitido"] --> B["GPS llega a 300 m"]
B --> C["Se anota la hora de llegada"]
C --> D["Se aleja a 500 m"]
D --> E["Hora de salida y tiempo detenido"]
E --> F{"¿Pasó del permitido?"}
F -->|sí| G["Se marca en el servicio"]""",
 ["Se definen las paradas del servicio con su tiempo permitido.",
  "Con el GPS, la llegada (300 m) y la salida (500 m) se anotan solas.",
  "Si se pasa del tiempo permitido, queda marcado en el servicio."], ""),
("servicios", "entrega", "Entrega y cumplido", "Custodio · Chofer → Cliente", "B", "Panel del custodio → Entregar",
 """flowchart LR
A["Llega al destino"] --> B["Quién recibe, firma y fotos"]
B --> C{"¿Entrega completa?"}
C -->|parcial| D["Se anotan cantidades"]
C -->|sí| E["Servicio Entregado"]
D --> E
E --> F["Cumplido PDF<br/>para custodio, chofer y sala"]
E --> G["Correo final con prueba de entrega<br/>y calificación"]""",
 ["Registra quién recibe, su firma y las fotos de la entrega.",
  "Si es parcial, anota las cantidades (cuenta para OTIF en el plan Empresarial).",
  "El servicio pasa a «Entregados» y se genera el cumplido en PDF.",
  "El cliente recibe la prueba de entrega y puede calificar el servicio."], ""),
("servicios", "manifiesto", "Manifiesto de carga", "Coordinador · Operador", "B", "Servicio → Manifiesto",
 """flowchart LR
A["Artículos: descripción, cantidad,<br/>unidad, peso"] --> B["Totales automáticos"]
B --> C["Aparece en el detalle, el PDF<br/>y el correo"]""",
 ["Se listan los artículos con cantidad, unidad y peso.",
  "El sistema suma los totales.",
  "El manifiesto sale en el detalle del servicio, en el PDF y en los correos."], ""),
("servicios", "escaner", "Escáner de guía y precinto", "Custodio · Operador", "B", "Campos Guía y Precinto → cámara",
 """flowchart LR
A["Toca el ícono de cámara"] --> B["Lee el código de barras o QR"]
B --> C["Llena el campo"]""",
 ["En el teléfono, toca la cámara junto al campo de guía o precinto.",
  "El código se lee y el campo se llena solo, sin errores de tipeo."], ""),
("servicios", "aviso-via", "Aviso de vía", "Sala → Custodios", "todos", "En Ruta → Aviso de vía",
 """flowchart LR
A["Sala escribe el aviso<br/>(cierre, derrumbe, protesta)"] --> B["Elige los servicios afectados"]
B --> C["Aparece en naranja en el panel del custodio"]
B --> D["Llega también por el chat"]""",
 ["La sala escribe el aviso y elige los servicios afectados.",
  "El custodio lo ve destacado en su panel y en el chat."], ""),
("servicios", "cambio-operador", "Cambio de operador", "Coordinador · Operador", "todos", "En Ruta → Cambio de operador",
 """flowchart LR
A["Termina el turno"] --> B["Elige al operador que recibe"]
B --> C["Los servicios pasan a su nombre"]
C --> D["Queda en la auditoría"]""",
 ["Al cambiar de turno, se pasan los servicios en curso al operador que recibe.",
  "El cambio queda registrado."], ""),
("servicios", "pactada", "Entrega pactada y OTIF", "Coordinador · Sala", "E", "Servicio → Ventana de entrega · Analítica",
 """flowchart LR
A["Ventana pactada con el cliente"] --> B{"¿Llega a tiempo?"}
B -->|tarde| C["Alerta en la sala"]
B --> D["Entrega completa o parcial"]
D --> E["OTIF: a tiempo y completa"]""",
 ["Se pacta una hora límite de entrega.",
  "Si el servicio va tarde, la sala ve la alerta.",
  "El indicador OTIF mide entregas a tiempo y completas."], ""),
# ---------------- Comunicación ----------------
("comunicacion", "correo", "Correos de reporte", "Sistema → Destinatarios", "B", "Automático · Reenviar desde el servicio",
 """flowchart LR
A["Reporte aprobado"] --> B["Plantilla única del servidor"]
B --> C["Mapa, fotos, equipo con botones<br/>de llamar, WhatsApp, Telegram"]
C --> D["Cola de correos<br/>(reintenta si falla)"]
D --> E["Destinatarios del servicio"]""",
 ["Cada reporte aprobado arma un correo con el mismo formato que Telegram.",
  "Lleva mapa, fotos, datos del servicio y el equipo (chofer y custodio) con botones de contacto.",
  "Sale por la cola de correos, que reintenta si el servidor de correo falla."], ""),
("comunicacion", "telegram", "Telegram (bot de la sala)", "Sala · Destinatarios · Custodios", "P", "Integraciones → Telegram",
 """flowchart LR
A["Reporte nuevo"] --> B["Bot avisa al grupo de la sala"]
B --> C{"Operador en Telegram"}
C -->|Aprobar| D["Se envía a destinatarios"]
C -->|No enviar + motivo| E["Queda registrado"]
A2["Custodio por Telegram"] --> F["Reporte, ubicación, fotos, precinto"]""",
 ["El bot avisa cada reporte a la sala, con botones para aprobar o no enviar (con motivo).",
  "Los destinatarios reciben los reportes por Telegram.",
  "El custodio también puede reportar por Telegram: ubicación, fotos y cambio de precinto."], ""),
("comunicacion", "whatsapp", "WhatsApp", "Sala → Destinatarios", "P", "Servicio → Compartir · Integraciones",
 """flowchart LR
A["Reporte"] --> B{"¿API configurada?"}
B -->|sí| C["Envío automático"]
B -->|no| D["Botón Compartir por WhatsApp"]""",
 ["Con la API oficial configurada, los reportes salen solos por WhatsApp.",
  "Sin ella, el operador comparte con un botón."], ""),
("comunicacion", "sms", "SMS automáticos", "Sistema → Destinatarios", "E", "Integraciones → SMS",
 """flowchart LR
A["Reporte o aviso"] --> B["Pasarela SMS"] --> C["Hasta 150 caracteres al celular"]""",
 ["Los avisos cortos salen por la pasarela de SMS configurada."], ""),
("comunicacion", "chat", "Chat con custodios", "Custodio ↔ Sala", "P", "Chats con custodios",
 """flowchart LR
A["Custodio escribe o graba audio"] --> B["Sala lo ve con aviso"]
B --> C["Responde"]
C --> D["El chat se borra a las 48 h"]""",
 ["Custodio y sala se escriben o mandan audios.",
  "Los chats se borran solos a las 48 horas."], ""),
("comunicacion", "push", "Notificaciones push", "Sistema → Custodios y choferes", "P", "Notificaciones push",
 """flowchart LR
A["Servicio nuevo, aviso o mensaje"] --> B["Firebase / Web Push"] --> C["Notificación en el teléfono"]""",
 ["Los avisos importantes llegan como notificación al teléfono aunque la app esté cerrada."], ""),
("comunicacion", "difusion", "Difusión (listas y campañas)", "Coordinador", "E", "Difusión (correo y Telegram)",
 """flowchart LR
A["Crea una lista"] --> B["Escribe la campaña"]
B --> C["Envío por correo y Telegram<br/>en tandas"]
C --> D["Baja con un clic"]""",
 ["Se arman listas de contactos y campañas.",
  "El envío va en tandas para no saturar; cada destinatario puede darse de baja."], ""),
("comunicacion", "wa-crm", "CRM de WhatsApp", "Coordinador · Operador", "E", "WhatsApp (conversaciones)",
 """flowchart LR
A["Mensaje entrante"] --> B["Bandeja de conversaciones"]
B --> C["Etiqueta y asigna a un operador"]
C --> D["Responde desde el sistema"]""",
 ["Las conversaciones de WhatsApp llegan a una bandeja.",
  "Se etiquetan, se asignan y se responden desde el sistema."], ""),
("comunicacion", "bot", "Bot de consultas", "Clientes · Custodios · Sala", "T", "Integraciones → Bot",
 """flowchart LR
A["Pregunta por WhatsApp o Telegram"] --> B["Bot identifica a la persona"]
B --> C["Responde: estado, ubicación, enlace"]""",
 ["El bot responde preguntas como «¿dónde va mi carga?» según quién pregunta."], ""),
# ---------------- GPS ----------------
("gps", "gps-app", "GPS del teléfono del custodio o chofer", "Custodio · Chofer", "E", "Automático al iniciar ruta",
 """flowchart LR
A["Servicio en ruta"] --> B["App envía posición<br/>cada N minutos"]
B --> C{"¿Hay datos?"}
C -->|no| D["Guarda en cola o envía SMS firmado"]
C -->|sí| E["Servidor: punto atómico<br/>(nunca retrocede)"]
E --> F["Mapa, servicio y paradas"]
F --> G["Al entregar, el GPS se apaga solo"]""",
 ["Al iniciar la ruta, la app envía la posición con la frecuencia que fijó el coordinador.",
  "Sin datos, guarda en cola o envía un SMS firmado con la ubicación.",
  "El servidor guarda el recorrido y la posición actual nunca retrocede, aunque lleguen puntos atrasados o a la vez.",
  "La clave del equipo se guarda cifrada en el Keystore (Android) o el Keychain (iPhone)."], ""),
("gps", "gps-equipos", "Equipos GPS (Traccar, OwnTracks, webhooks)", "Coordinador", "E", "Integraciones → GPS",
 """flowchart LR
A["Coordinador registra el equipo<br/>(IMEI, placa)"] --> B["Recibe la clave"]
B --> C["Equipo envía con encabezado<br/>(o k= en equipos viejos)"]
C --> D["Posición y telemetría"]""",
 ["Se registra cada equipo con su IMEI y placa y se le asigna una clave.",
  "El equipo envía con la clave en un encabezado; los que solo admiten «k=» quedan anotados para retirarlo."], ""),
("gps", "monitoreo", "Monitoreo en Vivo", "Sala", "P", "Monitoreo en Vivo",
 """flowchart LR
A["Servicios en ruta"] --> B["Mapa con camiones<br/>y última posición"]
B --> C["Alertas: sin señal, tarde,<br/>geocerca, velocidad"]""",
 ["La sala ve todos los camiones en el mapa con su última posición y alertas."], ""),
("gps", "mapa-gps", "Mapa de GPS (equipos y trazabilidad)", "Sala", "E", "Mapa de GPS",
 """flowchart LR
A["Todos los equipos"] --> B["Recorrido de las últimas horas"] --> C["Detalle por equipo"]""",
 ["Muestra los equipos GPS y su recorrido."], ""),
("gps", "navegacion", "Navegación para custodios y choferes", "Custodio · Chofer", "P", "Panel del custodio → Navegar",
 """flowchart LR
A["Toca Navegar"] --> B["Ruta más corta al destino"]
B --> C["Mapa que gira con el rumbo"]
C --> D{"¿Vía cerrada?"}
D -->|sí| E["Rutas alternas o Google Maps/Waze"]""",
 ["Calcula la ruta al destino con indicaciones y un mapa que gira con el rumbo.",
  "Si una vía está cerrada, ofrece rutas alternas o abre Google Maps o Waze."], ""),
("gps", "geocercas", "Geocercas", "Coordinador → Sala", "E", "Rutas y puntos → Zona de riesgo / prohibida",
 """flowchart LR
A["Define una zona y su radio"] --> B["Camión entra a la zona"] --> C["Alerta en la sala"]""",
 ["Se marcan zonas de riesgo o prohibidas para detenerse; al entrar un camión, la sala recibe la alerta."], ""),
("gps", "alertas-gps", "Alertas de velocidad y desvío", "Sala", "T", "Monitoreo en Vivo",
 """flowchart LR
A["Posición GPS"] --> B{"¿Exceso de velocidad<br/>o fuera de la ruta?"} -->|sí| C["Alerta en la sala"]""",
 ["Avisa si un camión va muy rápido o se sale de su ruta."], ""),
("gps", "recorrido", "Reproducción del recorrido", "Sala · Coordinador", "E", "Detalle del servicio → Reproducir",
 """flowchart LR
A["Servicio"] --> B["Reportes + GPS en orden"] --> C["Animación del recorrido en el mapa"]""",
 ["Reproduce en el mapa el recorrido del servicio con sus reportes."], ""),
("gps", "telemetria", "Telemetría de rastreadores", "Sala", "T", "Monitoreo · detalle del servicio",
 """flowchart LR
A["Rastreador: combustible, temperatura,<br/>puertas, batería, odómetro"] --> B{"¿Valor creíble para ese sensor?"}
B -->|no| C["Se descarta y queda en la auditoría"]
B -->|sí| D["Chips en el servicio"]
D --> E{"¿Temperatura fuera de rango<br/>o alarma?"} -->|sí| F["Aviso a la sala"]""",
 ["Lee los sensores del rastreador; cada sensor tiene su rango creíble y unidad.",
  "Valores imposibles se descartan y quedan en la auditoría.",
  "En cadena de frío, una temperatura fuera de rango avisa a la sala."], ""),
("gps", "odometro", "Lecturas de odómetro por revisar", "Sistema → Coordinador", "E", "Camiones → Lecturas de odómetro por revisar",
 """flowchart LR
A["Lectura del odómetro"] --> B{"¿Cuadra con la última validada<br/>y el tiempo de medición?"}
B -->|sí| C["Validada → kilometraje del camión"]
B -->|no| D["Pendiente (no toca el kilometraje)"]
D --> E{"Coordinador"}
E -->|Aprobar| F["Pasa a validada<br/>(si no hay una más nueva)"]
E -->|Rechazar| G["Se descarta"]""",
 ["Cada lectura se compara con la última validada usando la hora de medición del equipo.",
  "Si no cuadra (salto imposible, retroceso, muy distinta al camión), queda pendiente y no cambia el kilometraje.",
  "El coordinador la aprueba o rechaza; dos coordinadores a la vez no pueden aprobarla dos veces.",
  "Una lectura validada más nueva cierra la pendiente."], ""),
# ---------------- Cliente ----------------
("cliente", "enlace", "Seguimiento público (enlace y QR)", "Cliente final", "B", "Correo del cliente · Servicio → 🔗",
 """flowchart LR
A["Correo con enlace y QR"] --> B["Página pública del servicio"]
B --> C["Mapa en vivo, estado, reportes"]
C --> D["Al entregar: prueba de entrega<br/>y calificación"]""",
 ["El cliente abre el enlace o el QR del correo, sin usuario.",
  "Ve el mapa, el estado y los reportes; al final, la prueba de entrega y la calificación."], ""),
("cliente", "visitantes", "Panel de destinatarios (visitantes)", "Visitante", "P", "Ingreso con usuario → panel",
 """flowchart LR
A["Coordinador crea el acceso<br/>desde el destinatario"] --> B["Visitante entra con su código"]
B --> C["Ve solo los servicios de sus clientes"]""",
 ["El acceso se crea desde la ficha del destinatario.",
  "El visitante solo ve los servicios en ruta de sus clientes."], ""),
("cliente", "portal", "Portal del cliente (solicitudes)", "Visitante → Sala", "P", "Portal del cliente · Sala: Solicitudes de clientes",
 """flowchart LR
A["Cliente pide un servicio"] --> B["Sala: Solicitudes de clientes"]
B --> C{"¿Aceptar?"}
C -->|sí| D["Se crea el servicio"]
C -->|no| E["Rechazada con motivo"]
D --> F["Cliente descarga sus cumplidos"]""",
 ["El cliente pide un servicio desde su portal.",
  "La sala lo acepta (creando el servicio) o lo rechaza con motivo.",
  "El cliente descarga los cumplidos de sus servicios entregados."], ""),
("cliente", "api", "API para sistemas externos y webhooks", "Sistema del cliente", "T", "Integraciones → API",
 """flowchart LR
A["Sistema externo con clave de API"] --> B["Consulta servicios"]
C["Evento en Custodiapp"] --> D["Webhook al sistema del cliente"]""",
 ["Un sistema externo consulta los servicios con su clave y recibe eventos por webhook."], ""),
# ---------------- Sala de control ----------------
("sala", "dashboard", "Dashboard de inicio", "Coordinador · Operador", "B", "Dashboard",
 """flowchart LR
A["Servicios del día"] --> B["Cifras, mapa y alertas"] --> C["Clic → detalle"]""",
 ["Resume los servicios del día con cifras, mapa y alertas."], ""),
("sala", "tv", "Modo TV", "Sala de control", "T", "Modo TV",
 """flowchart LR
A["Pantalla grande"] --> B["Mapa y servicios en rotación"] --> C["Se actualiza solo"]""",
 ["Muestra el estado de la operación en la pantalla de la sala, sin tocar nada."], ""),
("sala", "minutas", "Minutas de turno y asistencia", "Operador · Coordinador", "B", "Minutas de turno · Bitácora",
 """flowchart LR
A["Inicio de turno"] --> B["Novedades del turno"] --> C["Entrega al siguiente operador"]""",
 ["Cada operador deja la minuta del turno y la asistencia queda registrada."], ""),
("sala", "permisos", "Permisos por operador", "Coordinador", "E", "Usuarios → Editar operador → Permisos",
 """flowchart LR
A["Coordinador marca qué puede hacer"] --> B["La pantalla oculta lo no permitido"]
A --> C["El servidor lo rechaza igual"]""",
 ["El coordinador decide qué puede hacer cada operador (crear, aprobar, eliminar, flota…).",
  "La pantalla lo oculta y el servidor lo rechaza aunque alguien lo intente directo."], ""),
("sala", "personalizar", "Personalización y plantilla", "Coordinador", "T (Moderna)", "Personalización · Configuración de la empresa",
 """flowchart LR
A["Logo, colores, nombre"] --> B["App, correos, PDF y página pública"]""",
 ["La marca de la empresa se aplica en la app, los correos, los PDF y la página pública. La plantilla «Moderna» es del plan Total."], ""),
# ---------------- Datos y flota ----------------
("datos", "base", "Custodios, choferes, camiones, clientes, rutas y puntos", "Coordinador · Operador", "todos", "Menú → cada sección",
 """flowchart LR
A["Alta con datos y fotos"] --> B["Documentos con vencimiento"]
B --> C{"¿Por vencer?"} -->|sí| D["Aviso"]
A --> E["Los cambios se propagan<br/>a los servicios por id"]""",
 ["Se registran con sus datos, fotos y documentos con fecha de vencimiento.",
  "Las cédulas son únicas; los cambios se reflejan en los servicios.",
  "El sistema avisa lo que está por vencer."], ""),
("datos", "flota", "Flota: mantenimiento y gastos", "Coordinador · Operador con permiso", "E", "Camiones → 🔧",
 """flowchart LR
A["Registro: mantenimiento o gasto"] --> B["Próximo mantenimiento por fecha o km"]
B --> C["Chip de aviso en la lista de camiones"]""",
 ["Se registran mantenimientos y gastos de cada camión.",
  "El próximo mantenimiento avisa por fecha o kilometraje."], ""),
("datos", "excel-pdf", "Excel e informes PDF", "Coordinador · Operador", "B / P", "Botones Descargar Excel · PDF",
 """flowchart LR
A["Lista o servicio"] --> B["Excel (Básico)"]
A --> C["PDF del servicio, GPS o cumplimiento (Profesional)"]""",
 ["Cualquier lista se descarga en Excel; los informes PDF son del plan Profesional."], ""),
("datos", "analitica", "Analítica", "Coordinador", "P", "Analítica",
 """flowchart LR
A["Servicios del periodo"] --> B["Tiempos, POD, satisfacción,<br/>apertura de enlaces"]""",
 ["Indicadores del periodo: entregas a tiempo, prueba de entrega, satisfacción y apertura de enlaces."], ""),
("datos", "archivo", "Archivo mensual", "Coordinador", "P", "Archivo mensual",
 """flowchart LR
A["Fin de mes"] --> B["Servicios entregados se archivan"] --> C["Consulta y descarga"]""",
 ["Los servicios entregados se archivan por mes para consulta."], ""),
# ---------------- Seguridad y sistema ----------------
("sistema", "offline", "Trabajo sin conexión y sincronización", "Todos", "todos", "Automático",
 """flowchart LR
A["Sin señal"] --> B["La app abre y guarda todo en el teléfono"]
B --> C["Vuelve la señal"]
C --> D{"¿Sesión válida?"}
D -->|sí| E["Envía la cola en orden"]
D -->|no| F["Pide ingresar; la cola espera<br/>a la misma persona"]""",
 ["La app abre y funciona sin señal; todo lo nuevo queda en una cola.",
  "Al volver la señal, envía la cola en orden.",
  "Si la sesión fue revocada, pide ingresar; la cola se envía cuando entra la misma persona (si entra otra, se borra)."], ""),
("sistema", "respaldos", "Respaldos de datos y de archivos", "Sistema · Coordinador", "todos", "Integraciones → Respaldos",
 """flowchart LR
A["Cada día: respaldo de datos"] --> C["Cifrado por bloques"]
B["Cada 7 días: respaldo de archivos<br/>(fotos, audios, documentos)"] --> C
C --> D["Copia externa S3"]
D --> E{"¿Llegó y coincide?"}
E -->|sí| F["Completada y verificada"]
E -->|no| G["Fallida → reintento del cron"]""",
 ["Cada día se crea el respaldo de datos y cada 7 días el de archivos, cifrados por bloques.",
  "Si hay S3, se copian por streaming y se verifica que llegaron intactos.",
  "Respaldos muestra el estado real de cada copia y de la última restauración.",
  "Restaurar comprueba todo antes de tocar nada y, si falla a la mitad, no deja cambios."], ""),
("sistema", "restaurar", "Restaurar en un servidor nuevo", "Dueño · Coordinador", "todos", "Instalación nueva → Respaldos",
 """flowchart LR
A["Instalación nueva"] --> B["Pone la clave maestra guardada<br/>y compara la huella"]
B --> C["Copia los respaldos a datos/respaldos"]
C --> D["Restaura datos"] --> E["Restaura archivos"]
E --> F["Todo vuelve, verificado por SHA-256"]""",
 ["Instala, pone la clave maestra guardada fuera del servidor y comprueba la huella.",
  "Copia los respaldos y restaura primero los datos y después los archivos."], ""),
("sistema", "clave", "Clave maestra: custodia y rotación", "Dueño (consola)", "todos", "php cli/clave_maestra.php",
 """flowchart LR
A["huella"] --> B["Comparar con la copia guardada"]
C["exportar"] --> D["Guardar fuera del servidor"]
E["rotar --si"] --> F{"¿Todo abre con la actual?"}
F -->|no| G["Cancela sin cambios"]
F -->|sí| H["Vuelve a cifrar secretos y respaldos"] --> I["Muestra la clave nueva"]""",
 ["La clave maestra cifra secretos y respaldos; se maneja solo por consola en el servidor.",
  "«huella» compara sin mostrarla; «exportar» la muestra para guardarla; «rotar» la cambia y vuelve a cifrar todo."], ""),
("sistema", "centro", "Centro de seguridad", "Coordinador", "P", "Centro de seguridad",
 """flowchart LR
A["Sesiones abiertas"] --> B["Cerrar una o todas las demás"]
C["Integridad de archivos"] --> D["Alerta si cambian"]
E["Alertas de ataque"] --> F["Aviso al coordinador"]""",
 ["Ver y cerrar sesiones, revisar la integridad de los archivos del sistema y recibir alertas."], ""),
("sistema", "auditoria", "Auditoría verificable", "Coordinador", "T", "Centro de seguridad → Verificar integridad",
 """flowchart LR
A["Cada acción"] --> B["Registro con sello encadenado"]
B --> C["Verificar integridad"]
C --> D{"¿Alguien borró o cambió un registro?"} -->|sí| E["Se detecta"]""",
 ["Cada registro de la bitácora lleva un sello encadenado con el anterior; la verificación detecta cualquier cambio."], ""),
("sistema", "actualizar", "Actualizaciones del sistema", "Coordinador", "todos", "Más → Actualizar",
 """flowchart LR
A["Versión nueva disponible"] --> B["Actualizar ahora (código de confirmación)"]
B --> C["Copia del código actual"]
C --> D["Verifica la firma y reemplaza<br/>(no toca datos ni configuración)"]
D --> E{"¿Problema?"} -->|sí| F["Deshacer actualización"]""",
 ["El sistema avisa la versión nueva; se instala con un botón.",
  "Antes guarda el código actual; si algo falla, «Deshacer actualización» vuelve atrás."], ""),
("sistema", "membresia", "Membresía y licencia", "Coordinador", "todos", "Mi membresía",
 """flowchart LR
A["Licencia del panel del dueño"] --> B["Funciones del plan"]
B --> C["La app oculta y el servidor rechaza<br/>lo que el plan no incluye"]
A --> D["Vencimiento y pagos"]""",
 ["La licencia define el plan y sus funciones; lo no incluido se oculta y el servidor lo rechaza.",
  "El coordinador ve el vencimiento y paga desde «Mi membresía»."], ""),
("sistema", "instalador", "Instalación desde cero", "Dueño", "todos", "instalar.php · Docker",
 """flowchart LR
A["Servidor o Docker"] --> B["instalar.php"]
B --> C["Empresa, coordinador con app de códigos,<br/>correo, licencia"]
C --> D["Listo: el instalador se bloquea"]""",
 ["Se instala en hosting o con Docker (claves generadas al azar).",
  "El instalador crea la empresa y el coordinador y después se bloquea."], ""),
# ---------------- Panel de licencias ----------------
("licencias", "lic-clientes", "Panel de licencias: clientes y planes", "Superadministrador (dueño)", "dueño", "Panel de licencias",
 """flowchart LR
A["Nuevo cliente"] --> B["Elige plan o funciones a medida"]
B --> C["Precio sugerido según su lista"]
C --> D["Clave de licencia (o vitalicia)"]
D --> E["La instalación del cliente la consulta"]""",
 ["El dueño crea el cliente, elige el plan (o funciones a medida) y el precio se sugiere solo.",
  "Entrega la clave; la instalación del cliente consulta la licencia y aplica el plan."], ""),
("licencias", "lic-precios", "Planes y precios", "Superadministrador (dueño)", "dueño", "Panel de licencias → Planes y precios",
 """flowchart LR
A["Básico 11"] --> B["Profesional 24"] --> C["Empresarial 34"] --> D["Total 41"]
E["Precio por plan y por función"] --> F["A medida: base + funciones"]""",
 ["Cada plan incluye el anterior y explica para quién es y por qué vale su precio.",
  "El dueño fija el precio de cada plan y de cada función para cotizar a medida."], ""),
("licencias", "lic-pagos", "Pagos, avisos y actualizaciones", "Superadministrador (dueño)", "dueño", "Panel de licencias",
 """flowchart LR
A["Pago registrado o en línea"] --> B["Vencimiento recalculado"]
C["Por vencer"] --> D["Aviso al dueño y al cliente"]
E["Versión nueva publicada"] --> F["Clientes la instalan con un botón"]""",
 ["Registra pagos, avisa vencimientos y publica las versiones nuevas para que los clientes actualicen."], ""),
]
MOD = [("acceso", "Acceso y sesiones"), ("servicios", "Servicios y operación"), ("comunicacion", "Comunicación"), ("gps", "GPS y rastreo"),
       ("cliente", "Cliente final"), ("sala", "Sala de control"), ("datos", "Datos y flota"), ("sistema", "Seguridad y sistema"), ("licencias", "Panel de licencias")]
e = html.escape
def plan_chip(p):
    k = p.split()[0]
    c = {"todos": "p0", "B": "p1", "P": "p2", "E": "p3", "T": "p4", "dueño": "p5"}.get(k, "p0")
    t = PLAN.get(p, p.replace("B / P", "Básico / Profesional").replace("T (Moderna)", "Todos (Moderna: Total)"))
    return f'<span class="chip {c}">{e(t)}</span>'
out = []
for mk, mn in MOD:
    items = [f for f in F if f[0] == mk]
    out.append(f'<section class="mod" id="m-{mk}"><h2>{e(mn)} <span class="cnt">{len(items)}</span></h2>')
    for (_, fid, nom, quien, plan, donde, mm, pasos, nota) in items:
        txt = (nom + " " + quien + " " + donde + " " + " ".join(pasos)).lower()
        out.append(f'<article class="fl" id="{fid}" data-t="{e(txt)}"><header><h3>{e(nom)}</h3><div class="meta">{plan_chip(plan)}<span class="who">{e(quien)}</span></div></header>'
                   f'<p class="donde"><span class="lb">Dónde</span>{e(donde)}</p><div class="dia"><pre class="mermaid">{e(mm)}</pre></div>'
                   f'<ol class="pasos">' + "".join(f"<li>{e(p)}</li>" for p in pasos) + '</ol></article>')
    out.append('</section>')
nav = "".join(f'<a href="#m-{k}">{e(n)}</a>' for k, n in MOD)
page = f'''<title>Flujos de Custodiapp</title>
<meta name="claude:viewport-fit-sides" content="cover">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Sans+Condensed:wght@600;700&family=IBM+Plex+Mono:wght@500&display=swap">
<style>
/* Mapa de operación: índice por módulo arriba, tarjetas de flujo en una columna legible; cada tarjeta = plan, quién, dónde, diagrama, pasos */
:root{{--bg:#f3f5f7;--panel:#ffffff;--ink:#17212b;--muted:#5a6774;--line:#d6dde4;--accent:#c97a00;--accent-ink:#1b1200;
--p0:#e7ebef;--p1:#dbe8fb;--p2:#e8defb;--p3:#d5f0ec;--p4:#fbe9cc;--p5:#f0dede;
--f-disp:"IBM Plex Sans Condensed","Arial Narrow",system-ui,sans-serif;--f-body:"IBM Plex Sans",system-ui,-apple-system,"Segoe UI",sans-serif;--f-mono:"IBM Plex Mono",ui-monospace,monospace}}
@media (prefers-color-scheme: dark){{:root:not([data-theme="light"]){{--bg:#0f151b;--panel:#17202a;--ink:#e6edf3;--muted:#9aa8b5;--line:#2a3643;--accent:#f0a830;--accent-ink:#1b1200;
--p0:#24303c;--p1:#1d3150;--p2:#33274f;--p3:#173d39;--p4:#45341a;--p5:#432a2a;color-scheme:dark}}}}
:root[data-theme="dark"]{{--bg:#0f151b;--panel:#17202a;--ink:#e6edf3;--muted:#9aa8b5;--line:#2a3643;--accent:#f0a830;--accent-ink:#1b1200;
--p0:#24303c;--p1:#1d3150;--p2:#33274f;--p3:#173d39;--p4:#45341a;--p5:#432a2a;color-scheme:dark}}
*{{box-sizing:border-box}}
body{{background:var(--bg);color:var(--ink);font:15px/1.55 var(--f-body)}}
.wrap{{max-width:980px;margin:0 auto;padding-block:20px 60px;padding-left:max(16px,env(safe-area-inset-left,0px));padding-right:max(16px,env(safe-area-inset-right,0px));display:grid;gap:18px}}
.top{{display:grid;gap:8px;border-bottom:3px solid var(--accent);padding-bottom:14px}}
.top h1{{font:700 clamp(26px,5vw,38px)/1.1 var(--f-disp);margin:0;letter-spacing:.01em;text-wrap:balance}}
.top p{{margin:0;color:var(--muted);max-width:68ch}}
.ver{{font:500 12px var(--f-mono);color:var(--muted)}}
.tools{{display:flex;flex-wrap:wrap;gap:10px;align-items:center;position:sticky;top:env(safe-area-inset-top,0px);z-index:5;background:var(--bg);padding-block:10px}}
body::before{{content:"";position:fixed;inset:0 0 auto;height:env(safe-area-inset-top,0px);z-index:10;background:var(--bg)}}
#q{{flex:1 1 260px;min-width:0;height:42px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font:inherit;background:var(--panel);color:var(--ink)}}
#q:focus-visible,.nav a:focus-visible{{outline:2px solid var(--accent);outline-offset:2px}}
.nav{{display:flex;flex-wrap:wrap;gap:6px}}
.nav a{{font:600 12px/1 var(--f-body);text-transform:uppercase;letter-spacing:.05em;color:var(--ink);text-decoration:none;padding:7px 9px;border:1px solid var(--line);border-radius:6px;background:var(--panel)}}
.nav a:hover{{border-color:var(--accent)}}
.leyenda{{display:flex;flex-wrap:wrap;gap:6px;align-items:center;color:var(--muted);font-size:13px}}
.mod{{display:grid;gap:12px;scroll-margin-top:120px}}
.mod h2{{font:700 22px/1.2 var(--f-disp);margin:14px 0 0;display:flex;align-items:baseline;gap:8px}}
.cnt{{font:500 13px var(--f-mono);color:var(--muted)}}
.fl{{background:var(--panel);border:1px solid var(--line);border-radius:10px;padding:16px;display:grid;gap:10px;min-width:0;scroll-margin-top:120px}}
.fl header{{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:baseline;justify-content:space-between}}
.fl h3{{margin:0;font:600 17px/1.3 var(--f-body);text-wrap:balance}}
.meta{{display:flex;flex-wrap:wrap;gap:8px;align-items:center}}
.who{{font-size:13px;color:var(--muted)}}
.chip{{font:600 11px/1 var(--f-body);text-transform:uppercase;letter-spacing:.05em;padding:5px 8px;border-radius:4px;color:var(--ink);white-space:nowrap}}
.p0{{background:var(--p0)}}.p1{{background:var(--p1)}}.p2{{background:var(--p2)}}.p3{{background:var(--p3)}}.p4{{background:var(--p4)}}.p5{{background:var(--p5)}}
.donde{{margin:0;font-size:14px;display:flex;gap:8px;flex-wrap:wrap}}
.lb{{font:600 11px/1.9 var(--f-body);text-transform:uppercase;letter-spacing:.06em;color:var(--muted)}}
.dia{{overflow-x:auto;border:1px dashed var(--line);border-radius:8px;padding:10px;background:var(--bg)}}
.dia pre{{margin:0;font:13px/1.4 var(--f-mono);white-space:pre}}
.pasos{{margin:0;padding-left:20px;display:grid;gap:4px;max-width:72ch}}
.vacio{{color:var(--muted)}}
@media (prefers-reduced-motion: reduce){{html{{scroll-behavior:auto}}}}
</style>
<div class="wrap">
<div class="top"><span class="ver">Custodiapp {VER} · {len(F)} funciones</span><h1>Flujos de Custodiapp</h1>
<p>Cómo funciona cada parte del sistema: quién la usa, en qué plan está incluida, dónde se encuentra en el menú y los pasos que sigue, de principio a fin.</p>
<div class="leyenda">Planes: <span class="chip p0">Todos</span><span class="chip p1">Básico</span><span class="chip p2">Profesional</span><span class="chip p3">Empresarial</span><span class="chip p4">Total</span><span class="chip p5">Solo el dueño</span> · cada plan incluye los anteriores</div></div>
<div class="tools"><input id="q" type="search" placeholder="Buscar: GPS, entrega, respaldo, Telegram…" aria-label="Buscar una función"><nav class="nav" aria-label="Módulos">{nav}</nav></div>
{"".join(out)}
<p class="vacio" id="nada" hidden>No hay funciones con ese nombre. Pruebe con otra palabra.</p>
</div>
<script>
(function(){{var q=document.getElementById("q"),A=[].slice.call(document.querySelectorAll(".fl")),S=[].slice.call(document.querySelectorAll(".mod")),nd=document.getElementById("nada");
function norm(s){{return s.toLowerCase().normalize("NFD").replace(/[\\u0300-\\u036f]/g,"")}}
A.forEach(function(a){{a._t=norm(a.getAttribute("data-t"))}});
q.addEventListener("input",function(){{var v=norm(q.value.trim()),n=0;A.forEach(function(a){{var ok=!v||a._t.indexOf(v)>=0;a.hidden=!ok;if(ok)n++}});S.forEach(function(s){{s.hidden=!s.querySelector(".fl:not([hidden])")}});nd.hidden=n>0}});}})();
</script>
'''
dst = R / "docs" / "flujos" / "flujos.html"; dst.parent.mkdir(parents=True, exist_ok=True); dst.write_text(page, encoding="utf-8")
print(f"flujos: {len(F)} funciones → {dst.relative_to(R)}")
