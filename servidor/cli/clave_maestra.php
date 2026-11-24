<?php
/* 1.9.68 (auditoría INF-03): custodia de la clave maestra. Solo por consola en el servidor (nunca por la web: esta carpeta está bloqueada
   y el archivo se niega a correr fuera de la consola).
     php cli/clave_maestra.php huella     → huella para comparar con la copia guardada fuera del servidor (no muestra la clave)
     php cli/clave_maestra.php exportar   → muestra la clave en formato «b64:…» para guardarla fuera del servidor o pasarla a
                                            RCC_CLAVE_MAESTRA (misma clave: los respaldos y secretos siguen abriéndose)
     php cli/clave_maestra.php origen     → de dónde se lee (variable de entorno o archivo datos/.clave_maestra)
   Procedimiento completo (custodia, recuperación y rotación): docs/RESPALDOS.md §Clave maestra. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__)); require 'lib/config.php'; require_once 'lib/db.php';
$op = $argv[1] ?? 'huella';
$env = getenv('RCC_CLAVE_MAESTRA'); $origen = $env ? 'variable de entorno RCC_CLAVE_MAESTRA' . (str_starts_with($env, 'b64:') ? ' (formato b64)' : ' (texto, derivado con SHA-256)') : 'archivo datos/.clave_maestra';
$k = clave_maestra(); $huella = substr(hash('sha256', 'huella|' . hash_hmac('sha256', 'custodiapp-respaldo-v1', $k, true)), 0, 16);
if ($op === 'huella') { echo "Huella: $huella\nOrigen: $origen\n"; exit(0); }
if ($op === 'origen') { echo $origen . "\n"; exit(0); }
if ($op === 'exportar') {
    fwrite(STDERR, "ATENCIÓN: lo siguiente abre TODOS los respaldos y secretos. Guárdelo fuera del servidor (gestor de contraseñas o papel en\ncaja fuerte) y no lo pegue en chats ni correos. Huella: $huella\n\n");
    echo 'b64:' . base64_encode($k) . "\n"; exit(0);
}
fwrite(STDERR, "Uso: php cli/clave_maestra.php huella|exportar|origen\n"); exit(2);
