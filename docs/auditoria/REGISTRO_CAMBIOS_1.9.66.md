# Registro de cambios — 1.9.66 (correcciones de la auditoría)

| Archivo | Cambio | Hallazgo |
|---|---|---|
| `servidor/lib/respaldo.php` | `respaldo_restaurar`: borra todas las sesiones dentro de la transacción | BAK-01 |
| `servidor/lib/gps.php` | `gps_punto`: la posición actual solo avanza en el tiempo; los puntos atrasados van solo al recorrido | GPS-02 |
| `servidor/lib/gps.php` | `gps_telem`: descarta valores imposibles; nueva `gps_odo_creible`; `gps_telem_guardar`: odómetro sin retroceso ni saltos, primer valor del equipo frente al kilometraje cargado; rechazos en la auditoría | GPS-03 |
| `servidor/api/index.php` | `contacto_cambiar`: cierra las demás sesiones del usuario | AUTH-04 |
| `servidor/api/index.php` | `login_paso`: misma respuesta para cédula registrada y no registrada | AUTH-03 |
| `docker/docker-compose.yml`, `docker/generar_env.sh`, `.gitignore` | Sin claves de ejemplo; `.env` con claves al azar (600); puerto en 127.0.0.1; red interna; conserva claves de instalaciones existentes | INF-01 |
| `pruebas/v1966_auditoria.php`, `pruebas/v1966_auditoria_api.js`, `pruebas/contacto.js` | Pruebas nuevas | todos |

Migraciones de base de datos: ninguna (no cambió el esquema). Reversión: volver a la 1.9.65 con «Deshacer actualización» o reinstalar su zip; los datos no cambian de formato.
