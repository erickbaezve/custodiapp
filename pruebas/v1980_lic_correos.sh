#!/bin/zsh
# 1.9.80: «Correos» del panel de licencias: cada correo con textos (es/en/pt), activar/desactivar, copias y diseño (Tarjetas, Franja, Minimalista).
# Uso: zsh pruebas/v1980_lic_correos.sh <copia del panel con lic_mail redirigido> <archivo de correos>
# Trabaja sobre una copia propia (datos vacíos) servida en 127.0.0.1:8193.
L0=$1; CAP0=$2; L=$(mktemp -d); B=http://127.0.0.1:8193/; J=$L/j.tmp; ok=0; n=0
# copia sin las cookies (*.tmp) ni los datos de otras pruebas
cp -R $L0/. $L/; rm -f $L/*.tmp(N); rm -rf $L/datos; mkdir -p $L/datos; touch $L/datos/sin_captcha.txt; CAP=$L/correos.txt; : > $CAP
sed -i "s#$CAP0#$CAP#" $L/seguridad.php
# un servidor viejo en el mismo puerto respondería por el nuestro: se cierra y se comprueba con una marca propia
pkill -f "127.0.0.1:8193" 2>/dev/null; sleep 0.3; MK=$RANDOM$RANDOM; echo $MK > $L/marca.txt
php -d display_errors=1 -d error_reporting=-1 -S 127.0.0.1:8193 -t $L >/dev/null 2>&1 & SV=$!; trap 'kill $SV 2>/dev/null; rm -rf $L' EXIT
for i in {1..50}; do [[ $(curl -s ${B}marca.txt) == $MK ]] && break; sleep 0.1; done
[[ $(curl -s ${B}marca.txt) == $MK ]] || { echo "FALLA no se pudo levantar el servidor de prueba en 8193"; echo "0/1"; exit 1; }
T(){ n=$((n+1)); if [[ $2 == 1 ]]; then ok=$((ok+1)); echo "OK    $1"; else echo "FALLA $1"; fi }
csrf(){ grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
totp(){ php -r "require '$L/seguridad.php'; echo lic_totp('$1', intdiv(time(),30));"; }
P=$(curl -s -c $J -b $J $B); C=$(echo $P | csrf)
P=$(curl -s -c $J -b $J -d "csrf=$C&a=crear&usuario=dueno&captcha=x" $B); S=$(echo $P | grep -o 'Clave manual: <code>[^<]*' | sed 's/.*<code>//;s/ //g')
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=crear_ok&codigo=$(totp $S)" $B
P=$(curl -s -c $J -b $J "${B}?correos=1"); C=$(echo $P | csrf)
T "abre «Correos» con los 9 correos del panel y sin avisos de PHP" $([[ $P == *"Diseño de los correos"* && $(echo $P | grep -o 'name="k" value="[a-z_]*"' | grep -vc _dis) == 9 && $P != *"Warning"* && $P != *"Undefined"* ]] && echo 1)
T "el menú tiene «Correos»" $([[ $P == *'href="?correos=1"'* ]] && echo 1)
P=$(curl -s "${B}?correos=1"); T "sin sesión no se ve «Correos»" $([[ $P != *"Diseño de los correos"* ]] && echo 1)
# editar el aviso de mora: asunto con variable, HTML que se descarta, copia válida y una inválida, desactivar
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=correos_tx&k=aviso_mora&l=es&cc=jefe@demo.test, malo, otro@demo.test" --data-urlencode "asunto=Atención: {asunto}" --data-urlencode "titulo=<b>Mora</b> {asunto}" --data-urlencode "texto=Revise hoy.

{detalle}" $B
R=$(php -r "require '$L/lib.php'; echo json_encode(lic_leer()['correosTx']['aviso_mora'] ?? null, JSON_UNESCAPED_UNICODE);")
T "guarda textos sin HTML, solo copias válidas y lo deja desactivado (sin «on»)" $([[ $R == *'"asunto":"Atención: {asunto}"'* && $R == *'"titulo":"Mora {asunto}"'* && $R == *'jefe@demo.test'* && $R == *'otro@demo.test'* && $R != *malo* && $R == *'"on":false'* ]] && echo 1)
R=$(php -r "require '$L/lib.php'; \$d=lic_leer(); echo lic_ce_on(\$d,'aviso_mora')?'si':'no', ' ', lic_ce(\$d,'aviso_mora','asunto',['asunto'=>'Sin pago: X']), ' ', count(lic_ce_cc(\$d,'aviso_mora'));")
T "el texto usa las variables y el correo queda apagado ($R)" $([[ $R == "no Atención: Sin pago: X 2" ]] && echo 1)
R=$(php -r "require '$L/lib.php'; \$d=lic_leer(); \$d['notif']['correo']='yo@demo.test'; echo lic_aviso(\$d,'mora','Sin pago: X','detalle') ? 'enviado' : 'no';"); T "un aviso apagado no sale por correo" $([[ $R == "no" && ! -s $CAP ]] && echo 1)
# activarlo: sale al destino y a las 2 copias, con el asunto editado
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=correos_tx&k=aviso_mora&l=es&on=1&cc=jefe@demo.test,otro@demo.test" --data-urlencode "asunto=Atención: {asunto}" $B
php -r "require '$L/lib.php'; \$d=lic_leer(); \$d['notif']['correo']='yo@demo.test'; lic_aviso(\$d,'mora','Sin pago: X','detalle');" >/dev/null
R=$(php -r "\$n=0;\$p=[];foreach(file('$CAP') as \$l){\$j=json_decode(\$l,true);if((\$j['asunto']??'')==='Atención: Sin pago: X'){\$n++;\$p[]=\$j['para'];}}sort(\$p);echo \$n,' ',implode(',',\$p);")
T "activado: llega al correo de avisos y a las 2 copias con el asunto editado ($R)" $([[ $R == "3 jefe@demo.test,otro@demo.test,yo@demo.test" ]] && echo 1)
# el código para ingresar no se puede apagar ni lleva copias
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=correos_tx&k=codigo&l=es&cc=x@demo.test" --data-urlencode "titulo=Su código de {sistema}" $B
R=$(php -r "require '$L/lib.php'; \$d=lic_leer(); echo lic_ce_on(\$d,'codigo')?'si':'no', ' ', count(lic_ce_cc(\$d,'codigo')), ' ', lic_ce(\$d,'codigo','titulo',['sistema'=>'Custodiapp']);")
T "el código no se apaga ni lleva copias, pero su título sí se edita ($R)" $([[ $R == "si 0 Su código de Custodiapp" ]] && echo 1)
# inglés aparte y restaurar
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=correos_tx&k=ingreso&l=en&on=1" --data-urlencode "titulo=Hello panel" $B
R=$(php -r "require '$L/lib.php'; echo json_encode(lic_leer()['correosTx']['ingreso'] ?? null);"); T "los textos en inglés se guardan aparte" $([[ $R == *'"en":{"titulo":"Hello panel"}'* && $R != *'"es"'* ]] && echo 1)
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=correos_tx&k=ingreso&l=en&restaurar=1" $B
R=$(php -r "require '$L/lib.php'; echo json_encode(lic_leer()['correosTx']['ingreso'] ?? null);"); T "«Restaurar el texto original» borra los textos ($R)" $([[ $R == "null" ]] && echo 1)
# diseño
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=correos_tx&k=_dis&dis=franja&color=%237c3aed" $B
P=$(curl -s -c $J -b $J "${B}?correos=1&vista=prueba"); T "diseño Franja con color propio en la vista previa (modo claro y oscuro)" $([[ $P == *"background-color:#1f7a4d;padding:18px 24px"* && $P == *"#7c3aed"* && $P == *"data-oscuro"* ]] && echo 1)
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=correos_tx&k=_dis&dis=minimal&color_marca=1" $B
P=$(curl -s -c $J -b $J "${B}?correos=1&vista=ingreso"); T "diseño Minimalista: datos en líneas, sin tarjetas" $([[ $P == *"width:40%;vertical-align:top"* && $P != *'class="ec"'* ]] && echo 1)
P=$(curl -s "${B}?correos=1&vista=ingreso"); T "la vista previa pide sesión" $([[ $P != *"Ingreso al panel de licencias"* ]] && echo 1)
echo "$ok/$n"
