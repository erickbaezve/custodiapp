# Informe 1.9.72 — Cierre de BAK-05, INF-05 y GPS-09

## 1. Corregido y verificado

| Punto | Qué se hizo | Prueba |
|---|---|---|
| **BAK-05** restauración de ajustes y Telegram | Restaurar repone ajustes, chats de Telegram y la app de códigos de cada usuario (que antes ni se respaldaba). No vuelve atrás el estado propio del servidor (anclas de auditoría, bot, migraciones, licencia, respaldos). Todo en una transacción | `v1972_restaurar_completo` 13/13 en SQLite y en MariaDB; con 1.9.71, 3/13 |
| **INF-05** rotación de claves ante fallos parciales | Diario, sistema en mantenimiento (503) durante la rotación, un solo punto de confirmación y la orden `recuperar`. También vuelve a cifrar los secretos de adentro de los respaldos (hallazgo nuevo) | `v1972_rotacion_fallos` 20/20, cortando el proceso de verdad en 3 puntos y con la clave por variable |
| **GPS-09** paradas con posiciones antiguas | Marca por servicio, nada anterior al inicio de la ruta, salida después de la llegada, escritura sobre el servicio releído y protegida frente a apps con datos viejos | `v1972_paradas` 15/15 en SQLite y en MariaDB, con 13 procesos simultáneos; con 1.9.71, 1/11 |
| **Documentación y SHA256SUMS** | Bitácora, manual, CHANGELOG, `RESPALDOS.md`, guía TS, hallazgos, resultados y `SHA256SUMS.txt` del paquete | — |
| **Pedidos durante la tanda** | Correo con iconos en una columna; mapa solo con ubicación adjunta; el GPS ya no se adjunta solo; «Editar reporte» y «quitar foto» funcionan | `v1972_correo_equipo` 7/7, `v1972_reporte_ui` 9/9 (con 1.9.71, 4/9) |

Suite completa: **2877/2877**, con las pasadas de MariaDB y S3 reales.

## 2. Hecho en parte

**Compilar y probar Android:**
- **Compilado aquí:** APK de depuración y de publicación sin firmar, con Android SDK 36.
- **No probado en un teléfono:** no hay emulador (sin KVM). Se entrega el APK de depuración para instalarlo y seguir `APPS-NATIVAS.md`.

## 3. Necesita al dueño (sin acceso desde aquí)

- **iOS:** necesita una Mac con Xcode.
- **Actualización en el VPS de staging:** no hay acceso al VPS. Siga `ACTUALIZACION_Y_ROLLBACK_1.9.71.md` (vale para 1.9.72: no hay migraciones nuevas de tablas) y corra `verificar_vps.sh`.
- **S3 con el bucket de producción:** necesita las credenciales reales. La firma AWS no se puede inyectar desde el proxy. En Integraciones → Respaldos cree un respaldo y compruebe «copia externa completada y verificada».
- **Autorizar el despliegue gradual:** es una decisión del dueño, no de quien desarrolla. El plan por etapas está en §4.

## 4. Plan de despliegue gradual (para aprobar)

1. **Staging:** 1.9.72 en el VPS de staging, `verificar_vps.sh` sin fallas y las pruebas a mano del plan de actualización.
2. **Una empresa piloto, 48 horas:**
   - Revisar el Centro de seguridad sin errores nuevos.
   - Comprobar que se pueden editar reportes y que llegan los GPS.
   - Hacer un respaldo con copia externa verificada.
3. **El resto de las empresas:** con el criterio de éxito y de reversión del plan de actualización (1.9.72 no cambia tablas, así que volver a 1.9.71 es reponer el código; esa vuelta atrás no se ensayó con 1.9.72, se ensayó 1.9.71 → 1.9.69).
4. **App Android:** primero en prueba interna de Google Play con 2 o 3 teléfonos, y después en producción.
