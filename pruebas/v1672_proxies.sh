#!/bin/zsh
# 1.6.72 (auditoría §3): proxies de confianza. Uso: zsh pruebas/v1672_proxies.sh (desde la carpeta del proyecto; no necesita servidor)
S=$PWD/servidor; ok=0; mal=0
caso() { # nombre esperado confiar lista remote xff cf xfp xfh
  R=$(RCC_CONFIAR_PROXY="$3" RCC_PROXIES_CONFIANZA="$4" php -r "\$_SERVER=['REMOTE_ADDR'=>'$5','HTTP_X_FORWARDED_FOR'=>'$6','HTTP_CF_CONNECTING_IP'=>'$7','HTTP_X_FORWARDED_PROTO'=>'$8','HTTP_X_FORWARDED_HOST'=>'$9','HTTP_HOST'=>'app.ejemplo.com'];require '$S/lib/config.php';require '$S/lib/seguridad.php';echo ip_cliente(),'|',es_https()?'https':'http','|',host_peticion();" 2>&1)
  if [[ "$R" == "$2" ]]; then ok=$((ok+1)); echo "  ✓ $1"; else mal=$((mal+1)); echo "  ✗ $1 → $R (esperado $2)"; fi
}
caso "sin confiar_proxy: ignora encabezados" "203.0.113.9|http|app.ejemplo.com" "" "" 203.0.113.9 1.2.3.4 5.6.7.8 https malo.com
caso "proxy local de confianza: IP real y https" "198.51.100.7|https|app.ejemplo.com" 1 "" 127.0.0.1 198.51.100.7 "" https ""
caso "IP inventada a la izquierda no se usa" "198.51.100.7|http|app.ejemplo.com" 1 "" 10.0.0.5 "6.6.6.6, 198.51.100.7" "" "" ""
caso "cliente directo (no proxy) no puede falsear" "203.0.113.9|http|app.ejemplo.com" 1 "" 203.0.113.9 "1.1.1.1" "2.2.2.2" https malo.com
caso "Cloudflare: CF-Connecting-IP" "198.51.100.8|https|app.ejemplo.com" 1 "" 172.64.1.1 "198.51.100.8" 198.51.100.8 https ""
caso "CF-Connecting-IP desde proxy local no Cloudflare se ignora" "198.51.100.9|http|app.ejemplo.com" 1 "" 127.0.0.1 "198.51.100.9" 6.6.6.6 "" ""
caso "lista propia de proxies" "198.51.100.10|http|app.ejemplo.com" 1 "192.0.2.10" 192.0.2.10 "198.51.100.10" "" "" ""
caso "lista propia: otra IP no es proxy" "10.0.0.5|http|app.ejemplo.com" 1 "192.0.2.10" 10.0.0.5 "198.51.100.11" "" "" ""
caso "X-Forwarded-Host solo desde proxy de confianza" "198.51.100.12|https|panel.ejemplo.com" 1 "" 127.0.0.1 "198.51.100.12" "" https panel.ejemplo.com
echo "RESULTADO: $ok bien, $mal mal"
