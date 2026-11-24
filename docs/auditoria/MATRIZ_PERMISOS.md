# Matriz de permisos (validada en el servidor: `servidor/lib/docs.php` → `puede_leer`, `puede_escribir`, `proteger_perfil`, `permiso_op`)

| Recurso | Coordinador (admin) | Operador | Custodio / chofer (escolta) | Cliente (visitante) |
|---|---|---|---|---|
| Servicios: leer | Todos | Todos | Solo los suyos (custodio 1 y 2, chofer 1 y 2) | Solo de sus empresas; entregados de los últimos 120 días (apagable) |
| Servicios: crear | Sí | Si tiene «crear y editar servicios» (1.9.62) | No | No (pide por «Solicitudes») |
| Servicios: eliminar | Sí | Si tiene «eliminar» | No | No |
| Reportes del custodio (propuestas): aprobar o rechazar | Sí | Si tiene «aprobar» (también por Telegram) | Solo crea los suyos | No |
| Custodios, choferes, camiones, clientes | Sí | Si tiene «registros» | No | No |
| Mantenimiento y gastos de la flota | Sí | Si tiene «flota» | No | No |
| Configuración, invitaciones, aprobaciones | Sí | No | No | No |
| Perfil propio: rol, usuario, empresas, permisos, horario | Solo el coordinador los cambia (a otros) | No (protegidos) | No | No |
| Perfil propio: correo, teléfono, Telegram | Con su clave y código (cierra sus otras sesiones, 1.9.66) | Igual | — | Igual |
| Solicitudes de servicio | Leer y resolver | Leer y resolver | No | Crear las suyas (pendientes, de sus empresas); leer solo las suyas |
| Fotos | Las de servicios que puede leer | Igual | Las de sus servicios | Las de sus servicios visibles |

Pruebas que lo comprueban: `v175_permisos.js`, `contacto.js`, `v1955_chofer2.php`, `v1961_portal.php`, `v1962_permisos.php`, `v1962_permisos_ui.js`, `seguridad.js`.
Pendiente: una prueba IDOR que recorra todos los recursos con cada rol cambiando identificadores (hoy está repartida en esas pruebas).

## Agregado en 1.9.68
| Acción | Coordinador | Operador | Custodio/chofer | Visitante |
|---|---|---|---|---|
| Ver lecturas de odómetro pendientes (`gps_odo_pendientes`) | sí | sí | no | no |
| Aprobar o rechazar una lectura (`gps_odo_resolver`) | sí | no | no | no |
| Permitir o no `k=` en la dirección (`gps_k_url`) | sí | no | no | no |
| Crear, descargar o restaurar el respaldo de archivos | sí (restaurar pide código de confirmación) | no | no | no |
| Herramienta de la clave maestra (`cli/clave_maestra.php`) | solo por consola en el servidor (nunca por la web) | — | — | — |
