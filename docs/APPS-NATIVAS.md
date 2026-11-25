# Apps nativas de Custodiapp (Android y iPhone) — Capacitor 8

La app web ya se instala desde el navegador en Android, iPhone, Windows y Mac. Las apps nativas solo hacen falta para publicar en Google Play o App Store.

## Requisitos
- Node.js 22 o superior.
- Android: Android Studio reciente (SDK 36). iPhone: un Mac con Xcode 16 o superior.
- El servidor con **https** (la app ya no acepta conexiones sin cifrar).

## Compilar
1. En `movil/`: `npm ci`
2. `node preparar.js` (escribe la dirección de su servidor en la app).
3. Primera vez: `npx cap add android` y/o `npx cap add ios`.
4. Íconos: panel de licencias → Marca → «Descargar íconos para apps nativas»; copie `android/res/` en `movil/android/app/src/main/res/` y el `AppIcon.appiconset` en `movil/ios/App/App/Assets.xcassets/`.
5. `node configurar-nativo.js` (agrega los permisos de ubicación para el GPS del teléfono; también lo hacen `npm run android` y `npm run ios`).
6. `npx cap sync` y abra el proyecto: `npx cap open android` / `npx cap open ios`.
7. Firme y compile la versión de publicación (Android: «Generate Signed Bundle»; iOS: «Archive»). Guarde la llave de firma de Android en un lugar seguro: sin ella no se pueden publicar actualizaciones.

## Publicar
- Google Play: cuenta de desarrollador, política de privacidad (use la página «Términos y privacidad» del sistema) y declaración de ubicación en segundo plano si se usa el GPS del teléfono.
- App Store: cuenta de Apple Developer, descripción del uso de la ubicación y la misma política de privacidad.

## GPS del teléfono (1.6.86)
- El custodio o chofer inicia sesión en la app y, si tiene un servicio en curso, la app registra el teléfono como equipo GPS (aparece en Mapa de GPS como «Teléfono · nombre»), pide permiso de ubicación y comparte su posición cada ~20 s o 40 m, también con la pantalla apagada (Android muestra una notificación fija «servicio en curso»).
- Al entregar el último servicio deja de compartir. Sin señal guarda hasta 500 puntos y los envía al volver.
- Requiere la función GPS en el plan del cliente.
- **Android:** pida «Permitir siempre» o «Mientras se usa la app»; la notificación fija mantiene el rastreo activo. Desactive la optimización de batería para Custodiapp en teléfonos Xiaomi/Huawei/Samsung si se corta.
- **iPhone:** pida «Permitir siempre». Si el usuario cierra la app a la fuerza, iOS detiene el rastreo hasta que la abra de nuevo.
- **Tiendas:** en Google Play declare el uso de ubicación en primer plano (servicio en curso) con un video corto; en App Store explique en la revisión que la ubicación se comparte solo durante servicios de custodia.

## App instalada desde el navegador (sin compilar) · 1.6.87
- También comparte el GPS del custodio o chofer: se identifica al iniciar sesión y, con un servicio en curso, pide permiso de ubicación y envía su posición **mientras la app está abierta** (botón «Mantener pantalla encendida»). Los navegadores no permiten GPS con la app cerrada o la pantalla apagada: para eso use la app compilada.

## Ubicación por SMS sin internet · 1.6.87
- Integraciones → «Ubicación por SMS»: escriba el número que recibe y copie la dirección secreta.
- Opción 1: un Android en la oficina con la SIM de ese número y una app pasarela (por ejemplo «SMS Gateway for Android», de código abierto) que reenvíe los SMS recibidos (webhook) a esa dirección.
- Opción 2: un número virtual de un proveedor con SMS entrantes (Twilio u otro): pegue la dirección en «mensaje entrante».
- El custodio o chofer ve «📩 Enviar ubicación por SMS» cuando lleva 5 min sin poder enviar; el SMS se abre ya escrito y solo pulsa enviar (Android y iPhone no permiten enviarlo sin tocar). Cada SMS va firmado y no se puede repetir.

