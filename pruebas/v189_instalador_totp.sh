#!/bin/zsh
# 1.8.9: instalador. La app de códigos comprobada con «Probar» (o al escribir los 6 dígitos) queda guardada aunque el código venza
# antes de terminar el formulario. Uso: zsh pruebas/v189_instalador_totp.sh <carpeta servidor del proyecto> <carpeta temporal> <carpeta licencias del proyecto>
# Levanta un panel de licencias de prueba en 8099 con un cliente activo para que la instalación se complete.
SRC=$1; W=$2; LS=$3; B=http://127.0.0.1:8096/instalar.php; ok=0; n=0
T(){ n=$((n+1)); if [[ $2 == 1 ]]; then ok=$((ok+1)); echo "OK    $1"; else echo "FALLA $1"; fi }
prep(){ pkill -f "127.0.0.1:8096" 2>/dev/null; sleep 0.3; rm -rf $W/srv; mkdir -p $W/srv; cp -R $SRC/. $W/srv/; rm -rf $W/srv/datos $W/srv/config.local.php; mkdir -p $W/srv/datos; python3 -c "import sys;p=sys.argv[1];s=open(p).read();a='function correo_transporte(\$modo, \$o, \$de, \$deNombre, \$para, \$asunto, \$texto, \$html, \$adjuntos = [], \$responder = null, \$oculto = false) {\n';assert a in s;open(p,'w').write(s.replace(a,a+'    return; // prueba: el correo no sale\n',1))" $W/srv/lib/correo.php; (php -S 127.0.0.1:8096 -t $W/srv >/dev/null 2>&1 &); sleep 0.8; esperar 8096; }
form(){ curl -s -c $1 -b $1 $B > $W/p.html; CS=$(grep -o 'name="csrf" value="[^"]*"' $W/p.html | head -1 | sed 's/.*value="//;s/"//'); SEC=$(grep -o 'id="tp_sec" value="[^"]*"' $W/p.html | sed 's/.*value="//;s/"//'); }
H=(-H "Origin: http://127.0.0.1:8096")
# 1.9.42: espera a que cada servidor de prueba responda (antes un «sleep» fijo fallaba con la máquina cargada)
esperar(){ for i in {1..50}; do curl -s -o /dev/null --max-time 1 http://127.0.0.1:$1/ && return 0; sleep 0.2; done; }
# 1.9.42: el instalador limita las pruebas por IP (60 cada 10 min) en la carpeta temporal del sistema; al correr la prueba muchas veces seguidas
# ese contador se llena y todo sale «Demasiadas pruebas seguidas». Se limpia al empezar (solo en la prueba).
find "$(php -r 'echo sys_get_temp_dir();')" -maxdepth 1 -name 'rcc_inst_*' -delete 2>/dev/null # (con find: en zsh un comodín sin archivos corta la prueba)
pkill -f "127.0.0.1:8099" 2>/dev/null; rm -rf $W/lic; mkdir -p $W/lic; cp -R $LS/. $W/lic/; find $W/lic/datos -type f ! -name .htaccess ! -name .gitignore -delete
php -r "require '$W/lic/lib.php'; \$d=lic_leer(); \$d['clientes']['t1']=['nombre'=>'Transportes Prueba','clave'=>'AAAAA-BBBBB-CCCCC-DDDDD','estado'=>'activa','vence'=>date('Y-m-d',time()+365*86400),'plan'=>'total','funciones'=>[],'pagos'=>[],'creado'=>date('c')]; lic_guardar(\$d);"
(php -S 127.0.0.1:8099 -t $W/lic >/dev/null 2>&1 &); sleep 0.8; esperar 8099
CAMPOS="empresa=Transportes+Prueba&emp_wa_cc=57&emp_wa_num=3001234567&emp_tg=@sala_prueba&admin_nombre=Coordinador+Prueba&admin_usuario=coord1&admin_correo=coord@demo.test&admin_doc_tipo=CC&admin_doc_num=12345678&admin_tel_cc=57&admin_tel_num=3007654321&correo_modo=mail&correo_remitente=sala@demo.test&pais=CO&licencia_url=http://127.0.0.1:8099/api.php&licencia_clave=AAAAA-BBBBB-CCCCC-DDDDD"
# --- caso 1: comprobar con el botón y enviar el formulario con el código ya vencido ---
prep; J=$W/j1; rm -f $J; form $J
curl -s -c $J -b $J $H -d "csrf=$CS&db_tipo=sqlite" $B >/dev/null; form $J
COD=$(cd $W/srv && php -r 'require "lib/seguridad.php"; echo totp_codigo("'$SEC'", (int) floor(time()/30));')
R=$(curl -s -c $J -b $J $H -d "csrf=$CS&accion=probar_totp&totp_sec=$SEC&totp_cod=$COD" $B); T "Probar código: correcto y guardado" $([[ $R == *'"ok":true'* && $R == *'guardada'* ]] && echo 1)
R=$(curl -s -c $J -b $J $H -d "csrf=$CS&$CAMPOS&totp_sec=$SEC&totp_cod=000000" $B); echo "$R" | grep -o '<div class="err">[^<]*' | head -2
T "al instalar con el código vencido no sale «no coincide»" $([[ $R != *"no coincide"* ]] && echo 1)
TOTP=$(cd $W/srv && php -r 'require "lib/auth.php"; $u=q1("SELECT totp FROM usuarios WHERE usuario=?",["coord1"]); echo $u ? (strlen((string)$u["totp"])>10 ? "si" : "vacio") : "sin_usuario";' 2>/dev/null)
T "el coordinador quedó creado con la app de códigos vinculada ($TOTP)" $([[ $TOTP == si ]] && echo 1)
# --- caso 2: sin comprobar antes, un código equivocado sí se rechaza ---
prep; J=$W/j2; rm -f $J; form $J
curl -s -c $J -b $J $H -d "csrf=$CS&db_tipo=sqlite" $B >/dev/null; form $J
R=$(curl -s -c $J -b $J $H -d "csrf=$CS&$CAMPOS&totp_sec=$SEC&totp_cod=000000" $B)
T "sin comprobar, un código equivocado se rechaza" $([[ $R == *"no coincide"* ]] && echo 1)
# --- caso 3: lo comprobado en una sesión no sirve para otro QR (otro secreto) ---
OTRO=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP; COD=$(cd $W/srv && php -r 'require "lib/seguridad.php"; echo totp_codigo("'$SEC'", (int) floor(time()/30));')
curl -s -c $J -b $J $H -d "csrf=$CS&accion=probar_totp&totp_sec=$SEC&totp_cod=$COD" $B >/dev/null
R=$(curl -s -c $J -b $J $H -d "csrf=$CS&$CAMPOS&totp_sec=$OTRO&totp_cod=000000" $B)
T "la comprobación vale solo para el mismo QR" $([[ $R == *"no coincide"* ]] && echo 1)
# --- Telegram: prueba del bot con un Telegram simulado (RCC_TG_BASE) ---
cat > $W/tg.php <<'PHPX'
<?php header('Content-Type: application/json'); preg_match('#^/bot(\d+):[^/]+/(\w+)#', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), $m); $k = $m[1] ?? ''; $f = $m[2] ?? '';
if ($f === 'getMe') exit(json_encode(['ok' => true, 'result' => ['username' => 'notirastreo_bot']]));
if ($f === 'getUpdates') { if ($k === '111111') { http_response_code(409); exit(json_encode(['ok' => false, 'error_code' => 409, 'description' => "Conflict: can't use getUpdates method while webhook is active"])); }
  if ($k === '222222') exit(json_encode(['ok' => true, 'result' => [['update_id' => 1, 'callback_query' => ['from' => ['id' => 555, 'username' => 'ErickBaez'], 'message' => ['chat' => ['id' => 555]]]]]]));
  exit(json_encode(['ok' => true, 'result' => []])); }
