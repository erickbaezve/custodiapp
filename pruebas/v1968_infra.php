<?php
/* 1.9.68 (auditoría DEP-01, DEP-02, INF-01, INF-03, GPS-01): librerías locales con SRI, dependencias de escritorio sin avisos de minimatch,
   docker-compose.yml válido (en 1.9.66 no arrancaba), nada de datos/ en la imagen, clave maestra «b64:» igual al archivo y herramienta de
   consola que no corre por la web, y credenciales GPS del teléfono en Keystore/Keychain (compilación de la clase Java contra las firmas de
   Android cuando hay javac). Uso: php pruebas/v1968_infra.php <srv> <raíz del proyecto> */
$srv = realpath($argv[1]); $R = realpath($argv[2] ?? dirname(__DIR__));
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$app = file_get_contents($R . '/app/rastreo.html'); $seg = file_get_contents($R . '/servidor/seguimiento.js');
/* DEP-01 */
$sri = function ($f) { return 'sha384-' . base64_encode(hash_file('sha384', $f, true)); };
$L = $R . '/servidor/vendor/leaflet-1.9.4/'; $XL = $R . '/servidor/vendor/xlsx-0.18.5/xlsx.full.min.js';
$T('DEP-01 Leaflet 1.9.4 y SheetJS 0.18.5 están en el propio servidor (con su licencia)', is_file($L . 'leaflet.js') && is_file($L . 'leaflet.css') && is_file($L . 'images/marker-icon.png') && is_file($L . 'LICENSE.txt') && is_file($XL));
$T('DEP-01 la app y la página de seguimiento cargan Leaflet local con SRI que coincide con el archivo', substr_count($app . $seg, 'j.integrity="' . $sri($L . 'leaflet.js') . '"') === 2 && substr_count($app . $seg, 'c.integrity="' . $sri($L . 'leaflet.css') . '"') === 2);
$T('DEP-01 SheetJS local con SRI que coincide', strpos($app, 'sc.integrity="' . $sri($XL) . '"') !== false);
$T('DEP-01 ya no se carga nada de cdnjs y la CSP no lo permite', strpos($app . $seg, 'cdnjs.cloudflare.com') === false && strpos(file_get_contents($R . '/servidor/.htaccess'), 'cdnjs') === false);
/* DEP-02 */
$pk = json_decode(file_get_contents($R . '/escritorio/package.json'), true); $lk = json_decode(file_get_contents($R . '/escritorio/package-lock.json'), true);
$vul = []; foreach ($lk['packages'] ?? [] as $p => $x) if (preg_match('#(^|/)minimatch$#', $p) && version_compare($x['version'], '7.0.0', '>=') && version_compare($x['version'], '11.0.1', '<')) $vul[] = $p . '@' . $x['version'];
$T('DEP-02 ninguna minimatch vulnerable (7.0.0 a 11.0.0) en el lockfile de escritorio' . ($vul ? ': ' . implode(', ', $vul) : ''), !$vul && isset($pk['overrides']));
$T('DEP-02 versiones fijas de electron y electron-builder', preg_match('/^\d+\.\d+\.\d+$/', $pk['devDependencies']['electron'] ?? '') && preg_match('/^\d+\.\d+\.\d+$/', $pk['devDependencies']['electron-builder'] ?? ''));
/* INF-01 */
$y = trim((string) shell_exec('python3 -c ' . escapeshellarg('import sys,yaml;d=yaml.safe_load(open(sys.argv[1]));print(d["services"]["app"]["ports"][0]+"|"+str(d["services"]["db"].get("ports"))+"|"+d["services"]["app"]["restart"])') . ' ' . escapeshellarg($R . '/docker/docker-compose.yml') . ' 2>&1'));
$T('INF-01 docker-compose.yml es YAML válido (1.9.66 no arrancaba), app solo en 127.0.0.1, base sin publicar, reinicio automático (' . $y . ')', $y === '${RCC_PUERTO_PUBLICO:-127.0.0.1:8080}:8080|None|unless-stopped');
$di = file_get_contents($R . '/.dockerignore');
$T('INF-03 la imagen Docker no lleva nada de datos/ (clave maestra, respaldos, base, fotos) ni docker/.env', strpos($di, "servidor/datos/*\n") !== false && strpos($di, "docker/.env") !== false);
$t = sys_get_temp_dir() . '/rcc_env_' . getmypid(); @mkdir($t . '/docker', 0700, true); copy($R . '/docker/generar_env.sh', $t . '/docker/generar_env.sh');
shell_exec('cd ' . escapeshellarg($t) . ' && RCC_CLAVE_MAESTRA_NUEVA=1 sh docker/generar_env.sh >/dev/null 2>&1'); $e = @file_get_contents($t . '/docker/.env') ?: '';
$T('INF-03 generar_env.sh: .env con permisos 600 y, si se pide, clave maestra nueva en formato b64 (fuera del volumen de datos)', is_file($t . '/docker/.env') && (fileperms($t . '/docker/.env') & 0777) === 0600 && preg_match('/^RCC_CLAVE_MAESTRA=b64:[A-Za-z0-9+\/=]{44}$/m', $e));
shell_exec('rm -rf ' . escapeshellarg($t));
/* INF-03: b64:… es la misma clave que el archivo; la herramienta de consola no corre por la web */
$kf = trim((string) @file_get_contents($srv . '/datos/.clave_maestra'));
$h1 = trim((string) shell_exec('cd ' . escapeshellarg($srv) . ' && php cli/clave_maestra.php huella 2>/dev/null'));
$h2 = trim((string) shell_exec('cd ' . escapeshellarg($srv) . ' && RCC_CLAVE_MAESTRA=' . escapeshellarg('b64:' . $kf) . ' php cli/clave_maestra.php huella 2>/dev/null'));
$ex = trim((string) shell_exec('cd ' . escapeshellarg($srv) . ' && php cli/clave_maestra.php exportar 2>/dev/null'));
$T('INF-03 «b64:<contenido del archivo>» da la misma huella que el archivo (sacar la clave del volumen no la cambia)', $kf !== '' && preg_match('/Huella: ([0-9a-f]{16})/', $h1, $a) && preg_match('/Huella: ([0-9a-f]{16})/', $h2, $b) && $a[1] === $b[1]);
$T('INF-03 «exportar» entrega exactamente esa clave', $ex === 'b64:' . $kf);
$T('INF-03 la herramienta de la clave maestra está bloqueada para la web (.htaccess y solo consola)', strpos((string) @file_get_contents($srv . '/cli/.htaccess'), 'Require all denied') !== false && strpos(file_get_contents($srv . '/cli/clave_maestra.php'), "if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }") !== false);
/* GPS-01 */
$j = $R . '/movil/plugins/rcc-gps/android/src/main/java/com/custodiapp/gps/'; $sec = (string) @file_get_contents($j . 'RccSecreto.java');
$src = (string) @file_get_contents($j . 'RccGpsPlugin.java') . @file_get_contents($j . 'RccGpsService.java');
$T('GPS-01 Android: la clave del equipo y la de SMS se cifran con AES-GCM y una llave del Android Keystore', strpos($sec, '"AndroidKeyStore"') !== false && strpos($sec, 'AES/GCM/NoPadding') !== false && strpos($src, 'RccSecreto.poner(prefs(c), "clave", clave)') !== false && strpos($src, 'RccSecreto.leer(p, "clave")') !== false && strpos($src, 'RccSecreto.leer(p, "sms_sk")') !== false);
$T('GPS-01 Android: ya no se guarda la clave en texto plano (putString("clave") / putString("sms_sk"))', !preg_match('/putString\("(clave|sms_sk)"/', $src));
$T('GPS-01 Android: migración segura (cifra, verifica que se lee igual y solo entonces borra la vieja) y sin claves en el registro', strpos($sec, 'if (viejo.equals(descifrar(c))) p.edit().putString(nombre + "_enc", c).remove(nombre).apply();') !== false && !preg_match('/Log\.[a-z]\(/', $sec));
$sw = (string) @file_get_contents($R . '/movil/plugins/rcc-gps/ios/Sources/RccGpsPlugin/RccGpsPlugin.swift');
$T('GPS-01 iOS: Keychain «después del primer desbloqueo, solo este dispositivo», migración y lectura desde el Keychain', strpos($sw, 'kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly') !== false && strpos($sw, 'RccKeychain.poner("clave", vieja), RccKeychain.leer("clave") == vieja { d.removeObject(forKey: "rcc_gps_clave") }') !== false && strpos($sw, 'body["clave"] = claveEquipo()') !== false && !preg_match('/d\.set\(clave, forKey: "rcc_gps_clave"\)\s*$/m', $sw));
if (trim((string) shell_exec('command -v javac 2>/dev/null')) !== '') {
  $w = sys_get_temp_dir() . '/rcc_jv_' . getmypid(); @mkdir($w . '/s/android/content', 0700, true); @mkdir($w . '/s/android/security/keystore', 0700, true); @mkdir($w . '/s/android/util', 0700, true);
  file_put_contents($w . '/s/android/content/Context.java', 'package android.content; public abstract class Context { public static final int MODE_PRIVATE=0; public abstract SharedPreferences getSharedPreferences(String n,int m); }');
  file_put_contents($w . '/s/android/content/SharedPreferences.java', 'package android.content; public interface SharedPreferences { String getString(String k,String d); Editor edit(); interface Editor { Editor putString(String k,String v); Editor remove(String k); void apply(); } }');
  file_put_contents($w . '/s/android/security/keystore/KeyProperties.java', 'package android.security.keystore; public final class KeyProperties { public static final String KEY_ALGORITHM_AES="AES",BLOCK_MODE_GCM="GCM",ENCRYPTION_PADDING_NONE="NoPadding"; public static final int PURPOSE_ENCRYPT=1,PURPOSE_DECRYPT=2; }');
  file_put_contents($w . '/s/android/security/keystore/KeyGenParameterSpec.java', 'package android.security.keystore; public final class KeyGenParameterSpec implements java.security.spec.AlgorithmParameterSpec { public static final class Builder { public Builder(String a,int p){} public Builder setBlockModes(String... b){return this;} public Builder setEncryptionPaddings(String... b){return this;} public Builder setKeySize(int s){return this;} public Builder setRandomizedEncryptionRequired(boolean r){return this;} public KeyGenParameterSpec build(){return new KeyGenParameterSpec();} } }');
  file_put_contents($w . '/s/android/util/Base64.java', 'package android.util; public final class Base64 { public static final int NO_WRAP=2; public static String encodeToString(byte[] b,int f){return java.util.Base64.getEncoder().encodeToString(b);} public static byte[] decode(String s,int f){return java.util.Base64.getDecoder().decode(s);} }');
  exec('javac -d ' . escapeshellarg($w . '/o') . ' ' . implode(' ', array_map('escapeshellarg', glob($w . '/s/android/*/*.java') + [] ?: [])) . ' ' . escapeshellarg($w . '/s/android/security/keystore/KeyProperties.java') . ' ' . escapeshellarg($w . '/s/android/security/keystore/KeyGenParameterSpec.java') . ' ' . escapeshellarg($j . 'RccSecreto.java') . ' 2>&1', $out, $rc);
  $T('GPS-01 RccSecreto.java compila contra las firmas de las clases de Android que usa (no reemplaza compilar el APK)', $rc === 0);
  shell_exec('rm -rf ' . escapeshellarg($w));
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
