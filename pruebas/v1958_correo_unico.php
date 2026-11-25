<?php
/* 1.9.58: un solo modelo de correo del reporte. El servidor lo arma (lib/correo_reporte.php) con el diseño de la app y lo usan
   la app (operación «correo» con «plantilla») y la sala por Telegram (tgs_correo_args). Uso: php pruebas/v1958_correo_unico.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/tg_sala.php'; require_once 'lib/correo_reporte.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$X = 'm' . getmypid(); $sid = 's' . $X;
/* 1.9.73: esta prueba es del diseño CLÁSICO del correo; desde 1.9.73 se elige en Marca → Diseño de documentos (por defecto, A) */
$cfgT = doc_get('config/general'); $ccT = $cfgT ?: []; $ccT['marca'] = array_merge((array) ($ccT['marca'] ?? []), ['docs' => ['nov' => 'clasico', 'cum' => 'clasico']]); doc_put('config/general', $ccT, 't');
register_shutdown_function(function () use ($cfgT) { doc_put('config/general', $cfgT, 't'); });
try {
  $s = ['numero' => 'ADV-' . $X, 'estado' => 'ruta', 'inicioRuta' => gmdate('c', time() - 7200), 'cliente' => 'Aceites del Valle', 'origen' => 'Caracas', 'destino' => 'Valencia', 'placa' => 'AA126BA', 'marca' => 'Ford Cargo',
    'precintos' => ['145522889', '145588996'], 'conductor' => ['nombre' => 'Chofer Uno', 'tel' => '+58 414 1112233', 'cedula' => 'V-999'], 'manifiesto' => [['desc' => 'Aceite 1 L', 'cant' => 120, 'unidad' => 'cajas', 'peso' => 1440]], 'conductor2' => ['nombre' => 'Chofer Dos'], 'escolta' => ['nombre' => 'Cust Uno', 'armado' => true], 'escolta2' => ['nombre' => 'Cust Dos'],
    'correos' => [['activo' => true, 'correo' => 'cliente@ejemplo.com']]];
  doc_put('servicios/' . $sid, $s, 't');
  $r0 = ['t' => gmdate('Y-m-d\TH:i:s.000\Z', time() - 7000), 'estado' => 'ruta', 'ubicacion' => 'Salida Caracas', 'novedadTipo' => 'Inicio de ruta', 'porNombre' => 'Sala', 'porId' => 'u1'];
  $r1 = ['t' => gmdate('Y-m-d\TH:i:s.000\Z'), 'estado' => 'detenido', 'ubicacion' => 'Peaje de Tazón', 'coords' => '10.40,-66.90', 'novedadTipo' => 'Control de autoridades (alcabala)', 'porNombre' => 'Erick Baez', 'porId' => 'u1', 'vel' => 0];
  doc_put('servicios/' . $sid . '/reportes/r0' . $X, $r0, 't'); doc_put('servicios/' . $sid . '/reportes/r1' . $X, $r1, 't');
  $a = crep_armar($sid, $s, $r1, ['att' => []]); $h = $a['htmlBody'];
  $T('el correo tiene el diseño de la app: cabecera con la guía y su código de barras', strpos($h, 'GUÍA&nbsp;') !== false && strpos($h, 'ADV-' . $X) !== false && substr_count($h, 'width:1px;height:30px') > 10);
  $T('bloque principal: estado, ruta, precintos, pasos, hora exacta, ubicación, Google Maps y novedad', strpos($h, '>Detenido</span>') !== false && strpos($h, 'PRECINTOS') !== false && strpos($h, '145522889') !== false && strpos($h, 'Iniciando ruta') !== false && strpos($h, 'Hora exacta') !== false && strpos($h, 'Peaje de Tazón') !== false && strpos($h, 'Ver en Google Maps') !== false && strpos($h, 'NOVEDAD PRECAUCIÓN') !== false);
  $T('«Preparado para», resumen del viaje, datos del servicio y reportes anteriores', strpos($h, 'Preparado para') !== false && strpos($h, 'Tiempo en ruta') !== false && strpos($h, 'Datos del servicio') !== false && strpos($h, 'Reportes anteriores (1)') !== false);
  $T('los 2 choferes y los 2 custodios en los datos del servicio', strpos($h, 'Chofer Uno') !== false && strpos($h, 'Chofer Dos') !== false && strpos($h, 'Cust Uno') !== false && strpos($h, 'Cust Dos') !== false);
  $T('1.9.60: chofer con botones Llamar y WhatsApp (1.9.83: el número ya no se escribe, para eso están los botones); la cédula oculta por defecto', strpos($h, '+58 414 1112233') === false && strpos($h, 'tel:+584141112233') !== false && strpos($h, 'https://wa.me/584141112233') !== false && strpos($h, 'V-999') === false);
  $T('1.9.60: el manifiesto de carga va en los datos del servicio', strpos($h, 'Manifiesto de carga · 1 renglones · 1440 kg') !== false && strpos($h, 'Aceite 1 L') !== false);
  $T('1.9.60: en el celular cada dato con su título arriba (clases dl/dv)', strpos($h, 'class="dl"') !== false && strpos($h, '.dl,.dv{display:block!important') !== false);
  $T('pie legal con baja de correos', strpos($h, 'Todos los derechos reservados') !== false && strpos($h, 'r=baja') !== false);
  $T('asunto como el de la app: [Guía …] [Detenido] …', strpos($a['subject'], '[Guía ADV-' . $X . ']') === 0 && strpos($a['subject'], '[Detenido]') !== false);
  $ai = crep_armar($sid, $s, $r0 + ['_' => 1], ['att' => []]);
  $T('el reporte de inicio es el correo especial «INICIO DE SERVICIO»; los siguientes no', $ai['tipo'] === 'ini' && strpos($ai['htmlBody'], 'INICIO DE SERVICIO') !== false && strpos($h, 'INICIO DE SERVICIO') === false);
  $rf = ['t' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 60), 'estado' => 'entregado', 'ubicacion' => 'Almacén Valencia', 'porNombre' => 'Sala', 'porId' => 'u1'];
  $af = crep_armar($sid, $s + ['estado' => 'entregado'], $rf, ['att' => []]);
  $T('la entrega es el correo especial «CARGA ENTREGADA»', strpos($af['htmlBody'], 'CARGA ENTREGADA') !== false && strpos($af['subject'], 'llegó a destino') !== false);
  // Telegram usa el mismo modelo
  $tg = tgs_correo_args($sid, $s, $r1);
  $T('Telegram (aprobar o reportar desde la sala) envía exactamente el mismo correo que la app', is_array($tg) && $tg['htmlBody'] === $h && $tg['subject'] === $a['subject'] && $tg['to'] === ['cliente@ejemplo.com']);
  $T('el aviso a los destinatarios por Telegram sigue saliendo con formato (sin cuadros vacíos)', strpos($tg['telegramHtml'], '<b>') !== false && strpos($tg['telegramHtml'], '▫️') === false);
  // imágenes que manda la app: solo se aceptan las del propio servidor
  $IM = ['tk' => 'abcdef0123456789', 'mapa' => 'https://x.test/api/index.php?r=pub_img&t=abcdef0123456789&id=' . str_repeat('a', 32), 'qr' => '', 'firma' => '', 'foto' => ''];
  $am = crep_armar($sid, $s, $r1, ['att' => [], 'IM' => $IM]);
  $T('con las imágenes de la app: mapa de la ruta y «Seguir mi carga en vivo»', strpos($am['htmlBody'], 'Ruta del servicio') !== false && strpos($am['htmlBody'], 'seguimiento.html?t=abcdef0123456789') !== false);
  $T('el mensaje de texto (sin HTML) lleva el historial completo', strpos($a['body'], 'HISTORIAL COMPLETO DEL SERVICIO (2 reportes') !== false);
} catch (Throwable $e) { $T('error: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine(), false); }
finally { doc_put('servicios/' . $sid . '/reportes/r0' . $X, null, 't'); doc_put('servicios/' . $sid . '/reportes/r1' . $X, null, 't'); doc_put('servicios/' . $sid, null, 't'); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1); }
