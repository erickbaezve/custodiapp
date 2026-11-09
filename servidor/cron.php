<?php
/* Tarea programada (opcional, recomendada). En cPanel → Trabajos de cron, cada 15 minutos:
   php /home/SU_USUARIO/public_html/cron.php
   Hace: reintenta correos y Telegram pendientes, respaldo diario y verificación de licencia. */
$__ck = (string) getenv('RCC_CRON_CLAVE'); // sin clave configurada, por web no se ejecuta nunca (antes aceptaba clave=-)
if (PHP_SAPI !== 'cli' && ($__ck === '' || strlen($__ck) < 16 || !hash_equals($__ck, (string) ($_GET['clave'] ?? '')))) { http_response_code(403); exit('Solo por cron.'); }
require_once __DIR__ . '/lib/correo.php';
require_once __DIR__ . '/lib/respaldo.php';
require_once __DIR__ . '/lib/licencia.php';
if (!instalado()) exit("No instalado\n");
$r = correo_procesar_cola(20); echo 'Correos procesados: ' . count($r) . "\n";
$b = respaldo_auto(); echo 'Respaldo: ' . ($b ?: 'al día') . "\n";
require_once __DIR__ . '/lib/limpieza.php'; $lm = limpieza_auto(); $cp = chats_purgar_auto(); echo 'Chats borrados (48 h): ' . $cp . "\n";
echo 'Limpieza: ' . ($lm ? 'ejecutada' : 'no toca') . "\n";
$l = licencia_estado(); echo 'Licencia: ' . ($l['estado'] ?? '-') . "\n";
