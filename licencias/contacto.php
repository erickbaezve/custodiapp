<?php
/* Formulario de contacto de las instalaciones: cada sistema reenvía aquí las solicitudes de sus usuarios
   (o de personas interesadas). Se guardan en datos/contactos.php y se avisa al proveedor por correo y Telegram. */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
function cj($x, $c = 200) { http_response_code($c); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') cj(['error' => 'Método no permitido'], 405);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
$d = lic_leer();
// Límite por IP del sistema que reenvía: 30 solicitudes por hora
$ip = $_SERVER['REMOTE_ADDR'] ?? ''; $k = 'ct:' . md5($ip); $now = time();
$d['intentos'][$k] = array_values(array_filter($d['intentos'][$k] ?? [], fn($t) => $t > $now - 3600));
if (count($d['intentos'][$k]) >= 30) cj(['error' => 'Demasiadas solicitudes. Intente más tarde.'], 429);
$d['intentos'][$k][] = $now;
// Licencia que envía (opcional: una persona interesada puede escribir desde una instalación de prueba)
$clave = strtoupper(trim((string) ($in['clave'] ?? ''))); $cliente = '';
foreach ($d['clientes'] as $c) if ($clave !== '' && hash_equals((string) $c['clave'], $clave)) { $cliente = (string) ($c['empresa'] ?? $c['nombre'] ?? ''); break; }
// Sin una licencia válida (instalación de prueba o envío directo) el tope es más bajo: 5 por hora por IP
if ($cliente === '' && count($d['intentos'][$k]) > 5) { lic_guardar($d); cj(['error' => 'Demasiadas solicitudes. Intente más tarde.'], 429); }
$tam = strlen((string) json_encode($in['datos'] ?? null)); if ($tam > 12000) cj(['error' => 'Mensaje demasiado largo.'], 413);
$t = fn($x, $n = 200) => mb_substr(trim(str_replace(["\r", "\0"], '', (string) $x)), 0, $n);
$f = is_array($in['datos'] ?? null) ? $in['datos'] : [];
$m = ['id' => bin2hex(random_bytes(6)), 'fecha' => date('c'), 'leido' => false, 'licencia' => $cliente, 'dominio' => $t($in['dominio'] ?? '', 120), 'version' => $t($in['version'] ?? '', 12)];
foreach (['motivo', 'nombre', 'empresa', 'cargo', 'correo', 'tel', 'pais', 'ciudad', 'vehiculos', 'servicios', 'custodios', 'servidor', 'canal', 'usuario'] as $c) $m[$c] = $t($f[$c] ?? '', 120);
$m['mensaje'] = $t($f['mensaje'] ?? '', 3000);
if ($m['nombre'] === '' || $m['mensaje'] === '' || !filter_var($m['correo'], FILTER_VALIDATE_EMAIL)) cj(['error' => 'Faltan datos obligatorios.'], 400);
$L = lic_contactos(); array_unshift($L, $m); lic_contactos_guardar($L);
lic_guardar($d);
// Aviso al proveedor
$P = $d['proveedor'] ?? []; $para = filter_var($P['correo'] ?? '', FILTER_VALIDATE_EMAIL) ?: '';
$et = ['motivo' => 'Motivo', 'nombre' => 'Nombre', 'empresa' => 'Empresa', 'cargo' => 'Cargo', 'correo' => 'Correo', 'tel' => 'Teléfono', 'pais' => 'País', 'ciudad' => 'Ciudad', 'vehiculos' => 'Vehículos', 'servicios' => 'Servicios al mes', 'custodios' => 'Custodios / escoltas', 'servidor' => 'Servidor', 'canal' => 'Prefiere que lo contacten por', 'licencia' => 'Cliente con licencia', 'dominio' => 'Instalación', 'usuario' => 'Usuario del sistema'];
$filas = ''; $txt = lic_t('Nueva solicitud de contacto · %s', $P['sistema'] ?? 'Custodiapp') . "\n\n";
$FA = []; foreach ($et as $c => $l) if (($m[$c] ?? '') !== '') { $l = lic_t($l); $FA[] = [$l, (string) $m[$c]]; $filas .= '<tr><td style="padding:6px 10px;color:#5b6876;vertical-align:top">' . htmlspecialchars($l) . '</td><td style="padding:6px 10px;font-weight:600;overflow-wrap:anywhere">' . htmlspecialchars($m[$c]) . '</td></tr>'; $txt .= "$l: {$m[$c]}\n"; }
$txt .= "\n" . lic_t('Mensaje:') . "\n" . $m['mensaje'];
$vK = ['motivo' => (string) ($m['motivo'] ?: lic_t('Solicitud')), 'nombre' => (string) $m['nombre'], 'empresa' => (string) ($m['empresa'] ?: $m['nombre']), 'sistema' => (string) ($P['sistema'] ?? 'Custodiapp')]; // 1.9.80: textos editables
$html = lic_correo_html($d, lic_ce($d, 'contacto', 'titulo', $vK), (($tk0 = lic_ce($d, 'contacto', 'texto', $vK)) !== '' ? lic_ce_html($tk0) : '') . '<div style="background-color:#f3f5f8;border-radius:10px;padding:12px 14px"><div style="font-size:11px;letter-spacing:.5px;color:#5b6876;text-transform:uppercase">' . htmlspecialchars(lic_t('Mensaje')) . '</div><div style="font-size:15px;color:#16202b;padding-top:4px;white-space:pre-wrap">' . htmlspecialchars($m['mensaje']) . '</div></div>', htmlspecialchars(lic_t('Responda directamente a este correo para escribirle a %s. También quedó guardado en el panel de licencias → Mensajes.', $m['nombre'])), 620, ['tono' => 'info', 'etiqueta' => lic_ce($d, 'contacto', 'etiqueta', $vK), 'filas' => $FA]);
$asunto = lic_t('Contacto: %s · %s', $m['motivo'] ?: lic_t('Solicitud'), $m['empresa'] ?: $m['nombre']);
$enviado = false;
if ($para !== '') { try { $enviado = lic_mail_ce($d, 'contacto', $para, (($as0 = lic_ce($d, 'contacto', 'asunto', $vK, '')) !== '' ? $as0 : $asunto), $html, (string) $m['correo'], 'Contacto Custodiapp'); } catch (Throwable $e) { error_log('[licencias] ' . $e->getMessage()); } }
$G = $d['msj']['tg'] ?? [];
if (!empty($G['token']) && !empty($G['chat']) && function_exists('lic_post')) { try { lic_post('https://api.telegram.org/bot' . lic_descifrar($G['token']) . '/sendMessage', http_build_query(['chat_id' => $G['chat'], 'text' => $txt]), ['Content-Type: application/x-www-form-urlencoded']); $enviado = true; } catch (Throwable $e) {} }
cj(['ok' => true, 'aviso' => $enviado]);
