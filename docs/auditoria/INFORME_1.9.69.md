# Informe de correcciones — Custodiapp 1.9.69

Responde al «Requerimiento técnico de correcciones v1.9.68 → v1.9.69».

- **Base:** 1.9.68, commit `88b88eb`, con su zip `Custodiapp-v1.9.68.zip` (SHA-256 en `SHA256_1.9.68.txt`).
- **Producción:** no se desplegó nada. Esta versión es **candidata para staging**.

**Regla seguida:**
- Solo se marca **Corregido** lo que tiene una prueba reproducible que pasó.
- Cada corrección de concurrencia se probó con **peticiones HTTP simultáneas reales**, contra un servidor PHP con 4 procesos.
- Cuando se pudo, la misma prueba se corrió también contra el código de 1.9.68, para demostrar que el problema existía.

## 1. Resumen

| Punto | Estado | Prueba | Evidencia (1.9.68 frente a 1.9.69) |
|---|---|---|---|
| AUTH-05 Rotación concurrente y revocación de la familia | **Corregido** | `v1969_sesiones_familia.php` 16/16 | `evidencias/1.9.69_rotacion_concurrente.txt`: 1.9.68 creaba **2 a 4 sucesores en 20 de 20 rondas**; 1.9.69, **1 en 20 de 20** |
| GPS-05 Aprobación concurrente de odómetros | **Corregido** | `v1969_odo_concurrencia.php` 9/9 | 10 rondas de doble aprobación y 10 de aprobación con lecturas GPS a la vez |
| BAK-03 Streaming y estado real de la copia externa | **Corregido** | `v1969_respaldo_s3.php` 18/18 | `evidencias/1.9.69_respaldo_memoria.txt`: con 64 MB de memoria, 1.9.68 **se queda sin memoria**; 1.9.69 usa 30 MB para 120 MB |
| INF-03 Rotación de la clave maestra (pendiente de 1.9.68) | **Corregido** | `v1969_rotar_clave.php` 16/16 | — |
| GPS-01 Keystore y Keychain | **Parcial: falta probar en teléfonos** | `v1968_android_jvm.sh` 11/11 (Android 14 real en la JVM) | Ver §3 |
| AUTH-01 Token sin conexión | Mitigado (límites documentados) | `v1968_sesiones.php`, `v1969_sesiones_familia.php` | Ver §2.4 |
| GPS-04 `k=` | Transición implementada (1.9.68) | `v1968_gps.php` | Ver §2.5 |
| INF-02 / INF-04 VPS | **Pendiente** (requiere el VPS) | `docker/verificar_vps.sh` | Ver §3 |

## 2. Detalle

### AUTH-05 — Rotación de sesiones

**Causa raíz:**
- La rotación leía la sesión y después insertaba el sucesor y actualizaba la referencia en pasos separados, sin condición. Varias peticiones simultáneas creaban cada una su sucesor y la última pisaba la referencia. Medido: de 2 a 4 sucesores por ronda.
- `logout` borraba solo el token presentado. La gracia de 3 días dejaba vivo el anterior.

**Corrección** (`servidor/lib/auth.php`):
- **Rotación atómica.** Es una transacción con bloqueo de escritura (`BEGIN IMMEDIATE` en SQLite; transacción en MySQL) con `UPDATE … SET sucesor=? WHERE token_hash=? AND sucesor IS NULL AND expira>?`. Solo la petición que gana (`rowCount() = 1`) inserta el sucesor, dentro de la misma transacción. Las demás siguen con el token actual, que conserva su gracia, sin crear otro.
- **Familia de sesión.** La columna `familia` guarda el primer token de la cadena y se hereda en cada rotación. `sesion_familia()` reconoce también las cadenas de 1.9.68 siguiendo los enlaces `sucesor`.
- **Revocación de la familia completa:**
  - `logout`, tanto con el token más nuevo como con uno anterior en su gracia.
  - Cerrar una sesión desde Centro de seguridad → Sesiones.
  - «Cerrar las demás».
  - Los topes de duración.
  - Desactivar un usuario, cambiar su contacto, restablecer la verificación o un nuevo ingreso con sesión única.
  - Restaurar un respaldo.
- **Marcas de revocación** (tabla `sesiones_revocadas`, solo la huella del token):
  - Un token revocado nunca vuelve a servir.
  - Si alguien lo reutiliza, queda en la auditoría (`sesion_revocada_reusada`).
  - Un token ya rotado que se usa después de su gracia también queda registrado (`sesion_token_viejo`).
  - Las marcas se borran a los 200 días.
- **Lista de Sesiones.** Muestra cada sesión una sola vez, sin los tokens ya reemplazados.

