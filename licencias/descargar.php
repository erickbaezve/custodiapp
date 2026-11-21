<?php
/* Entrega el ZIP de la actualización solo a instalaciones con licencia válida y no suspendida. */
require __DIR__ . '/lib.php';
// La clave viaja por POST o encabezado (no queda en los registros de acceso). El GET se mantiene solo para instalaciones antiguas.
$clave0 = trim((string) ($_POST['clave'] ?? $_SERVER['HTTP_X_LICENCIA'] ?? $_GET['clave'] ?? '')); $clave = str_starts_with($clave0, 'VIT-') ? $clave0 : strtoupper($clave0); /* 1.9.24: también la clave vitalicia */
$d = lic_leer(); $ok = false; $motivo = 'La clave de licencia no existe en el panel.';
foreach ($d['clientes'] as $c) if (hash_equals((string) $c['clave'], $clave) || (!empty($c['vit']) && hash_equals((string) $c['vit'], $clave))) { $e = lic_estado($c); $ok = !in_array($e['estado'], ['suspendida', 'vencida'], true) && (empty($d['actualizacion']['piloto']) || ($c['grupo'] ?? '') === 'piloto');
  $motivo = in_array($e['estado'], ['suspendida', 'vencida'], true) ? 'La licencia está ' . $e['estado'] . '.' : 'La versión está publicada solo para el grupo piloto.'; break; } /* 1.6.97: versión piloto solo para el grupo piloto */
$f = __DIR__ . '/datos/actualizacion.zip';
/* 1.9.27: se dice el motivo (antes solo «No autorizado» y el sistema mostraba «No se pudo descargar») */
if ($ok && !is_file($f)) { $ok = false; $motivo = 'El panel no tiene el archivo de la actualización: vuelva a publicarla.'; }
if (!$ok) { usleep(400000); http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit('No autorizado: ' . $motivo); }
header('Content-Type: application/zip'); header('Content-Length: ' . filesize($f)); header('Content-Disposition: attachment; filename="rastreo-actualizacion.zip"');
readfile($f);
