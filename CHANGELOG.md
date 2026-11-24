# Changelog de Custodiapp

El detalle de cada versión, con los problemas encontrados y los pendientes, está en `docs/BITACORA.md`. Los informes de auditoría están en `docs/auditoria/`.

## 1.9.71 — Versión final candidata a producción (24-nov-2026)

**Corregido con pruebas simultáneas reales en SQLite y MariaDB:**
- **AUTH-06:** cerrar sesión durante una rotación ya no deja tokens vivos (familia bloqueada en la misma transacción).
- **GPS-07:** una lectura de odómetro medida antes de la validada se ignora. El kilometraje solo cambia si la telemetría se aceptó; si no, se deshace todo.
- **GPS-08:** un solo orden de bloqueos (equipo → anomalía → camión) y reintentos limitados ante interbloqueo.
- **Ajustes atómicos:** dos pedidos a la vez ya no dan error 500. Era la causa del fallo intermitente de la prueba GPS.
- **Límite de intentos atómico:** ya no se puede pasar con pedidos simultáneos.

**Otras correcciones:**
- **S3 con puerto propio** (MinIO, R2): las fotos en modo S3 ya no dan 403. Validado contra un S3 real.
- **Logs sin secretos:** Apache en Docker ya no registra la clave `k=` ni los tokens de seguimiento.
- **Docker:** un solo Dockerfile; healthcheck; configuración de Nginx con HTTPS lista y probada (`docker/nginx/`).
- **`generar_env.sh`** termina sin código de error.

**Herramientas y documentación:**
- `cli/migrar.php`, índices nuevos y `docs/auditoria/MIGRACIONES.md` con el SQL de reversión.
- Actualización desde 1.9.69 y vuelta atrás probadas en Docker con MariaDB (`herramientas/prueba_actualizacion_docker.sh`).
- `docs/RESPALDOS.md` reescrito y unificado.
- Plan de despliegue con criterio de reversión.

## 1.9.70
- Respaldo de datos por bloques (`RCCENC2`) y restauración por partes en una sola transacción.
- Mapa de flujos de las 59 funciones.
- Manuales PDF al día.

## 1.9.69
- Rotación atómica de sesiones (AUTH-05).
- Aprobación de odómetro protegida (GPS-05).
- Respaldo por streaming con estado real de la copia externa (BAK-03).
- Rotación de la clave maestra sin reinstalar.

## 1.9.68
- Odómetro con lecturas pendientes de validar.
- Posición GPS atómica.
- Respaldo de fotos, audios y documentos.
- Sesiones con tope y rotación.
- Leaflet y SheetJS locales con SRI.
- Docker corregido.
- Clave maestra con formato `b64:`.

## 1.9.67
- Planes del panel de licencias con las 10 funciones nuevas y la justificación de su precio.
