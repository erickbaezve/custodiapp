# Resultados de pruebas — 1.9.66

| Prueba | Tipo | Resultado |
|---|---|---|
| `pruebas/v1966_auditoria.php` (GPS-02, GPS-03, BAK-01) | Integración (servidor de pruebas local) | 10/10 ejecutada y aprobada |
| `pruebas/v1966_auditoria_api.js` (AUTH-03) | API real (servidor de pruebas) | 1/1 ejecutada y aprobada |
| `pruebas/contacto.js` (+AUTH-04) | API real | 15/15 ejecutada y aprobada |
| `docker/generar_env.sh` | Manual en este equipo | Crea `.env` 600, no sobrescribe, conserva la clave actual: aprobado |
| Suite completa (`herramientas/pruebas_todas.py`) | Regresión | Ver el total en la entrega (`pruebas/ultimo_resultado.json`) |
| `v175_respaldo.php` aislado | Regresión | Falla sola también con 1.9.65 (depende de datos de pruebas anteriores); en la suite pasa |

No ejecutables aquí (pendientes, no aprobadas): apps Android/iOS/escritorio, `docker compose up`, Nginx/Apache/firewall con peticiones reales, carga de 10–500 usuarios, restauración en otro VPS, panel de licencias con instalaciones reales.

## 1.9.68 (24-nov-2026)

**Suite completa:** `python3 herramientas/pruebas_todas.py` → **2600/2600 comprobaciones**, versión 1.9.68 (`pruebas/ultimo_resultado.json`).

**Pruebas nuevas:**
- `v1968_gps.php`: 26/26.
- `v1968_respaldo.php`: 12/12.
- `v1968_sesiones.php`: 22/22.
- `v1968_infra.php`: 17/17.
- Total: 77 comprobaciones.

**Primera corrida: 2593/2600.** Fallaron 7 comprobaciones:
- Tres pruebas viejas que comprobaban la política anterior: 90 días sin uso, sesiones de 10 años y el texto de `load()`. Se ajustaron a la política nueva.
- La prueba de respaldo suponía 0 registros sin archivo, pero la base de la suite tiene registros de fotos de otras pruebas que nunca tuvieron archivo. Ahora compara contra los que ya faltaban en el origen.
- **Observación abierta:** en una ronda de las 12 rondas HTTP simultáneas de `v1968_gps.php`, una de las dos peticiones no quedó guardada. No se reprodujo en 6 corridas aisladas, ni con escrituras concurrentes en paralelo, ni en la segunda corrida completa. No se identificó la causa. La prueba ahora imprime el código HTTP y la respuesta de cualquier ronda que falle, para diagnosticarlo si reaparece.

**Evidencias:**
- `evidencias/1.9.68_concurrencia_gps.txt`: versión vieja frente a nueva.
- `evidencias/1.9.68_docker_desde_cero.txt`: Docker y MariaDB, rutas sensibles, persistencia, reinicio y restauración entre instalaciones.

**Dependencias:** `escritorio/` con `npm audit` da 0 vulnerabilidades; `npm ci` y `electron-builder --linux dir` terminan bien.

**No probado aquí:**
- Migración de credenciales en Android e iPhone reales (8.7 y 8.8).
- VPS real con HTTPS, firewall y una red externa.

## 1.9.69 (24-nov-2026)

**Suite completa (corrida final): 2670/2670 comprobaciones**, versión 1.9.69.

**Pruebas nuevas:**
- `v1969_sesiones_familia.php`: 16/16.
- `v1969_odo_concurrencia.php`: 9/9.
- `v1969_respaldo_s3.php`: 18/18.
- `v1969_rotar_clave.php`: 16/16.
- `v1968_android_jvm.sh`: 11/11.

**Corrida anterior: 2669/2670.** Una comprobación de compatibilidad contaba el tamaño total del respaldo, y en la suite este incluye fotos de otras pruebas. Ahora cuenta solo sus 3 archivos. En esa corrida y en la final, la prueba de concurrencia GPS pasó 12/12.

