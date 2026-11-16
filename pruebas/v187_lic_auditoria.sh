#!/bin/zsh
# 1.8.7: auditoría interna del panel de licencias (Difusión). Mismo servidor de pruebas que v180_lic_difusion.sh (datos/ limpio).
L=$1; B=http://127.0.0.1:8098/; J=$L/ja.tmp; JX=$L/jx.tmp; rm -f $J $JX; ok=0; n=0
T(){ n=$((n+1)); if [[ $2 == 1 ]]; then ok=$((ok+1)); echo "OK    $1"; else echo "FALLA $1"; fi }
csrf(){ grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
totp(){ php -r "require '$L/seguridad.php'; echo lic_totp('$1', intdiv(time(),30));"; }
listas(){ php -r "require '$L/lib.php'; echo count(lic_dif_leer()['listas']);"; }
# atacante sin sesión: toma un token CSRF válido de la pantalla de ingreso e intenta crear una lista y enviar
CX=$(curl -s -c $JX -b $JX $B | csrf); n0=$(listas)
curl -s -c $JX -b $JX -o /dev/null -d "csrf=$CX&a=dif_lista&nombre=Ataque" $B
curl -s -c $JX -b $JX -o /dev/null -d "csrf=$CX&a=dif_camp&op=enviar&confirmo=1&asunto=X&lista=clientes&canal=correo" $B
T "sin sesión no se crean listas ni campañas" $([[ $(listas) == $n0 && $(php -r "require '$L/lib.php'; echo count(lic_dif_leer()['campanas']);") == 0 ]] && echo 1)
P=$(curl -s -c $JX -b $JX "${B}?difusion=1&enviando=abcdef"); T "sin sesión, ?difusion y ?enviando muestran el ingreso" $([[ $P != *"Nueva campaña"* && $P != *"Enviando"* ]] && echo 1)
P=$(curl -s -c $JX -b $JX -d "a=dif_lista&nombre=SinToken" $B -w '%{http_code}' -o /dev/null); T "sin token CSRF la petición se rechaza ($P)" $([[ $P == 400 ]] && echo 1)
for t in "' OR 1=1 --" "%25" "c$(printf '0%.0s' {1..31})" "../../datos/licencias"; do P=$(curl -s -G --data-urlencode "baja=$t" $B); [[ $P == *"no es válido"* ]] || bad=1; done; T "baja pública: tokens trampa no se aceptan" $([[ -z $bad ]] && echo 1)
# dueño con sesión: inyección de HTML en una campaña
P=$(curl -s -c $J -b $J $B); C=$(echo $P | csrf); P=$(curl -s -c $J -b $J -d "csrf=$C&a=crear&usuario=dueno&captcha=x" $B); S=$(echo $P | grep -o 'Clave manual: <code>[^<]*' | sed 's/.*<code>//;s/ //g')
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=crear_ok&codigo=$(totp $S)" $B
C=$(curl -s -c $J -b $J "${B}?difusion=1&dl=1" | csrf)
X='<script>alert(1)</script><img src=x onerror=alert(2)>'
curl -s -c $J -b $J -o /dev/null --data-urlencode "asunto=$X" --data-urlencode "titulo=$X" --data-urlencode "cuerpo=$X" --data-urlencode "boton_txt=$X" -d "csrf=$C&a=dif_camp&op=guardar&lista=clientes&canal=ambos" $B
CID=$(php -r "require '$L/lib.php'; echo array_key_first(lic_dif_leer()['campanas']);")
P1=$(curl -s -c $J -b $J "${B}?difusion=1"); P2=$(curl -s -c $J -b $J "${B}?difusion=1&camp=$CID")
T "la lista de campañas no ejecuta el HTML inyectado" $([[ -n $CID && $P1 != *"<script>alert(1)"* && $P1 != *"onerror=alert(2)>"* ]] && echo 1)
T "el editor y las vistas previas tampoco" $([[ $P2 != *"<script>alert(1)"* && $P2 != *"<img src=x onerror"* ]] && echo 1)
P=$(curl -s -c $J -b $J -d "csrf=$C&a=dif_camp&op=guardar&id=$CID&asunto=Y&boton_url=javascript:alert(1)&lista=clientes&canal=correo" -L $B); T "botón con javascript: rechazado" $([[ $P == *"debe empezar por https"* ]] && echo 1)
echo "$ok/$n"
