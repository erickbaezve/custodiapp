# Respaldos cifrados (desde 1.6.50)

## Qué se guarda
`servidor/datos/respaldos/rcc-AAAAMMDD-HHMMSS[-motivo].rccenc`: servicios, reportes, usuarios (con clave en hash), ajustes y chats de Telegram. Las fotos no van.

## Cifrado
- AES-256-GCM, con autenticación (el archivo dañado o alterado no se restaura).
- Formato: `RCCENC1` (7 bytes) + IV (12) + etiqueta (16) + JSON comprimido con gzip, cifrado.
- La clave es `HMAC-SHA256("custodiapp-respaldo-v1", clave maestra)`.
- La clave maestra es `RCC_CLAVE_MAESTRA` (si está definida) o el archivo `servidor/datos/.clave_maestra` (32 bytes en base64, permisos 600).
- El correo semanal o mensual adjunta el mismo archivo cifrado.
- Los `.json.gz` antiguos (sin cifrar) se siguen listando y restaurando, y se borran solos a los 60 días.

## Custodia de la clave (obligatorio)
Si se pierde el servidor y con él `datos/.clave_maestra`, **ningún respaldo se puede abrir**.

- Guarde una copia de `datos/.clave_maestra` en un lugar seguro fuera del servidor, por ejemplo un gestor de contraseñas de la empresa o una bóveda.
- No la guarde junto a los respaldos ni la envíe por el mismo correo.
- La misma clave también descifra los secretos de `config.local.php`.

### Clave maestra: custodia, recuperación y rotación (1.9.68, auditoría INF-03)
- **Huella.** Respaldos muestra la huella de la clave (16 caracteres) y cada respaldo la lleva dentro. Sirve para comprobar que la copia que guarda abre los respaldos, sin mostrar la clave. En la consola: `php cli/clave_maestra.php huella`.
- **Exportar.** `php cli/clave_maestra.php exportar` muestra la clave como `b64:…` (solo por consola en el servidor; la carpeta `cli/` está bloqueada para la web). Guárdela fuera del servidor.
- **Sacarla del volumen de datos.** Ponga ese mismo `b64:…` en la variable `RCC_CLAVE_MAESTRA` (en Docker, en `docker/.env`) y compruebe que la huella no cambió. Después puede borrar `datos/.clave_maestra`: una copia de `datos/` ya no lleva la clave. En instalaciones Docker nuevas: `RCC_CLAVE_MAESTRA_NUEVA=1 sh docker/generar_env.sh`.
  - Antes de 1.9.68, copiar el contenido del archivo a la variable producía **otra** clave (se derivaba con SHA-256). Desde 1.9.68, el prefijo `b64:` usa la clave exacta.
- **Recuperación ante la pérdida del servidor.**
  1. Haga una instalación nueva.
  2. Ponga la clave guardada (archivo `datos/.clave_maestra` o variable `b64:`) y compruebe la huella.
  3. Copie a `datos/respaldos/` el último respaldo de datos (`.rccenc`) y el último respaldo de archivos (`.rccarc`).
  4. Restaure primero los datos y después los archivos (Respaldos → Restaurar).
  - Probado en `pruebas/v1968_respaldo.php` y en Docker con MariaDB (`docs/auditoria/evidencias/1.9.68_docker_desde_cero.txt`).
- **Rotación.** No es automática. La clave cifra los secretos de la configuración, las apps de códigos y todos los respaldos guardados; cambiarla obliga a volver a cifrarlo todo. Si sospecha que la clave se filtró:
  1. Cree respaldos nuevos (de datos y de archivos).
  2. Haga una instalación nueva con una clave nueva.
  3. Restaure los datos (los respaldos viejos se abren con la clave vieja en un servidor temporal) y vuelva a vincular las apps de códigos.
  4. Destruya las copias de la clave vieja.
  - Queda como pendiente un comando que lo haga en el lugar.

## Respaldo de archivos: fotos, audios y documentos (1.9.68, auditoría BAK-02)
- **Qué es.** Un archivo `rcc-AAAAMMDD-HHMMSS-archivos.rccarc` en `datos/respaldos/`. Está cifrado con la misma clave maestra y lleva el SHA-256 de cada archivo y su registro de la tabla `fotos`.
- **Cuándo se crea.** Solo cada 7 días (cron) o con «Crear respaldo de archivos ahora». Se conservan los 3 más nuevos y se copian al almacenamiento S3 si está configurado.
- **Restaurar.** Primero se comprueba el archivo completo sin tocar nada. Después se escriben solo los archivos cuya huella coincide y se informa cuántos registros quedaron sin archivo. Un respaldo alterado, cortado o de otra clave se rechaza.
- **Exclusión.** Las fotos que ya están en S3 o Google Drive no se copian: ya están fuera del servidor (aparecen como «en la nube»).
- **El respaldo de datos (`.rccenc`)** desde 1.9.68 también lleva la tabla `fotos` (antes no), para que las referencias de los servicios se reconecten con sus archivos.

## Restaurar
1. **En el mismo servidor:** Configuración → Copias de seguridad → Restaurar. Antes de restaurar se crea una copia de lo actual. Desde 1.9.66, al restaurar **se cierran todas las sesiones**: todos (también quien restauró) vuelven a ingresar. Las fotos **no** van en el respaldo de datos: están en `datos/fotos` o en su almacenamiento S3; cópielas aparte (pendiente: respaldo de fotos, ver `docs/auditoria/PLAN_REMEDIACION.md`).
2. **En un servidor nuevo:**
   - Instale el sistema.
   - Antes de usarlo, copie la clave maestra original a `servidor/datos/.clave_maestra` (permisos 600), o defina `RCC_CLAVE_MAESTRA`.
   - Restaure el archivo `.rccenc` desde "Restaurar desde archivo…".
3. **Con otra clave maestra:** el sistema muestra "No se pudo descifrar el respaldo". Ponga la clave original y repita.

## Prueba de restauración
`pruebas/v1650_respaldo_cifrado.js` hace lo siguiente:
- crea una copia;
- comprueba que el archivo no contiene texto legible;
- la descarga;
- borra un dato y restaura;
- verifica que el dato vuelve.

Haga esta prueba en un servidor de pruebas, nunca con datos reales.

## Copia fuera del servidor y prueba automática (1.8.6)

- Si hay almacenamiento compatible con S3 configurado (`s3_bucket`, `s3_clave_acceso`, `s3_clave_secreta`, `s3_endpoint`), cada respaldo automático se sube a `respaldos/<archivo>.rccenc` del bucket, ya cifrado. El resultado queda en el ajuste `respaldo_externo` y en el Centro de seguridad; si falla se registra `respaldo_externo_fallido`.
- `respaldo_probar()` descifra el último respaldo y cuenta registros, servicios y usuarios sin tocar la base. Corre sola una vez por semana y con el botón **Probar restauración**. Si falla, se registra `respaldo_prueba_fallida` como evento crítico, lo que avisa por Telegram y correo.
- Restaurar sigue siendo manual: Integraciones → Respaldos → Restaurar. Antes se crea la copia «antesrestaurar».
