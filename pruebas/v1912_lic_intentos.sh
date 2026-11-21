#!/bin/zsh
# 1.9.12: el panel de licencias guarda en «intentos» dos cosas: los intentos de ingreso (lista con ip y hora) y, con clave de texto,
# los límites de api.php, contacto.php, pago.php y mp.php. Abrir el panel no debe dar «Undefined array key "t"» ni borrar esos límites.
# Uso: zsh pruebas/v1912_lic_intentos.sh <copia del panel servida en 127.0.0.1:8098>
L=$1; B0=http://127.0.0.1:8098/; B=http://127.0.0.1:8093/; ok=0; n=0
# servidor propio con los avisos de PHP visibles (como en el servidor del dueño)
php -d display_errors=1 -d error_reporting=-1 -S 127.0.0.1:8093 -t $L >/dev/null 2>&1 & SV=$!; for i in {1..50}; do curl -s -o /dev/null $B && break; sleep 0.1; done
T(){ n=$((n+1)); if [[ $2 == 1 ]]; then ok=$((ok+1)); echo "OK    $1"; else echo "FALLA $1"; fi }
csrf(){ grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
totp(){ php -r "require '$L/seguridad.php'; echo lic_totp('$1', intdiv(time(),30));"; }
# el ingreso (y la línea que fallaba) solo se ve con el dueño ya creado
if [[ -z $(php -r "require '$L/lib.php'; echo lic_leer()['admin']['usuario'] ?? '';") ]]; then J=$L/jd.tmp; rm -f $J
  C=$(curl -s -c $J -b $J $B | csrf); S=$(curl -s -c $J -b $J -d "csrf=$C&a=crear&usuario=dueno&captcha=x" $B | grep -o 'Clave manual: <code>[^<]*' | sed 's/.*<code>//;s/ //g')
  curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=crear_ok&codigo=$(totp $S)" $B; rm -f $J; fi
php -r "require '$L/lib.php'; \$d = lic_leer(); \$t = time(); \$d['intentos'] = ['api:prueba1912' => [\$t - 10, \$t - 5], 'pago:prueba1912' => [\$t - 30], 0 => ['ip' => '10.9.9.9', 't' => \$t - 60], 1 => ['ip' => '10.9.9.9', 't' => \$t - 5000]]; lic_guardar(\$d);"
P=$(curl -s $B)
T "el panel abre la pantalla de ingreso sin avisos de PHP" $([[ $P == *"usuario"* && $P != *"Warning"* && $P != *"Undefined array key"* && $P != *"Deprecated"* ]] && echo 1)
R=$(php -r "require '$L/lib.php'; \$i = lic_leer()['intentos']; echo count(\$i['api:prueba1912'] ?? []), ' ', count(\$i['pago:prueba1912'] ?? []), ' ', count(array_filter(\$i, fn(\$x, \$k) => is_int(\$k), ARRAY_FILTER_USE_BOTH));")
T "los límites de la API y de pagos se conservan ($R)" $([[ ${R% *} == "2 1" ]] && echo 1)
curl -s -c $L/ji.tmp -b $L/ji.tmp -o /dev/null $B; C=$(curl -s -c $L/ji.tmp -b $L/ji.tmp $B | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
P=$(curl -s -c $L/ji.tmp -b $L/ji.tmp -d "csrf=$C&a=entrar&usuario=nadie-1912&captcha=x" $B)
T "un ingreso fallido no da avisos de PHP" $([[ $P != *"Warning"* && $P != *"Undefined array key"* ]] && echo 1)
R=$(php -r "require '$L/lib.php'; \$i = lic_leer()['intentos']; echo count(\$i['api:prueba1912'] ?? []), ' ', count(\$i['pago:prueba1912'] ?? []), ' ', count(array_filter(\$i, fn(\$x, \$k) => is_int(\$k) && (\$x['ip'] ?? '') === '10.9.9.9', ARRAY_FILTER_USE_BOTH));")
T "tras el ingreso fallido los límites de la API y de pagos siguen ($R)" $([[ ${R% *} == "2 1" ]] && echo 1)
T "el intento de ingreso viejo (más de 15 min) se descarta y el reciente queda" $([[ ${R##* } == 1 ]] && echo 1)
php -r "require '$L/lib.php'; \$d = lic_leer(); \$d['intentos'] = []; lic_guardar(\$d);"; rm -f $L/ji.tmp; kill $SV 2>/dev/null
echo "$ok/$n"
