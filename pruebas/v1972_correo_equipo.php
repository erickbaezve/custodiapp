<?php
/* 1.9.72: tarjetas del chofer y los custodios en el reporte por correo. Solo iconos (sin texto visible), solo los canales que la persona
   tiene (llamar y WhatsApp con teléfono; Telegram si su ficha lo tiene) y en una sola columna. Uso: php pruebas/v1972_correo_equipo.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo_reporte.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$id = 'eqp' . getmypid(); $tx = tx_ini(); doc_put('escoltas/' . $id, ['nombre' => 'Con Telegram', 'telegram' => '@contg'], 'prueba'); if ($tx) tx_ok();
try {
  $P = [['rol' => 'Chofer', 'p' => ['nombre' => 'Solo Tel', 'tel' => '+58 4141234567'], 'col' => 'conductores', 'id' => ''],
        ['rol' => 'Custodio 1', 'p' => ['nombre' => 'Con Telegram', 'tel' => '+57 3001234567'], 'col' => 'escoltas', 'id' => $id],
        ['rol' => 'Custodio 2', 'p' => ['nombre' => 'Sin Contacto'], 'col' => 'escoltas', 'id' => '']];
  $h = crep_equipo($P, 'G-1', 'ABC123');
  $tarjetas = explode('<tr>', $h); array_shift($tarjetas);
  $T('una sola columna: una fila por persona y sin columnas del 50 %', count($tarjetas) === 3 && strpos($h, '50%') === false);
  $T('los botones son solo iconos: ningún texto visible dentro de los enlaces', !preg_match('#<a [^>]*>[^<]*[A-Za-z📞][^<]*(<img|</a>)#u', $h) && strpos($h, '📞') === false);
  $T('con teléfono: llamar y WhatsApp; sin Telegram en la ficha, no aparece Telegram', substr_count($tarjetas[0], '<a ') === 2 && strpos($tarjetas[0], 'tel:+584141234567') !== false && strpos($tarjetas[0], 'wa.me/584141234567') !== false && strpos($tarjetas[0], 't.me/') === false);
  $T('con Telegram en su ficha: aparece Telegram además de llamar y WhatsApp', substr_count($tarjetas[1], '<a ') === 3 && strpos($tarjetas[1], 'https://t.me/contg') !== false);
  $T('sin teléfono ni Telegram: no aparece ningún botón', strpos($tarjetas[2], '<a ') === false && strpos($tarjetas[2], 'Sin Contacto') !== false);
  $T('cada icono lleva el nombre del canal como texto alternativo y título (lectores de pantalla)', strpos($h, 'alt="Llamar"') !== false && strpos($h, 'title="WhatsApp"') !== false && strpos($h, 'alt="Telegram"') !== false);
  $T('los iconos son PNG que existen en el servidor', is_file($srv . '/icons/correo/tel-w.png') && is_file($srv . '/icons/correo/wa-w.png') && is_file($srv . '/icons/correo/tg-w.png') && strpos($h, 'icons/correo/wa-w.png') !== false);
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
finally { $tx = tx_ini(); doc_put('escoltas/' . $id, null, 'prueba'); if ($tx) tx_ok(); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
