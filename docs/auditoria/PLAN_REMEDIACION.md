# Plan de remediación

| Prioridad | Tarea | Estado | Versión |
|---|---|---|---|
| P0 | BAK-01 restaurar cierra todas las sesiones | Hecho y probado | 1.9.66 |
| P0 | GPS-02 la posición no retrocede | Hecho y probado | 1.9.66 |
| P0 | INF-01 Docker sin claves de ejemplo, puerto local, BD interna | Hecho (script probado; `docker compose up` no se pudo ejecutar aquí: sin Docker) | 1.9.66 |
| P1 | GPS-03 telemetría y odómetro creíbles | Hecho y probado | 1.9.66 |
| P1 | AUTH-04 cambiar el contacto cierra las otras sesiones | Hecho y probado | 1.9.66 |
| P1 | AUTH-03 ingreso sin revelar cédulas | Hecho y probado (parcial para usuarios: ver hallazgo) | 1.9.66 |
| P1 | GPS-01 secretos del GPS en Keystore (Android) y Keychain (iOS), migración sin borrar lo viejo hasta verificar | Pendiente: requiere compilar y probar en Android Studio y Xcode | — |
| P1 | BAK-02 respaldo de fotos y documentos, con su prueba de restauración | Pendiente | — |
| P2 | Rotación del token de sesión al recuperar la conexión (con gracia para las operaciones pendientes sin conexión) | Pendiente: cambia el contrato con las apps; requiere probar las 4 plataformas | — |
| P2 | Rangos de telemetría configurables por tipo de sensor | Pendiente (hoy: límites físicos amplios) | — |
| P2 | Pruebas de carga 10/50/100/250/500 en un servidor igual al de producción | Pendiente (entorno) | — |
| P2 | Comprobar reglas de Nginx/Apache con peticiones reales y la guía de aaPanel | Pendiente (entorno) | — |
| P3 | Recuperación completa en otro VPS (RPO/RTO medidos) | Pendiente (entorno) | — |

Reglas seguidas: no se quitó ninguna función (modo sin conexión, sincronización, GPS histórico, apps); cada corrección tiene su prueba en `pruebas/` y está en `herramientas/pruebas_todas.py`; los cambios de Docker conservan las instalaciones existentes.

## Estado al cierre de 1.9.68
Ver `INFORME_1.9.68.md` §1 (tabla de estado) y §4 (pendientes con motivo). Se siguió la prioridad pedida: primero odómetro y concurrencia GPS; después credenciales móviles y respaldos; después autenticación, infraestructura y dependencias; al final, la regresión completa (`RESULTADOS_PRUEBAS.md`).
