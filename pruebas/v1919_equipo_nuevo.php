<?php
/* 1.9.19: aviso de ingreso desde un equipo o una red que la cuenta no había usado. La primera vez no cuenta como «nuevo»; un equipo
   o red distinta sí; el mismo equipo en la misma red (aunque cambie el último número de la IP) no. Si el que entra es un coordinador,
   también se avisa al coordinador principal y queda en la bitácora. Uso: php pruebas/v1919_equipo_nuevo.php <srv> */
chdir($argv[1]); require 'lib/auth.php'; require_once 'lib/docs.php'; require_once 'lib/avisos.php';
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$u = 'p1919_' . getmypid(); ajuste_guardar('av_eq:' . $u, '');
$T('la primera vez de todas no se marca como equipo nuevo', av_es_nuevo($u, 'Windows · Chrome', '190.12.34.56') === false);
$T('el mismo equipo y red (otra IP del mismo bloque) no es nuevo', av_es_nuevo($u, 'Windows · Chrome', '190.12.34.99') === false);
$T('otra red es «equipo nuevo»', av_es_nuevo($u, 'Windows · Chrome', '201.55.1.2') === true);
$T('otro equipo es «equipo nuevo»', av_es_nuevo($u, 'Android · Chrome', '190.12.34.56') === true);
$T('después de verlo una vez ya no se repite el aviso', av_es_nuevo($u, 'Android · Chrome', '190.12.34.56') === false);
$T('IPv6: se usa el prefijo de la red', av_red('2800:e2:1:2:aaaa:bbbb::1') === '2800:e2:1:2');
$src = file_get_contents('lib/avisos.php');
$T('si es un coordinador avisa también al coordinador principal', strpos($src, "primer_admin_id()") !== false && strpos($src, "'Coordinador que entró desde un equipo nuevo'") !== false);
$T('queda en la bitácora (ingreso_equipo_nuevo)', strpos($src, "auditar('ingreso_equipo_nuevo'") !== false);
$T('el aviso ya no habla de «cambiar la clave» cuando es equipo nuevo (el sistema no usa claves)', strpos($src, 'cierre las demás sesiones en Seguridad de mi cuenta') !== false);
ajuste_guardar('av_eq:' . $u, '');
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
