#!/bin/bash
# Servidor de pruebas (SQLite) con copia de /servidor y captura de códigos en /tmp/cap.txt
S=/tmp/claude-0/-home-claude/1b30a17a-5de8-59b0-8d48-bcf10b76c222/scratchpad
pkill -f "php -S 127.0.0.1:8095" 2>/dev/null; sleep 0.5
rm -rf $S/srv; mkdir -p $S/srv; cp -r /home/claude/rastreo-carga-critica/servidor/. $S/srv/; rm -rf $S/srv/datos/*; mkdir -p $S/srv/datos
cat > $S/srv/config.local.php <<PHP
<?php return ['db_dsn' => 'sqlite:$S/srv/datos/t.sqlite', 'telegram_token' => '', 'url_publica' => 'http://localhost:8095/'];
PHP
# captura de códigos en lugar de enviarlos
python3 - <<'PY'
import re
p='/tmp/claude-0/-home-claude/1b30a17a-5de8-59b0-8d48-bcf10b76c222/scratchpad/srv/lib/mensajeria.php'
s=open(p).read()
s=s.replace("function dos_enviar($canal, $c, $correo, $tel, $perfil = []) {\n    try {","function dos_enviar($canal, $c, $correo, $tel, $perfil = []) {\n    file_put_contents('/tmp/cap.txt', $canal . ' ' . $c . \"\\n\", FILE_APPEND); return true;\n    try {")
s=s.replace("function dos_canales($correo, $tel, $perfil = []) {\n    $c = [];","function dos_canales($correo, $tel, $perfil = []) {\n    $c = []; if (filter_var($correo, FILTER_VALIDATE_EMAIL)) $c[] = 'correo'; if ($tel) { $c[] = 'sms'; $c[] = 'whatsapp'; } if (!empty($perfil['telegram'])) $c[] = 'telegram'; return $c;")
open(p,'w').write(s)
PY
cat > $S/srv/mk.php <<'PHP'
<?php
chdir(__DIR__); require __DIR__ . '/lib/auth.php'; require __DIR__ . '/lib/almacen.php';
crear_esquema(); $t = ahora_ms();
foreach ([['admin1','Admin Uno','admin','a@x.com','04141234567','@adminuno'],['oper1','Oper Uno','operador','o@x.com','04247654321','@operuno'],['vis1','Visita Uno','visitante','v@x.com','04161112222','@visuno']] as $r) {
  $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$id, $r[2], $r[0], password_hash('Clave12345x', PASSWORD_DEFAULT), $r[1], $t]);
  doc_put('perfiles/' . $id, ['rol' => $r[2], 'usuario' => $r[0], 'nombre' => $r[1], 'correo' => $r[3], 'tel' => $r[4], 'telegram' => $r[5]], 'test');
}
doc_put('config/general', ['seguridad' => ['sesionUnica' => false]], 'test');
echo "ok\n";
PHP
php $S/srv/mk.php
cat > $S/srv/rs.php <<'PHP'
<?php
chdir(__DIR__); require __DIR__ . '/lib/auth.php';
q("DELETE FROM ajustes WHERE clave LIKE 'lim:%'"); echo 'ok';
PHP
nohup php -S 127.0.0.1:8095 -t $S/srv /home/claude/rastreo-carga-critica/herramientas/servidor_local.php > /tmp/php8095.log 2>&1 &
sleep 1; echo started
