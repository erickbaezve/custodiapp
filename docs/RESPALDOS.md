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
