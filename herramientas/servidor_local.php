<?php
// Servidor de prueba local (sin Apache):  php -S 127.0.0.1:8080 -t servidor herramientas/servidor_local.php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(lib|datos)(/|$)|config\.local\.php|\.sqlite#', $p)) { http_response_code(403); exit('403'); }
if (preg_match('#/blob/([a-f0-9]{32})$#', $p, $m)) { $_GET['r'] = 'foto'; $_GET['id'] = $m[1]; require __DIR__ . '/../servidor/api/index.php'; exit; }
if (substr($p, -12) === '.webmanifest') { header('Content-Type: application/manifest+json'); readfile(__DIR__ . '/../servidor' . $p); exit; }
return false;
