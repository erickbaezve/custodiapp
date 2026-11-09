<?php
/* Logo del programa para los correos (los correos no muestran imágenes incrustadas, así que se sirve desde aquí). Público a propósito: es solo la marca. */
require __DIR__ . '/lib.php';
$l = (string) ((lic_leer()['proveedor'] ?? [])['logo'] ?? '');
if (!preg_match('#^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$#', $l, $m)) { http_response_code(404); exit; }
header('Content-Type: ' . $m[1]); header('Cache-Control: public, max-age=3600'); header('X-Content-Type-Options: nosniff');
echo base64_decode($m[2]);