**Evidencias (código de 1.9.68 frente a 1.9.69):**
- `evidencias/1.9.69_rotacion_concurrente.txt`: sucesores por ronda, de 2 a 4 frente a 1.
- `evidencias/1.9.69_respaldo_memoria.txt`: con 64 MB, «memoria agotada» frente a 30 MB de pico para 120 MB.

**No probado aquí:** apps compiladas en teléfonos reales y el VPS real (ver `INFORME_1.9.69.md` §3).

## 1.9.71 (24-nov-2026) — misión final

**Suite completa: 2785/2785 comprobaciones**, versión 1.9.71, en 139 pruebas. Se corrió con las dos pasadas opcionales activas:
- `RCC_PRUEBAS_MYSQL`: repite contra **MariaDB 11.8 real** las pruebas de GPS (26/26), sesiones (22/22), rotación (16/16), aprobación de odómetro (9/9) y la nueva de concurrencia (10/10).
- `RCC_S3_PRUEBA`: corre la prueba de **S3 real** con firma verificada (moto 5.0.28 con IAM): 8/8.

**Pruebas nuevas:**
- `v1971_concurrencia.php`: 10/10 en SQLite y en MariaDB. Cubre AUTH-06, GPS-07, GPS-08 y el límite de intentos.
- `v1971_s3_real.php`: 8/8.
- `v1971_migrar.php`: 4/4.
- `v1970_respaldo_datos.php`: 10/10.

**Fuera de la suite** (Docker, con su evidencia en `evidencias/`):
- Actualización real 1.9.69 → 1.9.71 y rollback con MariaDB: 10/10 (`herramientas/prueba_actualizacion_docker.sh`).
- Staging Docker + MariaDB + Nginx 1.27 con HTTPS: instalación desde cero y `verificar_vps.sh` 22/22. Sin secretos en los logs de Apache ni de Nginx.

**Con el código anterior, las pruebas nuevas fallan:** tokens vivos después del logout, kilometraje cambiado, error 500 al guardar ajustes, 40 de 40 ingresos con límite 30 y 403 en las fotos de S3. Ver `evidencias/1.9.71_*`.

**Otras comprobaciones:** `php -l` en 57 archivos y `node --check` sin errores; `npm audit` da 0 en escritorio y móvil.

**No probado aquí (no se da por aprobado):**
- APK e IPA compilados y su prueba en teléfonos: falta el Android SDK (dl.google.com bloqueado) y macOS.
- VPS real.
- Carga sostenida.

## 1.9.72 (24-nov-2026)

**Suite completa: 2877/2877 comprobaciones**, versión 1.9.72, en 146 pruebas. Se corrió con las pasadas de MariaDB 11.8 real y de S3 real (firma verificada).

**Primera corrida: 2876/2877.** Una prueba de 1.9.18 buscaba el botón «Editar ruta» con el atributo viejo `data-redit`, que se renombró porque chocaba con «Editar reporte». Se actualizó la prueba.

**Pruebas nuevas.** Cada una falla con el código de 1.9.71; las evidencias están en `evidencias/1.9.72_*`.

| Prueba | 1.9.72 | Con 1.9.71 |
|---|---|---|
| `v1972_restaurar_completo` (BAK-05) | 13/13 en SQLite y en MariaDB | 3/13 |
| `v1972_rotacion_fallos` (INF-05), con cortes reales del proceso | 20/20 | — (no existía recuperación) |
| `v1972_paradas` (GPS-09), con 13 procesos simultáneos | 15/15 en SQLite y en MariaDB | 1/11 |
| `v1972_correo_equipo` | 7/7 | — |
| `v1972_reporte_ui` | 9/9 | 4/9 |

**Android:** APK compilado (debug y release sin firmar). Lleva `RccSecreto` y el plugin GPS (`evidencias/1.9.72_apk_android.txt`). No se pudo correr en emulador (no hay KVM).