**Problema encontrado y corregido al implementar:** PDO no reconoce un `BEGIN IMMEDIATE` hecho con `exec()`, así que `commit()` fallaba. Se agregaron `tx_ini()`, `tx_ok()` y `tx_mal()` en `db.php`, que funcionan igual en SQLite y MySQL.

**Lo que no cambió (funcionamiento sin conexión):** la app sigue guardando el token rotado que recibe en `X-RCC-Token`. Mientras el token nuevo no se usa, el anterior sigue valiendo 3 días, por la cola que espera señal.

### GPS-05 — Aprobación de odómetros

**Causa raíz:**
- `gps_odo_resolver()` leía, cambiaba el estado y escribía la telemetría en pasos separados, sin bloqueo.
- **Hallazgo adicional (GPS-06):** `gps_telem_guardar()` también leía, calculaba y escribía sin bloqueo. Una lectura GPS que llegaba durante la aprobación podía **borrar el odómetro recién aprobado**.

**Corrección** (`servidor/lib/gps.php`):
- **Aprobación en una transacción con bloqueo** (en MySQL, `FOR UPDATE` sobre la anomalía y el equipo):
  - Se vuelve a leer todo dentro de la transacción.
  - El cambio de estado es condicional (`WHERE estado='pendiente'`, comprobando `rowCount() = 1`).
  - Se rechaza si hay una lectura **validada** más reciente.
  - La telemetría se escribe comparándola con la leída (*compare-and-swap*) y el kilometraje del camión se actualiza en la misma transacción.
  - Ante cualquier error no queda nada a medias.
- **Lecturas GPS.** `gps_telem_guardar()` también es transaccional. Una lectura que llega durante una aprobación espera y después parte de lo aprobado.
- **Registro.** Se guarda quién aprobó o rechazó, cuándo y qué valor autorizó (`valor_aprobado`), además de la auditoría con el cambio de kilometraje.

**Pruebas (HTTP simultáneo):**
- **Dos coordinadores aprueban la misma lectura a la vez:** en 10 de 10 rondas, uno recibe 200 y el otro 409, y nunca se aprueba dos veces.
- **Aprobación mientras llegan 4 lecturas GPS al mismo equipo:** en 10 de 10 rondas queda el odómetro aprobado, la temperatura más nueva y el kilometraje coincide.
- **Aprobar una lectura más vieja que una validada:** se rechaza con 409 y la anomalía, la telemetría y el kilometraje quedan sin cambios.
- **Historial:** las 50 posiciones del recorrido y todos los registros de anomalías se conservan.

### BAK-03 — Respaldos grandes y copia externa

**Causa raíz:**
- `respaldo_externo()` cargaba el respaldo entero con `file_get_contents`.
- `respaldo_archivos_crear()` y la restauración cargaban cada archivo entero en memoria.
- El endpoint ignoraba el resultado de la copia externa.

**Corrección:**
- **Subida por streaming.** La nueva `s3_put_archivo()` (`almacen.php`) usa `CURLOPT_UPLOAD` y `CURLOPT_INFILE`:
  - El SHA-256 de la firma se calcula leyendo el archivo por partes.
  - Va **Content-MD5**: el almacenamiento rechaza la subida si lo recibido no coincide.
  - El ETag se compara con el MD5 para marcar la copia como **verificada**.
- **Respaldo de archivos por partes de 1 MB.** La huella se calcula primero y se vuelve a comprobar al copiar; si el archivo cambió en el medio, se cancela.
- **Restauración por partes.** Cada archivo va a un temporal y se mueve a su lugar ya verificado.
- **Estados** separados y visibles en Respaldos:

| Respaldo | Estados |
|---|---|
| Local | completado |
| Externo | pendiente, completado, completado y verificado, fallido (con el motivo) |
| Restauración | completada, fallida (con el error) |

- **Reintentos controlados.** Hasta 3 por envío, con espera creciente. No se reintenta si las credenciales o el bucket son inválidos (400, 401, 403 y 404). El cron reintenta los fallidos de las últimas 48 horas, hasta 6 intentos en total. Es la misma clave en el bucket, así que reintentar no duplica.
- **Endpoints.** `respaldo_crear` y `respaldo_archivos_crear` responden `local` y `externo` por separado. Los fallos de copia y de restauración quedan en la auditoría.
- **Compatibilidad.** El formato de `.rccarc` no cambió: los de 1.9.68 se leen y restauran igual.

**Pruebas** (S3 simulado que verifica la firma y el Content-MD5):
- Respaldo chico.
- Respaldo de 120 MB creado, subido y restaurado con PHP limitado a 64 MB. El pico fue de 30 MB al crear y subir, y de 26 MB al restaurar.
- Fallo de conexión.
- Error de credenciales.
- Errores 500 temporales.
- ETag distinto.
- El endpoint con S3 caído.
- El reintento del cron.
- Restauraciones completada y fallida.