if ($f === 'getWebhookInfo') exit(json_encode(['ok' => true, 'result' => ['url' => $k === '111111' ? 'https://app.custodiapp.tech/api/index.php?r=telegram' : '']]));
if ($f === 'sendMessage') { $c = $_POST['chat_id'] ?? ''; file_put_contents(__DIR__ . '/tg_enviados.txt', $c . "\n", FILE_APPEND); exit(json_encode(in_array($c, ['555', '7770001234'], true) ? ['ok' => true] : ['ok' => false, 'description' => 'Bad Request: chat not found'])); }
PHPX
# 1.9.42: el puerto 8097 lo usa antes la prueba de respaldos (S3 simulado): se libera y se espera a que el Telegram simulado responda
pkill -f "127.0.0.1:8097"; sleep 0.5
: > $W/tg_enviados.txt; (php -S 127.0.0.1:8097 $W/tg.php >/dev/null 2>&1 &)
for i in {1..30}; do [[ $(curl -s http://127.0.0.1:8097/bot1:x/getMe) == *notirastreo_bot* ]] && break; sleep 0.2; done
pkill -f "127.0.0.1:8096"; sleep 0.3; (RCC_TG_BASE=http://127.0.0.1:8097 php -S 127.0.0.1:8096 -t $W/srv >/dev/null 2>&1 &); sleep 0.8; esperar 8096
prep2(){ pkill -f "127.0.0.1:8096"; sleep 0.3; rm -rf $W/srv; mkdir -p $W/srv; cp -R $SRC/. $W/srv/; rm -rf $W/srv/datos $W/srv/config.local.php; mkdir -p $W/srv/datos; (RCC_TG_BASE=http://127.0.0.1:8097 php -S 127.0.0.1:8096 -t $W/srv >/dev/null 2>&1 &); sleep 0.8; esperar 8096; }
prep2; J=$W/j3; rm -f $J; form $J; curl -s -c $J -b $J $H -d "csrf=$CS&db_tipo=sqlite" $B >/dev/null; form $J
TK=AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA
tg(){ curl -s -c $J -b $J $H --data-urlencode "admin_tg=$2" -d "csrf=$CS&accion=probar_telegram&telegram_token=$1:$TK" $B; }
R=$(tg 111111 @erickbaez); T "bot con webhook a otra instalación: token válido y lo explica (no «no inició»)" $([[ $R == *'"ok":true'* && $R == *'webhook'* && $R == *'app.custodiapp.tech'* && $R != *'no inició'* ]] && echo 1)
R=$(tg 222222 @erickbaez); T "reconoce al usuario (también por un toque de botón, sin importar mayúsculas) y envía la prueba" $([[ $R == *'"ok":true'* && $R == *'Todo bien'* && $(cat $W/tg_enviados.txt) == *555* ]] && echo 1)
R=$(tg 333333 @erickbaez); T "sin mensajes recientes: pide escribir /start y explica las 24 h" $([[ $R == *'"ok":false'* && $R == *'24 horas'* && $R == *'/start'* ]] && echo 1)
R=$(tg 333333 7770001234); T "acepta el número de chat (ID) y envía la prueba" $([[ $R == *'"ok":true'* && $(cat $W/tg_enviados.txt) == *7770001234* ]] && echo 1)
R=$(tg 333333 9990001234); T "número de chat que no inició el bot: lo dice claro" $([[ $R == *'"ok":false'* && $R == *'chat not found'* ]] && echo 1)
pkill -f "127.0.0.1:8096"; pkill -f "127.0.0.1:8099"; pkill -f "127.0.0.1:8097"; echo "$ok/$n"
