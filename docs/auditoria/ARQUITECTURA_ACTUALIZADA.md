# Arquitectura actualizada (1.9.66)

La arquitectura no cambió en esta versión: ver `docs/ARQUITECTURA.md` y el inventario de `AUDITORIA_INDEPENDIENTE.md` §1.
Cambios de comportamiento relevantes para quien integre:
- GPS: la posición «actual» de un equipo (`gps_dispositivos.ultimo/lat/lon`) y del servicio (`gpsVivo`) es monótona en el tiempo; el recorrido (`gps_posiciones`) guarda todos los puntos válidos, también los atrasados.
- Telemetría: `gps_dispositivos.telem` guarda además `odoMs` (cuándo se aceptó el último odómetro).
- Sesiones: restaurar un respaldo o cambiar el contacto propio cierra sesiones; las apps ya manejan la respuesta 401 volviendo a pedir el ingreso, sin perder la cola de operaciones pendientes.

## Cambios de 1.9.68
- **Tabla `gps_odo_anomalias`.** Episodios de lecturas de odómetro que no pasaron la validación: pendiente, aprobada, rechazada o superada.
- **`gps_dispositivos.telem`.** Separa `odo` (validado, con `odoT` como hora de medición) de `odoPend`.
- **Tabla `sesiones`.** Columnas `origen` (inicio, para el tope absoluto), `rotado`, `sucesor` (token que la reemplazó) y `larga`.
- **Respaldos.**
  - `.rccenc`: datos, más la tabla `fotos` y la huella.
  - `.rccarc`: archivos, cifrado por bloques con SHA-256 por archivo.
- **`servidor/vendor/`.** Leaflet y SheetJS locales con SRI; el service worker los guarda en una caché que no se borra al actualizar.
- **`servidor/cli/`.** Herramientas solo de consola, bloqueadas para la web.
