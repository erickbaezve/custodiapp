# Ícono de las apps (Windows, Mac, Android e iPhone)

Ponga aquí **un solo archivo**: `icono.png`.

- PNG cuadrado, ideal **1024 × 1024** (mínimo 512 × 512).
- Solo el logo, centrado. Mejor con **fondo transparente**: el sistema le pone el color de fondo.
- Color de fondo (opcional): escriba el color en `icono-fondo.txt`, por ejemplo `#16202b`. Si no existe, se usa el color de las esquinas del logo (si es opaco) o `#16202b`.

Al compilar las apps en GitHub (Actions → Instaladores) se generan solos:
- **Android:** ícono cuadrado, redondo y adaptable (Android 8+), con el logo dentro de la zona segura para que ningún teléfono lo recorte.
- **iPhone:** 1024 × 1024 sin transparencia, como exige Apple.
- **Windows y Mac:** `escritorio/build/icon.png` (el compilador genera `.ico` y `.icns`).

Para generarlos en su Mac: `pip3 install pillow` y luego
`python3 herramientas/iconos_apps.py movil --escritorio escritorio/build/icon.png`
(Android e iPhone necesitan antes `npx cap add android` / `npx cap add ios` dentro de `movil`).

**Cómo subirlo desde el celular:** en GitHub abra el repositorio → «Add file» → «Upload files» → elija el PNG y escriba el nombre `marca/icono.png` → «Commit changes».
Si no hay `icono.png`, se usa `servidor/icons/icon-1024.png` (el ícono genérico).
