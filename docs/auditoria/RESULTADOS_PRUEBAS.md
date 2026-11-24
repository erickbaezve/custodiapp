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
