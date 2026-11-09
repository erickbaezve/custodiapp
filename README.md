# Rastreo Carga Crítica

Seguimiento de camiones con carga crítica: servicios, conductores, escoltas, precintos, reportes con foto y GPS,
correos y Telegram al cliente con la marca de la empresa, estadísticas y Excel. **Funciona sin internet** y se
sincroniza solo cuando vuelve la conexión.

## Partes
| Carpeta | Qué es |
| --- | --- |
| `servidor/` | Lo que se sube al hosting: app (index.html), API PHP, instalador web. Funciona en cPanel, Google Cloud, AWS o cualquier servidor con PHP 8 + MySQL. |
| `app/rastreo.html` | Interfaz original (la misma del prototipo). `python3 herramientas/construir_app.py` genera `servidor/index.html`. |
| `escritorio/` | Programa para Windows (.exe) y Mac (.dmg) con Electron. |
| `movil/` | App Android (.apk) y iPhone (proyecto Xcode) con Capacitor. |
| `ts/` | **Versión nueva en TypeScript** (Node.js + Next.js), en construcción por fases (ver `ts/PLAN.md`). La versión PHP no cambia. |
| `docs/API.md` | API que usan la web y las apps de Windows, Mac, Android e iPhone. |
| `.github/workflows/instaladores.yml` | Genera .exe, .dmg, .apk y el proyecto de iPhone en GitHub Actions. |
| `Dockerfile`, `docker/` | Imagen para Cloud Run, App Runner, ECS o un VPS con `docker compose`. |

## Instalar (cPanel, 10 minutos)
1. Suba el contenido de `servidor/` a la carpeta del dominio y extráigalo.
2. Cree una base de datos MySQL y su usuario en cPanel.
3. Abra `https://su-dominio/instalar.php` y siga las dos pantallas.

El manual completo (cPanel, Google Cloud, AWS, instaladores, correo, Telegram, reCAPTCHA) está en el documento
"Manual de instalación · Rastreo Carga Crítica".

## Cómo funciona la sincronización
- Cada equipo guarda una copia de los datos (IndexedDB) y una cola de cambios.
- Sin conexión, todo se registra en el equipo; al volver la señal se envían los cambios (`api/index.php?r=sync`),
  luego las fotos y los correos, y se descargan los cambios de los demás.
- El servidor aplica permisos por rol (administrador, operador, escolta) y evita duplicados al reintentar.

## Prueba local
```
php -S 127.0.0.1:8080 -t servidor herramientas/servidor_local.php
# abrir http://127.0.0.1:8080/instalar.php → "Base de datos interna"
```

## Licencias (superadministrador)
La carpeta `licencias/` es el **panel del dueño del sistema**, independiente del ingreso de administradores y operadores.
1. Súbala a su propio hosting (PHP 8, sin base de datos), por ejemplo `https://suempresa.com/licencias/`.
2. Abra esa URL: la primera vez crea su usuario y clave de superadministrador.
3. «Nuevo cliente» genera la clave de licencia. En el instalador del cliente escriba la URL `https://suempresa.com/licencias/api.php` y esa clave.
4. Desde el panel: registrar pagos (renueva 1, 3, 6 o 12 meses), suspender o reactivar, días de gracia, avisos y funciones habilitadas.
Cada instalación consulta cada 5 minutos; si vence o se suspende se bloquea. El administrador del cliente ve su plan, vencimiento e historial en «Mi membresía».

## Mantenimiento
- **Verificación del hosting:** el instalador revisa PHP 8.1+, extensiones (PDO, cURL, OpenSSL, mbstring, ZIP, GD), permisos y HTTPS antes de empezar.
- **Instalador bloqueado:** al terminar se crea `datos/.instalado` y `instalar.php` deja de funcionar.
- **Copias de seguridad:** una diaria automática en `datos/respaldos` (últimas 14). En Configuración → Copias de seguridad: crear, descargar y restaurar (pide la clave del administrador; antes de restaurar guarda una copia de lo actual). Las fotos no se incluyen.
- **Tarea programada (recomendada):** cPanel → Trabajos de cron → cada 15 minutos: `php /home/SU_USUARIO/public_html/cron.php` (reintenta correos y Telegram, respaldo diario y verifica la licencia).
- **Actualizaciones:** en su panel de licencias → «Actualizaciones para los clientes» suba el nuevo `rastreo-instalador.zip` con un número de versión mayor. Cada cliente verá «Versión X disponible» en Configuración → Actualizaciones y la instala con un botón (verifica la huella SHA-256 y hace respaldo antes). Nunca toca `config.local.php` ni la carpeta `datos`. Requiere la extensión ZIP.
- **Primeros pasos:** el administrador ve una lista guiada (logo, país, primer operador, escolta, ruta, destinatarios y Telegram) hasta completarla u ocultarla.
