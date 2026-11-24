# Arquitectura actualizada (1.9.66)

La arquitectura no cambió en esta versión: ver `docs/ARQUITECTURA.md` y el inventario de `AUDITORIA_INDEPENDIENTE.md` §1.
Cambios de comportamiento relevantes para quien integre:
- GPS: la posición «actual» de un equipo (`gps_dispositivos.ultimo/lat/lon`) y del servicio (`gpsVivo`) es monótona en el tiempo; el recorrido (`gps_posiciones`) guarda todos los puntos válidos, también los atrasados.
- Telemetría: `gps_dispositivos.telem` guarda además `odoMs` (cuándo se aceptó el último odómetro).
- Sesiones: restaurar un respaldo o cambiar el contacto propio cierra sesiones; las apps ya manejan la respuesta 401 volviendo a pedir el ingreso, sin perder la cola de operaciones pendientes.
