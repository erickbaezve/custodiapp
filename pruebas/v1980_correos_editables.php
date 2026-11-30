<?php
/* 1.9.80: todos los correos editables («Correos del sistema»): textos es/en/pt con variables, activar/desactivar, copias y diseño
   (Tarjetas, Franja de color, Minimalista) con color propio. Uso: php pruebas/v1980_correos_editables.php <srv> */
$srv = realpath($argv[1]); chdir($srv); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/correo.php'; require_once 'lib/avisos.php'; require_once 'lib/correos_editables.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
try {
  $C = ce_catalogo(); $cod = array_filter($C, fn($x, $k) => strpos($k, 'cod_') === 0, ARRAY_FILTER_USE_BOTH);
  $T('el catálogo tiene los 24 correos (servicio, seguridad, 13 códigos, sistema)', count($C) === 24 && count($cod) === 13 && isset($C['reporte'], $C['cumplido'], $C['panico'], $C['inicio'], $C['equipo_nuevo'], $C['coord_equipo'], $C['ataque'], $C['critico'], $C['respaldo'], $C['prueba_salida'], $C['difusion']));
  $T('los códigos no se pueden apagar ni llevar copias; el pánico no se puede apagar', !array_filter($cod, fn($x) => !empty($x['apagar']) || !empty($x['copias'])) && empty($C['panico']['apagar']) && !empty($C['panico']['copias']));
  $P = ce_catalogo_publico(); $ini = array_values(array_filter($P, fn($x) => $x['clave'] === 'inicio'))[0];
  $T('la pantalla recibe los textos originales en español, inglés y portugués', $ini['textos']['titulo'][1] === 'Sign-in to your account' && $ini['textos']['titulo'][2] === 'Acesso à sua conta' && strpos($ini['textos']['texto'][0], '{nombre}') !== false);
  ce_borrador(['inicio' => ['on' => false, 'cc' => ['jefe@x.com', 'malo', 'JEFE@x.com', 'a@x.com', 'b@x.com', 'c@x.com', 'd@x.com', 'e@x.com'], 'es' => ['asunto' => "Hola {nombre}\nlínea", 'titulo' => str_repeat('x', 300), 'texto' => "Uno\n\nDos <b>tres</b>"], 'en' => ['titulo' => 'Hi {usuario}']],
    'cod_ingreso' => ['on' => false, 'cc' => ['x@x.com'], 'es' => ['titulo' => 'Su código es {codigo}', 'asunto' => 'Código {codigo} de {empresa}']]]);
  $T('el texto editado usa las variables, el asunto queda en una línea y el largo se limita', ce_txt('inicio', 'asunto', 'es', 'orig', ['nombre' => 'Ana']) === 'Hola Ana línea' && mb_strlen(ce_txt('inicio', 'titulo', 'es', 'o')) === 120 && ce_txt('inicio', 'titulo', 'en', 'o', ['usuario' => 'ana']) === 'Hi ana');
  $T('campo vacío o idioma sin texto = el original', ce_txt('inicio', 'etiqueta', 'es', 'ORIGINAL') === 'ORIGINAL' && ce_txt('inicio', 'titulo', 'pt', 'Acesso') === 'Acesso');
  $T('copias: solo correos válidos, sin repetir, máximo 5', ce_copias('inicio') === ['jefe@x.com', 'a@x.com', 'b@x.com', 'c@x.com', 'd@x.com']);
  $T('apagado: ce_enviar no envía', ce_activo('inicio') === false && ce_enviar('inicio', ['u@x.com'], 'a', 'b', '<p>c</p>') === false);
  $T('los códigos siguen activos y sin copias aunque se intente cambiarlos', ce_activo('cod_ingreso') === true && ce_copias('cod_ingreso') === []);
  [$as, $tx, $h] = cod_correo('ingreso', '482913', 'es', ['usuario' => 'Ana']);
  $T('1.9.108: el código va una sola vez, grande y fácil de copiar (sin casillas repetidas)', substr_count($h, 'width:42px;height:54px') === 0 && substr_count($h, '-webkit-user-select:all') === 1 && strpos($h, 'user-select:all">482913</div>') !== false && strpos($h, 'mantenga presionado') !== false);
  $ic = correo_plantilla('T', '<p>x</p>', 'alerta', []);
  $T('el ícono del aviso es un círculo sólido centrado (celda con valign=middle, símbolo blanco) y no un texto con line-height', strpos($ic, 'height="44" align="center" valign="middle"') !== false && strpos($ic, 'background-color:#b3261e;color:#ffffff') !== false && strpos($ic, 'line-height:44px') === false);
  $T('el correo del código usa el título y el asunto editados', strpos($h, 'Su código es 482913') !== false && strpos($as, 'Código 482913 de') === 0);
  [$as, $h] = ce_vista('inicio', 'es');
  $T('el mensaje se escapa (sin HTML del coordinador) y respeta los párrafos', strpos($h, '&lt;b&gt;tres&lt;/b&gt;') !== false && strpos($h, '<b>tres</b>') === false && strpos($h, '>Uno</p>') !== false);
  ce_borrador([], ['dis' => 'franja', 'color' => '#7c3aed']); $f = correo_plantilla('T', '<p>x</p>', 'alerta', [['A', 'B']]);
  ce_borrador([], ['dis' => 'minimal']); $m = correo_plantilla('T', '<p>x</p>', 'ok', [['A', 'B']]);
  ce_borrador([], ['dis' => 'raro', 'color' => 'red']); $t = correo_plantilla('T', '<p>x</p>', 'info', [['A', 'B']]);
  $T('diseños: Franja (banda del color del tono y acento propio), Minimalista (líneas) y Tarjetas por omisión', strpos($f, 'background-color:#b3261e;padding:18px 24px') !== false && strpos($f, '#7c3aed') !== false && strpos($m, 'width:40%;vertical-align:top') !== false && strpos($m, 'class="ec"') === false && strpos($t, 'class="ec"') !== false && strpos($t, 'red') === false);
  ce_borrador(['reporte' => ['es' => ['asunto' => 'Guía {guia} · {cliente}']]], []); [$as] = ce_vista('reporte', 'es');
  $T('el asunto del reporte se puede editar con variables', $as === 'Guía EJ-261124-001 · Cliente de ejemplo');
  // lo guardado en config/general → correosTx (config/general.correos es otra cosa: la lista de correos de destino)
  $g0 = doc_get('config/general') ?: []; $tx = tx_ini(); doc_put('config/general', $g0 + ['correos' => ['lista@x.com']] + [], 'prueba');
  $g = doc_get('config/general'); $g['correosTx'] = ['respaldo' => ['on' => false]]; doc_put('config/general', $g, 'prueba'); if ($tx) tx_ok(); ce_cfg(false);
  $T('se lee de config/general → correosTx sin confundirse con la lista «correos»', ce_activo('respaldo') === false && ce_activo('inicio') === true);
  $tx = tx_ini(); doc_put('config/general', $g0, 'prueba'); if ($tx) tx_ok(); ce_cfg(false);
  $api = file_get_contents('api/extra.php'); $co = file_get_contents('lib/correo.php');
  $T('la API (catálogo, vista previa y prueba) es solo para coordinadores', preg_match("/case 'correos_catalogo': \\{[^\\n]*\\n\\s*solo_admin\\(\\)/", $api) && preg_match("/case 'correos_vista': \\{[^\\n]*\\n\\s*solo_admin\\(\\)/", $api) && preg_match("/case 'correos_prueba': \\{[^\\n]*\\n\\s*solo_admin\\(\\)/", $api));
  $T('las copias de reportes se calculan en el servidor (no se confía en lo que manda la app)', strpos($co, "ce_copias((string) \$a['clave'])") !== false && strpos($co, "(array) (\$a['cc'] ?? [])") === false);
  $s = file_get_contents('lib/avisos.php') . file_get_contents('lib/panico.php') . file_get_contents('lib/respaldo.php') . file_get_contents('lib/mensajeria.php') . file_get_contents('lib/tg_mas.php');
  $T('cada envío usa su correo editable (inicio, equipo nuevo, coordinador, ataque, crítico, pánico, respaldo, códigos)', strpos($s, "'inicio', \$vI") !== false && strpos($s, "'equipo_nuevo', \$vI") !== false && strpos($s, "'coord_equipo', \$vI") !== false && strpos($s, "'ataque', [") !== false && strpos($s, "'critico', [") !== false && strpos($s, "ce_enviar('panico'") !== false && strpos($s, "ce_enviar('respaldo'") !== false && substr_count($s, 'cod_correo(') >= 3);
} catch (Throwable $x) { $T('error inesperado: ' . $x->getMessage() . ' ' . $x->getFile() . ':' . $x->getLine(), false); }
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
