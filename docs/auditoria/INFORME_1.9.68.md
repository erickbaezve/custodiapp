# Informe de correcciones — Custodiapp 1.9.68

Responde al «Plan de correcciones técnicas y seguridad — preparación de la versión 1.9.67» (auditoría sobre 1.9.66).
La versión 1.9.67 ya estaba en uso para el reparto de planes del panel de licencias, así que **estas correcciones salen como 1.9.68**.

- **Base:** 1.9.66, commit `fb508a1` («1.9.66 entregada: 2496/2496 pruebas»), con su zip de entrega `Custodiapp-v1.9.66.zip`.
- **Rama de trabajo:** `claude/pdf-carta-1.9.9`. Desde aquí no se pueden subir etiquetas (tags) al repositorio, así que la referencia a 1.9.66 es ese commit.
- **Producción:** no se desplegó nada.

**Regla seguida:** solo se marca **Corregido** lo que tiene una prueba automática que pasó o una evidencia ejecutada. Cuando falta un teléfono, el VPS real o una red externa, se marca **Código listo / falta verificar** o **Pendiente**.

## 1. Resumen

| Punto | Tema | Estado | Prueba o evidencia |
|---|---|---|---|
| 2.1 | Odómetro: lecturas sospechosas consecutivas | **Corregido** | `pruebas/v1968_gps.php` (11 comprobaciones del punto 2.1) |
| 2.2 | GPS: condiciones de concurrencia | **Corregido** | `v1968_gps.php` + `evidencias/1.9.68_concurrencia_gps.txt` (versión vieja frente a nueva) |
| GPS-01 | Credenciales del teléfono en Keystore/Keychain | **Código listo / falta verificar en teléfonos** | `v1968_infra.php` (revisión del código y compilación de la clase Java) |
| BAK-02 | Respaldo con fotos y documentos | **Corregido** | `v1968_respaldo.php` (restauración en instalación limpia) + evidencia Docker con MariaDB |
| AUTH-01 | Token offline | **Corregido (mitigado)** | `v1968_sesiones.php` |
| AUTH-02 | Duración y rotación de sesiones | **Corregido** | `v1968_sesiones.php` (22 comprobaciones por HTTP) |
| AUTH-03 | Enumeración de usuarios | **Corregido** | `v1968_sesiones.php` + `v1966_auditoria_api.js` |
| GPS-03 / 6.1 | Validación por tipo de sensor | **Corregido** | `v1968_gps.php` |
| GPS-04 | Clave en la URL (`k=`) | **Corregido con transición** | `v1968_gps.php` (por HTTP) |
| INF-01 | Docker | **Validado en Docker real; falta el VPS** | `evidencias/1.9.68_docker_desde_cero.txt` |
| INF-02 / INF-04 | Apache, Nginx y firewall | **Apache validado en Docker; falta el VPS** | evidencia Docker + `docker/verificar_vps.sh` |
| INF-03 | Clave maestra | **Corregido** | `v1968_infra.php`, `v1968_respaldo.php` |
| DEP-01 | Leaflet sin SRI | **Corregido** | `v1968_infra.php` |
| DEP-02 | minimatch (npm) | **Corregido** | `npm audit` = 0, compilación de escritorio, `v1968_infra.php` |

## 2. Detalle

### 2.1 Odómetro — causa raíz y corrección

**Causa raíz.** En 1.9.66 una primera lectura muy distinta del kilometraje del camión no lo cambiaba, pero se guardaba en `telem.odo` como si fuera válida. La lectura siguiente se comparaba contra esa y pasaba. Es el caso que reportaron: 250.000 y luego 250.001.

**Corrección** (`servidor/lib/gps.php`):
- **Lecturas separadas.** `telem.odo` es solo la última lectura **validada**. Una lectura sospechosa queda en `telem.odoPend` y nunca pasa a ser la referencia, así que la siguiente se compara otra vez contra la validada.
- **Estado pendiente.** La tabla nueva `gps_odo_anomalias` guarda, por episodio: equipo, placa, valor anterior, primer y último valor recibido, hora de medición, hora de llegada, cantidad de lecturas, motivo, estado, quién resolvió, cuándo y una nota. Los estados son: `pendiente`, `aprobada`, `rechazada` y `superada` (llegó después una lectura coherente).
- **Decisión del coordinador.** Lo resuelve en **Camiones → «Lecturas de odómetro por revisar»** o con el endpoint `gps_odo_resolver`, que es solo para el coordinador. Al aprobar, la lectura pasa a ser la validada y al kilometraje del camión. Al rechazar se descarta. Ambas acciones quedan en la auditoría.
- **Kilometraje oficial.** Las lecturas pendientes no tocan el kilometraje del camión. Solo lo hace una lectura validada mayor que la actual.

