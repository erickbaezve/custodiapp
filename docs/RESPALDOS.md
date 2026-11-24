# Respaldos, restauración y recuperación ante desastres (Custodiapp 1.9.72)

Este documento reemplaza las versiones anteriores. Todo lo que dice está probado por las pruebas indicadas en cada sección.

## 1. Qué se respalda

| Respaldo | Archivo | Qué contiene | Cuándo se crea |
|---|---|---|---|
| **Datos** | `datos/respaldos/rcc-AAAAMMDD-HHMMSS[-motivo].rccenc` | Todos los documentos (servicios, reportes, custodios, choferes, camiones, clientes, rutas, configuración…), los usuarios con su **app de códigos** (desde 1.9.72), los ajustes, los chats de Telegram vinculados y **el registro de cada foto, audio y documento** | Cada día, solo (al usar el sistema o con el cron). También con «Crear copia ahora», antes de restaurar y antes de rotar la clave |
| **Archivos** | `datos/respaldos/rcc-AAAAMMDD-HHMMSS-archivos.rccarc` | **Fotografías, audios y documentos** (cumplidos, licencias, PDF) guardados en el servidor, cada uno con su SHA-256 | Cada 7 días (cron) y con «Crear respaldo de archivos ahora» |

**Excluido a propósito:** los archivos que ya están en S3 o Google Drive no se copian otra vez, porque ya viven fuera del servidor (Respaldos los cuenta como «en la nube»). Tampoco van los contadores de límites de intentos (`lim:`), que se rehacen solos.

**Cuánto se guarda:**
- Los respaldos de datos se conservan 60 días. El de la instalación se guarda siempre.
- Del respaldo de archivos se conservan los 3 más nuevos.

## 2. Cifrado e integridad

- **Cifrado.** AES-256-GCM, que cifra y autentica: un archivo cambiado, aunque sea en un byte, se rechaza. La clave de los respaldos es `HMAC-SHA256("custodiapp-respaldo-v1", clave maestra)`.
- **Formato de datos `RCCENC2`** (desde 1.9.70):
  - Encabezado: `RCCENC2` y la huella de la clave (16 caracteres).
  - Bloques: cada uno `[largo · IV · etiqueta · cifrado]`, con hasta 4 MB comprimidos.
  - Contenido: una línea JSON por registro.
  - Registro final: cantidades y SHA-256 de todas las líneas.
  - Esto detecta bloques alterados (GCM), **reordenados o truncados** (el hash de la lista y el registro final) y datos agregados después del final.
- **Formato de archivos `RCCARC1`:** el mismo esquema por bloques, con el SHA-256 de cada archivo y la lista completa al final.
- **Compatibilidad:** los respaldos `RCCENC1` (hasta 1.9.69) y los `.json.gz` antiguos se siguen abriendo y restaurando. Probado en la actualización real 1.9.69 → 1.9.71.
- **Memoria:** los respaldos se crean y restauran por partes. Una base de 40.000 documentos se respalda con 16 MB, y 120 MB de archivos con 30 MB (`evidencias/1.9.70_respaldo_datos_memoria.txt` y `1.9.69_respaldo_memoria.txt`).

## 3. Almacenamiento

- **Local:** `datos/respaldos/`, bloqueado para la web (403 en Apache, 404 en Nginx; comprobado en `evidencias/1.9.71_staging_nginx_docker.txt`).
- **Externo** (Integraciones → Almacenamiento; Amazon S3, Cloudflare R2, Wasabi, MinIO, Google Cloud Storage):
  - Cada respaldo se sube a `respaldos/<archivo>` **por streaming**, con firma AWS4 y Content-MD5.
  - Queda **verificado** si el ETag coincide con el MD5.
  - Estado de cada copia: pendiente, completada (y verificada) o fallida, con el motivo.
  - Reintentos: 3 por envío, y después el cron durante 48 horas. Reintentar no duplica (es la misma clave en el bucket).
  - Con credenciales o bucket incorrectos no se reintenta en vano.
  - Probado contra un servidor S3 real con firma verificada (`pruebas/v1971_s3_real.php`).
