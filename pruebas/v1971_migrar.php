<?php
/* 1.9.71 (misión final, fase 5): php cli/migrar.php deja el esquema al día, se puede correr varias veces y no borra datos; la carpeta cli/
   no se sirve por la web. Uso: php pruebas/v1971_migrar.php <srv> */
$srv = realpath($argv[1]); $ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
chdir($srv); require 'lib/auth.php'; $antes = (int) q1('SELECT COUNT(*) n FROM docs')['n'];
exec('cd ' . escapeshellarg($srv) . ' && php cli/migrar.php 2>&1', $o1, $r1); exec('cd ' . escapeshellarg($srv) . ' && php cli/migrar.php 2>&1', $o2, $r2);
$T('cli/migrar.php termina bien y dice que el esquema está al día', $r1 === 0 && strpos(implode("\n", $o1), 'el esquema está al día') !== false);
$T('…y se puede correr otra vez sin error (idempotente)', $r2 === 0 && strpos(implode("\n", $o2), 'el esquema está al día') !== false);
$T('…sin borrar ni agregar datos', (int) q1('SELECT COUNT(*) n FROM docs')['n'] === $antes);
$T('cli/migrar.php se niega a correr fuera de la consola', strpos(file_get_contents($srv . '/cli/migrar.php'), "if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }") !== false && strpos((string) @file_get_contents($srv . '/cli/.htaccess'), 'Require all denied') !== false);
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
