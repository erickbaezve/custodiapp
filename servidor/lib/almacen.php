<?php
require_once __DIR__ . '/config.php';
/* Fotos: disco del servidor (cPanel, VPS, EC2, Compute Engine) o almacenamiento de objetos
   compatible con S3: Amazon S3, Google Cloud Storage (modo interoperable con claves HMAC),
   DigitalOcean Spaces, Cloudflare R2, MinIO. Se elige con RCC_ALMACEN=local|s3. */

function almacen_tipo() { return cfg('almacen', 'local') === 's3' ? 's3' : 'local'; }
function dir_datos() {
    $d = cfg('dir_datos', __DIR__ . '/../datos'); if (!is_dir($d)) @mkdir($d, 0770, true);
    // Defensa en profundidad: si la carpeta quedó dentro de la web, se bloquea el acceso directo (Apache) aunque falte la regla del .htaccess raíz
    static $hecho = false; if (!$hecho) { $hecho = true; if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n"); if (!is_file($d . '/index.html')) @file_put_contents($d . '/index.html', ''); }
    return rtrim($d, '/');
}

function almacen_guardar($clave, $bytes, $tipo) {
    if (almacen_tipo() === 's3') { s3_req('PUT', $clave, $bytes, $tipo); return; }
    $f = dir_datos() . '/' . $clave; @mkdir(dirname($f), 0770, true);
    if (file_put_contents($f, $bytes) === false) throw new RuntimeException('No se pudo guardar la foto en el servidor.');
}
function almacen_leer($almacen, $clave) {
    if ($almacen === 's3') return s3_req('GET', $clave);
    if ($almacen === 'gdrive') { require_once __DIR__ . '/gdrive.php'; try { return gd_bajar($clave); } catch (Throwable $e) { return null; } } // 1.9.48: foto ya liberada del VPS: se trae de Google Drive
    $f = dir_datos() . '/' . $clave; return is_file($f) ? file_get_contents($f) : null;
}

/* 1.9.69 (auditoría BAK-03): subida de un ARCHIVO por streaming (curl lo lee del disco por partes; nunca entra completo a la memoria).
   La firma usa el SHA-256 calculado leyendo el archivo por partes, y se envía Content-MD5: el almacenamiento rechaza la subida si lo que
   recibió no coincide. Además se compara el ETag que devuelve (MD5 en una subida simple) para marcar la copia como «verificada».
   Devuelve ['ok','http','etag','md5','verificado','error']; nunca lanza excepción (el que llama decide). */
function s3_put_archivo($clave, $ruta, $tipo = 'application/octet-stream') {
    $r = ['ok' => false, 'http' => 0, 'etag' => '', 'md5' => '', 'verificado' => false, 'error' => ''];
    $bucket = cfg('s3_bucket'); $region = cfg('s3_region', 'us-east-1'); $key = cfg('s3_clave_acceso'); $secret = cfg('s3_clave_secreta');
    if (!$bucket || !$key || !$secret) { $r['error'] = 'almacenamiento externo sin configurar'; return $r; }
    $tam = @filesize($ruta); $fh = @fopen($ruta, 'rb'); if ($tam === false || !$fh) { $r['error'] = 'no se pudo leer el archivo local'; return $r; }
    $sha = hash_file('sha256', $ruta); $md5 = hash_file('md5', $ruta); $r['md5'] = $md5;
    $endpoint = rtrim(cfg('s3_endpoint', "https://s3.$region.amazonaws.com"), '/'); $host = parse_url($endpoint, PHP_URL_HOST) . (parse_url($endpoint, PHP_URL_PORT) ? ':' . parse_url($endpoint, PHP_URL_PORT) : '');
    $uri = '/' . $bucket . '/' . implode('/', array_map('rawurlencode', explode('/', $clave)));
    $amz = gmdate('Ymd\THis\Z'); $fecha = substr($amz, 0, 8);
    $hdr = ['content-md5' => base64_encode(hex2bin($md5)), 'content-type' => $tipo, 'host' => $host, 'x-amz-content-sha256' => $sha, 'x-amz-date' => $amz]; ksort($hdr);
    $canon = ''; foreach ($hdr as $k => $v) $canon .= "$k:" . trim($v) . "\n"; $firmados = implode(';', array_keys($hdr));
    $alc = "$fecha/$region/s3/aws4_request"; $sts = "AWS4-HMAC-SHA256\n$amz\n$alc\n" . hash('sha256', "PUT\n$uri\n\n$canon\n$firmados\n$sha");
    $k = hash_hmac('sha256', $fecha, 'AWS4' . $secret, true); foreach ([$region, 's3', 'aws4_request'] as $x) $k = hash_hmac('sha256', $x, $k, true);
    $h = []; foreach ($hdr as $kk => $v) if ($kk !== 'host') $h[] = "$kk: $v";
    $h[] = "Authorization: AWS4-HMAC-SHA256 Credential=$key/$alc, SignedHeaders=$firmados, Signature=" . hash_hmac('sha256', $sts, $k); $h[] = 'Expect:';
    $etag = ''; $ch = curl_init($endpoint . $uri);
    curl_setopt_array($ch, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => $tam, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => max(120, (int) ceil($tam / 262144)), // 256 KB/s como mínimo
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$etag) { if (preg_match('/^etag:\s*"?([^"\r\n]*)"?/i', $l, $m)) $etag = strtolower($m[1]); return strlen($l); }]);
    $res = curl_exec($ch); $r['http'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $ce = curl_errno($ch) ? curl_error($ch) : ''; fclose($fh);
    $r['etag'] = $etag;
    if ($ce !== '') { $r['error'] = 'sin conexión con el almacenamiento: ' . mb_substr($ce, 0, 120); return $r; }
    if ($r['http'] === 401 || $r['http'] === 403) { $r['error'] = 'el almacenamiento rechazó las credenciales (' . $r['http'] . ')'; return $r; }
    if ($r['http'] < 200 || $r['http'] >= 300) { $r['error'] = 'el almacenamiento respondió ' . $r['http'] . (is_string($res) && preg_match('#<Code>([^<]+)#', $res, $m) ? ' (' . $m[1] . ')' : ''); return $r; }
    $r['ok'] = true; $r['verificado'] = $etag !== '' && hash_equals($md5, $etag);
    return $r;
}
function s3_req($metodo, $clave, $cuerpo = '', $tipo = 'application/octet-stream') {
    $bucket = cfg('s3_bucket'); $region = cfg('s3_region', 'us-east-1');
    $key = cfg('s3_clave_acceso'); $secret = cfg('s3_clave_secreta');
    // Amazon: https://s3.<region>.amazonaws.com · Google: https://storage.googleapis.com
    $endpoint = rtrim(cfg('s3_endpoint', "https://s3.$region.amazonaws.com"), '/');
    // 1.9.71: el Host firmado lleva el puerto si el endpoint lo tiene (MinIO, R2 o S3 propio): sin él la firma no coincide y responde 403
    $host = parse_url($endpoint, PHP_URL_HOST) . (parse_url($endpoint, PHP_URL_PORT) ? ':' . parse_url($endpoint, PHP_URL_PORT) : '');
    $uri = '/' . $bucket . '/' . implode('/', array_map('rawurlencode', explode('/', $clave)));
    $amz = gmdate('Ymd\THis\Z'); $fecha = substr($amz, 0, 8);
    $hash = hash('sha256', $cuerpo);
    $hdr = ['host' => $host, 'x-amz-content-sha256' => $hash, 'x-amz-date' => $amz];
    if ($metodo === 'PUT') $hdr['content-type'] = $tipo;
    ksort($hdr);
    $canon = ''; foreach ($hdr as $k => $v) $canon .= "$k:" . trim($v) . "\n";
    $firmados = implode(';', array_keys($hdr));
    $creq = "$metodo\n$uri\n\n$canon\n$firmados\n$hash";
    $alc = "$fecha/$region/s3/aws4_request";
    $sts = "AWS4-HMAC-SHA256\n$amz\n$alc\n" . hash('sha256', $creq);
    $k = hash_hmac('sha256', $fecha, 'AWS4' . $secret, true);
    foreach ([$region, 's3', 'aws4_request'] as $x) $k = hash_hmac('sha256', $x, $k, true);
    $firma = hash_hmac('sha256', $sts, $k);
    $h = []; foreach ($hdr as $kk => $v) if ($kk !== 'host') $h[] = "$kk: $v";
    $h[] = "Authorization: AWS4-HMAC-SHA256 Credential=$key/$alc, SignedHeaders=$firmados, Signature=$firma";
    $ch = curl_init($endpoint . $uri);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    if ($metodo === 'PUT') curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */
    if ($metodo === 'GET' && $code === 404) return null;
    if ($code < 200 || $code >= 300) throw new RuntimeException("Almacenamiento de fotos respondió $code");
    return $res;
}
