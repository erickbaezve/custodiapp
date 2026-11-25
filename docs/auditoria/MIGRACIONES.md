# Migraciones de esquema (1.9.66 → 1.9.71)

Todas las migraciones **solo agregan**: no borran columnas, tablas ni registros. Se aplican solas cuando la app se usa por primera vez después de actualizar. También se pueden aplicar de una vez con `php cli/migrar.php`, que se puede correr varias veces sin problema.

**Probado:** en SQLite y en MariaDB 11.8, en una instalación limpia y en la actualización real 1.9.69 → 1.9.71 (`herramientas/prueba_actualizacion_docker.sh`).

| Versión | Cambio | Para qué |
|---|---|---|
| 1.9.68 | `sesiones`: `origen`, `rotado`, `sucesor`, `larga` | Tope absoluto y rotación de sesiones |
| 1.9.68 | Tabla `gps_odo_anomalias` | Lecturas de odómetro pendientes de validar |
| 1.9.69 | `sesiones.familia`; tabla `sesiones_revocadas`; índices `sesiones_familia` y `sesiones_sucesor` | Revocación de la familia completa |
| 1.9.69 | `gps_odo_anomalias.valor_aprobado` | Qué valor autorizó el coordinador |
| 1.9.71 | Índices `auditoria_accion_t (accion, t)` y `sesrev_t (t)` | Consultas de auditoría y purga de marcas |

## Volver atrás

Las versiones anteriores ignoran estas columnas y tablas, así que **no hace falta deshacer nada** para bajar de versión (probado: rollback de 1.9.71 a 1.9.69 con los mismos datos).

Si igualmente quiere quitarlas, primero haga un respaldo y después corra este SQL en MariaDB/MySQL:

```sql
DROP INDEX auditoria_accion_t ON auditoria;
DROP TABLE IF EXISTS sesiones_revocadas;
ALTER TABLE sesiones DROP COLUMN familia, DROP COLUMN larga, DROP COLUMN sucesor, DROP COLUMN rotado, DROP COLUMN origen;
ALTER TABLE gps_odo_anomalias DROP COLUMN valor_aprobado;   -- o DROP TABLE gps_odo_anomalias (se pierde el historial de anomalías)
DELETE FROM ajustes WHERE clave IN ('esq_ses_rot','esq_ses_rot2','esq_ses_rot3','esq_odo2');
```

En SQLite, `DROP COLUMN` exige la versión 3.35 o posterior.

## Integridad referencial

El sistema guarda sus registros como documentos (tabla `docs`, con la ruta como clave) y no usa claves foráneas entre tablas. La integridad la cuida el código:

- Los cambios se propagan por id.
- Los cambios relacionados se hacen dentro de transacciones (odómetro, sesiones, restauración).
- Las restauraciones son de todo o nada.

Las fotos sin archivo se informan al restaurar (`sin_archivo`) y en Almacenamiento.