**Límite que queda (BAK-04):** el respaldo de **datos** (`.rccenc`, la base en JSON) todavía se cifra y se abre entero en memoria. Su formato es un solo bloque GCM, y restaurarlo exige leer el JSON completo. La **subida** de ese archivo ya es por streaming. Propuesta: un formato por bloques (`RCCENC2`) con restauración documento por documento.

### Procedimiento ante fallos de S3

1. **Revise el estado.** Vaya a Respaldos y mire la columna de cada copia: «Copia externa fallida» con su motivo.
2. **Según el motivo:**
   - *Credenciales rechazadas (403)* o *bucket inexistente (404)*: corrija la clave, la región o el bucket en Integraciones → Almacenamiento. No se reintenta solo.
   - *Sin conexión* o *500*: el cron lo reintenta durante 48 horas. Para forzarlo, use «Copiar al almacenamiento externo ahora».
3. **Si el S3 no vuelve:** descargue los respaldos (datos `.rccenc` y archivos `.rccarc`) desde Respaldos y guárdelos en otro lugar. Están cifrados con la clave maestra.
4. **Para recuperar desde S3:** baje `respaldos/<nombre>` del bucket a `datos/respaldos/` de una instalación con la misma clave maestra y restaure desde Respaldos (primero los datos, después los archivos).

### 2.4 AUTH-01 — Límites del almacenamiento sin conexión

El token sigue en IndexedDB para que la app funcione sin señal; no hay forma segura de ocultarlo del propio navegador sin romper ese modo.

**Mitigaciones:**
- Tope de 180 días en el teléfono y 90 en el navegador.
- Rotación cada 7 días, ahora atómica.
- Revocación de la familia completa, con marca y registro si se reutiliza un token revocado.
- Un 401 borra el token del equipo. La cola pendiente se conserva solo para la misma persona: si entra otra, se borra todo lo local.
- Al recuperar la conexión, una sesión revocada no sincroniza nada: el servidor responde 401 y la app pide ingresar.

**Lo que queda:** un programa malicioso que corra dentro del navegador, o alguien con acceso al perfil del navegador mientras el token está vigente, podría usarlo hasta que caduque, rote o se revoque.

### 2.5 GPS-04 — `k=`

Se implementó en 1.9.68:
- Encabezado `X-RCC-Clave` o usuario y clave (Basic).
- `k=` anotado por equipo y apagable (`gps_k_url`).
- Regla para que Nginx y Apache no lo registren en los logs.
- Plan de retiro en `ACTUALIZACION_Y_ROLLBACK_1.9.68.md` §4.

Sin cambios en 1.9.69.

## 3. Pendientes (no se dan por cumplidos)

1. **GPS-01, en teléfonos reales.**
   - **Lo que se hizo aquí:** `RccSecreto.java` compila contra las clases reales de Android 14, y la migración se probó en la JVM con un Keystore simulado: clave vieja eliminada, cifrado, lectura tras reiniciar, cifrado alterado y Keystore averiado.
   - **Lo que no se pudo:** compilar el APK, porque androidx, Play Services y Firebase se bajan de dl.google.com, bloqueado en este entorno. Tampoco la app de iPhone (requiere macOS y Xcode).
   - **Por eso no se entrega una app compilada.** Hay que compilarlas en Android Studio y Xcode, instalarlas sobre una versión vieja y comprobar:
     1. Que la clave vieja desaparece de las preferencias.
     2. Que el rastreo sigue al reiniciar la app y el teléfono.
     3. Que no hay claves en `adb logcat` ni en la consola de Xcode.
     4. El comportamiento sin Keystore: la clave queda como antes y el rastreo no se corta. Ese es el riesgo aceptado, documentado en `RccSecreto.java`.
2. **INF-02 / INF-04 en el VPS:** correr `sh docker/verificar_vps.sh https://SU-DOMINIO` en el servidor y desde otra red (`solo-http`), y revisar Nginx, el firewall y HTTPS. Aquí solo se validó Apache dentro de Docker (1.9.68).
3. **Fallo intermitente en la prueba de concurrencia GPS** (`v1968_gps.php`, 1 ronda de 12 en algunas corridas completas):
   - No se reprodujo en ninguna de las corridas aisladas.
   - La prueba ahora registra el código HTTP y el error de curl de cada ronda que falle.
   - Hipótesis principal: el servidor de desarrollo de PHP (`php -S`, que no se usa en producción) corta conexiones bajo carga simultánea. **No está confirmado.**
4. ~~**BAK-04:** respaldo de datos por bloques.~~ **Hecho en 1.9.70** (`v1970_respaldo_datos.php`, 10/10; `evidencias/1.9.70_respaldo_datos_memoria.txt`).
5. **Retiro final de `k=`:** cuando ningún equipo lo use.