**Prueba obligatoria del informe** (pasa): camión con 100.000 km, lecturas de 250.000 y 250.001 → el kilometraje sigue en 100.000, no hay odómetro validado y queda un registro de anomalía con `n=2`, el valor anterior, el recibido, la fecha y el motivo.

### 2.2 Concurrencia GPS

**Causa raíz.** `gps_punto()` decidía si avanzar la posición usando `$d['ultimo']`, que se había leído al principio de la petición. Dos peticiones simultáneas podían leer el mismo valor viejo, y la más antigua, si terminaba después, pisaba a la nueva.

**Corrección:**
- La decisión se toma dentro del propio `UPDATE … WHERE imei=? AND (ultimo IS NULL OR ultimo < ?)`, que es atómico, y se verifica con `rowCount()`.
- Si dos lecturas tienen la misma hora, gana la primera que llegó; la otra queda en el recorrido.
- La telemetría se escribe solo si ese punto sigue siendo la posición actual (`ultimo <= t`).
- El servicio se actualiza solo si la base aceptó el punto, y no se pisa con una hora más vieja: se revisa la posición del servicio y la del equipo.

**Evidencia** (`evidencias/1.9.68_concurrencia_gps.txt`), misma prueba con las dos versiones:

| Prueba | Versión vieja | Versión nueva |
|---|---|---|
| Orden peligroso reproducido de forma determinista (8.6) | **falla** | pasa |
| Empate de hora | **falla** | pasa |
| 150 rondas de peticiones HTTP simultáneas | 150/150 | 150/150 |

Las rondas HTTP no lograron mostrar el choque con la versión vieja: en SQLite local la ventana es muy pequeña. **No se afirma que lo reprodujeran.** La prueba determinista sí lo reproduce.

### GPS-01 — Credenciales en el teléfono

**Android** (`RccSecreto.java`):
- Cifrado AES-256-GCM con una llave del Android Keystore. En las preferencias solo queda el texto cifrado.
- Migración: cifra el valor viejo, comprueba que se descifra igual y solo entonces lo borra.
- Si el Keystore falla, conserva el valor como estaba para no cortar el rastreo.
- No escribe nada en el registro (Log).

**iOS** (`RccGpsPlugin.swift`):
- Keychain con `kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly`: sigue funcionando en segundo plano y tras reiniciar, y no viaja en las copias de iCloud.
- Migración desde UserDefaults con verificación.

**Probado:** revisión del código y compilación de `RccSecreto.java` contra las firmas de Android.

**No probado:**
- Compilar el APK y la app de iPhone.
- Las pruebas 8.7 y 8.8 (migración en teléfonos reales).
- El rastreo después de reiniciar el teléfono.

Hay que hacerlo con Android Studio y Xcode antes de publicar las apps (ver §4).

**1.9.69:** `RccSecreto.java` ya se compila contra las clases **reales** de Android 14 (`android-all` de Robolectric, verificado por SHA-1). Además, la migración se ejecuta en la JVM con un Keystore simulado (`pruebas/v1968_android_jvm.sh`, 11/11): la clave vieja desaparece, queda cifrada, se lee tras reiniciar, un cifrado alterado se rechaza y, si el Keystore falla, el rastreo no se corta. El plugin completo no se pudo compilar aquí: androidx, Play Services y Firebase se bajan de dl.google.com, que está bloqueado en este entorno.

### BAK-02 — Respaldo con fotos y documentos

- El **respaldo de datos** ahora también lleva la tabla `fotos` y la huella de la clave maestra.
- Nuevo **respaldo de archivos** (`.rccarc`) con fotos, audios y documentos:
  - Cifrado AES-256-GCM por bloques de 8 MB, sin cargar todo en memoria.
  - SHA-256 de cada archivo y un registro final con la cantidad y el hash de la lista, para detectar un archivo cortado o alterado.
  - Se crea solo cada 7 días (cron) o con un botón en Respaldos. Se conservan los 3 más nuevos y se copian al S3 si está configurado.
- **Restauración:**
  1. Primero comprueba el archivo completo sin tocar nada.
  2. Luego escribe solo rutas válidas, verifica cada huella y recrea los registros de `fotos`.
  3. Informa cuántos registros quedaron sin archivo.
- **Exclusión justificada:** las fotos que ya están en S3 o Google Drive no se descargan, porque ya están fuera del servidor. Quedan contadas como «en la nube».

**Prueba obligatoria** (pasa, `v1968_respaldo.php`): se respaldó en un servidor y se restauró en una instalación nueva con base vacía y la copia de la clave maestra. El servicio, la foto, el audio y el PDF se leen por su id y son idénticos (SHA-256).

También se repitió en Docker con MariaDB, entre dos instalaciones distintas (`evidencias/1.9.68_docker_desde_cero.txt`).

Además, un respaldo alterado, uno cortado y otra clave maestra se rechazan.

