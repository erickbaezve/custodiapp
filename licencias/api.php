<?php
/* Consulta de licencia: cada instalación llama a  api.php?clave=XXXXX-...&dominio=ejemplo.com
   Responde JSON firmado: Ed25519 (clave privada solo en este servidor) y, por compatibilidad, HMAC-SHA256 con la clave de licencia. */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
lic_bloquear();
// 1.7.6 (auditoría externa): máximo 120 consultas por minuto por IP (cada instalación consulta cada ~90 s)
$dL = lic_leer(); $kL = 'api:' . md5($_SERVER['REMOTE_ADDR'] ?? ''); $tL = time(); $dL['intentos'][$kL] = array_values(array_filter($dL['intentos'][$kL] ?? [], fn($t) => $t > $tL - 60));
if (count($dL['intentos'][$kL]) >= 120) { http_response_code(429); header('Retry-After: 60'); echo json_encode(['estado' => 'limite', 'aviso' => 'Demasiadas consultas.']); exit; }
$dL['intentos'][$kL][] = $tL; lic_guardar($dL); unset($dL);
$clave = strtoupper(trim((string) ($_POST['clave'] ?? $_SERVER['HTTP_X_LICENCIA'] ?? $_GET['clave'] ?? ''))); // 1.7.4: POST o encabezado; GET solo para instalaciones antiguas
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
// 1.6.56: el instalador pide (?datos=1) los datos de la empresa que el proveedor registró, para llenar el formulario. Solo con la clave válida.
if (!empty($_GET['datos']) || !empty($_POST['datos'])) $e['cliente'] = ['nombre' => (string) ($c['nombre'] ?? ''), 'contacto' => (string) ($c['contacto'] ?? ''), 'correo' => (string) ($c['correo'] ?? ''), 'telefono' => (string) ($c['telefono'] ?? '')];
if (!empty($d['proveedor'])) $e['proveedor'] = array_intersect_key($d['proveedor'], array_flip(['nombre', 'correo', 'tel', 'wa', 'tg', 'sistema', 'lema', 'logo', 'logo_claro', 'favicon', 'app_icono', 'app_nombre', 'app_icono_fondo', 'modo', 'fondo', 'pie_on', 'pie_docs', 'pie_txt', 'pie_links']));
// 1.6.97: una versión publicada «solo piloto» la reciben solo los clientes del grupo piloto
$e['pago_online'] = !empty($d['mp']['activo']) && !empty($d['mp']['token']) && in_array(strtoupper((string) ($c['moneda'] ?? 'USD')), ['ARS', 'BRL', 'CLP', 'COP', 'MXN', 'PEN', 'UYU', 'USD'], true) && (float) preg_replace('/[^0-9.]/', '', str_replace(',', '.', (string) ($c['monto'] ?? ''))) > 0; // 1.6.98
if (!empty($d['actualizacion']) && $e['estado'] !== 'suspendida' && (empty($d['actualizacion']['piloto']) || ($c['grupo'] ?? '') === 'piloto')) $e['actualizacion'] = array_intersect_key($d['actualizacion'], array_flip(['version', 'sha256', 'notas', 'fecha']));
$body = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
echo lic_sobre($body, $clave);
