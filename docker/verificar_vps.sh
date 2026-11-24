#!/bin/sh
# 1.9.68 (auditoría 7.1, 7.2, INF-02, INF-04): comprobaciones en el VPS REAL. No cambia nada; solo informa.
# Uso (en el VPS, desde la carpeta del proyecto):   sh docker/verificar_vps.sh https://SU-DOMINIO
# Para la prueba desde una red EXTERNA, corra también desde su computador:  sh docker/verificar_vps.sh https://SU-DOMINIO solo-http
U="${1:?Uso: sh docker/verificar_vps.sh https://SU-DOMINIO [solo-http]}"; MODO="$2"; ok=0; mal=0
# Staging con certificado de prueba (autofirmado): RCC_INSEGURO=1 sh docker/verificar_vps.sh https://staging…  (nunca en producción)
K=""; [ "$RCC_INSEGURO" = "1" ] && K="-k"
si() { echo "OK    $1"; ok=$((ok+1)); }; no() { echo "FALLA $1"; mal=$((mal+1)); }
cod() { curl -s $K -o /dev/null -w '%{http_code}' --max-time 10 "$U/$1"; }
echo "== Rutas sensibles (deben dar 403 o 404) en $U"
for p in datos/.clave_maestra datos/.instalado datos/respaldos/ datos/t.sqlite config.local.php lib/config.php lib/version.php cli/clave_maestra.php .htaccess .git/config docker/.env; do
  c=$(cod "$p"); case "$c" in 403|404) si "/$p → $c";; *) no "/$p → $c (debería ser 403 o 404)";; esac; done
c=$(cod "instalar.php"); case "$c" in 404|403) si "instalador bloqueado ($c)";; *) no "instalar.php responde $c: termine o bloquee la instalación";; esac
c=$(cod "index.html"); [ "$c" = 200 ] && si "la aplicación responde (200)" || no "la aplicación responde $c"
case "$U" in https://*)
  h=$(curl -sI $K --max-time 10 "$U/index.html" | tr -d '\r')
  echo "$h" | grep -qi '^strict-transport-security:' && si "HSTS activo" || no "falta Strict-Transport-Security"
  echo "$h" | grep -qi '^content-security-policy:' && si "CSP activa" || no "falta Content-Security-Policy"
  echo | openssl s_client -connect "$(echo "$U" | sed 's#https://##;s#/.*##'):443" -servername "$(echo "$U" | sed 's#https://##;s#/.*##')" 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | sed 's/^/      certificado: /' ;;
  *) no "la dirección no usa HTTPS";; esac
c=$(curl -s $K -o /dev/null -w '%{http_code}' --max-time 10 "$(echo "$U" | sed 's#^https://#http://#')/index.html"); case "$c" in 301|302|308) si "HTTP redirige a HTTPS ($c)";; *) no "HTTP sin redirección a HTTPS ($c)";; esac
if [ "$MODO" != "solo-http" ]; then
  echo "== Docker y servidor"
  F=docker/.env; [ -f "$F" ] && { p=$(stat -c '%a' "$F" 2>/dev/null || stat -f '%Lp' "$F"); [ "$p" = 600 ] && si "docker/.env con permisos 600" || no "docker/.env con permisos $p (use chmod 600)"; } || no "no hay docker/.env"
  DC="docker compose ${RCC_PROYECTO:+-p $RCC_PROYECTO} --env-file docker/.env -f docker/docker-compose.yml"
  for s in app db; do id=$($DC ps -q $s 2>/dev/null); [ -n "$id" ] || { no "contenedor $s no está en marcha"; continue; }
    r=$(docker inspect -f '{{.HostConfig.RestartPolicy.Name}}' "$id"); [ "$r" = unless-stopped ] && si "$s se reinicia solo ($r)" || no "$s sin reinicio automático ($r)"
    hs=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{end}}' "$id"); [ -n "$hs" ] && { [ "$hs" = healthy ] && si "$s saludable (healthcheck)" || no "$s: healthcheck $hs"; }; done
  [ -z "$($DC port db 3306 2>/dev/null | grep -v ':0$')" ] && si "la base de datos no está publicada" || no "la base de datos está publicada hacia afuera"
  b=$($DC port app 8080 2>/dev/null); case "$b" in 127.0.0.1:*) si "la app escucha solo en el propio servidor ($b)";; *) no "la app escucha en $b (ponga RCC_PUERTO_PUBLICO=127.0.0.1:8080 y un proxy con HTTPS delante)";; esac
  echo "== Puertos abiertos en el servidor (revise que solo estén 22/443/80)"; (ss -tlnp 2>/dev/null || netstat -tlnp 2>/dev/null) | awk 'NR==1 || /LISTEN/' | grep -v '127.0.0.1\|\[::1\]' | sed 's/^/      /'
  command -v ufw >/dev/null && { ufw status | grep -q 'Status: active' && si "firewall ufw activo" || no "firewall ufw apagado"; } || echo "      (sin ufw: revise el firewall del proveedor o nftables)"
  $DC exec -T app php cli/clave_maestra.php huella 2>/dev/null | sed 's/^/      /'
  echo "      Compare esa huella con la de la copia de la clave maestra que guarda fuera del servidor."
fi
echo; echo "$ok correctas · $mal por revisar"; [ "$mal" = 0 ]
