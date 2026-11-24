package com.custodiapp.gps;

import android.Manifest;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.provider.Settings;
import androidx.core.content.ContextCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;

/** 1.6.96: GPS nativo propio. La app web lo arranca con la dirección, el equipo y la clave que da el servidor (r=gps_app). */
@CapacitorPlugin(name = "RccGps", permissions = {
    @Permission(alias = "location", strings = { Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION }),
    @Permission(alias = "notifications", strings = { "android.permission.POST_NOTIFICATIONS" }),
    @Permission(alias = "sms", strings = { Manifest.permission.SEND_SMS }),
    // 1.9.14: «Permitir todo el tiempo»: sin él, Android corta el GPS con la app en segundo plano
    @Permission(alias = "background", strings = { "android.permission.ACCESS_BACKGROUND_LOCATION" })
})
public class RccGpsPlugin extends Plugin {
    static SharedPreferences prefs(Context c) { return c.getSharedPreferences("rcc_gps", Context.MODE_PRIVATE); }

    /** 1.9.17: íconos blancos en la barra de estado y de navegación. La app pinta su encabezado azul oscuro detrás de ellas
     *  (Android 15+ dibuja de borde a borde) y con el tema claro del teléfono la hora y los íconos salían negros, sin contraste. */
    @Override public void load() { barrasClaras(); try { RccSecreto.migrar(getContext()); } catch (Exception e) { /* 1.9.68: nunca corta el arranque */ } }
    @Override protected void handleOnResume() { super.handleOnResume(); barrasClaras(); }
    private void barrasClaras() {
        try {
            // getContext() es la pantalla de la app; se usa como Activity básica (el método de Capacitor que la devuelve como AppCompatActivity exige esa librería en el complemento)
            Context cx = getContext();
            if (!(cx instanceof android.app.Activity)) return;
            final android.app.Activity act = (android.app.Activity) cx;
            act.runOnUiThread(() -> {
                try {
                    android.view.Window w = act.getWindow();
                    WindowInsetsControllerCompat c = WindowCompat.getInsetsController(w, w.getDecorView());
                    c.setAppearanceLightStatusBars(false);
                    c.setAppearanceLightNavigationBars(false);
                } catch (Exception ignored) {}
            });
        } catch (Exception ignored) {}
    }

    /** 1.9.22: guarda en la carpeta «Descargas» del teléfono los documentos que la app genera (PDF, Excel, CSV). En la vista web de
     *  Android un enlace de descarga de un blob no hace nada; la app web manda el archivo en base64 y aquí se escribe. */
    @PluginMethod
    public void guardarArchivo(PluginCall call) {
        String nombre = call.getString("nombre", "archivo");
        String mime = call.getString("mime", "application/octet-stream");
        String b64 = call.getString("base64", "");
        try {
            byte[] datos = android.util.Base64.decode(b64, android.util.Base64.DEFAULT);
            nombre = nombre.replaceAll("[\\\\/:*?\"<>|]", "_");
            String ruta;
            if (android.os.Build.VERSION.SDK_INT >= 29) {
                android.content.ContentValues v = new android.content.ContentValues();
                v.put(android.provider.MediaStore.MediaColumns.DISPLAY_NAME, nombre);
                v.put(android.provider.MediaStore.MediaColumns.MIME_TYPE, mime);
                v.put(android.provider.MediaStore.MediaColumns.RELATIVE_PATH, android.os.Environment.DIRECTORY_DOWNLOADS + "/Custodiapp");
                android.content.ContentResolver cr = getContext().getContentResolver();
                android.net.Uri uri = cr.insert(android.provider.MediaStore.Downloads.EXTERNAL_CONTENT_URI, v);
                if (uri == null) { call.reject("No se pudo crear el archivo"); return; }
                java.io.OutputStream os = cr.openOutputStream(uri);
                if (os == null) { call.reject("No se pudo escribir el archivo"); return; }
                os.write(datos); os.close();
                ruta = "Descargas/Custodiapp/" + nombre;
            } else {
                java.io.File dir = new java.io.File(getContext().getExternalFilesDir(android.os.Environment.DIRECTORY_DOWNLOADS), "Custodiapp");
                if (!dir.exists()) dir.mkdirs();
                java.io.File f = new java.io.File(dir, nombre);
                java.io.FileOutputStream fo = new java.io.FileOutputStream(f);
                fo.write(datos); fo.close();
                ruta = f.getAbsolutePath();
            }
            JSObject r = new JSObject(); r.put("ruta", ruta); call.resolve(r);
        } catch (Exception e) { call.reject("No se pudo guardar: " + e.getMessage()); }
    }

    @PluginMethod
    public void start(PluginCall call) {
        if (getPermissionState("location") != PermissionState.GRANTED) { requestPermissionForAliases(new String[] { "location", "notifications" }, call, "permisos"); return; }
        iniciar(call);
    }

