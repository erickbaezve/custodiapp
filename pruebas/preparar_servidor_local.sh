#!/bin/bash
# Servidor de pruebas local (SQLite) para Custodiapp. Uso: preparar.sh <carpeta servidor> <carpeta trabajo> [puerto]
SRC="$1"; W="$2"; PORT="${3:-8095}"; PHP="${PHP_BIN:-$(command -v php || echo /opt/homebrew/bin/php)}" # 1.9.15: el PHP del equipo (Mac con Homebrew, Linux o GitHub)
pkill -f "php -S 127.0.0.1:$PORT" 2>/dev/null; sleep 0.5
rm -rf "$W/srv"; mkdir -p "$W/srv"; cp -R "$SRC/." "$W/srv/"; rm -rf "$W/srv/datos"; mkdir -p "$W/srv/datos"
# 1.6.65: el captcha propio (1.6.62) se apaga solo en el servidor de pruebas (las pruebas de API no pueden resolverlo)
touch "$W/srv/datos/sin_captcha.txt"
cat > "$W/srv/config.local.php" <<PHPC
<?php return ['db_dsn' => 'sqlite:$W/srv/datos/t.sqlite', 'telegram_token' => '', 'url_publica' => 'http://localhost:$PORT/'];
PHPC
python3 -I - "$W/srv/lib/mensajeria.php" "$W/cap.txt" <<'PY'
import sys
p,cap=sys.argv[1],sys.argv[2]; s=open(p).read()
import re
m=re.search(r"function dos_enviar\([^)]*\) \{\n", s)  # 1.9.77: la firma ahora lleva $motivo
assert m
a=m.group(0)
s=s.replace(a, a+"    file_put_contents('"+cap+"', $canal . ' ' . $c . \"\\n\", FILE_APPEND); return true;\n",1)
open(p,'w').write(s)
PY
cat > "$W/srv/mk.php" <<'PHPM'
<?php
chdir(__DIR__); require __DIR__ . '/lib/auth.php'; require __DIR__ . '/lib/almacen.php';
crear_esquema(); $t = ahora_ms();
foreach ([['admin1','Admin Uno','admin','a@x.com','04141234567','@adminuno'],['oper1','Oper Uno','operador','o@x.com','04247654321','@operuno'],['vis1','Visita Uno','visitante','v@x.com','04161112222','@visuno']] as $r) { // 1.6.78: con visitante, como el servidor de pruebas antiguo
  $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$id, $r[2], $r[0], '', $r[1], $t]);
  doc_put('perfiles/' . $id, ['rol' => $r[2], 'usuario' => $r[0], 'nombre' => $r[1], 'correo' => $r[3], 'tel' => $r[4], 'telegram' => $r[5]], 'test');
}
doc_put('config/general', ['seguridad' => ['sesionUnica' => false]], 'test');
echo "ok\n";
PHPM
cat > "$W/srv/rs.php" <<'PHPR'
<?php
chdir(__DIR__); require __DIR__ . '/lib/auth.php'; q("DELETE FROM ajustes WHERE clave LIKE 'lim:%'"); echo 'ok';
PHPR
(cd "$W/srv" && $PHP mk.php)
: > "$W/cap.txt"
nohup $PHP -S 127.0.0.1:$PORT -t "$W/srv" "$SRC/../herramientas/servidor_local.php" > "$W/php.log" 2>&1 &
sleep 1; echo "servidor en http://127.0.0.1:$PORT"
