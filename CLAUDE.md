# Custodiapp – reglas del proyecto

- El sistema es multi idioma: español (base), English y Português. **Todo texto nuevo o modificado debe tener traducción en los 3 idiomas** (interfaz, mensajes del servidor, página pública de seguimiento, panel de licencias, instalador, correos).
- Cómo: ver `herramientas/LEEME_i18n.md`. Después de cada cambio: `python3 herramientas/gen_i18n.py`, `python3 herramientas/construir_app.py` y `python3 herramientas/verificar_i18n.py` debe decir «i18n OK».
- Flujo de entrega: copiar `app/rastreo.html` a `/home/claude/rastreo.html`, correr el barrido (0 problemas), subir `servidor/sw.js` (VER), agregar fila al `docs/MANUAL.md`, empaquetar y enviar el zip.
- No tocar `datos/` ni `config.local.php`. No mostrar credenciales en el chat.
- **Nombres**: los administradores de cada empresa se llaman **coordinador/coordinadores** en todo texto visible (rol interno `admin`). El único «superadministrador» es el dueño en el panel de licencias.
- **Pruebas obligatorias antes de empaquetar**: `python3 herramientas/pruebas_todas.py` (servidores limpios, todas las pruebas de `pruebas/`). `empaquetar.py` se niega si no pasaron en la versión actual o si `app.js` no está minificado: instale `terser`, `clean-css` y `acorn` con npm y use `NODE_PATH` al correr `construir_app.py`.
- Toda función nueva lleva su prueba en `pruebas/` y se agrega a la lista de `herramientas/pruebas_todas.py`.
- **Guía para la otra IA** (Custodiapp 2 en TypeScript): `docs/GUIA-CUSTODIAPP-2-TYPESCRIPT.md`. Actualícela (sección 5.2 y lecciones) cada vez que se agregue o cambie una función.

## Bitácora y versiones (obligatorio)
- **Antes de cualquier cambio lea `docs/BITACORA.md`**: ahí está lo hecho, los problemas encontrados y lo pendiente.
- **Todo cambio se registra en `docs/BITACORA.md`** (qué, archivos, problemas, pendientes) en la misma tanda de trabajo.
- **Cada entrega lleva versión nueva**: `servidor/lib/version.php` (RCC_VERSION), `servidor/sw.js` (VER), fila en `docs/MANUAL.md` §23 y entrada en la bitácora.
- Empaquetar con `python3 herramientas/empaquetar.py` (deja `../entregas/Custodiapp-vX.Y.Z.zip`; se niega si falta algún paso) y mostrar cada versión al dueño.