**No probado aquí:**
- La app instalada en un teléfono.
- iOS.
- El VPS de staging.
- El bucket de producción.

## 1.9.89 (26-nov-2026, incluye la 1.9.88)

**Suite completa: 3276/3276 comprobaciones**, versión 1.9.89, con MariaDB y S3 reales (incluye `v1989_telegram_paradas` 8/8, `v1989_fotos_diag` 5/5, `v1988_paradas_espera` 9/9 y `v1925_paradas_ui` actualizada 9/9). En una corrida anterior falló 1 vez la prueba intermitente conocida de rotación simultánea de sesión en MariaDB (AUTH-05, diagnosticada en 1.9.69/1.9.70); la corrida completa siguiente pasó entera.

## 1.9.87 (26-nov-2026)

**Suite completa: 3254/3254 comprobaciones**, versión 1.9.87, con MariaDB y S3 reales (incluye `v1987_seguridad` 9/9: 140 rutas sin sesión y por rol, datos ajenos, fotos sin EXIF y búsqueda de claves; y `v1987_reportes_enviados` 4/4).

## 1.9.86 (25-nov-2026)

**Suite completa: 3241/3241 comprobaciones**, versión 1.9.86, con MariaDB y S3 reales (incluye `v1985_fotos_pdf` 6/6 en navegador y `v1985_telegram_fotos` 5/5).

## 1.9.85 (25-nov-2026)

**Suite completa: 3234/3234 comprobaciones**, versión 1.9.85, con MariaDB y S3 reales (incluye `v1985_paradas_form` 10/10 en navegador, `v1985_telegram_fotos` 4/4 con Telegram simulado y `v1983_descargas` 17/17).

## 1.9.84 (25-nov-2026)

**Suite completa: 3220/3220 comprobaciones**, versión 1.9.84, con MariaDB y S3 reales (incluye `v1984_paradas_boton` 10/10 en navegador y `v1984_correo` 9/9).

## 1.9.83 (25-nov-2026)

**Suite completa: 3201/3201 comprobaciones**, versión 1.9.83, con MariaDB y S3 reales (incluye `v1983_paradas` 13/13, `v1983_correo_salida` 14/14 —con lectura del código de barras con zbar— y `v1983_descargas` 17/17 en navegador real).

## 1.9.82 (25-nov-2026)

**Suite completa: 3157/3157 comprobaciones**, versión 1.9.82, con MariaDB y S3 reales (incluye `v1982_fotos_correo` 11/11).

## 1.9.81 (25-nov-2026)

**Suite completa: 3145/3145 comprobaciones**, versión 1.9.81, con MariaDB y S3 reales (incluye `v1981_pdf_disenos` 8/8 y la comprobación de íconos centrados en `v1980_correos_editables` 18/18).

## 1.9.80 (25-nov-2026)

**Suite completa: 3136/3136 comprobaciones**, versión 1.9.80, con MariaDB y S3 reales (incluye `v1980_correos_editables` 17/17, `v1980_correos_ui` 15/15 y `v1980_lic_correos` 13/13).

## 1.9.79 (25-nov-2026)

**Suite completa: 3091/3091 comprobaciones**, versión 1.9.79, con MariaDB y S3 reales (incluye `v1979_correos_notif` 10/10).

## 1.9.78 (25-nov-2026)

**Suite completa: 3081/3081 comprobaciones**, versión 1.9.78, con MariaDB y S3 reales (incluye `v1978_modo_oscuro` PHP 11/11 y JS 33/33).

## 1.9.77 (25-nov-2026)

**Suite completa: 3037/3037 comprobaciones**, versión 1.9.77, con MariaDB y S3 reales (incluye `v1977_correos_sistema` 12/12). Primera corrida 2665/2819: la preparación del servidor de pruebas no encontraba la firma nueva de `dos_enviar`; se corrigió el script, no el sistema.

## 1.9.76 (25-nov-2026)

