<?php
/* S3 simulado para las pruebas de respaldos (1.9.69). Modo en modo.txt: ok · 403 · 500xN (N fallas y después bien) · etagmal.
   Guarda cada objeto por streaming y comprueba la firma AWS4 (presencia) y el Content-MD5 (BadDigest si no coincide). */
$d = __DIR__ . '/obj'; @mkdir($d, 0700, true); $modo = trim((string) @file_get_contents(__DIR__ . '/modo.txt')) ?: 'ok';
file_put_contents(__DIR__ . '/pedidos.txt', $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
if ($modo === '403') { http_response_code(403); echo '<Error><Code>InvalidAccessKeyId</Code></Error>'; exit; }
if (str_starts_with($modo, '500x')) { $n = (int) substr($modo, 4); $c = (int) @file_get_contents(__DIR__ . '/cnt'); if ($c < $n) { file_put_contents(__DIR__ . '/cnt', (string) ($c + 1)); http_response_code(500); echo '<Error><Code>InternalError</Code></Error>'; exit; } }
if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    if (strpos((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 'AWS4-HMAC-SHA256 Credential=') !== 0) { http_response_code(403); exit; }
    $f = $d . '/' . md5($_SERVER['REQUEST_URI']); $in = fopen('php://input', 'rb'); $o = fopen($f, 'wb'); stream_copy_to_stream($in, $o); fclose($o);
    $m = md5_file($f);
    if (!isset($_SERVER['HTTP_CONTENT_MD5']) || base64_encode(hex2bin($m)) !== $_SERVER['HTTP_CONTENT_MD5']) { unlink($f); http_response_code(400); echo '<Error><Code>BadDigest</Code></Error>'; exit; }
    file_put_contents($f . '.uri', $_SERVER['REQUEST_URI']); header('ETag: "' . ($modo === 'etagmal' ? '00000000000000000000000000000000' : $m) . '"'); exit;
}
http_response_code(405);
