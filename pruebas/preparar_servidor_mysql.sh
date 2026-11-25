#!/bin/bash
# Servidor de pruebas con MySQL/MariaDB REAL (no SQLite). Uso: preparar_servidor_mysql.sh <carpeta servidor> <carpeta trabajo> <base> [host] [puerto] [usuario] [clave]
# La base <base> se borra y se crea vacía. Pensado para un MariaDB de pruebas (p. ej. docker run mariadb:11 --port=3307), NUNCA para producción.
SRC="$1"; W="$2"; BASE="$3"; H="${4:-127.0.0.1}"; P="${5:-3307}"; U="${6:-root}"; C="${7:?falta la clave de MariaDB (argumento 7)}"
[[ "$BASE" =~ ^rccp_[a-z0-9_]+$ ]] || { echo "La base de pruebas debe empezar con rccp_ (protección contra borrar otra)"; exit 2; }
rm -rf "$W/srv"; mkdir -p "$W/srv"; cp -R "$SRC/." "$W/srv/"; rm -rf "$W/srv/datos"; mkdir -p "$W/srv/datos"; touch "$W/srv/datos/sin_captcha.txt"
php -r '$p=new PDO("mysql:host='"$H"';port='"$P"'","'"$U"'","'"$C"'"); $p->exec("DROP DATABASE IF EXISTS '"$BASE"'"); $p->exec("CREATE DATABASE '"$BASE"' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");' || exit 1
cat > "$W/srv/config.local.php" <<PHPC
<?php return ['db_host' => '$H', 'db_puerto' => '$P', 'db_nombre' => '$BASE', 'db_usuario' => '$U', 'db_clave' => '$C', 'telegram_token' => '', 'url_publica' => 'http://localhost/'];
PHPC
cat > "$W/srv/mk.php" <<'PHPM'
<?php
chdir(__DIR__); require __DIR__ . '/lib/auth.php'; require __DIR__ . '/lib/almacen.php';
crear_esquema(); $t = ahora_ms();
foreach ([['admin1','Admin Uno','admin','a@x.com','04141234567','@adminuno'],['oper1','Oper Uno','operador','o@x.com','04247654321','@operuno'],['vis1','Visita Uno','visitante','v@x.com','04161112222','@visuno']] as $r) {
  $id = nuevo_id(); q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)', [$id, $r[2], $r[0], '', $r[1], $t]);
  doc_put('perfiles/' . $id, ['rol' => $r[2], 'usuario' => $r[0], 'nombre' => $r[1], 'correo' => $r[3], 'tel' => $r[4], 'telegram' => $r[5]], 'test');
}
doc_put('config/general', ['seguridad' => ['sesionUnica' => false]], 'test');
echo "ok " . db()->getAttribute(PDO::ATTR_DRIVER_NAME) . " " . db()->query('SELECT VERSION()')->fetchColumn() . "\n";
PHPM
(cd "$W/srv" && php mk.php)
