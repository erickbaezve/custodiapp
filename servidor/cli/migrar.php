<?php
/* 1.9.71 (misión final, fase 5): aplica TODOS los cambios de esquema de la versión instalada, en orden y sin borrar nada (solo crea
   tablas, columnas e índices que falten; es seguro correrlo varias veces). La app también los aplica sola al usarse; este comando lo hace
   de una vez después de actualizar y muestra el estado. Uso: php cli/migrar.php            (solo por consola en el servidor)
   Volver atrás: las versiones anteriores ignoran lo agregado (columnas y tablas nuevas), así que no hace falta deshacer nada; si aun así
   quiere quitarlo, el SQL de reversión está en docs/auditoria/MIGRACIONES.md. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__)); require 'lib/auth.php'; require_once 'lib/version.php'; require_once 'lib/gps.php';
$t0 = microtime(true); $motor = db()->getAttribute(PDO::ATTR_DRIVER_NAME);
echo "Custodiapp " . RCC_VERSION . " · motor: $motor\n";
crear_esquema(); echo "  tablas base: listas\n";
foreach (['esq_ses_rot', 'esq_ses_rot2', 'esq_ses_rot3', 'esq_odo2'] as $k) ajuste_guardar($k, ''); // fuerza a revisar todo otra vez
esquema_sesiones_rot(); echo "  sesiones: origen, rotado, sucesor, larga, familia, sesiones_revocadas e índices\n";
esquema_gps_asig(); esquema_gps_odo(); echo "  GPS: columnas de asignación y telemetría, gps_odo_anomalias (con valor_aprobado)\n";
$col = function ($t) use ($motor) { return $motor === 'sqlite' ? array_column(q("PRAGMA table_info($t)")->fetchAll(), 'name') : array_column(q("SHOW COLUMNS FROM $t")->fetchAll(), 'Field'); };
$falta = [];
foreach (['sesiones' => ['origen', 'rotado', 'sucesor', 'larga', 'familia'], 'gps_dispositivos' => ['telem', 'asig_tipo', 'intervalo'], 'gps_odo_anomalias' => ['valor_aprobado', 'estado', 'ultimo_valor']] as $t => $C) foreach ($C as $c) if (!in_array($c, $col($t), true)) $falta[] = "$t.$c";
$tablas = $motor === 'sqlite' ? array_column(q("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(), 'name') : array_column(q('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(), 'name');
foreach (['sesiones_revocadas', 'gps_odo_anomalias', 'docs', 'usuarios', 'fotos', 'ajustes', 'auditoria'] as $t) if (!in_array($t, $tablas, true)) $falta[] = "tabla $t";
if ($falta) { echo "FALTA: " . implode(', ', $falta) . "\n"; exit(1); }
printf("Listo en %.1f s: el esquema está al día (%d tablas).\n", microtime(true) - $t0, count($tablas)); exit(0);
