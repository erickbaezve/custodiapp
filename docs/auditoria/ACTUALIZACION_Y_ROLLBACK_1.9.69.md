# Actualizar de 1.9.68 a 1.9.69 y volver atrás

Primero en **staging**. Producción solo después de las pruebas de staging y de las pendientes de `INFORME_1.9.69.md` §3.

## 1. Antes
1. En Respaldos, toque «Crear copia ahora» y después «Crear respaldo de archivos ahora». Descargue los dos.
2. Compruebe la huella de la clave maestra (`php cli/clave_maestra.php huella`) contra la copia que guarda fuera del servidor.
3. En Docker, etiquete la imagen actual: `docker tag docker-app:latest docker-app:1.9.68` (use el nombre que muestra `docker images`).

## 2. Actualizar
Es igual que para 1.9.68: el actualizador en línea, subir `rastreo-instalador/` sin `datos/` ni `config.local.php`, o en Docker `up -d --build`. No hay que cambiar la configuración.

**Cambios automáticos en la base** (al primer uso):
- La columna `familia` y la tabla `sesiones_revocadas` (sesiones).
- La columna `valor_aprobado` (anomalías de odómetro).
- Solo agregan; no borran ni cambian datos existentes.

## 3. Qué notan los usuarios
- Las sesiones abiertas siguen funcionando. Las cadenas rotadas en 1.9.68 se reconocen por sus enlaces.
- Cerrar sesión ahora cierra también los tokens anteriores de ese equipo.
- Respaldos muestra el estado de la copia externa de cada respaldo y el de la última restauración.

## 4. Comprobar después
- `php pruebas/v1969_sesiones_familia.php`, `v1969_odo_concurrencia.php` y `v1969_respaldo_s3.php` sobre una copia de staging (ver `pruebas/`).
- Que un coordinador ingrese, cierre sesión y vuelva a ingresar.
- Que un custodio sin señal envíe reportes y estos lleguen al volver la señal.
- Crear un respaldo de archivos: el estado de la copia externa debe decir «completada y verificada» si hay S3 configurado.
- `sh docker/verificar_vps.sh https://SU-DOMINIO`.

## 5. Volver atrás a 1.9.68
- **Código.** Use «Deshacer actualización», o en Docker `docker tag docker-app:1.9.68 docker-app:latest` y después `up -d`.
- **Datos.** 1.9.68 ignora las columnas y tablas nuevas. Las sesiones creadas con 1.9.69 siguen valiendo; las revocadas no reviven (sus filas ya no existen).
- **Respaldos.** Los `.rccarc` y `.rccenc` hechos con 1.9.69 tienen el mismo formato y 1.9.68 los abre.
- **Si rotó la clave maestra con 1.9.69:** 1.9.68 funciona con la clave nueva (es una clave más), pero no tiene el comando `rotar`.

## 6. Huellas SHA-256
Están en `docs/auditoria/SHA256_1.9.69.txt` (se generan al empaquetar).