## Servicio GPS nativo propio · 1.6.96
Complemento propio en `movil/plugins/rcc-gps` (sin licencias de terceros), instalado con `npm ci`:
- **Android** (`RccGpsService`, Java): servicio en primer plano con notificación fija que toma la ubicación (Google Play Services, cada ~30 s o 30 m) y la **envía directo al servidor**. Sigue aunque el custodio cierre la app deslizándola (`stopWithTask=false`), se reabre si Android lo cierra por memoria (`START_STICKY`) y vuelve a arrancar al **reiniciar el teléfono** (`RccGpsBoot`). Sin señal guarda hasta 500 puntos. Botón «Evitar que el teléfono lo detenga» abre la lista de optimización de batería (necesario en Xiaomi, Huawei, Samsung).
- **iPhone** (`RccGpsPlugin.swift`): ubicación en segundo plano y «cambios significativos»: sigue con la app en segundo plano o la pantalla apagada y iOS la reabre sola tras un reinicio o un cambio de ~500 m si se cerró a la fuerza. Pide «Permitir siempre».
- La app web lo usa sola cuando existe (`Capacitor.Plugins.RccGps`); si no, usa el plugin comunitario o el GPS del navegador.
- Se identifica al iniciar sesión (`r=gps_app`); si la clave cambia, la app la renueva y reinicia el servicio.
- **Importante:** este código no se pudo compilar en este equipo (no hay Android Studio ni Xcode completo). Al compilar por primera vez revise los errores que marque Android Studio/Xcode y pruebe en teléfonos reales: cerrar la app, apagar la pantalla, reiniciar el teléfono y quedarse sin señal.
- Android 14+: tras reiniciar el teléfono, Android puede impedir reanudar el GPS en segundo plano sin el permiso de ubicación «Permitir todo el tiempo»; en ese caso se reanuda al abrir la app.

## Frecuencia del GPS y del SMS desde el panel · 1.9.10
- **Mapa de GPS** → toque el teléfono del custodio o chofer → «Frecuencia del teléfono»: cada cuánto envía el GPS (1 a 60 min, 5 por defecto) y cada cuánto sale el SMS sin señal (10 a 240 min, 30 por defecto). Lo pueden cambiar el coordinador y el operador. «Aplicar a todos los teléfonos» lo fija también para los teléfonos nuevos.
- El teléfono recibe la frecuencia en la respuesta de cada envío (cabecera `X-RCC-Cfg: seg=300;sms=30`) y al registrarse (`r=gps_app`, `r=gps_sms_clave`). No hace falta reinstalar ni volver a entrar.
- **Android:** sin distancia mínima (antes 30 m: con el vehículo detenido no llegaba ninguna posición y por eso dejaban de salir el GPS y el SMS). Un latido cada minuto pide la ubicación si pasó el intervalo, reintenta lo pendiente y manda el SMS sin datos ni wifi. Una alarma permitida en reposo (`setAndAllowWhileIdle`) despierta el servicio en el reposo profundo (Doze). Para que funcione con la pantalla apagada mucho tiempo, la app debe estar **sin restricciones de batería** (botón «Evitar que el teléfono lo detenga»); en Xiaomi, Huawei, Oppo y Samsung además «Inicio automático» y «Sin restricciones» en los ajustes de batería del fabricante.
- **iPhone:** sin filtro de distancia; toma la frecuencia del panel. Necesita la ubicación **«Siempre»** y «Ubicación exacta» (con «Mientras se usa», iOS corta el GPS al salir de la app: la app ahora lo avisa). **iPhone no permite que una app envíe SMS sola**: sin señal el custodio debe tocar «Enviar ubicación por SMS».
- Requiere compilar e instalar el APK / la app de iPhone 1.9.10.

## Ventana de permisos del GPS en segundo plano · 1.9.14
- Al abrir la app, si falta algo, el custodio o chofer ve «Active el GPS en segundo plano» con un botón por paso. Android: ubicación, «Permitir todo el tiempo» (`pedirSegundoPlano`, abre la pantalla de permisos de ubicación en Android 11+) y batería sin restricciones (`sinOptimizar`). iPhone: «Siempre» (`pedirSiempre`; si iOS ya preguntó, abre Ajustes) y «Ubicación exacta».
- Obligatoria mientras tenga un servicio en curso; sin servicio, «Más tarde». Al quedar todo listo avisa una vez.
- Con un APK anterior a 1.9.14 los botones abren Ajustes.
- **Compilación en GitHub (Actions → Instaladores):** desde 1.9.14 corre `configurar-nativo.js` en Android e iPhone. En iPhone agrega `NSLocationAlwaysAndWhenInUseUsageDescription` y `UIBackgroundModes: location`; sin ellos iOS corta el GPS al salir de la app (las compilaciones anteriores no los traían).

