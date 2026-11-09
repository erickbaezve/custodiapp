# Traducciones (español · English · Português)

El sistema se escribe en español y se traduce al mostrarlo. **Cada texto nuevo debe tener su traducción.**

1. Agregue una fila `["español", "English", "Português"]` a `herramientas/i18n_auto.json`
   (textos con números o nombres variables: una regla en `REGLAS` de `herramientas/i18n_extra.py`,
   usando `%` = texto, `#` = número, `{1}` = grupo traducido, `$1` = grupo tal cual).
2. `python3 herramientas/gen_i18n.py` genera `servidor/rcc-i18n.js` y `licencias/rcc-i18n.js`.
3. `python3 herramientas/verificar_i18n.py` debe decir **i18n OK** (lista lo que falte). `construir_app.py` lo ejecuta solo y avisa.
4. Nombres propios, ciudades o datos que escribe el usuario NO se traducen; si el verificador los marca, añádalos a `herramientas/i18n_ignorar.txt`.