    @PermissionCallback
    private void permisos(PluginCall call) {
        if (getPermissionState("location") == PermissionState.GRANTED) iniciar(call); else call.reject("Permiso de ubicación negado", "NOT_AUTHORIZED");
    }

    private void iniciar(PluginCall call) {
        String url = call.getString("url", ""), imei = call.getString("imei", ""), clave = call.getString("clave", "");
        if (url.isEmpty() || imei.isEmpty() || clave.isEmpty()) { call.reject("Faltan datos del equipo"); return; }
        Context c = getContext();
        RccSecreto.poner(prefs(c), "clave", clave); // 1.9.68 (GPS-01): cifrada con el Android Keystore
        prefs(c).edit().putString("url", url).putString("imei", imei)
            .putInt("seg", Math.max(30, Math.min(3600, call.getInt("segundos", 300)))).putBoolean("activo", true).putBoolean("clave_mala", false).apply();
        ContextCompat.startForegroundService(c, new Intent(c, RccGpsService.class));
        call.resolve();
    }

    /** 1.9.4: número de la sala (pasarela SMS), equipo y clave para firmar. Sin datos ni wifi, el servicio manda solo un SMS con la ubicación cada «minutos». */
    @PluginMethod
    public void smsConfig(PluginCall call) {
        String num = call.getString("numero", ""), eid = call.getString("eid", ""), sk = call.getString("sk", "");
        if (num.isEmpty() || eid.isEmpty() || sk.isEmpty()) { prefs(getContext()).edit().putString("sms_num", "").apply(); call.resolve(); return; }
        RccSecreto.poner(prefs(getContext()), "sms_sk", sk); // 1.9.68 (GPS-01)
        prefs(getContext()).edit().putString("sms_num", num).putString("sms_eid", eid).putInt("sms_min", Math.max(5, Math.min(240, call.getInt("minutos", 30)))).apply();
        if (getPermissionState("sms") != PermissionState.GRANTED) { requestPermissionForAlias("sms", call, "permisoSms"); return; }
        JSObject r = new JSObject(); r.put("sms", true); call.resolve(r);
    }

    @PermissionCallback
    private void permisoSms(PluginCall call) { JSObject r = new JSObject(); r.put("sms", getPermissionState("sms") == PermissionState.GRANTED); call.resolve(r); }

    /** 1.9.7: registra el teléfono para avisos push con el proyecto de Firebase de la empresa (datos que entrega el servidor). Devuelve el token. */
    @PluginMethod
    public void pushRegistrar(PluginCall call) {
        if (getPermissionState("notifications") != PermissionState.GRANTED && android.os.Build.VERSION.SDK_INT >= 33) { requestPermissionForAlias("notifications", call, "permisoPush"); return; }
        registrarFcm(call);
    }
    @PermissionCallback
    private void permisoPush(PluginCall call) { registrarFcm(call); }

    private void registrarFcm(PluginCall call) {
        String apiKey = call.getString("apiKey", ""), appId = call.getString("appId", ""), proyecto = call.getString("projectId", ""), remitente = call.getString("senderId", "");
        if (apiKey.isEmpty() || appId.isEmpty() || proyecto.isEmpty()) { call.reject("Firebase no está configurado en el servidor"); return; }
        try {
            Context c = getContext(); com.google.firebase.FirebaseApp app = null;
            for (com.google.firebase.FirebaseApp a : com.google.firebase.FirebaseApp.getApps(c)) if (com.google.firebase.FirebaseApp.DEFAULT_APP_NAME.equals(a.getName())) app = a;
            if (app != null && !proyecto.equals(app.getOptions().getProjectId())) { app.delete(); app = null; } // otro proyecto (cambió la empresa o el servidor)
            if (app == null) com.google.firebase.FirebaseApp.initializeApp(c, new com.google.firebase.FirebaseOptions.Builder().setApiKey(apiKey).setApplicationId(appId).setProjectId(proyecto).setGcmSenderId(remitente).build());
            RccFcmService.canal(c);
            com.google.firebase.messaging.FirebaseMessaging.getInstance().getToken().addOnCompleteListener(t -> {
                if (!t.isSuccessful() || t.getResult() == null) { call.reject("No se pudo registrar el teléfono en Firebase: " + (t.getException() != null ? t.getException().getMessage() : "sin respuesta")); return; }
                JSObject r = new JSObject(); r.put("token", t.getResult()); r.put("permiso", getPermissionState("notifications") == PermissionState.GRANTED); call.resolve(r);
            });
        } catch (Exception e) { call.reject("Firebase: " + e.getMessage()); }
    }

    /** 1.9.7: pide de una vez, al iniciar la app, ubicación, notificaciones y SMS. Devuelve cómo quedó cada permiso. */
    @PluginMethod
    public void pedirPermisos(PluginCall call) {
        java.util.List<String> faltan = new java.util.ArrayList<>();
        if (getPermissionState("location") != PermissionState.GRANTED) faltan.add("location");
        if (android.os.Build.VERSION.SDK_INT >= 33 && getPermissionState("notifications") != PermissionState.GRANTED) faltan.add("notifications");
        if (getPermissionState("sms") != PermissionState.GRANTED) faltan.add("sms");
        if (faltan.isEmpty()) { call.resolve(estadoPermisosObj()); return; }
        requestPermissionForAliases(faltan.toArray(new String[0]), call, "permisosListo");
    }
    @PermissionCallback
    private void permisosListo(PluginCall call) { call.resolve(estadoPermisosObj()); }

