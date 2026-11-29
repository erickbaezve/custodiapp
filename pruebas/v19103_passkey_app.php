<?php
/* 1.9.103 (app 1.5.23): passkeys dentro de la app Android. El servidor publica /.well-known/assetlinks.json con el paquete y la huella
   de la app, y acepta firmas con origen «android:apk-key-hash:…» de esa huella (no de otra).
   Uso: php pruebas/v19103_passkey_app.php <srv> */
chdir($argv[1]); $_SERVER['HTTP_HOST'] = 'empresa.ejemplo.com'; $_SERVER['HTTPS'] = 'on';
require 'lib/auth.php'; require_once 'lib/seguridad.php'; require_once 'lib/app_firma.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$b64u = fn($b) => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
$A = app_assetlinks();
$T('assetlinks: paquete de la app y permiso para usar las credenciales', ($A[0]['target']['package_name'] ?? '') === 'com.custodiapp.campo' && in_array('delegate_permission/common.get_login_creds', $A[0]['relation'], true));
$T('assetlinks: huella SHA-256 con formato AA:BB:…', (bool) preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $A[0]['target']['sha256_cert_fingerprints'][0] ?? ''));
$o = app_origenes()[0];
$T('origen de la app: android:apk-key-hash + base64url de la huella', $o === 'android:apk-key-hash:' . $b64u(hex2bin(str_replace(':', '', RCC_APP_HUELLAS[0]))));
$T('el origen de la app es válido', wa_origen_ok($o));
$T('el de otra app no', !wa_origen_ok('android:apk-key-hash:' . $b64u(random_bytes(32))));
$T('el de otro sitio web no', !wa_origen_ok('https://otro.ejemplo.com'));
$T('el del propio sitio sí', wa_origen_ok('https://empresa.ejemplo.com'));
// firma completa como la hace Android (Credential Manager): ES256 con el origen de la app
$k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']); $pem = openssl_pkey_get_details($k)['key'];
$uid = 'pk' . getmypid(); $L = [['id' => 'cred1', 'pem' => $pem, 'cnt' => 0]];
$firmar = function ($origen) use ($uid, $k, $b64u) {
    $ch = wa_desafio($uid, 'ing'); $cdj = json_encode(['type' => 'webauthn.get', 'challenge' => $ch, 'origin' => $origen], JSON_UNESCAPED_SLASHES);
    $ad = hash('sha256', 'empresa.ejemplo.com', true) . chr(0x05) . pack('N', 0); openssl_sign($ad . hash('sha256', $cdj, true), $sig, $k, OPENSSL_ALGO_SHA256);
    return ['id' => 'cred1', 'clientDataJSON' => $b64u($cdj), 'authenticatorData' => $b64u($ad), 'signature' => $b64u($sig)];
};
$err = ''; try { wa_verificar($uid, $firmar($o), $L, true); } catch (Throwable $e) { $err = $e->getMessage(); }
$T('una passkey firmada desde la app se verifica (con huella/PIN)' . ($err ? ' — ' . $err : ''), $err === '');
$err = ''; try { wa_verificar($uid, $firmar('android:apk-key-hash:' . $b64u(random_bytes(32))), $L, true); } catch (Throwable $e) { $err = $e->getMessage(); }
$T('firmada desde otra app se rechaza', $err !== '');
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