### AUTH-01 / AUTH-02 / AUTH-03 — Sesiones e ingreso

**Tope absoluto:**
- Teléfono y custodios: 180 días (antes 10 años).
- Navegador: 90 días.
- Las sesiones de 10 años creadas antes de 1.9.68 también caen en el tope.

**Inactividad:** la sesión del teléfono se cierra tras 30 días sin usarse (antes 90).

**Rotación del token cada 7 días:**
- Se entrega en el encabezado `X-RCC-Token`, solo a la app que lo pide con `X-RCC-Rota: 1`.
- El token anterior sigue valiendo 3 días de gracia, por la cola sin señal, y solo 2 minutos después de que se usa el nuevo.
- La renovación nunca pasa del tope absoluto.

**Revocación:**
- Borra la sesión y su sucesora.
- La app borra del equipo el token rechazado.
- La cola sin enviar se conserva solo para la misma persona: si entra otra, se borra todo lo local, como antes.
- **El modo sin conexión no se tocó.**

**Ingreso (AUTH-03):** un usuario que no existe recibe una lista de métodos parecida a la de uno real y siempre la misma para ese nombre, tanto en el paso 1 como en el señuelo del paso 2. El captcha y los límites de intentos se mantienen.

**Lo que queda (AUTH-01):** el token sigue en IndexedDB para trabajar sin señal. Un programa malicioso dentro del navegador podría leerlo. La mitigación es que caduca, rota y se revoca. No hay forma segura de esconderlo del propio navegador sin romper el modo sin conexión.

### GPS-03 / 6.1 — Validación por tipo de sensor

**Rangos por sensor y unidad**, ajustables por instalación con el ajuste `gps_rangos` cuando cambie el hardware:

| Sensor | Rango | Unidad |
|---|---|---|
| Combustible | 0 a 100 | % |
| Temperatura | −50 a 90 | °C |
| Batería | 0 a 100 | % |
| Odómetro | 0 a 3.000.000 | km |

**Valores fuera de rango:** se descartan y quedan en la auditoría (una vez por hora, por equipo y sensor) sin borrar los datos válidos.

**Evolución del odómetro:**
- Se usa la **hora de medición** del equipo, no la de llegada al servidor.
- Hasta 10 horas sin señal se admite un promedio de 150 km/h.
- Después de 10 horas se admite 62,5 km/h de promedio, para que una desconexión larga no permita saltos injustificados. Por ejemplo, tras 48 horas el máximo es 3.880 km y no 7.205.

### GPS-04 — Clave en la URL

**Ahora la clave del equipo se puede enviar por otras vías:**
- El encabezado `X-RCC-Clave`.
- Usuario y clave (Basic).

Ninguna de las dos queda en los registros de acceso.

**Compatibilidad temporal:** `k=` sigue funcionando, porque Traccar Client y OsmAnd no permiten encabezados. Cada equipo que la usa queda anotado (`k_url` en la lista de equipos).

**Retiro controlado:** el coordinador puede apagar `k=` con el ajuste `gps_k_url = no`, y entonces se rechaza con 401 y una explicación. El plan está en `ACTUALIZACION_Y_ROLLBACK_1.9.68.md` §4. Para los equipos que todavía la usen, `docs/HARDENING.md` trae una regla para que el servidor web no registre la consulta de `api/index.php?r=gps`.

### INF-01 — Docker

Validado aquí con Docker 29.9.2, `php:8.3-apache` y `mariadb:11`:
- Generación de `.env` con permisos 600.
- Instalación desde cero con el instalador web.
- Comunicación entre contenedores.
- App publicada solo en 127.0.0.1 y base sin publicar.
- Persistencia tras `down` y `up`.
- Reinicio automático: se mató el proceso y el contenedor volvió solo.
- Restauración en otra instalación nueva.

**Hallazgo nuevo y corregido:** el `docker-compose.yml` de 1.9.66 **no arrancaba**. Tenía YAML inválido por un mensaje con «: » sin comillas.

**Falta en el VPS real:** HTTPS, certificado, firewall y la prueba desde una red externa. Para eso está `docker/verificar_vps.sh`.

### INF-02 / INF-04 — Apache, Nginx y firewall

En Apache real dentro de Docker estas rutas dan **403**:
- `datos/`, `datos/.clave_maestra`, `datos/respaldos/` y la base.
- `config.local.php`, `lib/`, `cli/` y `.htaccess`.

`instalar.php` da 404 después de instalar.

**Falta en el VPS:** Nginx y aaPanel si se usan, puertos, firewall y HTTPS. Se corre con `docker/verificar_vps.sh https://SU-DOMINIO`, y otra vez desde una red externa con `solo-http`.

### INF-03 — Clave maestra

