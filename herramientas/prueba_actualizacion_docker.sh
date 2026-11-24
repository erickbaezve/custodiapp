#!/bin/bash
# 1.9.71 (misión final): actualización REAL de 1.9.69 a la versión actual y vuelta atrás, con Docker y MariaDB (los mismos volúmenes).
# Uso: bash herramientas/prueba_actualizacion_docker.sh <commit de la versión vieja> <carpeta de trabajo>   (ej. 5e3a5c5 = 1.9.69)
# Necesita Docker con las imágenes php:8.3-apache y mariadb:11. Usa el puerto 18090 y el proyecto «rccupd» (se borra al empezar).
set -u; VIEJA="$1"; W="$2"; R="$(cd "$(dirname "$0")/.." && pwd)"; P=rccupd; PORT=18090; ok=0; mal=0
si() { echo "OK    $1"; ok=$((ok+1)); }; no() { echo "FALLA $1"; mal=$((mal+1)); }
dc() { docker compose -p $P --env-file "$W/env" -f "$W/proy/docker/docker-compose.yml" "$@"; }
app() { docker exec -u www-data ${P}-app-1 php -r "chdir('/var/www/html'); require 'lib/auth.php'; require_once 'lib/version.php'; $1" 2>&1; }
codigo() { rm -rf "$W/proy"; mkdir -p "$W/proy"; if [ "$1" = actual ]; then (cd "$R" && tar --exclude=node_modules --exclude=.git --exclude=movil --exclude=escritorio -cf - .) | tar -xf - -C "$W/proy"; else git -C "$R" archive "$1" | tar -xf - -C "$W/proy"; fi; }
# espera a la app Y a que MariaDB acepte conexiones (la primera vez tarda en inicializarse)
esperar() { for i in $(seq 1 90); do curl -s -o /dev/null "http://127.0.0.1:$PORT/index.html" && docker exec ${P}-app-1 php -r 'try { new PDO("mysql:host=".getenv("RCC_DB_HOST").";dbname=".getenv("RCC_DB_NOMBRE"), getenv("RCC_DB_USUARIO"), getenv("RCC_DB_CLAVE")); } catch (Throwable $e) { exit(1); }' 2>/dev/null && return 0; sleep 1; done; return 1; }
dc down -v >/dev/null 2>&1; rm -rf "$W"; mkdir -p "$W"
# --- 1) instalación de la versión vieja ---
codigo "$VIEJA"; V0=$(grep -o "'[0-9.]*'" "$W/proy/servidor/lib/version.php" | tr -d "'")
(cd "$W/proy" && rm -f docker/.env && sh docker/generar_env.sh >/dev/null); cp "$W/proy/docker/.env" "$W/env" && sed -i "s/^RCC_PUERTO_PUBLICO=.*/RCC_PUERTO_PUBLICO=127.0.0.1:$PORT/" "$W/env"
# la vieja guarda la clave maestra en el volumen (como una instalación existente real)
dc up -d --build >/dev/null 2>&1; esperar || { echo "FALLA no arrancó la versión $V0"; exit 1; }
J="$W/cj"; B="http://127.0.0.1:$PORT/instalar.php"; CI=$(grep RCC_CLAVE_INSTALACION "$W/env" | cut -d= -f2-)
curl -s -c $J -b $J $B > "$W/p.html"; CS=$(grep -o 'name="csrf" value="[^"]*"' "$W/p.html" | head -1 | sed 's/.*value="//;s/"//'); SEC=$(grep -o 'id="tp_sec" value="[^"]*"' "$W/p.html" | sed 's/.*value="//;s/"//')
COD=$(docker exec ${P}-app-1 php -r 'chdir("/var/www/html"); require "lib/seguridad.php"; echo totp_codigo("'$SEC'", (int) floor(time()/30));')
curl -s -c $J -b $J -H "Origin: http://127.0.0.1:$PORT" --data-urlencode "clave_instalacion=$CI" -d "csrf=$CS&empresa=Actualizacion&emp_wa_cc=57&emp_wa_num=3001234567&emp_tg=@s&admin_nombre=Coord&admin_usuario=coord1&admin_correo=c@demo.test&admin_doc_tipo=CC&admin_doc_num=12345678&admin_tel_cc=57&admin_tel_num=3007654321&correo_modo=mail&correo_remitente=s@demo.test&pais=CO&totp_sec=$SEC&totp_cod=$COD" $B > "$W/r.html"
grep -q "Listo. Ingrese con el usuario" "$W/r.html" && si "$V0 instalada desde cero (MariaDB)" || no "$V0 no se instaló"
# datos de la versión vieja: servicio, foto, sesión, anomalía de odómetro y respaldos
app 'require_once "lib/almacen.php"; require_once "lib/gps.php"; require_once "lib/respaldo.php"; $u = q1("SELECT * FROM usuarios WHERE usuario=?", ["coord1"]); $tok = crear_sesion($u);
  $id = bin2hex(random_bytes(16)); $cl = "fotos/reportes/" . gmdate("Y/m") . "/" . $id; almacen_guardar($cl, "FOTO-VIEJA", "image/jpeg"); q("INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado, carpeta) VALUES (?,?,?,?,?,?,?,?)", [$id, "local", $cl, "image/jpeg", 10, $u["id"], ahora_ms(), "reportes"]);
  doc_put("servicios/upd1", ["numero" => "UPD-1", "estado" => "ruta", "fotos" => [$id]], $u["id"]); doc_put("camiones/upd", ["placa" => "UPD1", "kmActual" => 100000], $u["id"]);
  esquema_gps_asig(); q("INSERT INTO gps_dispositivos (id, imei, nombre, protocolo, placa, servicio_id, activo, creado, clave_hash, intervalo) VALUES (?,?,?,?,?,?,1,?,?,1)", [nuevo_id(), "upd-gps", "GPS", "webhook", "UPD1", "", ahora_ms(), "x"]);
  gps_punto(q1("SELECT * FROM gps_dispositivos WHERE imei=?", ["upd-gps"]), "upd-gps", 10, -66, ["t" => ahora_ms() - 3600000, "vel" => 1, "evento" => "p", "fuente" => "webhook", "tel" => ["odo" => 250000]]);
  $nd = respaldo_crear("vieja"); $na = function_exists("respaldo_archivos_crear") ? respaldo_archivos_crear()["archivo"] : "";
  file_put_contents("datos/upd.json", json_encode(["tok" => $tok, "nd" => $nd, "na" => $na, "foto" => $id])); echo "ok";' > "$W/carga.txt"; grep -q '^ok$' "$W/carga.txt" && si "datos cargados en $V0 (servicio, foto, sesión, anomalía de odómetro, respaldo de datos y de archivos)" || { no "no se cargaron los datos en $V0"; grep -v sendmail "$W/carga.txt" | head -5; }
