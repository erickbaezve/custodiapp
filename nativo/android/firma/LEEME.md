# Llave de firma de Custodiapp Ruta

- **Llave actual (desde el 30-nov-2026, app 1.5.39):** `custodiapp.keystore` nueva, PKCS12, RSA 4096, alias `androiddebugkey`, misma contraseña que `build.gradle.kts`;
  huella SHA-256 `2B:3E:F1:84:FF:D0:C4:0F:AE:FE:BF:81:A5:DD:CA:5A:A8:A4:8C:F7:DC:CB:90:E2:C7:DE:FC:3E:A7:FA:F0:EF`, válida hasta 2057.
  Se creó porque la llave anterior no estaba a mano; el dueño tiene la copia.
- Llave anterior (1.5.x hasta 1.5.39 de prueba): huella `DC:A0:D0:D4:BA:6E:01:DF:02:C6:83:E1:BC:6A:56:7E:EE:A7:A4:43:FE:A9:71:5A:79:28:BA:3C:8F:29:08:3E`, válida hasta 2056.
  Las apps firmadas con ella no se actualizan con la nueva: hay que desinstalar y volver a instalar.
- Passkeys en la app: el servidor solo acepta las huellas de `servidor/lib/app_firma.php` (hoy solo DC:A0…) más `android_huellas` de
  `config.local.php`. Con la llave nueva hay que poner en el servidor: `'android_huellas' => '2B:3E:…:F0:EF'` (huella completa).
- No se sube al repositorio (`.gitignore`: `*.keystore`). El dueño guarda una copia segura.
- Si se trabaja en otro equipo o entorno, copie el archivo aquí (`nativo/android/firma/custodiapp.keystore`) antes de compilar.
- Si se pierde, las versiones nuevas no se instalan encima de las anteriores (hay que desinstalar) y las passkeys creadas en la app dejan de servir.
