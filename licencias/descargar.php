<?php
/* Entrega el ZIP de la actualización solo a instalaciones con licencia válida y no suspendida. */
require __DIR__ . '/lib.php';
// La clave viaja por POST o encabezado (no queda en los registros de acceso). El GET se mantiene solo para instalaciones antiguas.
$clave = strtoupper(trim((string) ($_POST['clave'] ?? $_SERVER['HTTP_X_LICENCIA'] ?? $_GET['clave'] ?? ''))); $d = lic_leer(); $ok = false;
foreach ($d['clientes'] as $c) if (hash_equals((string) $c['clave'], $clave)) { $e = lic_estado($c); $ok = !in_array($e['estado'], ['suspendida', 'vencida'], true) && (empty($d['actualizacion']['piloto']) || ($c['grupo'] ?? '') === 'piloto'); break; } /* 1.6.97: versión piloto solo para el grupo piloto */
$f = __DIR__ . '/datos/actualizacion.zip';
if (!$ok || !is_file($f)) { usleep(400000); http_response_code(403); exit('No autorizado.'); }
header('Content-Type: application/zip'); header('Content-Length: ' . filesize($f)); header('Content-Disposition: attachment; filename="rastreo-actualizacion.zip"');
readfile($f);
