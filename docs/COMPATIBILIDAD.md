# Matriz de compatibilidad · Custodiapp 1.8.6

El **Centro de seguridad** compara el servidor con esta tabla.

- **Probado** quiere decir que se probó de verdad: el sistema corrió completo y pasaron todas las pruebas automáticas.
- **Soportado** quiere decir que debe funcionar, pero aún falta probarlo en esa versión.

## Servidor

| Elemento | Mínimo | Recomendado | Probado | Notas |
|---|---|---|---|---|
| PHP | **8.1** | 8.2 – 8.4 | 8.5.12 (macOS, servidor de pruebas) | 8.1 es el mínimo porque el código usa `array_is_list`. |
| Base de datos | MySQL 5.7 · MariaDB 10.3 · SQLite 3.31 | MySQL 8.0 / MariaDB 10.6+ | SQLite 3.54 | MySQL/MariaDB **no probado aún en el VPS**; SQLite solo para instalaciones pequeñas. |
| Servidor web | Apache 2.4 · LiteSpeed · OpenLiteSpeed | Apache o LiteSpeed (aaPanel/cPanel) | servidor interno de PHP | Nginx no lee `.htaccess`: aplique las reglas de `docs/HARDENING.md`. |
| Memoria de PHP | 128 MB | 256 MB o más | 128 MB (aviso del monitor) | Respaldos grandes y fotos. |
| Tiempo máximo de PHP | 60 s | 120 s o más | sin límite (CLI) | Actualizaciones y respaldos. |
| HTTPS | obligatorio en producción | Let's Encrypt | — | Passkeys, notificaciones push y GPS del navegador lo exigen. |

### Extensiones de PHP

| Extensión | Para qué sirve | ¿Obligatoria? |
|---|---|---|
| pdo, pdo_mysql o pdo_sqlite | base de datos | Sí |
| openssl | cifrado de secretos y respaldos, firmas, notificaciones push | Sí |
| curl | licencia, correo por API, Telegram, SMS, WhatsApp, push, S3 | Sí |
| mbstring, json | textos y API | Sí |
| zip | actualizar y deshacer con un botón | Recomendada |
| gd | fotos, sellos, firmas e iconos | Recomendada |
| intl | fechas y monedas | Opcional |

## Navegadores y teléfonos (app web)

| Plataforma | Mínimo | Notas |
|---|---|---|
| Chrome / Edge (Android, Windows, Mac) | 100+ | Instalar app, GPS, cámara y notificaciones push. |
| Safari (iPhone/iPad) | iOS 15 | Las **notificaciones push** solo llegan desde iOS **16.4** y con la app agregada a la pantalla de inicio. |
| Firefox | 100+ | Push sí; no permite «instalar app» en escritorio. |
| Apps nativas (Capacitor) | Android 8+ · iOS 15+ | GPS en segundo plano. Para push necesitan Firebase (pendiente). |

## Cómo se prueba

- **Pruebas antes de cada versión:** `python3 herramientas/pruebas_todas.py`. Arma un servidor de pruebas limpio y corre todas las pruebas de `pruebas/`. `herramientas/empaquetar.py` se niega a empaquetar si esas pruebas no pasaron para la versión actual.
- **Al cambiar de versión de PHP o de base de datos:** corra la misma herramienta en ese servidor y actualice la columna «Probado» de esta tabla.