**Suite completa: 3025/3025 comprobaciones**, versión 1.9.76 (incluye `v1976_diseno` 16/16), con MariaDB y S3 reales. Revisión de diseño automática: 280 combinaciones (4 roles × vistas × 375/768/1024/1366/1920 px) sin desbordes, textos recortados ni errores de JavaScript.

## 1.9.75 (25-nov-2026)

**Suite completa: 3009/3009 comprobaciones**, versión 1.9.75, con MariaDB y S3 reales. Nuevas en `v1974_documentos`: correo de prueba con el destinatario en lista (el error que vio el dueño) y llegada estimada sin horas vencidas; `v1973/v1974_documentos_ui` con el botón Guardar y la ventana emergente.

## 1.9.74 (25-nov-2026)

**Suite completa: 3003/3003 comprobaciones**, versión 1.9.74, con las pasadas de MariaDB y S3 reales.

**Primera corrida: 3002/3003.** La opción nueva «Diseño de correos y documentos» no tenía icono en el menú «Más» (`v1950_menu_mas`). Se agregó el icono y la segunda corrida pasó completa.

| Prueba | Resultado |
|---|---|
| `v1974_documentos` (correos A/B/C, cumplido con chofer y custodios antes del mapa, ejemplos, API del link público) | 19/19 en SQLite y en MariaDB |
| `v1974_documentos_ui` (pantalla de diseño, PDF reporte/cumplido A/B/C, PDF GPS) | 10/10 |
| `v1973_correo_plantillas` y `v1973_documentos_ui` actualizadas | 22/22 y 13/13 |

**Revisión visual contra la propuesta:** capturas de los correos A (novedad y cumplido, celular y PC), B y C, de los PDF del reporte y del cumplido (A, B y C), del PDF de trazabilidad GPS, del link público (en ruta y entregado, celular y PC) y de la pantalla de diseño.

**Huellas:** `docs/auditoria/SHA256SUMS.txt` (zip y paquetes internos de 1.9.74, comprobadas con `sha256sum -c`).

## 1.9.73 (24-nov-2026)

**Suite completa: 2955/2955 comprobaciones**, versión 1.9.73, con las pasadas de MariaDB y S3 reales.

**Primera corrida: 2954/2955.** El link público nuevo no mostraba los nombres del chofer y de los custodios, que la página clásica sí mostraba. Se corrigió.

**Pruebas nuevas:**

| Prueba | Resultado |
|---|---|
| `v1973_correo_plantillas` | 22/22 en SQLite y en MariaDB |
| `v1973_recorrido` | 5/5 en SQLite y en MariaDB |
| `v1973_seguimiento` (navegador real en móvil y PC) | 11/11 |
| `v1973_documentos_ui` | 13/13 |

**Revisión visual:** capturas de los correos A, B y C en móvil y PC, del link público en móvil, tablet y PC (en ruta y entregado) y del PDF del cumplido. Se corrigieron:
- el chip que aplastaba la ubicación en el celular;
- el degradado CSS de la línea de tiempo;
- el tamaño del código de barras en el PDF;
- el ancho de la página pública en el computador.

**No probado aquí:** la vista en clientes de correo reales (Gmail, Outlook, Apple Mail). Los correos usan tablas con estilos en línea, pero conviene enviar un correo de prueba a cada uno.

## 1.9.90 (26-nov-2026)

**Suite completa: 3292/3292 comprobaciones**, versión 1.9.90, con MariaDB y S3 reales (incluye `v1990_correo_rapido` 16/16 y las ajustadas `v1919_correos_muchos` 8/8 y `v1985_telegram_fotos` 5/5).

## 1.9.91 (26-nov-2026)

**Suite completa: 3297/3297 comprobaciones**, versión 1.9.91, con MariaDB y S3 reales (incluye `v1991_fotos_livianas` 5/5).

## 1.9.92 (26-nov-2026)

**Suite completa: 3313/3313 comprobaciones**, versión 1.9.92, con MariaDB y S3 reales (incluye `v1992_paradas_mapa` 16/16). La app nativa Android (`nativo/android`) aún no entra en la suite: se compila y prueba aparte.

