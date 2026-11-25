<?php
/* 1.9.78: modo claro y oscuro de todos los correos (reportes clásico, A, B, C, D, E; cumplidos; códigos y avisos del sistema).
   Cada correo sale con color-scheme «light dark» y reglas @media (prefers-color-scheme:dark) generadas a partir de sus propios colores;
   el texto queda legible (contraste WCAG ≥ 4.5 sobre las tarjetas oscuras), el código de barras sigue en blanco y negro, la firma y el
   logo conservan su fondo blanco y los botones de color no cambian. Uso: php pruebas/v1978_modo_oscuro.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo.php'; require_once 'lib/correo_oscuro.php'; require_once 'lib/docs_ejemplo.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
// reglas de un correo: clase → color
$reglas = function ($h) { preg_match('/<style data-oscuro="1">(.*?)<\/style>/s', $h, $m); $R = [];
    if ($m) { preg_match_all('/\.(dk[btd]\d+)\{(?:background|color|border-color):(#[0-9a-f]{6})/', $m[1], $x, PREG_SET_ORDER); foreach ($x as $y) $R[$y[1]] = $y[2]; } return $R; };
try {
  $h = correo_modo_oscuro('<meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light only"><div style="background:#ffffff;color:#16202b">x</div>');
  $T('el correo deja de pedir «solo claro» y trae reglas para el tema oscuro', strpos($h, 'content="light dark"') !== false && strpos($h, '@media (prefers-color-scheme:dark)') !== false && strpos($h, 'light only') === false);
  $T('aplicarlo dos veces no cambia nada', correo_modo_oscuro($h) === $h);
  $T('la tarjeta blanca pasa a #16202b y el texto principal a #e7ecf2', cos_fondo('#ffffff') === '#16202b' && cos_texto('#16202b') === '#e7ecf2' && cos_contraste('#e7ecf2', '#16202b') >= 7);
  $todos = true; $contr = true; $bar = true; $peor = 99; $det = '';
  foreach (['clasico', 'A', 'B', 'C', 'D', 'E'] as $t) foreach (['nov', 'cum'] as $k) {
    $x = docs_ejemplo_correo($k, $t)['html']; $R = $reglas($x);
    if (strpos($x, 'data-oscuro') === false || !$R) { $todos = false; $det .= " $t/$k sin reglas"; continue; }
    // cada texto aclarado se lee sobre la tarjeta oscura y sobre el fondo de la página oscura
    foreach ($R as $c => $v) if ($c[2] === 't') { $q = min(cos_contraste($v, '#16202b'), cos_contraste($v, '#0b1016')); $peor = min($peor, $q); if ($q < 4.5) { $contr = false; $det .= " $t/$k $c=$v"; } }
    if (strpos($x, 'background:#111111') !== false && strpos($x, 'class="bw') === false) { $bar = false; $det .= " $t/$k sin bw"; }
  }
  $T('los 12 correos de reporte y cumplido (clásico, A, B, C, D, E) traen modo oscuro' . $det, $todos);
  $T('todo texto aclarado se lee en oscuro (contraste mínimo ' . round($peor, 2) . ' ≥ 4.5)', $contr);
  $T('el código de barras de la guía va en una caja «bw» que sigue en blanco y negro', $bar);
  $x = docs_ejemplo_correo('cum', 'A')['html'];
  $T('la firma (imagen) conserva su fondo blanco: las imágenes no reciben clases de fondo', !preg_match('/<img[^>]*class="[^"]*dkb/', $x));
  $b = correo_modo_oscuro('<a href="#" style="display:inline-block;background-color:#b3261e;color:#ffffff">Ver</a><a href="#" style="background:#e08a00;color:#16202b">Seguir</a>');
  $T('los botones de color se quedan como están (ni el fondo ni el texto cambian)', strpos($b, 'class=') === false);
  $i = correo_modo_oscuro('<img src="https://x/icons/correo/tel-k.png" style="width:18px"><img class="lg" src="https://x/logo.png">');
  $T('los iconos oscuros se invierten en oscuro y el logo lleva fondo blanco', strpos($i, 'class="ibk"') !== false && strpos($i, 'img.ibk{filter:invert(1)') !== false && strpos($i, 'img.lg{background:#ffffff') !== false);
  $c = correo_modo_oscuro(correo_codigo_html('Código para actualizar el sistema', '482913', 'texto', ['tono' => 'info']));
  $R = $reglas($c); $bordes = array_filter($R, fn($v, $k) => $k[2] === 'd', ARRAY_FILTER_USE_BOTH);
  $T('correos del sistema: el código y sus casillas se ven en oscuro (bordes visibles)', strpos($c, 'data-oscuro') !== false && in_array('#6b7a8b', $bordes, true));
  $T('todo correo pasa por el modo oscuro al enviarse (correo_transporte) y el ejemplo del panel también', strpos(file_get_contents('lib/correo.php'), '$html = correo_modo_oscuro($html)') !== false && strpos(file_get_contents('lib/docs_ejemplo.php'), 'correo_modo_oscuro(') !== false);
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