- **Correo semanal o mensual:** adjunta el respaldo de datos si pesa menos de 8 MB.

## 4. La clave maestra

Sin la clave maestra **ningún respaldo se puede abrir**. Guárdela fuera del servidor (gestor de contraseñas de la empresa o papel en una caja fuerte), nunca junto a los respaldos ni por el mismo correo.

Se maneja solo por consola en el servidor (la carpeta `cli/` está bloqueada para la web):

| Comando | Qué hace |
|---|---|
| `php cli/clave_maestra.php huella` | Muestra la huella, sin mostrar la clave. Compárela con la de su copia y con la que muestra Respaldos |
| `php cli/clave_maestra.php exportar` | Muestra la clave como `b64:…` para guardarla |
| `php cli/clave_maestra.php origen` | Dice si se lee de `RCC_CLAVE_MAESTRA` o de `datos/.clave_maestra` |
| `php cli/clave_maestra.php rotar --si` | Cambia la clave y vuelve a cifrar todo (§6) |

**Fuera del volumen de datos.** Ponga `RCC_CLAVE_MAESTRA=b64:<clave exportada>`: es la **misma** clave. Así, una copia de `datos/` no lleva la clave. En Docker nuevo, `RCC_CLAVE_MAESTRA_NUEVA=1 sh docker/generar_env.sh` la crea directamente en `docker/.env`.

## 5. Restaurar

- **En el mismo servidor.** Use Integraciones → Respaldos:
  - **Restaurar** (datos): pide un código de confirmación. Antes guarda una copia de lo actual («antesrestaurar»). Primero comprueba el archivo entero; después aplica todo **en una sola transacción**: si falla a la mitad, no queda nada cambiado. Al terminar cierra todas las sesiones y todos vuelven a ingresar.
  - **Qué vuelve (desde 1.9.72):** documentos, usuarios con su app de códigos, **ajustes** (canales, bot, avisos, claves de API, passkeys, vínculos de Telegram de cada usuario…) y **chats de Telegram**. Hasta 1.9.71 los ajustes y los chats iban en el respaldo pero no se restauraban, y la app de códigos no se respaldaba.
  - **Qué NO vuelve atrás**, porque es el estado propio de este servidor:
    - ancla de la auditoría encadenada;
    - migraciones aplicadas y licencia;
    - desplazamiento del bot de Telegram (si volviera atrás, el bot repetiría mensajes);
    - estado de los respaldos y de las integraciones;
    - contadores de intentos y códigos de un solo uso.
  - Un respaldo anterior a 1.9.72 (sin la app de códigos) conserva la app de códigos actual de cada usuario.
  - **Restaurar** en el respaldo de archivos: comprueba el archivo entero, escribe solo los archivos cuya huella coincide (los iguales no se tocan) e informa cuántos registros quedaron sin archivo.
  - Respaldos muestra el estado de la última restauración (completada o fallida, con el error).
- **Prueba automática.** Una vez por semana, y con «Probar restauración», el sistema abre el último respaldo y cuenta lo que trae, sin tocar la base. Si falla, avisa como evento crítico.

## 6. Rotar la clave maestra

Hágalo si sospecha que la clave se filtró o por política.

1. Guarde la clave actual (`exportar`).
2. Ejecute `php cli/clave_maestra.php rotar --si`. El comando:
   - descifra todo con la clave actual y lo comprueba (si algo no abre, cancela sin cambios);
   - guarda un respaldo con la clave vieja (`…antesrotar.rccenc.clave-anterior`);
   - vuelve a cifrar con la clave nueva los secretos de la base, de `config.local.php` y **todos los respaldos** (también los `RCCENC2` y `.rccarc`);
   - lo verifica y recién entonces reemplaza.
