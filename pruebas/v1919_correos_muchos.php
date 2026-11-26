<?php
/* 1.9.19: cada reporte debe llegar al menos a 20 destinatarios a la vez. Con un servidor SMTP simulado (127.0.0.1:2526) se comprueba:
   25 destinatarios (con repetidos e inválidos) → 24 únicos válidos reciben el correo; copia oculta (nadie ve las direcciones de los
   demás); envío en grupos; si un grupo falla, el reintento solo manda a los que faltan (nadie recibe dos veces); un destinatario
   rechazado no impide a los demás. Uso: php pruebas/v1919_correos_muchos.php <srv> */
$srv = $argv[1]; $dir = sys_get_temp_dir() . '/rcc_smtp_' . getmypid(); @mkdir($dir);
$fake = $dir . '/smtp.php';
file_put_contents($fake, '<?php $s = stream_socket_server("tcp://127.0.0.1:2526", $e, $es); $n = 0; $D = $argv[1];
while ($c = @stream_socket_accept($s, 60)) { $n++; $falla = is_file("$D/fallar_$n"); fwrite($c, "220 hola\r\n"); $rcpt = []; $data = ""; $enData = false;
  while (($l = fgets($c)) !== false) {
    if ($enData) { if (rtrim($l, "\r\n") === ".") { $enData = false; if ($falla) { fwrite($c, "451 falla simulada\r\n"); } else { file_put_contents("$D/msg_$n.json", json_encode(["rcpt" => $rcpt, "data" => $data])); fwrite($c, "250 ok\r\n"); } continue; } $data .= $l; continue; }
    $L = rtrim($l, "\r\n"); $u = strtoupper(substr($L, 0, 4));
    if ($u === "EHLO" || $u === "HELO") fwrite($c, "250-hola\r\n250 AUTH LOGIN\r\n");
    elseif ($u === "AUTH") fwrite($c, "334 VXNlcm5hbWU6\r\n");
    elseif (preg_match("/^[A-Za-z0-9+\\/=]+$/", $L) && !$rcpt) fwrite($c, (strlen($L) > 0 ? "334 UGFzc3dvcmQ6\r\n" : "235 ok\r\n"));
    elseif ($u === "MAIL") fwrite($c, "250 ok\r\n");
    elseif ($u === "RCPT") { preg_match("/<([^>]+)>/", $L, $m); if (strpos($m[1], "rechazado") !== false) fwrite($c, "550 no existe\r\n"); else { $rcpt[] = $m[1]; fwrite($c, "250 ok\r\n"); } }
    elseif ($u === "DATA") { $enData = true; fwrite($c, "354 adelante\r\n"); }
    elseif ($u === "QUIT") { fwrite($c, "221 chao\r\n"); break; }
    else fwrite($c, "250 ok\r\n");
  } fclose($c); }');
$pr = proc_open(['php', $fake, $dir], [1 => ['file', '/dev/null', 'w'], 2 => ['file', $dir . '/err.txt', 'w']], $pp); usleep(500000);
putenv('RCC_SMTP_REAL=1'); putenv('RCC_CORREO_MODO=smtp'); putenv('RCC_SMTP_HOST=127.0.0.1'); putenv('RCC_SMTP_PUERTO=2526'); putenv('RCC_SMTP_SEGURIDAD=ninguna'); putenv('RCC_CORREO_REMITENTE=sala@empresa.test');
chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$msgs = function () use ($dir) { $o = []; foreach (glob($dir . '/msg_*.json') as $f) { $o[] = json_decode(file_get_contents($f), true); unlink($f); } return $o; };
try {
  q("DELETE FROM correos WHERE op_id LIKE 'm1919%'"); $msgs();
  $para = []; for ($i = 1; $i <= 22; $i++) $para[] = "contacto$i@cliente.test"; $para[] = 'CONTACTO1@cliente.test'; $para[] = 'no-es-correo'; $para[] = 'otro.rechazado@cliente.test';
  correo_encolar('m1919a', ['to' => $para, 'subject' => 'Reporte G-1', 'body' => 'Sin novedad', 'htmlBody' => '<p>Sin novedad</p>'], 'test');
  $r = correo_procesar_cola(5); $M = $msgs(); $todos = array_merge(...array_map(fn($m) => $m['rcpt'], $M ?: [['rcpt' => []]]));
  $T('25 direcciones (repetidas e inválidas): 22 únicas válidas reciben el correo (' . count($todos) . ')', count($todos) === 22 && count(array_unique(array_map('strtolower', $todos))) === 22);
  $T('el destinatario rechazado por el servidor no impide a los demás', str_starts_with((string) ($r['m1919a'] ?? ''), 'enviado'));
  $hdr = $M[0]['data'] ?? '';
  $T('copia oculta: el «Para» muestra a la sala, no a los destinatarios', preg_match('/^To: .*sala@empresa\.test/m', $hdr) && strpos($hdr, 'contacto2@') === false);
  $T('queda como enviado en la cola', q1("SELECT estado FROM correos WHERE op_id='m1919a'")['estado'] === 'enviado');
  // 90 destinatarios: grupos de hasta 40
  $p2 = []; for ($i = 1; $i <= 90; $i++) $p2[] = "d$i@cliente.test";
  correo_encolar('m1919b', ['to' => $p2, 'subject' => 'Reporte G-2', 'body' => 'x'], 'test'); correo_procesar_cola(5); $M = $msgs();
  $T('90 destinatarios salen en grupos de hasta 40 (' . implode('+', array_map(fn($m) => count($m['rcpt']), $M)) . ')', count($M) === 3 && max(array_map(fn($m) => count($m['rcpt']), $M)) <= 40 && array_sum(array_map(fn($m) => count($m['rcpt']), $M)) === 90);
  // falla el 2.º grupo: el reintento solo manda a los que faltan
  // conexiones al servidor simulado: 1 (prueba 1), 2-4 (90 destinatarios); aquí la 5.ª es el primer grupo y la 6.ª el segundo, que falla
  $p3 = []; for ($i = 1; $i <= 60; $i++) $p3[] = "e$i@cliente.test";
  touch($dir . '/fallar_6'); correo_encolar('m1919c', ['to' => $p3, 'subject' => 'Reporte G-3', 'body' => 'x'], 'test'); correo_procesar_cola(5); $M1 = $msgs();
  $T('si un grupo falla, el correo queda pendiente para reintentar', q1("SELECT estado FROM correos WHERE op_id='m1919c'")['estado'] === 'pendiente' && count($M1) === 1);
  // 1.9.90: el reintento espera unos minutos (_prox); aquí se simula que ya pasó la espera
  $cg = json_decode(q1("SELECT carga FROM correos WHERE op_id='m1919c'")['carga'], true); unset($cg['_prox']); q("UPDATE correos SET carga=? WHERE op_id='m1919c'", [json_encode($cg)]);
  correo_procesar_cola(5); $M2 = $msgs(); $env = array_merge(...array_map(fn($m) => $m['rcpt'], array_merge($M1, $M2)));
  $T('el reintento manda solo a los que faltaban: los 60 lo reciben una sola vez (' . count($env) . ')', count($env) === 60 && count(array_unique($env)) === 60);
  $T('un solo destinatario: se envía normal, con su dirección en el «Para»', (function () use ($msgs) { correo_encolar('m1919d', ['to' => ['solo@cliente.test'], 'subject' => 'Uno', 'body' => 'x'], 'test'); correo_procesar_cola(5); $M = $msgs(); return count($M) === 1 && preg_match('/^To: solo@cliente\.test/m', $M[0]['data']); })());
} finally { q("DELETE FROM correos WHERE op_id LIKE 'm1919%'"); proc_terminate($pr); @array_map('unlink', glob($dir . '/*')); @rmdir($dir); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
