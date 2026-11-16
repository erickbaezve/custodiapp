<?php
/* 1.8.1: prueba del cifrado Web Push (RFC 8291) y de la firma VAPID (RFC 8292) de lib/push.php.
   Simula el navegador: crea sus claves, descifra lo que cifra el servidor y verifica la firma con la clave pública.
   Uso: php pruebas/v181_push_cripto.php <carpeta del servidor de pruebas>/srv */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/push.php'; push_esquema();
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
// «navegador»: par de claves P-256 y secreto de 16 bytes
$ua = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]); $uaPub = push_raw_pub($ua); $auth = random_bytes(16);
$txt = json_encode(['t' => 'Prueba ñandú ✓', 'b' => 'Mensaje para el custodio']);
$c = push_cifrar($txt, b64u($uaPub), b64u($auth));
$salt = substr($c, 0, 16); $rs = unpack('N', substr($c, 16, 4))[1]; $idl = ord($c[20]); $asPub = substr($c, 21, $idl); $ct = substr($c, 21 + $idl);
$T('encabezado aes128gcm (rs 4096, clave de 65 bytes)', $rs === 4096 && $idl === 65 && $asPub[0] === "\x04");
$sec = openssl_pkey_derive(openssl_pkey_get_public(push_pem_pub($asPub)), $ua);
$ikm = hash_hkdf('sha256', $sec, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
$cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt); $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
$pt = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
$T('el «navegador» descifra el mensaje', $pt !== false && rtrim($pt, "\x00") === $txt . "\x02");
$c2 = push_cifrar($txt, b64u($uaPub), b64u($auth)); $T('cada envío usa sal y clave efímera nuevas', substr($c2, 0, 16) !== $salt && substr($c2, 21, 65) !== $asPub);
$otro = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$sec2 = openssl_pkey_derive(openssl_pkey_get_public(push_pem_pub($asPub)), $otro); $ikm2 = hash_hkdf('sha256', $sec2, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
$T('otra clave no puede descifrarlo', openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', hash_hkdf('sha256', $ikm2, 16, "Content-Encoding: aes128gcm\0", $salt), OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm2, 12, "Content-Encoding: nonce\0", $salt), substr($ct, -16)) === false);
// VAPID
$jwt = push_jwt('https://fcm.googleapis.com'); [$h, $cl, $s] = explode('.', $jwt); $C = json_decode(b64u_dec($cl), true); $raw = b64u_dec($s);
$T('JWT ES256 con aud, exp y sub', json_decode(b64u_dec($h), true)['alg'] === 'ES256' && $C['aud'] === 'https://fcm.googleapis.com' && $C['exp'] > time() && $C['exp'] <= time() + 86400 && preg_match('#^(mailto:|https://)#', $C['sub']) && strlen($raw) === 64);
$int = function ($b) { $b = ltrim($b, "\0"); if (ord($b[0]) & 0x80) $b = "\0" . $b; return "\x02" . chr(strlen($b)) . $b; };
$der = $int(substr($raw, 0, 32)) . $int(substr($raw, 32)); $der = "\x30" . chr(strlen($der)) . $der;
$T('la firma VAPID se verifica con la clave pública publicada', openssl_verify("$h.$cl", $der, push_pem_pub(b64u_dec(push_vapid()['pub'])), OPENSSL_ALGO_SHA256) === 1);
$T('solo acepta servicios push conocidos', push_host_ok('https://fcm.googleapis.com/fcm/send/x') && push_host_ok('https://web.push.apple.com/x') && !push_host_ok('https://127.0.0.1/x') && !push_host_ok('http://fcm.googleapis.com/x') && !push_host_ok('https://fcm.googleapis.com.evil.com/x'));
echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
