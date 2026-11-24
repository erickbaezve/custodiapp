<?php
/* 1.9.50: «Copia en Google Drive» con MySQL/MariaDB. La tabla gd_copias se creaba sin intercalación y tomaba la del servidor
   (MySQL 8: utf8mb4_0900_ai_ci); el cruce con «fotos» (utf8mb4_unicode_ci) daba «1267 Illegal mix of collations».
   Levanta un MariaDB temporal con otra intercalación por defecto, reproduce el error con la tabla vieja y comprueba que se repara sola.
   Uso: php pruebas/v1950_gdrive_mysql.php */
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK   ' : 'FALLA') . " $m\n"; };
$bin = trim((string) shell_exec('command -v mariadbd || command -v mysqld')); $ini = trim((string) shell_exec('command -v mariadb-install-db || command -v mysql_install_db'));
if (!$bin || !$ini) { echo "OK    (sin MariaDB/MySQL en este equipo: se omite)\n\n1/1\n"; exit(0); }
$D = sys_get_temp_dir() . '/rcc_my_' . bin2hex(random_bytes(3)); mkdir($D); $S = "$D/my.sock";
exec(escapeshellarg($ini) . " --no-defaults --datadir=$D/data --user=root --auth-root-authentication-method=socket > $D/ini.log 2>&1", $o, $rc);
$pr = proc_open([$bin, '--no-defaults', "--datadir=$D/data", "--socket=$S", '--skip-networking', '--user=root', '--character-set-server=utf8mb4', '--collation-server=utf8mb4_general_ci', "--pid-file=$D/p.pid"], [1 => ['file', "$D/srv.log", 'w'], 2 => ['file', "$D/srv.log", 'a']], $pp);
$pdo = null; for ($i = 0; $i < 60 && !$pdo; $i++) { usleep(250000); try { $pdo = new PDO("mysql:unix_socket=$S", 'root', ''); } catch (Throwable $e) {} }
$fin = function () use ($pr, $D) { proc_terminate($pr); proc_close($pr); exec('rm -rf ' . escapeshellarg($D)); };
if (!$pdo) { $T('MariaDB temporal arrancó', false); echo @file_get_contents("$D/srv.log"); $fin(); echo "\n$ok/$n\n"; exit(1); }
$pdo->exec('CREATE DATABASE rcc'); // toma la intercalación por defecto del servidor (como MySQL 8 con la suya)
putenv("RCC_DB_DSN=mysql:unix_socket=$S;dbname=rcc;charset=utf8mb4"); putenv('RCC_DB_USUARIO=root'); putenv('RCC_DB_CLAVE=');
require __DIR__ . '/../servidor/lib/gdrive.php';
try { crear_esquema(); $T('esquema del sistema creado en MariaDB', true); } catch (Throwable $e) { $T('esquema del sistema creado en MariaDB: ' . $e->getMessage(), false); }
q("INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)", [str_repeat('a', 32), 'local', 'x.jpg', 'image/jpeg', 10, 'u', ahora_ms(), 'reportes']);
// la tabla como la dejaba la 1.9.48 / 1.9.49
db()->exec("CREATE TABLE gd_copias (tipo VARCHAR(10) NOT NULL, ref VARCHAR(64) NOT NULL, drive_id VARCHAR(200) NOT NULL, md5 VARCHAR(40) NULL, t BIGINT NOT NULL, PRIMARY KEY (tipo, ref)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
ajuste_guardar('gd_esq', '1');
$sql = "SELECT f.id FROM fotos f LEFT JOIN gd_copias g ON g.tipo='foto' AND g.ref=f.id WHERE g.ref IS NULL";
$err = ''; try { q($sql)->fetchAll(); } catch (Throwable $e) { $err = $e->getMessage(); }
$T('con la tabla vieja se reproduce el error 1267 del celular', strpos($err, '1267') !== false);
gd_esquema();
$col = q1("SELECT TABLE_COLLATION c FROM information_schema.TABLES WHERE TABLE_SCHEMA='rcc' AND TABLE_NAME='gd_copias'")['c'] ?? '';
$T("la tabla se repara sola a utf8mb4_unicode_ci ($col)", $col === 'utf8mb4_unicode_ci');
$err = ''; $L = []; try { $L = q($sql)->fetchAll(); } catch (Throwable $e) { $err = $e->getMessage(); }
$T('el cruce fotos ↔ copias funciona' . ($err ? ": $err" : ''), $err === '' && count($L) === 1);
$e2 = ''; try { gd_estado(); } catch (Throwable $e) { $e2 = $e->getMessage(); } $T('el estado de la copia abre sin error' . ($e2 ? ": $e2" : ''), $e2 === '');
$T('la reparación queda anotada (no se repite)', ajuste('gd_esq') === '2');
// instalación nueva: se crea ya con la intercalación correcta
db()->exec('DROP TABLE gd_copias'); q("DELETE FROM ajustes WHERE clave='gd_esq'");
// la marca estática de gd_esquema ya está puesta en este proceso: la creación se prueba en otro
$out = shell_exec('RCC_DB_DSN=' . escapeshellarg("mysql:unix_socket=$S;dbname=rcc;charset=utf8mb4") . ' RCC_DB_USUARIO=root php -r ' . escapeshellarg('require "' . __DIR__ . '/../servidor/lib/gdrive.php"; gd_esquema(); echo q1("SELECT TABLE_COLLATION c FROM information_schema.TABLES WHERE TABLE_SCHEMA=\'rcc\' AND TABLE_NAME=\'gd_copias\'")["c"];') . ' 2>&1');
$T('instalación nueva: gd_copias nace con utf8mb4_unicode_ci (' . trim((string) $out) . ')', trim((string) $out) === 'utf8mb4_unicode_ci');
$fin(); echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