- **Fuera del volumen de datos:**
  - `RCC_CLAVE_MAESTRA=b64:<contenido del archivo>` es la **misma** clave.
  - Antes, la indicación de copiar el valor a la variable producía **otra** clave: corregido.
  - `RCC_CLAVE_MAESTRA_NUEVA=1 sh docker/generar_env.sh` la crea en `docker/.env` para instalaciones nuevas.
- **La imagen Docker ya no puede llevar nada de `datos/`.** Se corrigió `.dockerignore`.
- **Huella visible.** La huella de la clave aparece en Respaldos y en cada respaldo, para comprobar la copia que el dueño guarda fuera del servidor sin mostrar la clave.
- **Herramienta de consola.** `php cli/clave_maestra.php huella|exportar|origen`, bloqueada para la web.
- **Rotación:** no es automática, porque cambiar la clave obliga a volver a cifrar los secretos y los respaldos ya guardados. El procedimiento quedó documentado en `docs/RESPALDOS.md`.

### DEP-01 — Leaflet sin SRI

Leaflet 1.9.4 y SheetJS 0.18.5 se sirven ahora desde el propio servidor (`servidor/vendor/`):
- Versión fija en la ruta.
- `integrity` (SHA-384) y `crossorigin`.
- Caché propia del service worker, para que el mapa funcione sin señal.

cdnjs se quitó de la política de seguridad (CSP).

SheetJS 0.18.5 tiene avisos conocidos al **leer** archivos. La app solo lo usa para **escribir** Excel, así que no aplica.

### DEP-02 — minimatch

El árbol tenía `minimatch` 9.0.9 bajo `@electron/universal`, dentro del rango vulnerable 7.0.0 a 11.0.0.

**Corrección:** un `overrides` en `escritorio/package.json` lo lleva a 11.0.9, sin cambiar de versión mayor `electron-builder`. La «solución» que ofrece `npm audit fix --force` bajaba a 24.13.3 y no se aplicó.

**Comprobado:**
- `npm audit` da 0 vulnerabilidades.
- `npm ci` funciona.
- `electron-builder --linux dir` compiló la app de escritorio.

## 3. Pruebas (sección 8 del plan)

| # | Prueba | Dónde | Resultado |
|---|---|---|---|
| 1 | Odómetro inicial con diferencia > 2.000 km | v1968_gps | pasa |
| 2 | Segunda lectura tras una sospechosa | v1968_gps | pasa |
| 3 | Odómetro con retroceso | v1968_gps | pasa |
| 4 | Incremento imposible | v1968_gps | pasa |
| 5 | Dos peticiones GPS simultáneas | v1968_gps (HTTP real, 4 procesos) | pasa |
| 6 | Posición antigua después de una reciente | v1968_gps | pasa |
| 7 | Migración de credenciales en Android | — | **pendiente** (teléfono real) |
| 8 | Migración de credenciales en iOS | — | **pendiente** (iPhone real) |
| 9 | Renovación y revocación de sesiones | v1968_sesiones | pasa |
| 10 | Sin conexión y sincronización posterior | pruebas existentes de la capa offline | pasa (sin cambios en la cola) |
| 11 | Respaldo completo con fotos y documentos | v1968_respaldo | pasa |
| 12 | Restauración en instalación limpia | v1968_respaldo + Docker/MariaDB | pasa |
| 13 | Archivos y carpetas sensibles | evidencia Docker (Apache real) | pasa aquí; falta el VPS |
| 14 | Dependencias | v1968_infra, npm audit, electron-builder | pasa |
| 15 | Docker desde cero | evidencia Docker | pasa aquí; falta el VPS |

El resultado de la suite completa está en `RESULTADOS_PRUEBAS.md` y en `pruebas/ultimo_resultado.json`.

## 4. Pendientes (no se dan por cumplidos)

1. **GPS-01:**
   - Compilar el APK y la app de iPhone con estos cambios.
   - Instalar sobre una versión vieja que ya tenga la clave guardada.
   - Comprobar que la clave vieja desaparece y que el rastreo sigue al reiniciar la app y el teléfono.
2. **VPS real:**
   - Correr `docker/verificar_vps.sh https://SU-DOMINIO` en el servidor y otra vez desde otra red (`solo-http`).
   - Revisar HTTPS, el certificado, el firewall (22/80/443) y los registros del proxy.
3. **AUTH-01:** el token queda en IndexedDB por diseño, para el modo sin conexión. El riesgo es residual y está documentado.
4. **GPS-04:** retirar `k=` cuando ningún equipo la use. La lista de equipos muestra cuáles la siguen usando.
5. ~~**INF-03:** rotación de la clave maestra sin reinstalar.~~ **Hecho en 1.9.69:** `php cli/clave_maestra.php rotar --si`, con la prueba `v1969_rotar_clave.php` (16 comprobaciones).
6. **Tokens externos** del dueño (bot de Telegram, etc.): la rotación es manual en cada servicio.
