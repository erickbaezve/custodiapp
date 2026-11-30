"""1.8.6: corre TODAS las pruebas automáticas antes de cada versión (auditoría: «pruebas automatizadas»).

Arma servidores de prueba limpios en una carpeta temporal:
  - sistema en http://127.0.0.1:8095 (SQLite), con los códigos de ingreso y los correos capturados en archivos;
  - panel de licencias en http://127.0.0.1:8098.
Corre cada prueba de pruebas/ y deja el resultado en pruebas/ultimo_resultado.json.
herramientas/empaquetar.py se niega a empaquetar si ese resultado no es de la versión actual o tiene fallas.

Uso: python3 herramientas/pruebas_todas.py
Necesita: php y node en el PATH. La prueba de push consulta a Google (FCM), así que necesita internet.
"""
import json, os, pathlib, re, shutil, subprocess, sys, tempfile, time, urllib.request

R = pathlib.Path(__file__).resolve().parent.parent
VER = re.search(r"RCC_VERSION\s*=\s*'([\d.]+)'", (R / "servidor/lib/version.php").read_text(encoding="utf-8")).group(1)
W = pathlib.Path(tempfile.mkdtemp(prefix="rcc-pruebas-"))
L = W / "lic"
procs = []


def sh(cmd, **kw):
    return subprocess.run(cmd, capture_output=True, text=True, **kw)


def esperar(url, seg=10):
    for _ in range(seg * 10):
        try:
            urllib.request.urlopen(url, timeout=1)
            return True
        except Exception:
            time.sleep(0.1)
    return False


def parche(archivo, ancla, extra):
    s = archivo.read_text(encoding="utf-8")
    assert ancla in s, f"No encontré el punto de captura en {archivo.name}"
    archivo.write_text(s.replace(ancla, ancla + extra, 1), encoding="utf-8")


# ---- servidor del sistema (el script de preparación ya captura los códigos de ingreso en cap.txt) ----
r = sh(["bash", str(R / "pruebas/preparar_servidor_local.sh"), str(R / "servidor"), str(W), "8095"], env=dict(os.environ, PHP_CLI_SERVER_WORKERS="4"))
if r.returncode:
    sys.exit("No se pudo preparar el servidor de pruebas: " + r.stderr[-400:])
srv = W / "srv"
# los correos no salen: se guardan en correos.txt; «falla@demo.test» simula un buzón que rechaza
# (1.9.19: la prueba de muchos destinatarios pone RCC_SMTP_REAL=1 para hablar con su servidor SMTP simulado)
parche(srv / "lib/correo.php", "function enviar_correo($para, $asunto, $texto, $html, $adjuntos = [], $oculto = false) {\n",
       "    if (getenv('RCC_SMTP_REAL')) goto real;\n"
       "    if (in_array('falla@demo.test', (array) $para, true)) throw new RuntimeException('buzón inexistente (prueba)');\n"
       f"    file_put_contents('{W}/correos.txt', json_encode(['para'=>$para,'asunto'=>$asunto,'html'=>$html,'texto'=>$texto]).\"\\n\", FILE_APPEND); return;\n    real:\n")
(W / "correos.txt").write_text("")
# huellas de integridad de esta copia (lleva dos archivos de captura cambiados a propósito)
sh([sys.executable, str(R / "herramientas/integridad.py")])
shutil.copy(R / "servidor/lib/integridad.json", srv / "lib/integridad.json")
sh(["php", "-r", '$a=json_decode(file_get_contents("lib/integridad.json"),true);foreach(["lib/mensajeria.php","lib/correo.php"] as $f)$a["archivos"][$f]=hash_file("sha256",$f);file_put_contents("lib/integridad.json",json_encode($a));'], cwd=srv)

# ---- panel de licencias ----
shutil.copytree(R / "licencias", L)
for f in (L / "datos").glob("*"):
    if f.name not in (".htaccess", ".gitignore"):
        f.unlink() if f.is_file() else shutil.rmtree(f)
(L / "datos/sin_captcha.txt").write_text("")
parche(L / "seguridad.php", "function lic_mail(array $d, string $para, string $asunto, string $html, string $responder = '', string $nombre = ''): void\n{\n",
       "    if ($para === 'falla@demo.test') throw new RuntimeException('buzón inexistente (prueba)');\n"
       f"    file_put_contents('{W}/lic_correos.txt', json_encode(['para'=>$para,'asunto'=>$asunto,'html'=>$html]).\"\\n\", FILE_APPEND); return;\n")
