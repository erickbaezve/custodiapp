<?php
/* 1.9.103: passkeys dentro de la app Android (Custodiapp Ruta).
 * Android firma la passkey con el origen «android:apk-key-hash:<sha256 del certificado de la app>» y solo deja usarla si el dominio
 * publica /.well-known/assetlinks.json con el paquete y esa huella. Aquí está la huella del certificado con que se firma la app;
 * si una empresa firma su propia app, agrega la suya en config.local.php: 'android_huellas' => 'AA:BB:…, CC:DD:…'. */
const RCC_APP_PAQUETE = 'com.custodiapp.campo';
const RCC_APP_HUELLAS = ['DC:A0:D0:D4:BA:6E:01:DF:02:C6:83:E1:BC:6A:56:7E:EE:A7:A4:43:FE:A9:71:5A:79:28:BA:3C:8F:29:08:3E'];

/** Huellas SHA-256 aceptadas (formato «AA:BB:…», en mayúsculas, sin repetir). */
function app_huellas() {
    $L = RCC_APP_HUELLAS;
    foreach (preg_split('/[\s,;]+/', (string) cfg('android_huellas', '')) as $h) { $h = strtoupper(trim($h)); if (preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $h)) $L[] = $h; }
    return array_values(array_unique(array_map('strtoupper', $L)));
}
/** Orígenes WebAuthn de la app: «android:apk-key-hash:» + base64url del SHA-256 del certificado. */
function app_origenes() { return array_map(fn($h) => 'android:apk-key-hash:' . rtrim(strtr(base64_encode(hex2bin(str_replace(':', '', $h))), '+/', '-_'), '='), app_huellas()); }
/** Contenido de /.well-known/assetlinks.json: la app puede usar las passkeys de este dominio. */
function app_assetlinks() {
    return [['relation' => ['delegate_permission/common.handle_all_urls', 'delegate_permission/common.get_login_creds'],
        'target' => ['namespace' => 'android_app', 'package_name' => RCC_APP_PAQUETE, 'sha256_cert_fingerprints' => app_huellas()]]];
}
