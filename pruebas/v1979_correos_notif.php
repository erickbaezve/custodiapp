<?php
/* 1.9.79: todas las notificaciones con el diseño nuevo. Formulario de contacto y «Pago reportado» con la plantilla del sistema; el aviso
   «Se actualizó el sistema» se envía con el código nuevo (queda pendiente si la petición todavía corre la versión anterior); correos del
   panel de licencias (código, ingreso, avisos, contacto, prueba, facturas, difusión) con el mismo diseño y modo claro/oscuro.
   Uso: php pruebas/v1979_correos_notif.php <srv> */
$srv = realpath($argv[1]); $raiz = realpath(__DIR__ . '/..'); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo.php'; require_once 'lib/avisos.php'; require_once 'lib/version.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
try {
  $api = file_get_contents('api/index.php'); $lic = file_get_contents('lib/licencia.php');
  $T('el formulario de contacto (respaldo por correo) usa la plantilla nueva con los datos en tarjetas', strpos($api, "correo_plantilla('Nueva solicitud de contacto'") !== false && strpos($api, 'nl2br(htmlspecialchars($txt))') === false);
  $T('«Pago reportado» usa la plantilla nueva (verde, con monto, referencia y método)', strpos($lic, "correo_plantilla('Pago reportado'") !== false && strpos($lic, 'nl2br(htmlspecialchars($txt))') === false);
  $T('la versión en disco se lee del archivo (para saber si la petición corre código viejo)', av_version_disco() === RCC_VERSION);
  ajuste_guardar('av_crit_pend', json_encode(['a' => 'prueba_inexistente', 'd' => 'x', 'u' => null, 'ip' => '1.2.3.4', 'h' => 'hoy']));
  aviso_critico_pendiente();
  $T('el aviso pendiente se envía una sola vez y se borra', (string) ajuste('av_crit_pend', '') === '');
  $av = file_get_contents('lib/avisos.php');
  $T('al actualizar con código viejo en memoria, el aviso queda pendiente para la siguiente petición', strpos($av, "\$accion === 'actualizacion' && (\$vd = av_version_disco()) !== '' && \$vd !== RCC_VERSION") !== false && strpos($api, 'aviso_critico_pendiente()') !== false);
  // panel de licencias (se instala aparte)
  $_SERVER['HTTP_HOST'] = 'lic.ejemplo.com'; $_SERVER['SCRIPT_NAME'] = '/licencias/index.php';
  $out = shell_exec('php -r ' . escapeshellarg('$_SERVER["HTTP_HOST"]="lic.ejemplo.com";$_SERVER["SCRIPT_NAME"]="/l/index.php";chdir(' . var_export($raiz . '/licencias', true) . ');require "lib.php";require_once "seguridad.php";require_once "lic_oscuro.php";$d=["proveedor"=>["sistema"=>"Custodiapp","panel"=>["bar"=>"#16202b","a"=>"#f5a524"]]];'
    . 'echo json_encode(["c"=>lic_correo_html($d,"Código","<p>x</p>","",560,["tono"=>"info","etiqueta"=>"CÓDIGO DE SEGURIDAD","codigo"=>"481920","vence"=>"Vence en 5 minutos","filas"=>[["IP","1.2.3.4"]]]),"m"=>lic_correo_html($d,"Sin pago","<p>x</p>","",560,["tono"=>"alerta"]),"o"=>correo_modo_oscuro(lic_correo_html($d,"T","<p>x</p>"))]);'));
  $J = json_decode((string) $out, true) ?: [];
  $T('licencias: el código va dígito por dígito con «SU CÓDIGO», vencimiento y datos en tarjetas', isset($J['c']) && substr_count($J['c'], 'width:40px;height:52px') === 0 && substr_count($J['c'], '481920') === 1 && strpos($J['c'], 'user-select:all">481920</div>') !== false && strpos($J['c'], 'SU CÓDIGO') !== false && strpos($J['c'], 'Vence en 5 minutos') !== false && strpos($J['c'], 'class="ec"') !== false);
  $T('licencias: tono por evento (mora en rojo) y pie oscuro con el nombre del sistema', isset($J['m']) && strpos($J['m'], '#b3261e') !== false && strpos($J['m'], 'AVISO IMPORTANTE') !== false && strpos($J['m'], '>Custodiapp</b>') !== false);
  $T('licencias: modo claro y oscuro (lic_mail aplica las reglas del tema oscuro)', isset($J['o']) && strpos($J['o'], 'data-oscuro') !== false && strpos(file_get_contents($raiz . '/licencias/seguridad.php'), '$html = correo_modo_oscuro($html)') !== false);
  $T('licencias: lic_oscuro.php es la misma función que la del sistema', strpos(file_get_contents($raiz . '/licencias/lic_oscuro.php'), 'function correo_modo_oscuro') !== false && md5(preg_replace('/^.*?\*\/\s*/s', '', file_get_contents($raiz . '/licencias/lic_oscuro.php'), 1)) === md5(preg_replace('/^.*?\*\/\s*/s', '', file_get_contents('lib/correo_oscuro.php'), 1)));
  $s = file_get_contents($raiz . '/licencias/seguridad.php') . file_get_contents($raiz . '/licencias/lib.php') . file_get_contents($raiz . '/licencias/contacto.php');
  $T('licencias: código, ingreso, contacto y avisos pasan tono y etiqueta', strpos($s, '\'etiqueta\' => lic_ce($d, \'codigo\', \'etiqueta\', $vC)') !== false && strpos($s, '\'etiqueta\' => lic_ce($d, \'ingreso\', \'etiqueta\', $vI)') !== false && strpos($s, '\'etiqueta\' => lic_ce($d, \'contacto\', \'etiqueta\', $vK)') !== false /* 1.9.80: la etiqueta sale del catálogo editable */ && strpos($s, "['mora' => 'alerta', 'pago' => 'ok']") !== false);
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