INFO=$(docker exec ${P}-app-1 cat /var/www/html/datos/upd.json); TOK=$(echo "$INFO" | python3 -c "import json,sys;print(json.load(sys.stdin)['tok'])")
MAG0=$(app '$i = json_decode(file_get_contents("datos/upd.json"), true); echo substr(file_get_contents("datos/respaldos/" . $i["nd"]), 0, 7);')
# --- 2) actualización a la versión actual (mismos volúmenes) ---
codigo actual; V1=$(grep -o "'[0-9.]*'" "$W/proy/servidor/lib/version.php" | tr -d "'")
dc up -d --build --force-recreate app >/dev/null 2>&1; esperar || { echo "FALLA no arrancó $V1"; exit 1; }
c=$(curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $TOK" "http://127.0.0.1:$PORT/api/index.php?r=yo"); [ "$c" = 200 ] && si "$V0 → $V1: la sesión abierta en $V0 sigue funcionando" || no "la sesión de $V0 no funciona en $V1 ($c)"
R2=$(app 'require_once "lib/almacen.php"; require_once "lib/gps.php"; require_once "lib/respaldo.php"; $i = json_decode(file_get_contents("datos/upd.json"), true); esquema_sesiones_rot(); esquema_gps_odo();
  $s = doc_get("servicios/upd1"); $f = q1("SELECT * FROM fotos WHERE id=?", [$i["foto"]]); $col = array_column(q("SHOW COLUMNS FROM sesiones")->fetchAll(), "Field"); $col2 = array_column(q("SHOW COLUMNS FROM gps_odo_anomalias")->fetchAll(), "Field");
  $j = respaldo_leer_gz(file_get_contents(respaldo_dir() . "/" . $i["nd"])); $arc = 0; if ($i["na"]) respaldo_archivos_leer(respaldo_dir() . "/" . $i["na"], function ($h, $b) use (&$arc) { $arc++; });
  $nd2 = respaldo_crear("nueva"); echo json_encode(["srv" => $s["numero"] ?? "", "foto" => $f ? almacen_leer($f["almacen"], $f["clave"]) : "", "familia" => in_array("familia", $col), "revocadas" => (bool) q1("SELECT 1 AS x FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?", ["sesiones_revocadas"]), "valor_aprobado" => in_array("valor_aprobado", $col2), "pend" => (int) q1("SELECT COUNT(*) n FROM gps_odo_anomalias WHERE estado=?", ["pendiente"])["n"], "viejo_docs" => count($j["docs"]), "arc" => $arc, "mag_nuevo" => substr(file_get_contents(respaldo_dir() . "/" . $nd2), 0, 7), "version" => RCC_VERSION]);')
py() { echo "$R2" | python3 -c "import json,sys; s=sys.stdin.read(); d=json.loads(s[s.find('{'):]); print($1)"; }
[ "$(py 'd["srv"]')" = "UPD-1" ] && [ "$(py 'd["foto"]')" = "FOTO-VIEJA" ] && si "datos de $V0 intactos en $V1 (servicio y foto)" || no "datos de $V0 no están en $V1: $R2"
[ "$(py 'd["familia"] and d["revocadas"] and d["valor_aprobado"]')" = "True" ] && si "migraciones aplicadas solas en MariaDB (sesiones.familia, sesiones_revocadas, gps_odo_anomalias.valor_aprobado)" || no "faltan migraciones: $R2"
[ "$(py 'd["pend"]')" = "1" ] && si "la anomalía de odómetro de $V0 sigue pendiente en $V1" || no "anomalía de odómetro perdida: $R2"
[ "$(py 'd["viejo_docs"] > 0 and d["arc"] >= 1')" = "True" ] && si "los respaldos hechos con $V0 ($MAG0 y .rccarc) se abren en $V1" || no "respaldos viejos no abren: $R2"
[ "$(py 'd["mag_nuevo"]')" = "RCCENC2" ] && si "$V1 crea los respaldos nuevos en formato por bloques (RCCENC2)" || no "formato nuevo: $R2"
RES=$(app 'require_once "lib/respaldo.php"; $i = json_decode(file_get_contents("datos/upd.json"), true); doc_put("servicios/upd-borrar", ["numero" => "X"], "t"); $n = respaldo_restaurar(respaldo_leer_gz(file_get_contents(respaldo_dir() . "/" . $i["nd"])), "prueba"); echo (doc_get("servicios/upd1") && !doc_get("servicios/upd-borrar")) ? "ok" : "mal";')
[ "$RES" = ok ] && si "$V1 restaura el respaldo hecho con $V0" || no "restaurar el respaldo de $V0: $RES"
# --- 3) vuelta atrás a la versión vieja (rollback de código; mismos datos) ---
codigo "$VIEJA"; dc up -d --build --force-recreate app >/dev/null 2>&1; esperar || { echo "FALLA no arrancó $V0 al volver"; exit 1; }
R3=$(app 'require_once "lib/almacen.php"; $s = doc_get("servicios/upd1"); $u = q1("SELECT * FROM usuarios WHERE usuario=?", ["coord1"]); $t = crear_sesion($u); echo json_encode(["srv" => $s["numero"] ?? "", "v" => RCC_VERSION, "tok" => $t]);')
T3=$(echo "$R3" | python3 -c "import json,sys; s=sys.stdin.read(); print(json.loads(s[s.find('{'):])['tok'])" 2>/dev/null)
c=$(curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $T3" "http://127.0.0.1:$PORT/api/index.php?r=yo")
echo "$R3" | grep -q '"srv":"UPD-1"' && [ "$c" = 200 ] && si "rollback a $V0: arranca, los datos siguen y se puede ingresar (las columnas nuevas no la afectan)" || no "rollback a $V0 falló: $R3 ($c)"
[ -n "${RCC_DEJAR:-}" ] || dc down -v >/dev/null 2>&1
echo; echo "$ok/$((ok+mal))"; [ "$mal" = 0 ]
