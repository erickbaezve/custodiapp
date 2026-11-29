# Llave de firma de Custodiapp Ruta

- `custodiapp.keystore` firma todas las versiones de la app desde la 1.5.x (huella SHA-256 `DC:A0:D0:D4:BA:6E:01:DF:02:C6:83:E1:BC:6A:56:7E:EE:A7:A4:43:FE:A9:71:5A:79:28:BA:3C:8F:29:08:3E`, válida hasta 2056).
- No se sube al repositorio (`.gitignore`: `*.keystore`). El dueño guarda una copia segura.
- Si se trabaja en otro equipo o entorno, copie el archivo aquí (`nativo/android/firma/custodiapp.keystore`) antes de compilar.
- Si se pierde, las versiones nuevas no se instalan encima de las anteriores (hay que desinstalar) y las passkeys creadas en la app dejan de servir.
