<?php
/* 1.9.68 (auditoría INF-03): custodia de la clave maestra. Solo por consola en el servidor (nunca por la web: esta carpeta está bloqueada
   y el archivo se niega a correr fuera de la consola).
     php cli/clave_maestra.php huella     → huella para comparar con la copia guardada fuera del servidor (no muestra la clave)
     php cli/clave_maestra.php exportar   → muestra la clave en formato «b64:…» para guardarla fuera del servidor o pasarla a
                                            RCC_CLAVE_MAESTRA (misma clave: los respaldos y secretos siguen abriéndose)
     php cli/clave_maestra.php origen     → de dónde se lee (variable de entorno o archivo datos/.clave_maestra)
     php cli/clave_maestra.php rotar --si → 1.9.69: cambia la clave y vuelve a cifrar secretos y respaldos (ver docs/RESPALDOS.md).
     php cli/clave_maestra.php recuperar  → 1.9.72 (INF-05): termina o deshace una rotación que se cortó a la mitad (nunca deja mezcla).
                                            Si la clave va por variable: RCC_CLAVE_MAESTRA_NUEVA=b64:… php cli/clave_maestra.php rotar --si
   Procedimiento completo (custodia, recuperación y rotación): docs/RESPALDOS.md §Clave maestra. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('RCC_ROTACION', 1); // 1.9.72: esta consola trabaja aunque haya una rotación en curso (la web y el cron, no)
chdir(dirname(__DIR__)); require_once 'lib/config.php'; require_once 'lib/db.php';
$op = $argv[1] ?? 'huella';
if ($op === 'recuperar') {
    require_once 'lib/auth.php'; require_once 'lib/rotar_clave.php';
    try { $r = rotacion_recuperar(function ($m) { echo $m . "\n"; }); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
    if ($r === 'sin_pendiente') echo "No hay ninguna rotación pendiente.\n";
    exit($r === 'esperando_variable' ? 3 : 0);
}
if (is_file(rotacion_diario()) && $op !== 'rotar') fwrite(STDERR, "ATENCIÓN: hay una rotación de la clave sin terminar y el sistema está en mantenimiento. Ejecute: php cli/clave_maestra.php recuperar\n\n");
$env = getenv('RCC_CLAVE_MAESTRA'); $origen = $env ? 'variable de entorno RCC_CLAVE_MAESTRA' . (str_starts_with($env, 'b64:') ? ' (formato b64)' : ' (texto, derivado con SHA-256)') : 'archivo datos/.clave_maestra';
$k = clave_maestra(); $huella = substr(hash('sha256', 'huella|' . hash_hmac('sha256', 'custodiapp-respaldo-v1', $k, true)), 0, 16);
if ($op === 'huella') { echo "Huella: $huella\nOrigen: $origen\n"; exit(0); }
if ($op === 'origen') { echo $origen . "\n"; exit(0); }
if ($op === 'exportar') {
    fwrite(STDERR, "ATENCIÓN: lo siguiente abre TODOS los respaldos y secretos. Guárdelo fuera del servidor (gestor de contraseñas o papel en\ncaja fuerte) y no lo pegue en chats ni correos. Huella: $huella\n\n");
    echo 'b64:' . base64_encode($k) . "\n"; exit(0);
}
if ($op === 'rotar') {
    if (($argv[2] ?? '') !== '--si') { fwrite(STDERR, "Rotar la clave cambia el cifrado de los secretos y de TODOS los respaldos. Antes guarde la clave actual\n(php cli/clave_maestra.php exportar). Para hacerlo: php cli/clave_maestra.php rotar --si\n"); exit(2); }
    require_once 'lib/auth.php'; require_once 'lib/rotar_clave.php';
    if ($env) { $nv = (string) getenv('RCC_CLAVE_MAESTRA_NUEVA'); $kn = str_starts_with($nv, 'b64:') ? base64_decode(substr($nv, 4), true) : false;
        if (!$kn || strlen($kn) !== 32) { fwrite(STDERR, "La clave actual viene de la variable RCC_CLAVE_MAESTRA: pase la nueva en RCC_CLAVE_MAESTRA_NUEVA=b64:… (32 bytes;\nla crea con: head -c 32 /dev/urandom | base64) y al terminar póngala en RCC_CLAVE_MAESTRA y reinicie.\n"); exit(2); }
        $arch = null; } else { $kn = random_bytes(32); $arch = __DIR__ . '/../datos/.clave_maestra'; }
    try { $r = rotar_clave_maestra($kn, $arch, function ($m) { fwrite(STDERR, $m . "\n"); }); }
    catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
    echo "Listo. Base: {$r['base']} valores · config.local.php: {$r['config']} · respaldos: {$r['respaldos']} (secretos de adentro: {$r['internos']})\nHuella vieja {$r['huella_vieja']} → nueva {$r['huella_nueva']}\n";
    if ($r['sin_abrir']) echo "Aviso: {$r['sin_abrir']} secreto(s) dentro de respaldos viejos no abren ni con la clave actual (vienen de una rotación anterior a 1.9.72); quedaron como estaban.\n";
    echo "Respaldo de seguridad con la clave VIEJA: datos/respaldos/{$r['respaldo_previo']} (bórrelo cuando compruebe que todo funciona).\n";
    if ($arch) { fwrite(STDERR, "\nGUARDE YA la clave nueva fuera del servidor (gestor de contraseñas o papel en caja fuerte):\n"); echo 'b64:' . base64_encode($kn) . "\n"; }
    else echo "AHORA ponga la clave nueva en RCC_CLAVE_MAESTRA (docker/.env) y reinicie: hasta entonces el sistema responde «mantenimiento» y no guarda nada con la clave anterior.\n";
    exit(0);
}
fwrite(STDERR, "Uso: php cli/clave_maestra.php huella|exportar|origen|rotar --si|recuperar\n"); exit(2);