## 1.9.93 (28-nov-2026)

**Suite completa: 3321/3321 comprobaciones**, versión 1.9.93, con MariaDB y S3 reales (incluye `v1992_paradas_mapa` 17/17 con el mapa a pantalla completa y `nativo_textos` 7/7). App nativa Android: `ModeloTest` 5/5 y `CapturasTest` 5/5 (Gradle), APK de depuración `com.custodiapp.campo` 1.0.0 compilada. `empaquetar.py` ya no mete en el zip lo que genera Gradle (build, .gradle): el paquete volvió a 17 MB.

## 1.9.94 (28-nov-2026)

**Suite completa: 3360/3360 comprobaciones**, versión 1.9.94, con MariaDB y S3 reales.
Pruebas nuevas:
- `v1994_ficha_cambio` 20/20
- `v1994_chofer_unico` 7/7
- `v1994_web_sala` 12/12

Pruebas actualizadas: `v1951_puntos_ui` (salida y entrega en `.dptos2`) y `v1987_seguridad` (rutas propias `ficha_mia` y `ficha_solicitar`).

## 1.9.95 (28-nov-2026)

**Suite completa: 3369/3369 comprobaciones**, versión 1.9.95, con MariaDB y S3 reales. Nuevas: `v1995_pend_primero` 4/4 y `v1995_logo_cliente` 5/5.

## 1.9.96 (28-nov-2026)

**Suite completa:** `python3 herramientas/pruebas_todas.py` → **3391/3391 comprobaciones**, versión 1.9.96 (`pruebas/ultimo_resultado.json`).

**Pruebas nuevas:**
- `v1996_orden_reportes.js`: 7/7.
- `v1996_propuesta_app.php`: 11/11 (aprobar desde la app y doble toque en Telegram).
- `v1996_nav_aligerar.php`: 4/4.

**App 1.4.0 (Robolectric):** 44/44, incluidas `SalaTest`, `VigiaTest` y `FotosMisDatosTest` sobre `FragmentActivity`.

**Primera corrida:** 3368/3369. Falló la prueba de S3 por un archivo de claves viejo del simulador (no por el código); se regeneró y pasó 8/8.

## 1.9.97 (28-nov-2026)

**Suite completa:** **3394/3394 comprobaciones**, versión 1.9.97.

- `v1996_propuesta_app.php`: 14/14 (un solo aviso por convoy).
- App 1.4.1: 44/44.

**Primera corrida:** 3393/3394. MariaDB de pruebas se cayó y se reinició en medio de la prueba de concurrencia («Recovering after a crash»). Se repitió completa: 3394/3394.

## 1.9.99 (28-nov-2026)

**Suite completa:** `python3 herramientas/pruebas_todas.py` → **3414/3414 comprobaciones**, versión 1.9.99 (`pruebas/ultimo_resultado.json`).

**Pruebas nuevas:**
- `v1999_propuesta_editar.php`: 8/8 (corregir reporte pendiente: custodio el suyo, sala cualquiera y al aprobar; campos y estados válidos; fotos del reporte de la sala).
- Apps Android 1.5.x: `SalaServicioChatTest`, `NuevoServicioTest`, `SalaTest` (pruebas unitarias del panel de la sala).

## 1.9.100 (29-nov-2026)

**Suite completa:** **3415/3415 comprobaciones**, versión 1.9.100. Nueva comprobación en `v1999_propuesta_editar.php` (9/9): la sala marca llegada y salida de la parada desde la app.

## 1.9.101 (29-nov-2026)

**Suite completa:** **3419/3419 comprobaciones**, versión 1.9.101. Nuevas en `v1999_propuesta_editar.php` (13/13): suspender o cancelar (`servicio_cerrar`).

## 1.9.102 (29-nov-2026)

**Suite completa:** **3420/3420 comprobaciones**, versión 1.9.102. `v1999_propuesta_editar.php` 14/14 (fotos al corregir un reporte).
