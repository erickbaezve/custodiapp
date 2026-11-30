<?php
/* 1.9.107 (captura del dueño: tres reportes con «7.661782,-72.596685» como ubicación): la ubicación en coordenadas o genérica
   se reemplaza por el nombre del lugar. Uso: php pruebas/v19107_ubicacion_nombre.php <srv> */
chdir($argv[1]); putenv('RCC_GEO_BASE=http://127.0.0.1:9'); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/lugar.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$cat = doc_get('catalogo/general') ?: []; $cat['puntos'] = array_merge((array) ($cat['puntos'] ?? []), [['nombre' => 'Comprando JALEAS', 'coords' => '7.661782,-72.596685']]); doc_put('catalogo/general', $cat, 'prueba');
$T('coordenadas como ubicación son genéricas', lugar_es_generico('7.661782,-72.596685') && lugar_es_generico('Ubicación adjunta') && lugar_es_generico('') && !lugar_es_generico('Peaje Tazón'));
$r = lugar_corregir(['ubicacion' => '7.661782,-72.596685', 'coords' => '']);
$T('se reemplazan por el punto del catálogo cercano (sin internet)', $r['ubicacion'] === 'Comprando JALEAS' && $r['coords'] !== '');
$r2 = lugar_corregir(['ubicacion' => 'Ubicación adjunta', 'coords' => '7.66179,-72.59669']);
$T('«Ubicación adjunta» también toma el nombre', $r2['ubicacion'] === 'Comprando JALEAS');
$r3 = lugar_corregir(['ubicacion' => 'Calle 9, Durania', 'coords' => '7.661782,-72.596685']);
$T('un nombre escrito por la persona no se cambia', $r3['ubicacion'] === 'Calle 9, Durania');
$r4 = lugar_corregir(['ubicacion' => '1.0,1.0', 'coords' => '']);
$T('lejos de todo y sin internet: se deja como estaba', $r4['ubicacion'] === '1.0,1.0');
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
