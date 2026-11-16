<?php
/* 1.6.98: pago en línea con Mercado Pago (Checkout Pro).
   a=crear   → la instalación del cliente (con su clave de licencia) pide un enlace de pago por N meses de su plan.
   a=webhook → Mercado Pago avisa un pago; se consulta el pago en Mercado Pago (fuente de verdad) y, si está APROBADO
               y coincide con el cobro creado, se registra solo: renueva la licencia, emite la factura y avisa al superadministrador. */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
function mj($x, $c = 200) { http_response_code($c); echo json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
const MP_MONEDAS = ['ARS', 'BRL', 'CLP', 'COP', 'MXN', 'PEN', 'UYU', 'USD'];
function mp_cfg(array $d): array {
  $m = (array) ($d['mp'] ?? []);
  return ['activo' => !empty($m['activo']), 'token' => !empty($m['token']) ? lic_descifrar($m['token']) : '', 'secreto' => !empty($m['secreto']) ? lic_descifrar($m['secreto']) : ''];
}
function mp_api(string $met, string $path, string $token, ?array $body = null): array {
  if (!function_exists('curl_init')) return [0, null];
  $ch = curl_init((getenv('RCC_MP_BASE') ?: 'https://api.mercadopago.com') . $path); // RCC_MP_BASE solo para pruebas (variable del servidor, nunca de la petición)
  $h = ['Authorization: Bearer ' . $token, 'Content-Type: application/json'];
  if ($met === 'POST') $h[] = 'X-Idempotency-Key: ' . bin2hex(random_bytes(12));
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $met, CURLOPT_HTTPHEADER => $h]);
  if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  return [$code, json_decode((string) $r, true)];
}
$a = $_GET['a'] ?? '';

if ($a === 'crear') {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') mj(['error' => 'Método no permitido'], 405);
  $in = json_decode((string) file_get_contents('php://input'), true) ?: [];
  lic_bloquear(); $d = lic_leer(); $M = mp_cfg($d);
  $ip = $_SERVER['REMOTE_ADDR'] ?? ''; $k = 'mp:' . md5($ip); $now = time();
  $d['intentos'][$k] = array_values(array_filter($d['intentos'][$k] ?? [], fn($t) => $t > $now - 3600));
  if (count($d['intentos'][$k]) >= 20) mj(['error' => 'Demasiados intentos. Intente más tarde.'], 429);
  $d['intentos'][$k][] = $now;
  if (!$M['activo'] || $M['token'] === '') { lic_guardar($d); mj(['error' => 'El pago en línea no está activado. Use «Informar un pago».'], 409); }
  $clave = strtoupper(trim((string) ($in['clave'] ?? ''))); $id = null;
  foreach ($d['clientes'] as $i => $c) if ($clave !== '' && hash_equals((string) $c['clave'], $clave)) { $id = $i; break; }
  if ($id === null) { lic_guardar($d); usleep(400000); mj(['error' => 'Licencia no válida.'], 404); }
  $c = $d['clientes'][$id]; $mon = strtoupper((string) ($c['moneda'] ?? 'USD'));
  if (!in_array($mon, MP_MONEDAS, true)) { lic_guardar($d); mj(['error' => 'La moneda de su plan no se puede cobrar con Mercado Pago. Use «Informar un pago».'], 409); }
  $monto = (float) str_replace(',', '.', preg_replace('/[^0-9.,]/', '', (string) ($c['monto'] ?? '')));
  if ($monto <= 0) { lic_guardar($d); mj(['error' => 'Su plan no tiene un monto mensual. Pida a su proveedor que lo configure.'], 409); }
  $meses = (int) ($in['meses'] ?? 1); if (!in_array($meses, [1, 3, 6, 12], true)) $meses = 1;
  $total = round($monto * $meses, 2); $ref = $id . '|' . $meses . '|' . bin2hex(random_bytes(4));
  $P = (array) ($d['proveedor'] ?? []); $sis = (string) ($P['sistema'] ?? 'Custodiapp');
  $body = ['items' => [['id' => 'licencia-' . $meses, 'title' => $sis . ' · plan ' . ($c['plan'] ?: 'A medida') . ' · ' . $meses . ' mes(es)', 'quantity' => 1, 'unit_price' => $total, 'currency_id' => $mon]],
    'external_reference' => $ref, 'notification_url' => lic_url_base() . 'mp.php?a=webhook', 'statement_descriptor' => substr(preg_replace('/[^A-Za-z0-9 ]/', '', strtoupper($sis)), 0, 22) ?: 'LICENCIA'];
  if (filter_var($c['correo'] ?? '', FILTER_VALIDATE_EMAIL)) $body['payer'] = ['email' => $c['correo']];
  // Vuelta a la instalación del cliente: solo a su propio dominio y con https
  $vol = (string) ($in['volver'] ?? ''); $hv = strtolower((string) parse_url($vol, PHP_URL_HOST)); $dom = lic_dominio(($c['dominio_fijo'] ?? '') ?: ($c['ultimo_dominio'] ?? ''));
  if (preg_match('#^https://#i', $vol) && $hv !== '' && $dom !== '' && ($hv === $dom || substr($hv, -strlen('.' . $dom)) === '.' . $dom)) { $body['back_urls'] = ['success' => $vol, 'pending' => $vol, 'failure' => $vol]; $body['auto_return'] = 'approved'; }
  [$code, $r] = mp_api('POST', '/checkout/preferences', $M['token'], $body);
  if ($code < 200 || $code >= 300 || empty($r['init_point'])) { lic_guardar($d); mj(['error' => 'Mercado Pago no respondió. Intente de nuevo en unos minutos.', 'mp' => $code], 502); }
  $pend = (array) ($d['clientes'][$id]['mp_pend'] ?? []); $pend = array_slice(array_filter($pend, fn($x) => ($x['t'] ?? 0) > $now - 30 * 86400), -20, null, true);
  $pend[$ref] = ['t' => $now, 'meses' => $meses, 'monto' => $total, 'moneda' => $mon];
  $d['clientes'][$id]['mp_pend'] = $pend; lic_guardar($d);
  mj(['url' => $r['init_point'], 'total' => $total, 'moneda' => $mon, 'meses' => $meses]);
}

