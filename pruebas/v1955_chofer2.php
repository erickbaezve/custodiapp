<?php
/* 1.9.55: el segundo chofer del servicio tiene el mismo acceso que el primero: lee el servicio (sincronización), lo ve en Telegram/WhatsApp
   y su GPS cuenta para el servicio. Uso: php pruebas/v1955_chofer2.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/tg_reporte.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'c' . getmypid();
try {
  doc_put('servicios/s' . $X, ['numero' => 'C2-' . $X, 'estado' => 'ruta', 'inicioRuta' => gmdate('c'), 'conductor' => ['conId' => 'a' . $X, 'nombre' => 'Uno'], 'conductor2' => ['conId' => 'b' . $X, 'nombre' => 'Dos'], 'escolta' => ['escId' => 'e' . $X]], 't');
  $ctx2 = ['perfil' => ['rol' => 'escolta', 'chofer' => true, 'escoltaId' => 'b' . $X], 'rol' => 'escolta', 'uid' => 'x', 'id' => 'x', 'esc_srv' => null]; $ctx3 = ['perfil' => ['rol' => 'escolta', 'chofer' => true, 'escoltaId' => 'z' . $X], 'rol' => 'escolta', 'uid' => 'y', 'id' => 'y', 'esc_srv' => null];
  $L = servicios_de_escolta($ctx2); $T('el segundo chofer tiene el servicio entre los suyos', isset($L['s' . $X]));
  $T('un chofer de otro servicio no lo tiene', !isset(servicios_de_escolta($ctx3)['s' . $X]));
  $T('el segundo chofer puede leer el servicio', puede_leer($ctx2, 'servicios/s' . $X, doc_get('servicios/s' . $X)));
  $T('Telegram/WhatsApp: el servicio aparece entre los del segundo chofer', isset(tgr_servicios(['id' => 'b' . $X, 'tipo' => 'chofer'])['s' . $X]));
} catch (Throwable $e) { $T('error: ' . $e->getMessage(), false); }
finally { doc_put('servicios/s' . $X, null, 't'); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