sh(["pkill", "-f", "php -S 127.0.0.1:8098"])
procs.append(subprocess.Popen(["php", "-S", "127.0.0.1:8098", "-t", str(L)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL))
if not esperar("http://127.0.0.1:8095/") or not esperar("http://127.0.0.1:8098/"):
    sys.exit("Los servidores de prueba no respondieron.")

# ---- pruebas ----
env = dict(os.environ, S=str(W), P=str(R))
P = [
    ("Sesiones del teléfono", ["node", "pruebas/v176_sesiones.js"]),
    ("Permisos por rol", ["node", "pruebas/v175_permisos.js"]),
    ("GPS de la app", ["node", "pruebas/v1686_gps_app.js"]),
    ("GPS por SMS", ["node", "pruebas/v1687_gps_sms.js"]),
    ("Datos ajenos y concurrencia", ["node", "pruebas/v1680_idor_concurrencia.js"]),
    ("Centro de seguridad", ["node", "pruebas/v178_centro.js"]),
    ("Difusión", ["node", "pruebas/v180_difusion.js"]),
    ("Listas automáticas", ["node", "pruebas/v181_listas_auto.js"]),
    ("Notificaciones push (API + Google)", ["node", "pruebas/v181_push.js"]),
    ("Cifrado push", ["php", "pruebas/v181_push_cripto.php", str(srv)]),
    ("Deshacer actualización", ["php", "pruebas/v186_deshacer.php", str(srv)]),
    ("Respaldos: prueba de restauración", ["php", "pruebas/v186_respaldo.php", str(srv)]),
    ("Panel de licencias: Difusión", ["zsh", "pruebas/v180_lic_difusion.sh", str(L), str(W / "lic_correos.txt")]),
    ("Auditoría interna: ataques a la API", ["node", "pruebas/v187_auditoria.js"]),
    ("Auditoría interna: correo, integridad y deshacer", ["php", "pruebas/v187_auditoria.php", str(srv)]),
    ("Auditoría interna: panel de licencias", ["zsh", "pruebas/v187_lic_auditoria.sh", str(L)]),
    ("Panel de licencias: intentos de ingreso y límites", ["zsh", "pruebas/v1912_lic_intentos.sh", str(L)]),
    ("Instalador: app de códigos y Telegram", ["zsh", "pruebas/v189_instalador_totp.sh", str(R / "servidor"), str(W / "inst"), str(R / "licencias")]),
    ("Bot de Telegram propio de cada empresa", ["php", "pruebas/v190_telegram_bot.php", str(srv)]),
    ("Notificaciones push: listas propias", ["node", "pruebas/v190_push_listas.js"]),
    ("Licencia: funciones activables y planes", ["node", "pruebas/v190_licencia_funciones.js"]),
    ("Cerrar todas las demás sesiones", ["node", "pruebas/v190_sesiones_otras.js"]),
    ("CRM de WhatsApp", ["node", "pruebas/v192_wa_crm.js"]),
    ("Sesión de custodios y choferes sin vencimiento", ["php", "pruebas/v192_sesion_escolta.php", str(srv)]),
    ("GPS y SMS solo con servicio en curso", ["php", "pruebas/v194_gps_detener.php", str(srv)]),
    ("Push en la app Android (Firebase)", ["node", "pruebas/v197_push_fcm.js"]),
    ("PDF del informe y del cumplido en hoja carta", ["node", "pruebas/v199_pdf_carta.js"]),
    ("Frecuencia del GPS y del SMS de cada teléfono", ["node", "pruebas/v1910_gps_frecuencia.js"]),
    ("Nombre de la ubicación: punto a 200 m o dirección exacta", ["node", "pruebas/v1911_ubicacion.js"]),
    ("Vistas: itinerario, hora en listas, Eliminar y aviso del GPS", ["node", "pruebas/v1913_vistas.js"]),
    ("Ventana de permisos del GPS en segundo plano", ["node", "pruebas/v1914_permisos.js"]),
    ("Duplicados simultáneos, reintentos y GPS con memoria del servicio", ["node", "pruebas/v1915_duplicados_gps.js"]),
    ("Excel con logo y confidencialidad, inactividad y direcciones", ["node", "pruebas/v1915_excel_sesion.js"]),
    ("Íconos de las apps desde un solo archivo", [sys.executable, "pruebas/v1916_iconos.py"]),
    ("Barra de estado clara en las apps nativas", ["node", "pruebas/v1917_barra_estado.js"]),
    ("Vistas 1.9.18: lista en celular con hora de 12 h e ingreso de la app", ["node", "pruebas/v1918_vistas.js"]),
    ("Fichas 1.9.18: el cambio de custodio, chofer o camión llega a todos sus servicios y al GPS", ["node", "pruebas/v1918_fichas.js"]),
    ("Documentos vencidos 1.9.18: el servicio no inicia la ruta", ["node", "pruebas/v1918_vencidos.js"]),
    ("Pantallas 1.9.18: Guardar todo, buscador al habilitar, GPS de todos, editar rutas y ciudades", ["node", "pruebas/v1918_ui.js"]),
    ("Doble factor fuerte obligatorio para coordinadores (1.9.19)", ["node", "pruebas/v1919_dos_fuerte.js"]),
    ("Aviso de ingreso desde un equipo nuevo (1.9.19)", ["php", "pruebas/v1919_equipo_nuevo.php", str(srv)]),
    ("Licencias: clave pública del panel incluida en el paquete (1.9.19)", ["php", "pruebas/v1919_licencia_pub.php", str(srv), str(R)]),
    ("Política de seguridad sin scripts en línea: instalador y panel (1.9.19)", ["node", "pruebas/v1919_csp.js"]),
    ("Reportes a 20 o más destinatarios: copia oculta, grupos y reintento sin repetir (1.9.19)", ["php", "pruebas/v1919_correos_muchos.php", str(srv)]),
    ("Apps: servidor una sola vez, comprobado y sin poder cambiarlo (1.9.20)", ["node", "pruebas/v1920_apps_servidor.js"]),
    ("Formularios de reporte, entrega y servicio ordenados (1.9.20)", ["node", "pruebas/v1920_formularios.js"]),
    ("Chat: contactos de todos los custodios y choferes y buscador (1.9.20)", ["node", "pruebas/v1920_chat_contactos.js"]),
    ("Nuevo usuario: volver de Destinatario a otro rol (1.9.21)", ["node", "pruebas/v1920_usuario_rol.js"]),
    ("Chofer con 2 custodios, sin señal, GPS en la entrega, descargas y portapapeles en las apps (1.9.22)", ["node", "pruebas/v1922_varios.js"]),
    ("Teclado que no se cierra, ingreso que no se reinicia, aviso de vencidos (1.9.23)", ["node", "pruebas/v1923_teclado_ingreso.js"]),
    ("Licencia vitalicia firmada, atada al dominio y sin panel (1.9.24)", ["php", "pruebas/v1924_vitalicia.php", str(srv), str(R)]),
    ("Paradas programadas: llegada y salida con el GPS (1.9.25)", ["php", "pruebas/v1925_paradas.php", str(srv)]),
    ("Paradas programadas: editor y estado en el detalle (1.9.25)", ["node", "pruebas/v1925_paradas_ui.js"]),
    ("Reportes de custodios y choferes por Telegram (1.9.26)", ["php", "pruebas/v1926_telegram_reporte.php", str(srv)]),
    ("Descarga real de la actualización desde el panel (1.9.27)", ["php", "pruebas/v1927_descarga.php", str(R)]),
    ("Habilitar o editar un custodio en Usuarios actualiza su ficha y sus servicios (1.9.28)", ["node", "pruebas/v1928_usuario_ficha.js"]),
    ("Ubicación en tiempo real de Telegram como un GPS más (1.9.29)", ["php", "pruebas/v1929_telegram_vivo.php", str(srv)]),
    ("Sala de control por Telegram: vincular, aprobar, rechazar, buscar y reportar (1.9.29)", ["php", "pruebas/v1929_telegram_sala.php", str(srv)]),
    ("Pantalla «Sala por Telegram» y GPS de Telegram en los reportes (1.9.29)", ["node", "pruebas/v1929_ui.js"]),
    ("Telegram: pánico, novedad crítica a la sala y correo con historial (1.9.30)", ["php", "pruebas/v1930_telegram_alertas.php", str(srv)]),
    ("Telegram con varios roles: elegir rol, menú y comandos de cada uno (1.9.31)", ["php", "pruebas/v1931_telegram_roles.php", str(srv)]),
    ("Telegram con botones: pantallas en el mismo mensaje, Atrás, respuestas rápidas y cola de aprobación (1.9.32)", ["php", "pruebas/v1932_telegram_botones.php", str(srv)]),
    ("Dos custodios en todo: compartir, Telegram, correo, PDF, enlace público, Excel y buscadores (1.9.33)", ["node", "pruebas/v1933_dos_custodios.js"]),
    ("Telegram: nombre del lugar y fotos selladas con los datos del reporte (1.9.34)", ["php", "pruebas/v1934_telegram_lugar_fotos.php", str(srv)]),
    ("Telegram: aviso de aprobación desde la app, más funciones de la sala y del custodio, vínculo por correo (1.9.35)", ["php", "pruebas/v1935_telegram_mas.php", str(srv)]),
    ("Fotos selladas en el servidor con mini mapa (app, web y Telegram) (1.9.36)", ["php", "pruebas/v1936_fotos_selladas.php", str(srv)]),
    ("La app envía los datos de cada foto para el sello (1.9.36)", ["node", "pruebas/v1936_fotos_ui.js"]),
    ("Telegram: coordinador y operador en el mismo Telegram (1.9.37)", ["php", "pruebas/v1937_telegram_dos_usuarios.php", str(srv)]),
    ("WhatsApp por OpenWA (no oficial)", ["node", "pruebas/v199_openwa.js"]),
    ("Código de barras de la guía, «Aviso de vía» y cédulas únicas (1.9.38)", ["node", "pruebas/v1938_ui.js"]),
    ("Precinto por Telegram, ejemplos, vincular otro usuario, fotos de la sala y chofer con GPS (1.9.38)", ["php", "pruebas/v1938_servidor.php", str(srv)]),
    ("WhatsApp por WuzAPI, Evolution API y Baileys API (1.9.39)", ["node", "pruebas/v1939_pasarelas.js"]),
    ("Integraciones: campos de WuzAPI, Evolution API y Baileys API (1.9.39)", ["node", "pruebas/v1939_ui.js"]),
    ("PDF desde el iPhone: logo sin recorte y código de barras (1.9.40)", ["node", "pruebas/v1940_pdf_ios.js"]),
    ("Guía y código de barras en un mismo bloque; «Precinto» rotulado; precintos más bajos (1.9.42)", ["node", "pruebas/v1941_guia_bloque.js"]),
    ("PDF: código de barras arriba de la guía y logo transparente sin fondo negro (1.9.41)", ["node", "pruebas/v1941_pdf_rotulo.js"]),
    ("El aviso de suscripción no tapa el final de la pantalla ni la barra de navegación (1.9.43)", ["node", "pruebas/v1943_aviso_lic.js"]),
    ("Candado: no se publica ni se instala el paquete equivocado; se quitan archivos del panel del sistema (1.9.43)", ["php", "pruebas/v1943_paquete.php", str(srv)]),
    ("Telegram con cuenta normal: conexión, chats, grupos, envío y primer contacto (1.9.44)", ["node", "pruebas/v1944_tg_cuenta.js"]),
    ("Telegram con cuenta normal: pantalla e Integraciones (1.9.44)", ["node", "pruebas/v1944_tg_ui.js"]),
    ("Capacidad: tiempo real en caché y solo para la sala (1.9.46)", ["node", "pruebas/v1946_capacidad.js"]),
    ("«Capacidad para su volumen» en tarjetas en el celular y recomendación alineada (1.9.47)", ["node", "pruebas/v1947_capacidad_ui.js"]),
    ("Copia nocturna en Google Drive: fotos y correos por guía, liberar el VPS (1.9.48)", ["php", "pruebas/v1948_gdrive.php", str(srv)]),
    ("Copia en Google Drive: pantalla (1.9.48)", ["node", "pruebas/v1948_gdrive_ui.js"]),
    ("Precintos rotulados en las listas de En Ruta, Entregados y Monitoreo (1.9.49)", ["node", "pruebas/v1949_precintos_listas.js"]),
    ("Listas ordenadas: ruta abreviada, empresa completa, precintos (1.9.49)", ["node", "pruebas/v1949_listas_orden.js"]),
    ("Copia en Google Drive con MySQL/MariaDB: intercalación (1.9.50)", ["php", "pruebas/v1950_gdrive_mysql.php"]),
    ("Modo TV: 3 vistas (Tarjetas, Grande, Lista) (1.9.50)", ["node", "pruebas/v1950_tv_vistas.js"]),
    ("Menú «Más» con todo lo del menú ☰ y sus iconos (1.9.50)", ["node", "pruebas/v1950_menu_mas.js"]),
    ("1.9.95: logo del cliente en los servicios de la app del custodio (solo el id), sin abrir la ficha del cliente", ["php", "pruebas/v1995_logo_cliente.php", str(srv)]),
    ("1.9.95: en «En Ruta» el servicio con reporte por aprobar sube al primer lugar", ["node", "pruebas/v1995_pend_primero.js"]),
    ("1.9.96: orden de reportes del custodio: punto de salida, inicio de ruta, normales", ["node", "pruebas/v1996_orden_reportes.js"]),
    ("1.9.98: novedades antes de iniciar en la web (el servicio sigue en el itinerario)", ["node", "pruebas/v1998_novedad_antes.js"]),
    ("1.9.94: paradas plegables, salida/entrega como ubicación, destinatarios en ruta, quién está en la salida, chofer ocupado, Mis datos", ["node", "pruebas/v1994_web_sala.js"]),
    ("Navegación del custodio y chofer: API, permisos y OSRM propio (1.9.51)", ["node", "pruebas/v1951_navegar.js"]),
    ("Navegación del custodio y chofer: pantalla (1.9.51)", ["node", "pruebas/v1951_navegar_ui.js"]),
    ("Punto exacto de salida y de entrega del servicio (1.9.51)", ["node", "pruebas/v1951_puntos_ui.js"]),
    ("Datos de ejemplo con puntos exactos y mapa del correo con la ruta de la sala (1.9.52)", ["node", "pruebas/v1952_ejemplos_mapa.js"]),
    ("Geocercas, escáner de guía y precinto, reproducción del recorrido (1.9.53)", ["node", "pruebas/v1953_funciones.js"]),
    ("El teclado del teléfono no se cierra al escribir (1.9.53)", ["node", "pruebas/v1953_teclado.js"]),
    ("Asistente de WhatsApp por rol, Telegram (navegar, precinto, geocercas) y geocercas en el servidor (1.9.53)", ["php", "pruebas/v1953_wa_tg.php", str(srv)]),
    ("Cambio de operador: asumir el monitoreo y avisos (1.9.54)", ["node", "pruebas/v1954_operador.js"]),
    ("Diseño unificado, mapa con puntos exactos, esperando la carga y asumir monitoreo (1.9.54)", ["node", "pruebas/v1954_diseno.js"]),
    ("Panel del custodio y chofer ordenado y segundo chofer (1.9.55)", ["node", "pruebas/v1955_custodio.js"]),
    ("Cada uno ve a sus compañeros y el estado en la línea de las ciudades (1.9.57)", ["node", "pruebas/v1957_equipo.js"]),
    ("Un solo modelo de correo del reporte: lo arma el servidor para la app y Telegram (1.9.58)", ["php", "pruebas/v1958_correo_unico.php", str(srv)]),
    ("La app manda el reporte y el servidor arma el correo (1.9.58)", ["node", "pruebas/v1958_correo_app.js"]),
    ("Convoy: camiones juntos y un reporte para todos (1.9.59)", ["node", "pruebas/v1959_convoy.js"]),
    ("Convoy: aprobar todos sus reportes de una vez (app y Telegram) (1.9.59)", ["php", "pruebas/v1959_convoy_aprobar.php", str(srv)]),
    ("Guardar configuración de la empresa en el celular (1.9.59)", ["node", "pruebas/v1959_config_guardar.js"]),
    ("Manifiesto de carga y autocompletar direcciones (1.9.60)", ["node", "pruebas/v1960_manifiesto.js"]),
    ("Mantenimiento y gastos de la flota (1.9.61)", ["node", "pruebas/v1961_flota.js"]),
    ("Portal del cliente: permisos en el servidor (1.9.61)", ["php", "pruebas/v1961_portal.php", str(srv)]),
    ("Portal del cliente: pedir servicios, cumplidos y solicitudes en la sala (1.9.61)", ["node", "pruebas/v1961_portal_ui.js"]),
    ("Permisos por operador en el servidor (1.9.62)", ["php", "pruebas/v1962_permisos.php", str(srv)]),
    ("Permisos por operador en la app (1.9.62)", ["node", "pruebas/v1962_permisos_ui.js"]),
    ("Telemetría de los rastreadores en el servidor (1.9.63)", ["php", "pruebas/v1963_telemetria.php", str(srv)]),
    ("Planes del panel de licencias con las funciones nuevas y su cumplimiento (1.9.67)", ["php", "pruebas/v1967_planes.php", str(srv), str(R)]),
    ("Auditoría 1.9.68: odómetro pendiente de validación, GPS atómico con peticiones simultáneas, rangos por sensor y clave sin k=", ["php", "pruebas/v1968_gps.php", str(srv)]),
    ("Auditoría 1.9.68: respaldo con fotos, audios y documentos y restauración en una instalación limpia", ["php", "pruebas/v1968_respaldo.php", str(srv)]),
    ("Auditoría 1.9.68: sesiones con tope, inactividad, rotación del token y revocación; ingreso sin revelar usuarios", ["php", "pruebas/v1968_sesiones.php", str(srv)]),
    ("Auditoría 1.9.68: librerías locales con SRI, dependencias, Docker, clave maestra y credenciales GPS del teléfono", ["php", "pruebas/v1968_infra.php", str(srv), str(R)]),
    ("Credenciales GPS de Android: RccSecreto compilado contra Android 14 y migración en la JVM (1.9.69)", ["sh", "pruebas/v1968_android_jvm.sh", str(R)]),
    ("Rotación de la clave maestra en el lugar: secretos y respaldos se vuelven a cifrar y se cancela si algo no abre (1.9.69)", ["php", "pruebas/v1969_rotar_clave.php", str(srv)]),
    ("Auditoría 1.9.69 AUTH-05: rotación con peticiones simultáneas (un solo sucesor), familia de sesión y revocación completa", ["php", "pruebas/v1969_sesiones_familia.php", str(srv)]),
    ("Auditoría 1.9.69 GPS-05: aprobación de odómetros con peticiones simultáneas (doble aprobación y lecturas GPS a la vez)", ["php", "pruebas/v1969_odo_concurrencia.php", str(srv)]),
    ("Auditoría 1.9.69 BAK-03: respaldo de 120 MB con 64 MB de memoria, S3 por streaming y estado real de la copia externa", ["php", "pruebas/v1969_respaldo_s3.php", str(srv)]),
    ("Auditoría 1.9.70 BAK-04: respaldo de datos por bloques (40.000 documentos con 64 MB), restauración por partes y sin cambios a medias", ["php", "pruebas/v1970_respaldo_datos.php", str(srv)]),
    ("Misión final 1.9.71: logout durante la rotación, aprobación con lecturas simultáneas y odómetro fuera de orden (SQLite)", ["php", "pruebas/v1971_concurrencia.php", str(srv)]),
    ("Misión final 1.9.71: migraciones de esquema reproducibles (cli/migrar.php)", ["php", "pruebas/v1971_migrar.php", str(srv)]),
    ("1.9.72 BAK-05: la restauración repone ajustes, chats de Telegram y app de códigos, sin tocar el estado propio del servidor", ["php", "pruebas/v1972_restaurar_completo.php", str(srv)]),
    ("1.9.72 INF-05: rotación de la clave cortada a la mitad (3 puntos y por variable): mantenimiento 503 y recuperación sin mezcla", ["php", "pruebas/v1972_rotacion_fallos.php", str(srv)]),
    ("1.9.72 GPS-09: paradas sin posiciones viejas, salida después de la llegada y sin pisar cambios simultáneos", ["php", "pruebas/v1972_paradas.php", str(srv)]),
    ("1.9.72: tarjetas del equipo en el reporte por correo: solo iconos, solo los canales que tiene, una columna", ["php", "pruebas/v1972_correo_equipo.php", str(srv)]),
    ("1.9.72: reportes en la app: «Editar» abre la edición, mapa solo con ubicación adjunta, GPS no se adjunta solo, quitar foto", ["node", "pruebas/v1972_reporte_ui.js"]),
    ("1.9.73: correos con plantillas A, B y C (novedad y cumplido), opciones del panel y la clásica intacta", ["php", "pruebas/v1973_correo_plantillas.php", str(srv)]),
    ("1.9.73: recorrido real del servicio (GPS de todos sus equipos o reportes) para el mapa, el PDF y el link público", ["php", "pruebas/v1973_recorrido.php", str(srv)]),
    ("1.9.73: link público nuevo (API y navegador en móvil y PC, en ruta, entregado y clásico)", ["php", "pruebas/v1973_seguimiento.php", str(srv)]),
    ("1.9.73: selector de diseño en el panel, PDF nuevo del cumplido y del reporte, mapa del correo con el recorrido", ["node", "pruebas/v1973_documentos_ui.js"]),
    ("1.9.74: diseños iguales a la propuesta: cumplido con chofer y custodios antes del mapa, equipo en 2 columnas, ejemplos del panel y link público con llegada estimada", ["php", "pruebas/v1974_documentos.php", str(srv)]),
    ("1.9.74: pantalla «Diseño de correos y documentos», PDF del reporte y del cumplido (A/B/C) y PDF de trazabilidad GPS nuevo", ["node", "pruebas/v1974_documentos_ui.js"]),
    ("1.9.76: diseño en celular, tableta y laptop: sin desbordes, fecha una vez, aviso «Reportar» legible, «ENTREGADO» sin tapar, rutas con ciudad", ["node", "pruebas/v1976_diseno.js"]),
    ("1.9.77: correos del sistema con su motivo (código para actualizar, restaurar…), avisos con título propio y diseños D y E", ["php", "pruebas/v1977_correos_sistema.php", str(srv)]),
    ("1.9.78: modo claro y oscuro de todos los correos (reportes, cumplidos, códigos y avisos) con texto legible", ["php", "pruebas/v1978_modo_oscuro.php", str(srv)]),
    ("1.9.78: link público (clásico, A, B, C) y ejemplo del panel en modo claro y oscuro", ["node", "pruebas/v1978_modo_oscuro.js"]),
    ("1.9.79: contacto, pago reportado, aviso de actualización y correos del panel de licencias con el diseño nuevo", ["php", "pruebas/v1979_correos_notif.php", str(srv)]),
    ("1.9.80: correos editables: textos es/en/pt con variables, activar/desactivar, copias y diseño de los correos del sistema", ["php", "pruebas/v1980_correos_editables.php", str(srv)]),
    ("1.9.80: pantalla «Correos del sistema» (lista, variables, vista previa claro/oscuro, guardar)", ["node", "pruebas/v1980_correos_ui.js"]),
    ("1.9.80: panel de licencias → «Correos»: textos, activar/desactivar, copias y diseño", ["zsh", "pruebas/v1980_lic_correos.sh", str(L), str(W / "lic_correos.txt")]),
    ("1.9.81: los 5 diseños del PDF del reporte y del cumplido son distintos (tabla, línea de tiempo, ejecutivo, tarjetas, minimalista)", ["node", "pruebas/v1981_pdf_disenos.js"]),
    ("1.9.82: fotos del reporte dentro del correo (también si la app no las adjuntó), firma y foto en el cumplido, quién reportó y «solo el logo»", ["php", "pruebas/v1982_fotos_correo.php", str(srv)]),
    ("1.9.83: paradas marcadas a mano (sin coordenadas), precintos del panel de custodios como En Ruta, el reporte espera su foto en la cola; sala de control a cargo en los PDF", ["node", "pruebas/v1983_paradas.js"]),
    ("Apps nativas (Android Compose / iPhone SwiftUI): textos es/en/pt generados y al día, sin textos escritos a mano", ["python3", "pruebas/nativo_textos.py"]),
    ("1.9.92/1.9.93: paradas en el mapa a pantalla completa (ruta trazada, agregar, mover, quitar y ordenar), miniatura inmediata de las fotos de soporte y destinatarios compactos con ventana para editar", ["node", "pruebas/v1992_paradas_mapa.js"]),
    ("1.9.94: un chofer no maneja dos camiones a la vez (el custodio sí puede llevar dos)", ["php", "pruebas/v1994_chofer_unico.php", str(srv)]),
    ("1.9.94: el custodio o chofer pide cambios en su ficha y la sala los aprueba o rechaza", ["php", "pruebas/v1994_ficha_cambio.php", str(srv)]),
    ("1.9.96: la sala aprueba o no envía desde la app un reporte del custodio (mismo camino que Telegram)", ["php", "pruebas/v1996_propuesta_app.php", str(srv)]),
    ("1.9.99: corregir un reporte pendiente (custodio el suyo; la sala cualquiera y al aprobar)", ["php", "pruebas/v1999_propuesta_editar.php", str(srv)]),
    ("1.9.103: passkeys dentro de la app Android (assetlinks y origen de la app)", ["php", "pruebas/v19103_passkey_app.php", str(srv)]),
    ("1.9.104: la app Android manda sus cierres a la bitácora (app_fallo)", ["node", "pruebas/v19104_app_fallo.js"]),
    ("1.9.105: custodios y choferes entran con passkey y la registran en Mis datos", ["node", "pruebas/v19105_passkey_custodio.js"]),
    ("1.9.106: enlace del servicio para descargar informe y cumplido (se crea si falta)", ["node", "pruebas/v19106_enlace_servicio.js"]),
    ("1.9.107: un reporte se revisa una sola vez en cualquier plataforma; «en el punto de salida» compartido", ["node", "pruebas/v19107_revision_unica.js"]),
    ("1.9.107: avisos de vía editables y foto sola del correo a todo el ancho", ["php", "pruebas/v19107_avisos_fotos.php", str(srv)]),
    ("1.9.107: lista de correos dados de baja y aviso al volver a agregarlos", ["node", "pruebas/v19107_bajas.js"]),
    ("1.9.108: fichas en PDF de custodios, choferes y camiones con el formato nuevo", ["node", "pruebas/v19108_fichas_pdf.js"]),
    ("1.9.108: botón universal «Nuevo reporte» en En Ruta y Dashboard (elegir el servicio)", ["node", "pruebas/v19108_nuevo_reporte_web.js"]),
    ("1.9.107: ubicación del reporte con nombre del lugar, nunca solo coordenadas", ["php", "pruebas/v19107_ubicacion_nombre.php", str(srv)]),
    ("1.9.107: llegada o salida de parada una sola vez (chofer, custodio o sala)", ["node", "pruebas/v19107_parada_unica.js"]),
    ("1.9.104: etiquetas adhesivas de 10 × 15 cm en la web (PDF por bulto)", ["node", "pruebas/v19104_etiquetas.js"]),
    ("1.9.96: la ruta larga se aligera para que la navegación llegue rápido", ["php", "pruebas/v1996_nav_aligerar.php", str(srv)]),
    ("1.9.91: fotos más livianas: el sello usa la calidad de Configuración (no 85 %) y las fotos suben de a 3", ["php", "pruebas/v1991_fotos_livianas.php", str(srv)]),
    ("1.9.90: correo más rápido: sale antes que Telegram, 20 destinatarios en un envío, fotos de Telegram en álbum subido una vez, correos con error no frenan los nuevos, Telegram después de responder", ["php", "pruebas/v1990_correo_rapido.php", str(srv)]),
    ("1.9.89: paradas por el bot de Telegram del custodio (llegada, salida, otra parada) y anotadas al aprobar por Telegram", ["php", "pruebas/v1989_telegram_paradas.php", str(srv)]),
    ("1.9.89: Centro de seguridad → «Probar mapa de las fotos»", ["node", "pruebas/v1989_fotos_diag.js"]),
    ("1.9.88: paradas con ubicación (sin hora) y «llegó al punto de salida y espera la carga»", ["node", "pruebas/v1988_paradas_espera.js"]),
    ("1.9.87: «Reportes enviados» del custodio y chofer solo de servicios activos", ["node", "pruebas/v1987_reportes_enviados.js"]),
    ("1.9.87: auditoría de seguridad: rutas sin sesión, permisos por rol, datos ajenos, fotos sin ubicación oculta y claves en el código", ["node", "pruebas/v1987_seguridad.js"]),
    ("1.9.85: fotos de los reportes en el PDF nuevo, copia sellada en el teléfono y botón «Enviar reporte» / «Guardar reporte»", ["node", "pruebas/v1985_fotos_pdf.js"]),
    ("1.9.85: por Telegram llegan las fotos del reporte y, en la entrega, la firma de quien recibe", ["php", "pruebas/v1985_telegram_fotos.php", str(srv)]),
    ("1.9.85: formulario de paradas solo con la parada (sin ubicación, estado ni tipo), botón «Registrar parada»/«Reanudar marcha» y nombres de botones concretos", ["node", "pruebas/v1985_paradas_form.js"]),
    ("1.9.84: correo: reenvío dentro del bloque de la novedad, firma al ancho del botón, «Reportó» siempre, sala a cargo sin repetir (Telegram)", ["php", "pruebas/v1984_correo.php", str(srv)]),
    ("1.9.84: un solo botón «🅿 Paradas»: el formulario lista las paradas con lo que falta (llegada o salida)", ["node", "pruebas/v1984_paradas_boton.js"]),
    ("1.9.83: todo «Descargar» baja el PDF sin imprimir (link público, enlace del correo, panel, analítica, factura); quién reportó y sala a cargo en el link", ["node", "pruebas/v1983_descargas.js"]),
    ("1.9.83: «En el punto de salida, esperando la carga» no avisa que la carga salió; quién reportó y la sala de control a cargo en los correos", ["php", "pruebas/v1983_correo_salida.php", str(srv)]),
    ("Telemetría en la app (1.9.63)", ["node", "pruebas/v1963_telemetria_ui.js"]),
    ("Navegación: mapa que gira con el rumbo, rutas alternas y aviso de vía (1.9.65)", ["node", "pruebas/v1965_nav_rumbo.js"]),
    ("Vista en lista de Camiones y bases de datos en el celular (1.9.65)", ["node", "pruebas/v1965_lista_movil.js"]),
    ("Auditoría: ingreso sin revelar cédulas registradas (1.9.66)", ["node", "pruebas/v1966_auditoria_api.js"]),
    ("Segundo chofer: acceso al servicio en el servidor (1.9.55)", ["php", "pruebas/v1955_chofer2.php", str(srv)]),
    ("Telegram: webhook con 403 se repara o se explica", ["php", "pruebas/v1918_telegram_webhook.php", str(srv)]),
    ("Barrido de pantallas (roles, tamaños y temas)", ["node", "pruebas/barrido.js"]),
    # al final: restaura un respaldo y cierra todas las sesiones del servidor de pruebas
    ("Auditoría: GPS sin retroceso, telemetría y odómetro creíbles, restaurar cierra sesiones (1.9.66)", ["php", "pruebas/v1966_auditoria.php", str(srv)]),
]
# 1.9.71 (misión final): las pruebas de concurrencia y de sesiones se repiten contra MySQL/MariaDB REAL cuando hay uno de pruebas.
# RCC_PRUEBAS_MYSQL=host:puerto:usuario:clave (p. ej. docker run -d --network host mariadb:11 --port=3307). La base rccp_suite se borra y se crea.
_my = os.environ.get('RCC_PRUEBAS_MYSQL', '')
if _my:
    _h, _pt, _u, _c = (_my.split(':') + ['', '', '', ''])[:4]
    r = sh(["bash", str(R / "pruebas/preparar_servidor_mysql.sh"), str(R / "servidor"), str(W / "my"), "rccp_suite", _h, _pt, _u, _c])
    if r.returncode: sys.exit("No se pudo preparar el servidor de pruebas con MariaDB: " + (r.stdout + r.stderr)[-400:])
    msrv = W / "my" / "srv"
    for _n, _t in [("GPS atómico, odómetro y clave por encabezado", "v1968_gps"), ("sesiones: tope, rotación y revocación", "v1968_sesiones"), ("rotación simultánea y familia de sesión", "v1969_sesiones_familia"),
                   ("aprobación simultánea de odómetros", "v1969_odo_concurrencia"), ("logout durante la rotación, interbloqueos y odómetro fuera de orden", "v1971_concurrencia"),
                   ("paradas con posiciones viejas y escrituras simultáneas (GPS-09)", "v1972_paradas"), ("restauración completa: ajustes, Telegram y app de códigos (BAK-05)", "v1972_restaurar_completo"),
                   ("recorrido real del servicio (1.9.73)", "v1973_recorrido"), ("correos con plantillas A, B y C (1.9.73)", "v1973_correo_plantillas"), ("diseños de documentos 1.9.74", "v1974_documentos")]:
        P.insert(len(P) - 1, ("MariaDB real: " + _n, ["php", "pruebas/" + _t + ".php", str(msrv)]))
# 1.9.71: copia externa contra un S3 REAL de pruebas (firma AWS4 verificada), si se indica RCC_S3_PRUEBA=endpoint|bucket|clave|secreto
if os.environ.get('RCC_S3_PRUEBA'):
    P.insert(len(P) - 1, ("S3 real: respaldos subidos, bajados idénticos, firma y bucket incorrectos, fotos en S3 (1.9.71)", ["php", "pruebas/v1971_s3_real.php", str(srv)]))
res = []
for nombre, cmd in P:
    if "panel de licencias" in nombre and "Auditoría" in nombre:
        for f in (L / "datos").glob("*"):
            if f.is_file() and f.name not in (".htaccess", ".gitignore", "sin_captcha.txt"): f.unlink()
    sh(["php", "-r", "require 'lib/auth.php'; q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%' OR clave LIKE 'envio:%'\");"], cwd=srv)
    t0 = time.time()
    r = subprocess.run(cmd, cwd=R, env=env, capture_output=True, text=True, timeout=600)
    salida = (r.stdout + r.stderr).strip()
    m = re.search(r"(\d+)/(\d+)\s*$", salida) or re.search(r"(\d+) correctas, (\d+) fallidas\s*$", salida)
    if m and "correctas" in m.group(0):
        ok, total = int(m.group(1)), int(m.group(1)) + int(m.group(2))
    elif m:
        ok, total = int(m.group(1)), int(m.group(2))
    else:
        ok, total = 0, 1
    fallas = [l.strip() for l in salida.splitlines() if l.strip().startswith(("FALLA", "✗", "ERROR"))]
    res.append({"prueba": nombre, "ok": ok, "total": total, "segundos": round(time.time() - t0, 1), "fallas": fallas[:10]})
    print(("OK   " if ok == total else "FALLA") + f" {nombre}: {ok}/{total}" + ("" if ok == total else "  " + " | ".join(fallas[:3])))

for p in procs:
    p.terminate()
sh(["pkill", "-f", "php -S 127.0.0.1:8095"])
shutil.rmtree(W, ignore_errors=True)
T = sum(x["total"] for x in res); O = sum(x["ok"] for x in res)
salida = {"version": VER, "fecha": time.strftime("%Y-%m-%d %H:%M:%S"), "php": sh(["php", "-r", "echo PHP_VERSION;"]).stdout, "ok": O, "total": T, "todas_bien": O == T, "pruebas": res}
(R / "pruebas/ultimo_resultado.json").write_text(json.dumps(salida, ensure_ascii=False, indent=1), encoding="utf-8")
print(f"\n{O}/{T} comprobaciones · versión {VER} · resultado en pruebas/ultimo_resultado.json")
sys.exit(0 if O == T else 1)
