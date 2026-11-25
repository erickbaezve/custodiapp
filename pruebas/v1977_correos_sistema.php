<?php
/* 1.9.77: correos del sistema. Cada código dice para qué es (ingresar, actualizar, deshacer, restaurar, borrar fotos, restablecer, cambiar
   contacto, verificación en dos pasos, eliminar datos, vincular Telegram) en el idioma de la persona; cada pantalla pide el código con su motivo;
   los avisos de seguridad llevan como título lo que pasó; diseño nuevo de la plantilla; diseños D (Tarjetas) y E (Minimalista) del correo.
   Uso: php pruebas/v1977_correos_sistema.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo.php'; require_once 'lib/avisos.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
try {
  $M = cod_motivo('actualizar', 'es'); $h = correo_codigo_html($M['titulo'], '482913', $M['texto'], ['tono' => $M['tono'], 'accion' => $M['titulo'], 'usuario' => 'Coord Uno', 'equipo' => 'Windows · Chrome', 'ip' => '10.0.0.1']);
  $T('el código para actualizar dice «Código para actualizar el sistema», explica la acción y muestra el código dígito por dígito', strpos($h, 'Código para actualizar el sistema') !== false && strpos($h, 'copia de seguridad') !== false && substr_count($h, '>4</td>') + substr_count($h, '>8</td>') >= 2 /* 1.9.80: cada dígito en su celda */ && strpos($h, 'Vence en 10 minutos') !== false);
  $T('el correo del código trae acción, usuario, equipo, IP y el aviso «Si usted no lo pidió…»', strpos($h, 'Coord Uno') !== false && strpos($h, 'Windows · Chrome') !== false && strpos($h, '10.0.0.1') !== false && strpos($h, 'Nadie de la empresa le pedirá este código') !== false);
  $tit = []; foreach (['ingreso', 'metodo', 'actualizar', 'deshacer', 'restaurar', 'restaurar_archivos', 'borrar_fotos', 'restablecer', 'contacto', 'dos_pasos', 'suprimir', 'telegram'] as $m) $tit[$m] = cod_motivo($m, 'es')['titulo'];
  $T('cada motivo tiene su propio título (12 distintos, ninguno «Código de acceso»)', count(array_unique($tit)) === 12 && !in_array('Código de acceso', $tit, true));
  $T('las acciones que borran o reemplazan datos van en rojo (restablecer, restaurar, borrar fotos, eliminar datos)', cod_motivo('restablecer')['tono'] === 'alerta' && cod_motivo('restaurar')['tono'] === 'alerta' && cod_motivo('borrar_fotos')['tono'] === 'alerta' && cod_motivo('suprimir')['tono'] === 'alerta' && cod_motivo('actualizar')['tono'] === 'info');
  $T('inglés y portugués según el idioma de la persona', cod_motivo('actualizar', 'en')['titulo'] === 'Code to update the system' && cod_motivo('actualizar', 'pt')['titulo'] === 'Código para atualizar o sistema' && strpos(correo_codigo_html('X', '1', 't', ['idioma' => 'en']), 'Expires in') !== false);
  $api = file_get_contents('api/index.php') . file_get_contents('api/extra.php');
  $T('cada pantalla pide el código con su motivo (actualizar, deshacer, restaurar, borrar fotos, restablecer, contacto, dos pasos, eliminar datos, probar método)', strpos($api, "entrada(), 'actualizar')") !== false && strpos($api, "entrada(), 'deshacer')") !== false && strpos($api, "\$_POST), 'restaurar')") !== false && strpos($api, "'borrar_fotos')") !== false && strpos($api, "'restablecer')") !== false && strpos($api, "'contacto')") !== false && strpos($api, "'dos_pasos')") !== false && strpos($api, "'suprimir')") !== false && strpos($api, "\$pf, 'metodo')") !== false);
  $T('el aviso de evento crítico explica qué pasó (no solo «Aviso de seguridad»)', strpos(av_critico_texto('Se actualizó el sistema'), 'nueva versión') !== false && strpos(av_critico_texto('Error del sistema'), 'soporte') !== false);
  $p = correo_plantilla('Error del sistema', '<p>x</p>', 'alerta', [['Evento', 'Error del sistema']], null, '', 'AVISO DE SEGURIDAD');
  $T('plantilla nueva: etiqueta, título, datos en dos columnas que se apilan en el celular, modo claro', strpos($p, 'AVISO DE SEGURIDAD') !== false && strpos($p, 'Error del sistema') !== false && strpos($p, 'class="ec"') !== false && strpos($p, 'color-scheme" content="light only"') !== false);
  // diseños D y E del correo del reporte
  require_once 'lib/correo_plantillas.php';
  $T('las plantillas D y E existen y se pueden elegir', in_array('D', CREP_TPLS, true) && in_array('E', CREP_TPLS, true) && function_exists('crep_tpl_D') && function_exists('crep_tpl_E'));
  require_once 'lib/docs_ejemplo.php'; $d = docs_ejemplo_correo('nov', 'D'); $e = docs_ejemplo_correo('cum', 'E'); $dc = docs_ejemplo_correo('cum', 'D');
  $T('D · Tarjetas: franja con el color de la gravedad, indicadores, guía con código de barras y equipo', strpos($d['html'], 'NOVEDAD PRECAUCIÓN') !== false && strpos($d['html'], 'HORA DEL REPORTE') !== false && strpos($d['html'], 'EJ-261124-001') !== false && strpos($d['html'], 'QUIÉN LLEVA SU CARGA') !== false);
  $pE = strpos($e['html'], 'CHOFER Y CUSTODIOS'); $pM = strpos($e['html'], 'RUTA PLANIFICADA Y RECORRIDO REAL'); $pD = strpos($dc['html'], 'CHOFER Y CUSTODIOS DEL SERVICIO'); $pMD = strpos($dc['html'], 'mapa-ejemplo.png');
  $T('E · Minimalista y D en el cumplido: chofer y custodios con documento antes del mapa', $pE !== false && $pM !== false && $pE < $pM && strpos($e['html'], '12.345.678') !== false && $pD !== false && $pMD !== false && $pD < $pMD);
  $s = file_get_contents('seguimiento.js');
  $T('link público: diseños B (mapa grande) y C (oscuro)', strpos($s, 'n-mgr') !== false && strpos($s, 'n-oscuro') !== false && strpos(file_get_contents('seguimiento.css'), 'body.n-oscuro') !== false);
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
