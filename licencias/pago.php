<?php
/* Aviso de pago de las instalaciones: el administrador del cliente pulsa «Registrar pago» en Mi membresía y su sistema lo envía aquí.
   Queda PENDIENTE hasta que el superadministrador lo revise y lo apruebe en el panel (Clientes → Pagos). Se avisa por correo y Telegram. */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
function pj($x, $c = 200) { http_response_code($c); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') pj(['error' => 'Método no permitido'], 405);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
$d = lic_leer();
$ip = $_SERVER['REMOTE_ADDR'] ?? ''; $k = 'pg:' . md5($ip); $now = time();
$d['intentos'][$k] = array_values(array_filter($d['intentos'][$k] ?? [], fn($t) => $t > $now - 3600));
if (count($d['intentos'][$k]) >= 10) pj(['error' => 'Demasiados envíos. Intente más tarde.'], 429);
$d['intentos'][$k][] = $now;
$clave = strtoupper(trim((string) ($in['clave'] ?? ''))); $id = null;
foreach ($d['clientes'] as $i => $c) if ($clave !== '' && hash_equals((string) $c['clave'], $clave)) { $id = $i; break; }
if ($id === null) { lic_guardar($d); usleep(400000); pj(['error' => 'Licencia no válida.'], 404); }
$f = is_array($in['datos'] ?? null) ? $in['datos'] : [];
$t = fn($x, $n = 200) => mb_substr(trim(str_replace(["\r", "\0"], '', (string) $x)), 0, $n);
$monto = $t($f['monto'] ?? '', 40); $ref = $t($f['ref'] ?? '', 80);
if ($monto === '' || $ref === '') { lic_guardar($d); pj(['error' => 'Escriba el monto y la referencia del pago.'], 400); }
$fp = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['fecha'] ?? '')) ? $f['fecha'] : date('Y-m-d');
$c = &$d['clientes'][$id];
$c['reportes'] = $c['reportes'] ?? [];
if (count(array_filter($c['reportes'], fn($r) => ($r['estado'] ?? '') === 'pendiente')) >= 5) { lic_guardar($d); pj(['error' => 'Ya tiene pagos pendientes de revisión. Espere la confirmación de su proveedor.'], 429); }
$rid = preg_match('/^[a-f0-9]{10}$/', (string) ($f['id'] ?? '')) ? $f['id'] : bin2hex(random_bytes(5));
foreach ($c['reportes'] as $x0) if (($x0['id'] ?? '') === $rid) { lic_guardar($d); pj(['ok' => true]); } // ya recibido (reintento)
$r = ['id' => $rid, 'fecha' => date('c'), 'monto' => $monto, 'ref' => $ref, 'metodo' => $t($f['metodo'] ?? '', 60), 'fecha_pago' => $fp, 'meses' => max(1, min(24, (int) ($f['meses'] ?? 1))), 'nota' => $t($f['nota'] ?? '', 500), 'estado' => 'pendiente'];
$c['reportes'][] = $r; $c['reportes'] = array_slice($c['reportes'], -30);
lic_guardar($d);
$nom = $c['nombre'] ?? 'Cliente';
try { lic_aviso($d, 'reporte', lic_t('Pago reportado: %s', $nom), lic_t('%s informó un pago y espera su aprobación.\nMonto: %s\nReferencia: %s\nMétodo: %s\nFecha del pago: %s\nMeses que cubre: %s', $nom, $r['monto'], $r['ref'], $r['metodo'] ?: '—', date('d/m/Y', strtotime($fp)), $r['meses']) . ($r['nota'] !== '' ? lic_t('\nNota: %s', $r['nota']) : '') . lic_t('\n\nApruébelo en el panel de licencias → Pagos del cliente.')); } catch (Throwable $e) {}
pj(['ok' => true]);
