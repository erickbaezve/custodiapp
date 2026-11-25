<?php
/* 1.9.72 (BAK-05): la restauración repone TODO lo que trae el respaldo y nada del estado propio del servidor.
   Antes: los ajustes y los chats de Telegram iban en el respaldo pero no se restauraban, y la app de códigos (TOTP) ni se respaldaba.
   Comprueba con el formato por bloques (RCCENC2) y con el anterior (arreglo, RCCENC1):
   - ajustes de configuración, vínculos de Telegram por usuario, passkeys y app de códigos vuelven a como estaban en el respaldo;
   - los ajustes creados después del respaldo desaparecen; los chats de Telegram vuelven a los del respaldo;
   - el estado propio del servidor NO vuelve atrás: ancla de la auditoría, desplazamiento del bot de Telegram, migraciones, estado de
     los respaldos, contadores de intentos;
   - un respaldo anterior a 1.9.72 (sin TOTP) conserva la app de códigos actual de cada usuario.
   Trabaja sobre una COPIA del servidor con una base NUEVA (SQLite, o una base rccp_* aparte en MySQL/MariaDB) y la borra al final.
   Uso: php pruebas/v1972_restaurar_completo.php <srv> */
$srv = realpath($argv[1]);
$ok = 0; $n = 0; $T = function ($m, $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'OK    ' : 'FALLA ') . $m . "\n"; };
$tmp = sys_get_temp_dir() . '/rcc_rest_' . getmypid(); $d = $tmp . '/srv'; $base = 'rccp_rest_' . getmypid(); $cfg0 = null;
$sh = function ($code) use ($d) { $f = $d . '/_t.php'; file_put_contents($f, "<?php\nchdir(__DIR__); require 'lib/auth.php'; require_once 'lib/respaldo.php';\n" . $code);
  $o = (string) shell_exec('php ' . escapeshellarg($f) . ' 2>&1'); @unlink($f); return $o; };