    @PluginMethod
    public void estadoPermisos(PluginCall call) { call.resolve(estadoPermisosObj()); }

    /** 1.9.14: pide la ubicación «Permitir todo el tiempo». Android 11+ no la muestra en una ventana: abre la pantalla de permisos de
     *  ubicación de la app, donde el custodio elige «Permitir todo el tiempo». Primero tiene que estar concedida la ubicación normal. */
    @PluginMethod
    public void pedirSegundoPlano(PluginCall call) {
        if (android.os.Build.VERSION.SDK_INT < 29) { call.resolve(estadoPermisosObj()); return; }
        if (getPermissionState("location") != PermissionState.GRANTED) { requestPermissionForAlias("location", call, "segundoPlanoUbic"); return; }
        if (getPermissionState("background") == PermissionState.GRANTED) { call.resolve(estadoPermisosObj()); return; }
        requestPermissionForAlias("background", call, "permisosListo");
    }
    @PermissionCallback
    private void segundoPlanoUbic(PluginCall call) {
        if (getPermissionState("location") != PermissionState.GRANTED) { call.resolve(estadoPermisosObj()); return; }
        requestPermissionForAlias("background", call, "permisosListo");
    }

    private JSObject estadoPermisosObj() {
        Context c = getContext(); JSObject r = new JSObject();
        r.put("ubicacion", getPermissionState("location") == PermissionState.GRANTED);
        r.put("siempre", android.os.Build.VERSION.SDK_INT < 29 || ContextCompat.checkSelfPermission(c, "android.permission.ACCESS_BACKGROUND_LOCATION") == android.content.pm.PackageManager.PERMISSION_GRANTED);
        r.put("notificaciones", android.os.Build.VERSION.SDK_INT < 33 || getPermissionState("notifications") == PermissionState.GRANTED);
        r.put("sms", getPermissionState("sms") == PermissionState.GRANTED);
        boolean bat = true; try { android.os.PowerManager pm = (android.os.PowerManager) c.getSystemService(Context.POWER_SERVICE); bat = pm.isIgnoringBatteryOptimizations(c.getPackageName()); } catch (Exception ignored) {}
        r.put("bateria", bat); r.put("android", android.os.Build.VERSION.SDK_INT);
        return r;
    }

    /** Abre la pantalla de la app en Ajustes (permisos, «Permitir ajustes restringidos» para SMS, ubicación «Permitir siempre»). */
    @PluginMethod
    public void ajustesApp(PluginCall call) {
        try {
            Intent i = new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, android.net.Uri.parse("package:" + getContext().getPackageName()));
            i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK); getContext().startActivity(i);
        } catch (Exception ignored) {}
        call.resolve();
    }

    /** Pide quitar la optimización de batería solo para esta app (diálogo del sistema). */
    @PluginMethod
    public void sinOptimizar(PluginCall call) {
        try {
            Intent i = new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, android.net.Uri.parse("package:" + getContext().getPackageName()));
            i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK); getContext().startActivity(i);
        } catch (Exception e) { bateria(call); return; }
        call.resolve();
    }

    @PluginMethod
    public void stop(PluginCall call) {
        Context c = getContext();
        prefs(c).edit().putBoolean("activo", false).apply();
        c.stopService(new Intent(c, RccGpsService.class));
        call.resolve();
    }

    @PluginMethod
    public void estado(PluginCall call) {
        SharedPreferences p = prefs(getContext());
        JSObject r = new JSObject();
        r.put("activo", p.getBoolean("activo", false));
        r.put("claveMala", p.getBoolean("clave_mala", false));
        r.put("pendientes", RccGpsService.pendientes(getContext()));
        r.put("ultimo", p.getLong("ultimo_ok", 0));
        r.put("ultimoSms", p.getLong("sms_ultimo", 0));
        r.put("sms", !p.getString("sms_num", "").isEmpty() && getPermissionState("sms") == PermissionState.GRANTED);
        r.put("segundos", RccGpsService.intervalo(getContext())); r.put("smsMin", RccGpsService.smsMin(getContext())); // 1.9.10: lo que configuró el panel
        call.resolve(r);
    }

    /** Abre la lista de optimización de batería para que el teléfono no detenga el GPS (Xiaomi, Huawei, Samsung…). */
    @PluginMethod
    public void bateria(PluginCall call) {
        try {
            Intent i = new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS);
            i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            getContext().startActivity(i);
        } catch (Exception e) { /* algunos teléfonos no tienen esta pantalla */ }
        call.resolve();
    }
}