if ($a === 'webhook') {
  $raw = (string) file_get_contents('php://input'); $j = json_decode($raw, true) ?: [];
  $tipo = (string) ($_GET['type'] ?? $j['type'] ?? $_GET['topic'] ?? $j['topic'] ?? '');
  $pid = (string) ($_GET['data_id'] ?? $j['data']['id'] ?? $_GET['id'] ?? '');
  if ($tipo !== 'payment' || !preg_match('/^\d{1,30}$/', $pid)) mj(['ok' => true, 'ignorado' => true]);
  lic_bloquear(); $d = lic_leer(); $M = mp_cfg($d);
  if ($M['token'] === '') mj(['ok' => false]);
  // 1.7.4 (auditoría externa): firma de Mercado Pago OBLIGATORIA y con antigüedad máxima de 30 minutos
  if ($M['secreto'] === '') mj(['error' => 'Falta la clave secreta del webhook'], 401);
  {
    $xs = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''); $rid = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? ''); $ts = ''; $v1 = '';
    if (!preg_match('/^[A-Za-z0-9-]{8,80}$/', $rid)) mj(['error' => 'Falta el identificador de la solicitud'], 401); // 1.7.6: x-request-id obligatorio (va dentro de la firma)
    foreach (explode(',', $xs) as $parte) { [$kk, $vv] = array_map('trim', explode('=', $parte, 2) + ['', '']); if ($kk === 'ts') $ts = $vv; if ($kk === 'v1') $v1 = $vv; }
    $man = 'id:' . strtolower($pid) . ';request-id:' . $rid . ';ts:' . $ts . ';';
    if ($v1 === '' || !hash_equals(hash_hmac('sha256', $man, $M['secreto']), $v1)) mj(['error' => 'Firma no válida'], 401);
    $tsS = (int) $ts; if ($tsS > 100000000000) $tsS = intdiv($tsS, 1000);
    if ($tsS <= 0 || abs(time() - $tsS) > 1800) mj(['error' => 'Firma vencida'], 401);
  }
  if (in_array($pid, (array) ($d['mp_hechos'] ?? []), true)) mj(['ok' => true, 'ya' => true]);
  [$code, $p] = mp_api('GET', '/v1/payments/' . $pid, $M['token']);
  if ($code !== 200 || !is_array($p)) mj(['ok' => false], 502); // Mercado Pago reintenta
  lic_log($d, 'Aviso de Mercado Pago', $pid . ' · ' . (string) ($p['status'] ?? '?') . ' · ' . (string) ($p['transaction_amount'] ?? '') . ' ' . (string) ($p['currency_id'] ?? '')); lic_guardar($d); // 1.7.6: se registra cada aviso
  // 1.7.6: el pago debe ser de ESTA cuenta (el Access Token termina en el número de usuario de Mercado Pago)
  if (preg_match('/-(\d{5,})$/', $M['token'], $mU) && (string) ($p['collector_id'] ?? '') !== $mU[1]) { lic_log($d, 'Pago de Mercado Pago de otra cuenta', $pid); lic_guardar($d); mj(['ok' => true, 'otra_cuenta' => true]); }
  if (($p['status'] ?? '') !== 'approved') mj(['ok' => true, 'estado' => (string) ($p['status'] ?? '')]);
  $ref = (string) ($p['external_reference'] ?? ''); [$cid, $mes] = explode('|', $ref) + ['', '', ''];
  $pend = $d['clientes'][$cid]['mp_pend'][$ref] ?? null;
  if (!$pend) { lic_log($d, 'Pago de Mercado Pago sin cobro asociado', $pid); lic_guardar($d); mj(['ok' => true, 'sin_cobro' => true]); }
  $pagado = (float) ($p['transaction_amount'] ?? 0); $mon = (string) ($p['currency_id'] ?? '');
  if (abs($pagado - (float) $pend['monto']) > 0.01 || $mon !== $pend['moneda']) { lic_log($d, 'Pago de Mercado Pago con monto distinto', $pid . ' ' . $pagado . ' ' . $mon); lic_guardar($d); mj(['ok' => true, 'monto_distinto' => true]); }
  $c = &$d['clientes'][$cid]; unset($c['prueba'], $c['mp_pend'][$ref]);
  $hasta = lic_registrar_pago($c, (int) $pend['meses'], number_format($pagado, 2, '.', '') . ' ' . $mon, 'MP ' . $pid, 'Mercado Pago', 'Pago en línea aprobado');
  $nombre = (string) ($c['nombre'] ?? ''); unset($c);
  $d['mp_hechos'] = array_slice(array_merge((array) ($d['mp_hechos'] ?? []), [$pid]), -500);
  $fx = lic_fac_emitir($d, $cid, 'factura', (array) end($d['clientes'][$cid]['pagos'])); $nf = $fx['n'] ?? '';
  lic_log($d, 'Pago en línea con Mercado Pago', $nombre . ' · ' . $pagado . ' ' . $mon); lic_guardar($d);
  try { if ($nf !== '' && lic_fac_cfg($d)['auto_pago']) { lic_fac_enviar($d, $cid, $nf); lic_guardar($d); } } catch (Throwable $e) {}
  try { lic_aviso($d, 'pago', lic_t('Pago registrado: %s', $nombre), lic_t('%s pagó %s (ref. %s).\nCubre %d mes(es). Nuevo vencimiento: %s.', $nombre, $pagado . ' ' . $mon, 'MP ' . $pid, (int) $pend['meses'], date('d/m/Y', strtotime($hasta)))); } catch (Throwable $e) {}
  mj(['ok' => true, 'registrado' => true, 'hasta' => $hasta]);
}
mj(['error' => 'Acción no válida'], 400);