$J = fn($o) => json_decode((string) substr($o, (int) strpos($o, '{')), true) ?: ['_salida' => $o];
try {
  @mkdir($tmp, 0700, true); shell_exec('cp -R ' . escapeshellarg($srv) . ' ' . escapeshellarg($d)); shell_exec('rm -rf ' . escapeshellarg($d . '/datos') . ' && mkdir -p ' . escapeshellarg($d . '/datos/respaldos'));
  @copy($srv . '/datos/.clave_maestra', $d . '/datos/.clave_maestra');
  $cfg0 = include $d . '/config.local.php'; $c = $cfg0;
  if (str_starts_with((string) ($c['db_dsn'] ?? ''), 'sqlite:')) $c['db_dsn'] = 'sqlite:' . $d . '/datos/rest.sqlite';
  else { $sh('db()->exec("DROP DATABASE IF EXISTS ' . $base . '"); db()->exec("CREATE DATABASE ' . $base . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");'); $c['db_nombre'] = $base; } // con la conexión del servidor (la clave va cifrada en la configuración)
  file_put_contents($d . '/config.local.php', "<?php return " . var_export($c, true) . ";\n");
  $o = $J($sh('crear_esquema(); require_once "lib/telegram.php"; tg_esquema();
    $a = nuevo_id(); $b = nuevo_id(); $t = ahora_ms();
    foreach ([[$a, "admin", "coord1"], [$b, "operador", "oper1"]] as $u) q("INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,1)", [$u[0], $u[1], $u[2], "", "Usuario " . $u[2], $t]);
    q("UPDATE usuarios SET totp=? WHERE id=?", [cifrar("TOTPDELRESPALDO1"), $a]);
    $tx = tx_ini(); doc_put("config/general", ["marca" => ["nombre" => "Empresa"]], "p"); if ($tx) tx_ok();
    ajuste_guardar("bot_cfg", json_encode(["tg" => true, "v" => "respaldo"])); ajuste_guardar("passkeys:" . $a, "[\"pk-respaldo\"]"); ajuste_guardar("tgsu:" . $b, "111");
    ajuste_guardar("api_claves", "[\"hash-respaldo\"]"); ajuste_guardar("aud_ancla", "ancla-vieja"); ajuste_guardar("telegram_offset", "100"); ajuste_guardar("esquema_v", "5");
    q("INSERT INTO telegram_chats (chat_id, usuario, telefono, nombre, actualizado) VALUES (?,?,?,?,?)", ["111", "oper1", "0414", "Oper", $t]);
    $nd = respaldo_crear("prueba"); $arr = respaldo_datos();
    echo json_encode(["a" => $a, "b" => $b, "nd" => $nd, "arr" => base64_encode(gzencode(json_encode($arr)))]);'));
  $T('preparación: base nueva con usuarios, app de códigos, ajustes y chat de Telegram; respaldo creado', !empty($o['nd']));
  // después del respaldo cambia todo
  $cambiar = '$a = "' . ($o['a'] ?? '') . '"; $b = "' . ($o['b'] ?? '') . '";
    q("UPDATE usuarios SET totp=? WHERE id=?", [cifrar("TOTPNUEVO0000000"), $a]);
    ajuste_guardar("bot_cfg", json_encode(["tg" => false, "v" => "despues"])); ajuste_guardar("passkeys:" . $a, "[]"); ajuste_guardar("tgsu:" . $b, ""); ajuste_guardar("ajuste_nuevo", "x");
    ajuste_guardar("aud_ancla", "ancla-actual"); ajuste_guardar("telegram_offset", "250"); ajuste_guardar("esquema_v", "9"); ajuste_guardar("lim:prueba", "3");
    q("DELETE FROM telegram_chats"); q("INSERT INTO telegram_chats (chat_id, usuario, telefono, nombre, actualizado) VALUES (?,?,?,?,?)", ["222", "otro", null, "Otro", ahora_ms()]);';
  $leer = '$a = "' . ($o['a'] ?? '') . '"; $b = "' . ($o['b'] ?? '') . '";
    echo json_encode(["totp" => descifrar((string) q1("SELECT totp FROM usuarios WHERE id=?", [$a])["totp"]), "bot" => json_decode((string) ajuste("bot_cfg", ""), true)["v"] ?? null, "pk" => ajuste("passkeys:" . $a), "tgsu" => ajuste("tgsu:" . $b), "nuevo" => ajuste("ajuste_nuevo"), "api" => ajuste("api_claves"),
      "ancla" => ajuste("aud_ancla"), "off" => ajuste("telegram_offset"), "esq" => ajuste("esquema_v"), "lim" => ajuste("lim:prueba"), "chats" => array_column(q("SELECT chat_id FROM telegram_chats ORDER BY chat_id")->fetchAll(), "chat_id"), "usuarios" => (int) q1("SELECT COUNT(*) n FROM usuarios")["n"]]);';
  $revisar = function ($r, $fmt) use ($T) {
    $T("$fmt: la app de códigos (TOTP) del coordinador vuelve a la del respaldo", ($r['totp'] ?? '') === 'TOTPDELRESPALDO1');
    $T("$fmt: los ajustes de configuración vuelven (bot, claves de API) y el creado después desaparece", ($r['bot'] ?? '') === 'respaldo' && ($r['api'] ?? '') === '["hash-respaldo"]' && array_key_exists('nuevo', $r) && $r['nuevo'] === null);
    $T("$fmt: passkeys y vínculo de Telegram del usuario vuelven", ($r['pk'] ?? '') === '["pk-respaldo"]' && ($r['tgsu'] ?? '') === '111');
    $T("$fmt: los chats de Telegram vuelven a los del respaldo", ($r['chats'] ?? []) === ['111']);
    $T("$fmt: el estado propio del servidor no vuelve atrás (ancla de auditoría, bot de Telegram, migraciones, intentos)", ($r['ancla'] ?? '') === 'ancla-actual' && ($r['off'] ?? '') === '250' && ($r['esq'] ?? '') === '9' && ($r['lim'] ?? '') === '3');
  };
  // RCCENC2
  $sh($cambiar); $r = $J($sh('respaldo2_restaurar(respaldo_dir() . "/' . $o['nd'] . '", "prueba"); ' . $leer)); $revisar($r, 'RCCENC2');
  // formato anterior (arreglo)
  $sh($cambiar); $r = $J($sh('respaldo_restaurar(json_decode(gzdecode(base64_decode("' . $o['arr'] . '")), true), "prueba"); ' . $leer)); $revisar($r, 'Formato anterior');
  // respaldo anterior a 1.9.72: sin TOTP → se conserva el actual
  $sh($cambiar); $r = $J($sh('$j = json_decode(gzdecode(base64_decode("' . $o['arr'] . '")), true); foreach ($j["usuarios"] as &$u) unset($u["totp"]); unset($u); respaldo_restaurar($j, "prueba"); ' . $leer));
  $T('respaldo anterior a 1.9.72 (sin TOTP): cada usuario conserva su app de códigos actual', ($r['totp'] ?? '') === 'TOTPNUEVO0000000' && ($r['usuarios'] ?? 0) === 2);
  // si la restauración falla a la mitad, no cambia nada (también ajustes y Telegram)
  $sh($cambiar); $r = $J($sh('$j = json_decode(gzdecode(base64_decode("' . $o['arr'] . '")), true); $j["telegram"][] = ["chat_id" => "111", "usuario" => "dup"]; try { respaldo_restaurar($j, "prueba"); } catch (Throwable $e) {} ' . $leer));
  $T('si la restauración falla a la mitad, los ajustes y los chats quedan como estaban', ($r['bot'] ?? '') === 'despues' && ($r['chats'] ?? []) === ['222'] && ($r['totp'] ?? '') === 'TOTPNUEVO0000000');
} catch (Throwable $e) { $T('error inesperado: ' . $e->getMessage(), false); }
finally {
  if ($cfg0 && !str_starts_with((string) ($cfg0['db_dsn'] ?? ''), 'sqlite:') && is_dir($d)) $sh('db()->exec("DROP DATABASE IF EXISTS ' . $base . '");');
  shell_exec('rm -rf ' . escapeshellarg($tmp));
}
echo "\n$ok/$n\n"; exit($ok === $n ? 0 : 1);
