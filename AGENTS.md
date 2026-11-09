# Guía para agentes de IA

Proyecto: Custodiapp (antes «Rastreo Carga Crítica»; español, con inglés y portugués). Lea README.md, CLAUDE.md y **docs/BITACORA.md** primero.
Todo cambio se registra en docs/BITACORA.md y cada entrega lleva un número de versión nuevo (ver CLAUDE.md).

## Reglas
- La interfaz se edita SOLO en `app/rastreo.html` (un archivo, JS ES5 sin dependencias). Luego ejecute
  `python3 herramientas/construir_app.py` para regenerar `servidor/index.html` (no edite ese archivo a mano).
- `app/rastreo.html` también corre como prototipo en Claude (usa `window.claude.use("db"|"user"|...)`).
  En la versión instalada, `servidor/rcc-offline.js` imita esa misma interfaz con IndexedDB + cola de cambios
  y sincroniza con `servidor/api/index.php?r=sync`. Mantenga la interfaz compatible con ambos (`SA()` = instalada).
- Datos = documentos JSON por ruta (`servicios/<id>`, `servicios/<id>/reportes/<id>`, `config/general`,
  `catalogo/general`, `perfiles/<uid>`, `invitaciones/<hash>`, `escoltas/<id>`, `conductores/<id>`,
  `propuestas/<uid>/items/<id>`). Tabla `docs` en MySQL/SQLite con `rev` creciente para la sincronización.
- Permisos en `servidor/lib/docs.php` (`puede_leer`, `puede_escribir`): admin todo; operador todo menos
  config/invitaciones/perfiles ajenos; escolta solo sus servicios asignados y sus propuestas.
- PHP 8.1+, sin Composer. Correo SMTP propio (`lib/correo.php`), Telegram (`lib/telegram.php`),
  fotos locales o S3/GCS (`lib/almacen.php`), seguridad (`lib/seguridad.php`).
- Textos de la interfaz: español claro y corporativo. Horas en zona America/Caracas.

## Probar
```
php -S 127.0.0.1:8080 -t servidor herramientas/servidor_local.php
# instalar.php → "Base de datos interna"; luego abrir http://127.0.0.1:8080/
```