## Ícono de las apps · 1.9.16
- Un solo archivo: `marca/icono.png` (1024 × 1024, logo centrado, ideal transparente) y opcional `marca/icono-fondo.txt` con el color de fondo.
- `herramientas/iconos_apps.py` genera Android (cuadrado, redondo y adaptable dentro de la zona segura de 66 dp, con `ic_launcher_background` del color elegido), iPhone (1024 × 1024 sin transparencia) y `escritorio/build/icon.png` (Windows y Mac). La compilación en GitHub lo corre en las 4 apps.

## Barra de estado · 1.9.17
- `configurar-nativo.js` deja la hora, la batería y las notificaciones en blanco sobre el encabezado oscuro: en Android con `windowLightStatusBar=false`, y el complemento lo refuerza al abrir y al volver; en iPhone con `UIStatusBarStyleLightContent` y `UIViewControllerBasedStatusBarAppearance=false`.


## Validar la protección de credenciales en el teléfono (1.9.68 a 1.9.71, auditoría GPS-01)

Hágalo antes de publicar las apps. Desde aquí solo se probó la clase Java en la JVM, contra Android 14 real (`pruebas/v1968_android_jvm.sh`).

**Android (Android Studio, teléfono con Android 8 o superior):**
1. Instale la versión **anterior** de la app, inicie un servicio para que el GPS reciba su clave y deje que envíe una posición.
2. Instale encima la versión nueva (`npm run android`, y en Android Studio: Build → Generate Signed Bundle/APK).
3. Abra la app y confirme que la clave vieja desapareció y quedó la cifrada:
   ```
   adb shell run-as com.custodiapp.app cat shared_prefs/rcc_gps.xml
   ```
   Debe aparecer `clave_enc` y no `clave`. Ajuste el paquete si el suyo es otro.
4. Reinicie el teléfono y, sin abrir la app, compruebe en el mapa de la sala que siguen llegando posiciones.
5. Revise el registro mientras envía: no debe aparecer la clave.
   ```
   adb logcat | grep -i -E "clave|rcc_gps"
   ```

**iPhone (Xcode en una Mac, iPhone con iOS 15 o superior):**
1. Instale la versión anterior, inicie un servicio y deje que envíe.
2. Instale encima la nueva (`npm run ios`, y en Xcode: Product → Archive).
3. Compruebe que siguen llegando posiciones con la app en segundo plano y después de reiniciar y desbloquear el iPhone.
4. Revise la consola de Xcode: no debe aparecer la clave.
5. La clave queda en el Keychain con «después del primer desbloqueo, solo este dispositivo»: no viaja en las copias de iCloud.

**Si el almacén seguro falla** (algunos teléfonos con errores del fabricante), la app guarda la clave como antes para no cortar el rastreo. Es el riesgo aceptado, documentado en `RccSecreto.java`.

## Compilación de Android comprobada (1.9.72)

Se compiló el APK de verdad en un entorno Linux: Capacitor 8.6, JDK 21, Android SDK 36 y build-tools 36.0.0. Los pasos son los de «Compilar», más `./gradlew assembleDebug assembleRelease` dentro de `android/`. El detalle está en `docs/auditoria/evidencias/1.9.72_apk_android.txt`.

**Qué se comprobó:**
- Compila sin errores.
- El APK trae el plugin GPS (`RccGpsPlugin`, `RccGpsService`, `RccGpsBoot`), el aviso push (`RccFcmService`) y la protección de credenciales (`RccSecreto`).
- Destino Android 16 (SDK 36).
- Permisos de ubicación en segundo plano, notificaciones y SMS.

**Qué NO se comprobó (sin emulador: no hay KVM):** abrir la app en un teléfono, la migración de la clave del GPS y el envío de posiciones. Para eso use el APK de depuración y los pasos de «Validar la protección de credenciales en el teléfono».

**Antes de publicar en Google Play:**
- **Versión de la app.** Ponga `versionCode` y `versionName` en `android/app/build.gradle`; hoy salen 1 y «1.0».
- **Firma.** Firme el `app-release` con su llave (Android Studio → Generate Signed Bundle).

**iPhone:** necesita una Mac con Xcode; no se pudo compilar aquí.
