<?php
/* Consulta de licencia: cada instalación llama a  api.php?clave=XXXXX-...&dominio=ejemplo.com
   Responde JSON firmado: Ed25519 (clave privada solo en este servidor) y, por compatibilidad, HMAC-SHA256 con la clave de licencia. */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
lic_bloquear();
$clave = strtoupper(trim($_GET['clave'] ?? $_POST['clave'] ?? ''));
$d = lic_leer(); $cli = null;
foreach ($d['clientes'] as $i => $c) if (hash_equals((string) $c['clave'], $clave)) { $cli = $i; break; }
if ($cli === null) { usleep(400000); http_response_code(404); echo json_encode(['estado' => 'invalida', 'aviso' => 'Licencia no válida. Este sistema no está autorizado.'], JSON_UNESCAPED_UNICODE); exit; }
$c = &$d['clientes'][$cli];
$c['ultimo_contacto'] = date('c'); $c['ultimo_dominio'] = substr(preg_replace('/[^a-z0-9.\-:]/i', '', $_GET['dominio'] ?? ''), 0, 120);
// La clave queda atada al dominio de la empresa: se fija en la primera conexión (el superadministrador puede cambiarlo)
$dom = lic_dominio($c['ultimo_dominio']); $local = $dom === '' || preg_match('/^(localhost|127\.|10\.|192\.168\.)/', $dom);
if (empty($c['dominio_fijo']) && !$local) $c['dominio_fijo'] = $dom;
if (!empty($c['dominio_fijo']) && !$local && $dom !== $c['dominio_fijo']) {
  $c['intento_otro_dominio'] = date('c') . ' ' . $dom; lic_guardar($d);
  $body = json_encode(['estado' => 'invalida', 'aviso' => 'Esta licencia pertenece a otra instalación. Solicite a su proveedor una licencia para este dominio.', 'funciones' => [], 't' => time()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  echo lic_sobre($body, $clave); exit;
}
$c['ultima_version'] = substr(preg_replace('/[^0-9.]/', '', $_GET['v'] ?? ''), 0, 12);
try { lic_recordatorios($d); } catch (Throwable $e) {} // recordatorios de vencimiento y mora al superadministrador (máx. 1 vez por hora)
lic_guardar($d);
$e = lic_estado($c); $e['t'] = time();
if (!empty($d['proveedor'])) $e['proveedor'] = array_intersect_key($d['proveedor'], array_flip(['nombre', 'correo', 'tel', 'wa', 'tg', 'sistema', 'lema', 'logo', 'favicon', 'app_icono', 'modo', 'fondo', 'pie_on', 'pie_docs', 'pie_txt', 'pie_links']));
if (!empty($d['actualizacion']) && $e['estado'] !== 'suspendida') $e['actualizacion'] = array_intersect_key($d['actualizacion'], array_flip(['version', 'sha256', 'notas', 'fecha']));
$body = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
echo lic_sobre($body, $clave);
