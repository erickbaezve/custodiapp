#!/bin/zsh
# 1.8.0: Difusión del panel de licencias. Uso: copia de licencias/ con datos/ vacío + datos/sin_captcha.txt, lic_mail() redirigido a $2
# (y «falla@demo.test» como buzón que rechaza), «php -S 127.0.0.1:8098 -t <copia>»; luego: zsh pruebas/v180_lic_difusion.sh <copia> <archivo de correos>
L=$1; CAP=$2; B=http://127.0.0.1:8098/; J=$L/j.tmp; rm -f $J; ok=0; n=0
T(){ n=$((n+1)); if [[ $2 == 1 ]]; then ok=$((ok+1)); echo "OK    $1"; else echo "FALLA $1"; fi }
csrf(){ grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
totp(){ php -r "require '$L/seguridad.php'; echo lic_totp('$1', intdiv(time(),30));"; }
P=$(curl -s -c $J -b $J $B); C=$(echo $P | csrf)
P=$(curl -s -c $J -b $J -d "csrf=$C&a=crear&usuario=dueno&captcha=x" $B); S=$(echo $P | grep -o 'Clave manual: <code>[^<]*' | sed 's/.*<code>//;s/ //g')
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=crear_ok&codigo=$(totp $S)" $B
# un cliente con correo para la lista automática
php -r "require '$L/lib.php'; \$d=lic_leer(); \$d['clientes']['cli1']=['nombre'=>'Transportes Uno','contacto'=>'Marta Ruiz','correo'=>'marta@uno.test','clave'=>'K1','pagos'=>[]]; \$d['clientes']['cli2']=['nombre'=>'Sin correo','correo'=>'','clave'=>'K2','pagos'=>[]]; lic_guardar(\$d);"
C=$(curl -s -c $J -b $J "${B}?difusion=1&dl=1" | csrf); P=$(curl -s -c $J -b $J "${B}?difusion=1"); T "abre Difusión" $([[ $P == *"Difusión"* && $P == *"Nueva campaña"* ]] && echo 1)
P=$(curl -s "${B}?difusion=1"); T "sin sesión no se ve Difusión" $([[ $P != *"Nueva campaña"* ]] && echo 1)
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=dif_lista&nombre=Prospectos" $B
LID=$(php -r "require '$L/lib.php'; echo array_key_first(lic_dif_leer()['listas']);"); T "crea la lista" $([[ -n $LID ]] && echo 1)
curl -s -c $J -b $J -o /dev/null --data-urlencode "texto=Nombre,Correo
Ana Pérez, ana@demo.test
Luis; luis@demo.test; @canal_luis
ana@demo.test
Rota, falla@demo.test
Baja, baja@demo.test" -d "csrf=$C&a=dif_agregar&id=$LID" $B
N=$(php -r "require '$L/lib.php'; echo count(lic_dif_leer()['listas']['$LID']['contactos']);"); T "agrega 4 contactos sin repetir ($N)" $([[ $N == 4 ]] && echo 1)
P=$(curl -s -c $J -b $J -d "csrf=$C&a=dif_camp&op=guardar&asunto=Hola&boton_url=javascript:alert(1)&lista=$LID&canal=correo" -L $B); T "rechaza botón con javascript:" $([[ $P == *"debe empezar por https"* ]] && echo 1)
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=dif_camp&op=guardar&asunto=Novedades para {nombre}&titulo=Hola {nombre}&boton_txt=Ver&boton_url=https://ejemplo.com&lista=$LID&canal=correo" --data-urlencode "cuerpo=Texto **importante** <script>x</script>" $B
CID=$(php -r "require '$L/lib.php'; echo array_key_first(lic_dif_leer()['campanas']);"); T "guarda la campaña" $([[ -n $CID ]] && echo 1)
P=$(curl -s -c $J -b $J "${B}?difusion=1&camp=$CID"); T "vista previa con plantilla y HTML escapado" $([[ $P == *"srcdoc="* && $P == *"&amp;lt;script&amp;gt;"* && $P != *"<script>x</script>"* ]] && echo 1)
TOK=$(php -r "require '$L/lib.php'; foreach(lic_dif_leer()['listas']['$LID']['contactos'] as \$k) if(\$k['correo']==='baja@demo.test') echo \$k['token'];")
P=$(curl -s "${B}?baja=$TOK"); T "baja pública con su enlace" $([[ $P == *"no recibirá más"* ]] && echo 1)
P=$(curl -s "${B}?baja=$(printf 'f%.0s' {1..32})"); T "enlace falso no da de baja" $([[ $P == *"no es válido"* ]] && echo 1)
: > $CAP; P=$(curl -s -c $J -b $J -L -d "csrf=$C&a=dif_camp&op=prueba&id=$CID&asunto=Novedades para {nombre}&titulo=Hola {nombre}&lista=$LID&canal=correo&p_correo=yo@demo.test" $B)
T "prueba solo a quien se indica" $([[ $(wc -l < $CAP | tr -d ' ') == 1 && $(cat $CAP) == *'"para":"yo@demo.test"'* && $(cat $CAP) == *'[Prueba]'* ]] && echo 1)
P=$(curl -s -c $J -b $J -L -d "csrf=$C&a=dif_camp&op=enviar&id=$CID&asunto=Novedades para {nombre}&titulo=Hola {nombre}&lista=$LID&canal=correo" $B); T "sin confirmar no envía" $([[ $P == *"Confirmo el envío"* && $(php -r "require '$L/lib.php'; echo lic_dif_leer()['campanas']['$CID']['estado'];") == borrador ]] && echo 1)
: > $CAP; curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=dif_camp&op=enviar&confirmo=1&id=$CID&asunto=Novedades para {nombre}&titulo=Hola {nombre}&lista=$LID&canal=correo" --data-urlencode "cuerpo=Texto" $B
for i in 1 2 3; do curl -s -c $J -b $J -o /dev/null "${B}?difusion=1&enviando=$CID"; done
R=$(php -r "require '$L/lib.php'; \$c=lic_dif_leer()['campanas']['$CID']; echo \$c['estado'].' '.\$c['ok'].' '.\$c['fallos'].' '.\$c['total'];"); T "envío terminado ($R)" $([[ $R == "enviada 2 1 3" ]] && echo 1)
T "un correo por persona y nunca al dado de baja" $([[ $(wc -l < $CAP | tr -d ' ') == 2 && $(cat $CAP) != *baja@demo* ]] && echo 1)
T "personaliza {nombre} y trae enlace de baja propio" $([[ $(cat $CAP) == *'Novedades para Ana P'* && $(cat $CAP) == *'?baja='* ]] && echo 1)
P=$(curl -s -c $J -b $J -L -d "csrf=$C&a=dif_camp&op=enviar&confirmo=1&id=$CID&asunto=X&lista=$LID&canal=correo" $B); T "no se reenvía una campaña enviada" $([[ $P == *"ya se envió"* ]] && echo 1)
# lista automática de clientes
curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=dif_camp&op=guardar&asunto=Aviso a clientes&lista=clientes&canal=correo" $B
C2=$(php -r "require '$L/lib.php'; foreach(lic_dif_leer()['campanas'] as \$i=>\$c) if(\$c['asunto']==='Aviso a clientes') echo \$i;")
: > $CAP; curl -s -c $J -b $J -o /dev/null -d "csrf=$C&a=dif_camp&op=enviar&confirmo=1&id=$C2&asunto=Aviso a clientes&lista=clientes&canal=correo" $B; curl -s -c $J -b $J -o /dev/null "${B}?difusion=1&enviando=$C2"
T "«Todos los clientes» llega solo a quien tiene correo" $([[ $(wc -l < $CAP | tr -d ' ') == 1 && $(cat $CAP) == *marta@uno.test* ]] && echo 1)
echo "$ok/$n"
