#!/bin/zsh
# 1.6.67 (auditoría §2): panel de licencias sin clave y sesiones. Uso: copiar licencias/ a una carpeta con datos/ vacío y datos/sin_captcha.txt, levantar «php -S 127.0.0.1:8098 -t <carpeta>» y correr: zsh pruebas/v1667_licencias.sh <carpeta>
L=$1; B=http://127.0.0.1:8098/; J1=$L/j1.tmp; J2=$L/j2.tmp; rm -f $J1 $J2
csrf(){ grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
totp(){ php -r "require '$L/seguridad.php'; echo lic_totp('$1', intdiv(time(),30));"; }
P=$(curl -s -c $J1 -b $J1 $B); C=$(echo $P | csrf); echo "1) primera pantalla: $(echo $P | grep -o 'No necesita clave' | head -1)"
P=$(curl -s -c $J1 -b $J1 -d "csrf=$C&a=crear&usuario=dueno&captcha=x" $B); S=$(echo $P | grep -o 'Clave manual: <code>[^<]*' | sed 's/.*<code>//;s/ //g'); echo "2) paso QR, secreto len=${#S}"
P=$(curl -s -c $J1 -b $J1 -d "csrf=$C&a=crear_ok&codigo=000000" $B); echo "3) código malo: $(echo $P | grep -o 'El código no coincide' | head -1)"
K=$(totp $S); curl -s -c $J1 -b $J1 -o /dev/null -w "4) código bueno → %{http_code} %{redirect_url}\n" -d "csrf=$C&a=crear_ok&codigo=$K" $B
P=$(curl -s -c $J1 -b $J1 "${B}?seguridad=1"); echo "5) seguridad: $(echo $P | grep -o 'Guarde estos códigos de respaldo' | head -1) | $(echo $P | grep -o 'Sesiones y dispositivos' | head -1) | $(echo $P | grep -o 'Este equipo' | head -1) | $(echo $P | grep -o 'Crear una clave' | head -1)"
php -r "require '$L/lib.php'; \$d=lic_leer(); echo '   hash vacío: ', var_export(\$d['admin']['hash']==='',true), ' · sesiones: ', count(\$d['sesiones']??[]), \"\n\";"
# segundo equipo
P=$(curl -s -c $J2 -b $J2 -A 'Mozilla/5.0 (iPhone) Safari/604.1' $B); C2=$(echo $P | csrf)
curl -s -c $J2 -b $J2 -A 'Mozilla/5.0 (iPhone) Safari/604.1' -o /dev/null -d "csrf=$C2&a=entrar&usuario=dueno&captcha=x" $B
sleep 31; K=$(totp $S); curl -s -c $J2 -b $J2 -A 'Mozilla/5.0 (iPhone) Safari/604.1' -o /dev/null -w "6) equipo 2 ingresa con código → %{http_code}\n" -d "csrf=$C2&a=codigo&codigo=$K" $B
P=$(curl -s -c $J2 -b $J2 -A 'Mozilla/5.0 (iPhone) Safari/604.1' "${B}?clientes=1"); echo "   equipo 2 dentro: $(echo $P | grep -c 'a=salir\|value=\"salir\"')"
P=$(curl -s -c $J1 -b $J1 "${B}?seguridad=1"); echo "7) equipo 1 ve: $(echo $P | grep -o 'Safari · iPhone / iPad' | head -1)"; C=$(echo $P | csrf)
P=$(curl -s -c $J1 -b $J1 -d "csrf=$C&a=dos_quitar" $B); echo "8) quitar último método sin clave: $(echo $P | grep -o 'Su cuenta no tiene clave' | head -1)"
P=$(curl -s -c $J1 -b $J1 -d "csrf=$C&a=ses_otras" $B); echo "9) cerrar las demás: $(echo $P | grep -o 'Se cerraron [0-9]* sesiones' | head -1)"
P=$(curl -s -L -c $J2 -b $J2 "${B}?clientes=1"); echo "10) equipo 2 fuera: $(echo $P | grep -o 'Su sesión se cerró desde otro equipo' | head -1)"
P=$(curl -s -c $J1 -b $J1 "${B}?seguridad=1"); echo "11) equipo 1 sigue dentro: $(echo $P | grep -o 'Sesiones y dispositivos' | head -1)"
