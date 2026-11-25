# Registro de cambios — 1.9.68 (auditoría sobre 1.9.66)

| Archivo | Cambio | Hallazgo |
|---|---|---|
| `servidor/lib/gps.php` | Odómetro validado (`odo`) y pendiente (`odoPend`) por separado; tabla `gps_odo_anomalias`; `gps_odo_resolver`; tope por desconexión con la hora de medición; rangos por sensor (`GPS_RANGOS`, ajuste `gps_rangos`) y su auditoría; UPDATE atómico de la posición con `rowCount()`; telemetría y servicio solo si el punto fue aceptado; clave por `X-RCC-Clave` o Basic y registro de `k=` | 2.1, 2.2, 6.1, GPS-04 |
| `servidor/api/extra.php` | Endpoints `gps_odo_pendientes`, `gps_odo_resolver` (solo coordinador) y `gps_k_url`; `odo_pend` y `k_url` en la lista de equipos | 2.1, GPS-04 |
| `servidor/lib/respaldo.php` | La tabla `fotos` y la huella van en el respaldo de datos; respaldo de archivos `.rccarc` (cifrado por bloques, SHA-256 por archivo, registro final); restauración verificada; `respaldo_huella()` | BAK-02, INF-03 |
| `servidor/api/index.php` | `respaldo_archivos_crear` y `respaldo_archivos_restaurar` (con confirmación); descarga de `.rccarc`; huella y lista en `respaldo_lista`; métodos señuelo en `login_paso` | BAK-02, AUTH-03 |
| `servidor/cron.php` | Respaldo de archivos cada 7 días y copia externa | BAK-02 |
| `servidor/lib/auth.php`, `servidor/lib/db.php` | Tope absoluto (180 días teléfono/custodios, 90 navegador), 30 días sin uso, rotación cada 7 días con gracia, sucesor, columnas `origen`, `rotado`, `sucesor`, `larga` | AUTH-01, AUTH-02 |
| `servidor/lib/seguridad.php` | `metodos_senuelo()`; el señuelo del paso 2 responde con el método pedido | AUTH-03 |
| `servidor/rcc-offline.js` | `X-RCC-Rota`, guarda `X-RCC-Token`, borra el token revocado (la cola queda para la misma persona) | AUTH-01, AUTH-02 |
| `servidor/lib/config.php` | `RCC_CLAVE_MAESTRA=b64:…` es la misma clave que el archivo | INF-03 |
| `servidor/cli/clave_maestra.php`, `servidor/cli/.htaccess` | Huella, exportar y origen, solo por consola | INF-03 |
| `servidor/vendor/leaflet-1.9.4/`, `servidor/vendor/xlsx-0.18.5/` | Librerías locales con licencia | DEP-01 |
| `app/rastreo.html`, `servidor/seguimiento.js` | Carga local con SRI y `crossorigin`; aviso «Lecturas de odómetro por revisar» en Camiones; sección «Respaldo de archivos» y huella en Respaldos | DEP-01, 2.1, BAK-02 |
| `servidor/sw.js` | Caché propia para `vendor/` (mapa sin señal tras actualizar); VER v386 | DEP-01 |
| `servidor/.htaccess`, `docs/HARDENING.md` | cdnjs fuera de la CSP; `cli/` bloqueada en Nginx; regla para no registrar `r=gps` | DEP-01, GPS-04 |
| `escritorio/package.json`, `package-lock.json` | `overrides` de minimatch → 11.0.9 | DEP-02 |
| `docker/docker-compose.yml` | **YAML corregido** (1.9.66 no arrancaba) | INF-01 |
| `docker/generar_env.sh` | `RCC_CLAVE_MAESTRA_NUEVA=1` crea la clave fuera del volumen; instrucción `b64:` correcta | INF-03 |
| `.dockerignore` | Nada de `servidor/datos/*` ni `docker/.env` entra a la imagen | INF-03 |
| `docker/verificar_vps.sh` | Comprobaciones para el VPS real y desde una red externa | INF-01, INF-02, INF-04 |
| `movil/.../RccSecreto.java`, `RccGpsPlugin.java`, `RccGpsService.java` | Android Keystore (AES-GCM) y migración | GPS-01 |
| `movil/.../RccGpsPlugin.swift` | Keychain y migración | GPS-01 |
| `pruebas/v1968_gps.php`, `v1968_respaldo.php`, `v1968_sesiones.php`, `v1968_infra.php` | Pruebas nuevas | todas |
| `pruebas/v176_sesiones.js`, `v192_sesion_escolta.php`, `v1917_barra_estado.js` | Ajustadas a la política nueva (30 días sin uso, tope de 180 días, `load()` con migración) | AUTH-02, GPS-01 |
