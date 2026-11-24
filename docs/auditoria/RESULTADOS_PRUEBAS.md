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