3. Guarde la clave nueva que muestra. La vieja no queda en el disco.
4. **Con la clave en la variable (Docker):**
   1. Cree la nueva: `head -c 32 /dev/urandom | base64`.
   2. Apague la app: `docker compose stop app`.
   3. Ejecute `docker compose run --rm -e RCC_CLAVE_MAESTRA_NUEVA=b64:… app php cli/clave_maestra.php rotar --si`.
   4. Ponga la nueva en `RCC_CLAVE_MAESTRA` y levante la app.
5. Compruebe la huella, ingrese con la app de códigos y abra un respaldo. Recién entonces borre el `.clave-anterior` y las copias de la clave vieja.

Probado: `pruebas/v1969_rotar_clave.php`.

### Si la rotación se corta a la mitad (1.9.72)

La rotación lleva un diario (`datos/.rotacion.json`). Mientras exista, la web, la API y el cron responden **«mantenimiento» (503)** y no escriben nada, para no guardar datos con la clave equivocada.

Si el proceso se corta (corte de luz, memoria, Ctrl+C, disco lleno), ejecute:

```
php cli/clave_maestra.php recuperar
```

- **Si la base no llegó a confirmarse**, deshace todo y queda la clave anterior, sin un solo byte cambiado.
- **Si la base ya se confirmó**, termina de reemplazar la clave, `config.local.php` y los respaldos. Queda la clave nueva.

Nunca queda una mezcla. Con la clave por variable (`RCC_CLAVE_MAESTRA`), el sistema sigue en mantenimiento hasta que ponga la nueva y reinicie; entonces la rotación se termina sola.

Desde 1.9.72 también pasan a la clave nueva los secretos de **adentro** de los respaldos (ajustes, app de códigos, documentos). Así, un respaldo viejo restaurado después de rotar abre sus secretos. Si un respaldo trae secretos de una rotación anterior a 1.9.72 que ya no abren, la rotación lo avisa y los deja como están.

Las copias en el bucket externo creadas antes de rotar siguen con la clave anterior: guárdela mientras las conserve.

Probado cortando el proceso en tres puntos y con la clave por variable: `pruebas/v1972_rotacion_fallos.php`.

## 7. Recuperación ante desastres (se perdió el servidor)

1. **Instale desde cero** en un servidor nuevo (`docs/auditoria/PROCEDIMIENTO_DESPLIEGUE.md`, o Docker con `sh docker/generar_env.sh` y `docker compose up -d --build`).
2. **Ponga la clave maestra guardada:** en `datos/.clave_maestra`, o en `RCC_CLAVE_MAESTRA=b64:…`. Compruebe la huella con `php cli/clave_maestra.php huella`.
3. **Traiga los respaldos.** Si el servidor se perdió entero, bájelos del bucket (`respaldos/…`). Si no, use los descargados o los del correo. Copie a `datos/respaldos/` el último `.rccenc` y el último `-archivos.rccarc`.
4. **Restaure primero los datos y después los archivos** (Integraciones → Respaldos).
5. **Compruebe:** la huella, ingresar, un servicio con sus fotos y el estado de la restauración en Respaldos. Si usa almacenamiento externo, cree un respaldo nuevo y confirme que la copia externa queda «completada y verificada».

**Probado de punta a punta:**
- En SQLite (`pruebas/v1968_respaldo.php`).
- En Docker con MariaDB, entre dos instalaciones (`evidencias/1.9.68_docker_desde_cero.txt`).
- Bajando los archivos desde un S3 real (`pruebas/v1971_s3_real.php`).

## 8. Antes de actualizar de versión

1. Cree un respaldo de datos y uno de archivos **con la versión actual** y descárguelos.
2. Tenga en cuenta que desde 1.9.70 los respaldos de datos nuevos son `RCCENC2`, y la 1.9.69 o anteriores no los abren. Si vuelve atrás, use el respaldo hecho antes de actualizar.

El procedimiento completo está en `docs/auditoria/ACTUALIZACION_Y_ROLLBACK_1.9.71.md`.
