<?php
/* Panel de licencias: verificación en dos pasos (app, correo, SMS, WhatsApp), cifrado de secretos
   y actualizador del propio panel. Lo carga index.php. */

/* ----- Cifrado en reposo (AES-256-GCM) para tokens de pasarelas y el secreto TOTP ----- */
function lic_llave(): string
{
    // 1.7.4: la llave maestra puede vivir fuera de datos/ (variable de entorno RCC_LIC_LLAVE = base64 de 32 bytes; debe ser la misma que datos/clave.php si ya hay secretos guardados)
    $env = (string) getenv('RCC_LIC_LLAVE'); if ($env !== '') { $k = base64_decode($env, true); if ($k !== false && strlen($k) === 32) return $k; }
    $f = __DIR__ . '/datos/clave.php';
    if (!is_file($f)) {
        file_put_contents($f, LIC_PREF . base64_encode(random_bytes(32)), LOCK_EX);
        @chmod($f, 0600);
    }
    $r = (string) file_get_contents($f);
    return (string) base64_decode(substr($r, strlen(LIC_PREF)));
}
function lic_cifrar(string $t): string
{
    if ($t === '') return '';
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($t, 'aes-256-gcm', lic_llave(), OPENSSL_RAW_DATA, $iv, $tag);
    return 'g1:' . base64_encode($iv . $tag . $c);
}
function lic_descifrar($s): string
{
    if (!is_string($s) || !str_starts_with($s, 'g1:')) return (string) $s;
    $b = (string) base64_decode(substr($s, 3));
    $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', lic_llave(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    return $p === false ? '' : $p;
}

/* Clave segura del superadministrador */

/* Captcha propio del panel de licencias: imagen SVG generada aquí, sin servicios externos. El código se guarda con hash en la sesión y sirve una sola vez. */
function lic_captcha_nuevo(): string
{
    $al = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $c = '';
    for ($i = 0; $i < 5; $i++) $c .= $al[random_int(0, strlen($al) - 1)];
    $_SESSION['cap'] = ['h' => hash('sha256', $c . session_id()), 't' => time()];
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="190" height="64" viewBox="0 0 190 64"><rect width="190" height="64" rx="8" fill="#1d2630"/>';
    for ($i = 0; $i < 7; $i++) $svg .= '<path d="M' . random_int(0, 190) . ' ' . random_int(0, 64) . ' Q' . random_int(0, 190) . ' ' . random_int(0, 64) . ' ' . random_int(0, 190) . ' ' . random_int(0, 64) . '" stroke="#' . ['5b6b7c', '8a6a2b', '4a7c6a'][random_int(0, 2)] . '" stroke-width="' . random_int(1, 2) . '" fill="none"/>';
    for ($i = 0; $i < 5; $i++) {
        $x = 18 + $i * 34; $y = random_int(40, 48); $r = random_int(-22, 22); $f = random_int(30, 38);
        $svg .= '<text x="' . $x . '" y="' . $y . '" font-family="Verdana,Arial,sans-serif" font-weight="bold" font-size="' . $f . '" fill="#' . ['f2b24a', 'e8eef5', 'ffd98a', 'bcd7ff'][random_int(0, 3)] . '" transform="rotate(' . $r . ' ' . $x . ' ' . $y . ')">' . $c[$i] . '</text>';
    }
    for ($i = 0; $i < 60; $i++) $svg .= '<circle cx="' . random_int(0, 190) . '" cy="' . random_int(0, 64) . '" r="1" fill="#9aa7b4" opacity=".6"/>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg . '</svg>');
}
/* 1.6.43: Google reCAPTCHA v2 si el superadministrador guardó sus claves (Seguridad); si no, el código propio en imagen */
function lic_rc(): array { $r = $GLOBALS['LIC_RC'] ?? []; return (!empty($r['site']) && !empty($r['secret'])) ? $r : []; }
function lic_rc_verificar(string $resp, string $secret): bool
{
    if ($resp === '') return false;
    $q = http_build_query(['secret' => $secret, 'response' => $resp, 'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '']); $out = false;
    if (function_exists('curl_init')) { $ch = curl_init('https://www.google.com/recaptcha/api/siteverify'); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $q, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]); $out = curl_exec($ch); if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */ }
    else $out = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded', 'content' => $q, 'timeout' => 10]]));
    $j = is_string($out) ? json_decode($out, true) : null; return !empty($j['success']);
}
function lic_captcha_ok($in): bool
{
    if (is_file(__DIR__ . '/datos/sin_captcha.txt')) return true; // 1.6.67: interruptor de emergencia / pruebas (solo quien tiene acceso a los archivos del servidor)
    if ($rc = lic_rc()) return lic_rc_verificar((string) ($_POST['g-recaptcha-response'] ?? ''), (string) $rc['secret']);
    $c = $_SESSION['cap'] ?? null; unset($_SESSION['cap']);
    if (!$c || time() - (int) $c['t'] > 600) return false;
    return hash_equals($c['h'], hash('sha256', strtoupper(preg_replace('/\s+/', '', (string) $in)) . session_id()));
}
function lic_captcha_html(): string
{
    if ($rc = lic_rc()) return '<div class="g-recaptcha" data-sitekey="' . htmlspecialchars((string) $rc['site'], ENT_QUOTES) . '" style="margin:4px 0"></div><script src="https://www.google.com/recaptcha/api.js?hl=es" async defer nonce="' . htmlspecialchars((string) ($GLOBALS['NONCE'] ?? ''), ENT_QUOTES) . '"></script>';
    return '<label>Código de verificación<span style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><img src="' . lic_captcha_nuevo() . '" width="190" height="64" alt="Código de verificación" style="border-radius:8px;max-width:100%"><a href="./" class="m" style="font-size:12px">Otro código</a></span><input name="captcha" required autocomplete="off" autocapitalize="characters" maxlength="8" placeholder="Escriba las 5 letras o números" style="text-transform:uppercase"></label>';
}
function lic_clave_debil(string $c): string
{
    if (strlen($c) < 10) return 'La clave debe tener al menos 10 caracteres.';
    if (!preg_match('/[A-Z]/', $c)) return 'La clave debe tener al menos una letra MAYÚSCULA.';
    if (!preg_match('/[a-z]/', $c)) return 'La clave debe tener al menos una letra minúscula.';
    if (!preg_match('/\d/', $c)) return 'La clave debe tener al menos un número.';
    return '';
}

/* ----- TOTP (RFC 6238): Google Authenticator, Microsoft Authenticator, Authy ----- */
function lic_b32_enc(string $b): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $o = '';
    foreach (str_split($bits, 5) as $g) $o .= $a[bindec(str_pad($g, 5, '0'))];
    return $o;
}
function lic_b32_dec(string $s): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT);
    $o = '';
    foreach (str_split($bits, 8) as $g) if (strlen($g) === 8) $o .= chr(bindec($g));
    return $o;
}
function lic_totp(string $secreto, int $paso): string
{
    $h = hash_hmac('sha1', pack('N*', 0) . pack('N*', $paso), lic_b32_dec($secreto), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Acepta ±30 s de desfase y no permite reutilizar el mismo código ($ult guarda el último intervalo usado). */
function lic_totp_ok(string $secreto, string $codigo, int &$ult): bool
{
    $codigo = preg_replace('/\D/', '', $codigo);
    if (strlen($codigo) !== 6 || $secreto === '') return false;
    $p = (int) floor(time() / 30);
    for ($i = -1; $i <= 1; $i++) {
        if (hash_equals(lic_totp($secreto, $p + $i), $codigo)) {
            if ($p + $i <= $ult) return false;
            $ult = $p + $i;
            return true;
        }
    }
    return false;
}

/* Generador de QR (el mismo de la aplicación, sin librerías externas) para configurar la app de códigos */
const LIC_QR_JS = <<<'JS'
function qrSvg(text,px){
  var ECC=[-1,10,16,26,18,24,16,18,22,22,26,30,22,22,24,24,28,28,26,26,26],NB=[-1,1,1,1,2,2,4,4,4,5,5,5,8,9,9,10,10,11,13,14,16];
  var data=[],s=unescape(encodeURIComponent(String(text)));for(var i=0;i<s.length;i++)data.push(s.charCodeAt(i));
  function rawMods(v){var r=(16*v+128)*v+64;if(v>=2){var n=Math.floor(v/7)+2;r-=(25*n-10)*n-55;if(v>=7)r-=36}return r}
  function dataCw(v){return Math.floor(rawMods(v)/8)-ECC[v]*NB[v]}
  var ver=1;for(;ver<=20;ver++){var cc=ver<10?8:16;if(4+cc+data.length*8<=dataCw(ver)*8)break}if(ver>20)return"";
  var bits=[],ap=function(v,n){for(var j=n-1;j>=0;j--)bits.push((v>>>j)&1)};
  ap(4,4);ap(data.length,ver<10?8:16);data.forEach(function(b){ap(b,8)});
  var cap=dataCw(ver)*8;ap(0,Math.min(4,cap-bits.length));ap(0,(8-bits.length%8)%8);for(var pad=0xEC;bits.length<cap;pad^=0xEC^0x11)ap(pad,8);
  var dcw=[];for(i=0;i<bits.length;i+=8){var b=0;for(var k=0;k<8;k++)b=(b<<1)|bits[i+k];dcw.push(b)}
  function mul(x,y){var z=0;for(var i=7;i>=0;i--){z=(z<<1)^((z>>>7)*0x11D);z^=((y>>>i)&1)*x}return z}
  function divisor(d){var r=[];for(var i=0;i<d-1;i++)r.push(0);r.push(1);var root=1;for(i=0;i<d;i++){for(var j=0;j<r.length;j++){r[j]=mul(r[j],root);if(j+1<r.length)r[j]^=r[j+1]}root=mul(root,2)}return r}
  function rem(d,dv){var r=dv.map(function(){return 0});d.forEach(function(b){var f=b^r.shift();r.push(0);dv.forEach(function(c,i){r[i]^=mul(c,f)})});return r}
  var nb=NB[ver],eb=ECC[ver],raw=Math.floor(rawMods(ver)/8),nsb=nb-raw%nb,sbl=Math.floor(raw/nb),dv=divisor(eb),blocks=[];
  for(i=0,k=0;i<nb;i++){var dat=dcw.slice(k,k+sbl-eb+(i<nsb?0:1));k+=dat.length;var ec=rem(dat,dv);if(i<nsb)dat.push(0);blocks.push(dat.concat(ec))}
  var all=[];for(i=0;i<blocks[0].length;i++)blocks.forEach(function(bl,j){if(i!==sbl-eb||j>=nsb)all.push(bl[i])});
  var N=ver*4+17,M=[],F=[];for(i=0;i<N;i++){M.push(new Array(N).fill(false));F.push(new Array(N).fill(false))}
  function set(x,y,d){M[y][x]=d;F[y][x]=true}
  for(i=0;i<N;i++){set(6,i,i%2===0);set(i,6,i%2===0)}
  function finder(x,y){for(var dy=-4;dy<=4;dy++)for(var dx=-4;dx<=4;dx++){var d=Math.max(Math.abs(dx),Math.abs(dy)),xx=x+dx,yy=y+dy;if(xx>=0&&xx<N&&yy>=0&&yy<N)set(xx,yy,d!==2&&d!==4)}}
  finder(3,3);finder(N-4,3);finder(3,N-4);
  var al=[];if(ver>1){var na=Math.floor(ver/7)+2,st=ver===32?26:Math.ceil((ver*4+4)/(na*2-2))*2;al=[6];for(var p=N-7;al.length<na;p-=st)al.splice(1,0,p)}
  al.forEach(function(a,ii){al.forEach(function(b,jj){if((ii===0&&jj===0)||(ii===0&&jj===al.length-1)||(ii===al.length-1&&jj===0))return;for(var dy=-2;dy<=2;dy++)for(var dx=-2;dx<=2;dx++)set(a+dx,b+dy,Math.max(Math.abs(dx),Math.abs(dy))!==1)})});
  function fmt(mask){var d=(0<<3)|mask,r=d;for(var i=0;i<10;i++)r=(r<<1)^((r>>>9)*0x537);var bt=((d<<10)|r)^0x5412,g=function(i){return((bt>>>i)&1)!==0};
    for(i=0;i<=5;i++)set(8,i,g(i));set(8,7,g(6));set(8,8,g(7));set(7,8,g(8));for(i=9;i<15;i++)set(14-i,8,g(i));
    for(i=0;i<8;i++)set(N-1-i,8,g(i));for(i=8;i<15;i++)set(8,N-15+i,g(i));set(8,N-8,true)}
  fmt(0);
  if(ver>=7){var r2=ver;for(i=0;i<12;i++)r2=(r2<<1)^((r2>>>11)*0x1F25);var vb=(ver<<12)|r2;for(i=0;i<18;i++){var bb=((vb>>>i)&1)!==0,a1=N-11+i%3,b1=Math.floor(i/3);set(a1,b1,bb);set(b1,a1,bb)}}
  var bi=0;for(var right=N-1;right>=1;right-=2){if(right===6)right=5;for(var vert=0;vert<N;vert++)for(var j2=0;j2<2;j2++){var x=right-j2,up=((right+1)&2)===0,y=up?N-1-vert:vert;if(!F[y][x]&&bi<all.length*8){M[y][x]=((all[bi>>>3]>>>(7-(bi&7)))&1)!==0;bi++}}}
  function msk(m){for(var y=0;y<N;y++)for(var x=0;x<N;x++){if(F[y][x])continue;var inv;switch(m){case 0:inv=(x+y)%2===0;break;case 1:inv=y%2===0;break;case 2:inv=x%3===0;break;case 3:inv=(x+y)%3===0;break;case 4:inv=(Math.floor(x/3)+Math.floor(y/2))%2===0;break;case 5:inv=x*y%2+x*y%3===0;break;case 6:inv=(x*y%2+x*y%3)%2===0;break;default:inv=((x+y)%2+x*y%3)%2===0}if(inv)M[y][x]=!M[y][x]}}
  function pen(){var r=0,x,y,c,run,dark=0;for(y=0;y<N;y++){run=1;for(x=1;x<N;x++){if(M[y][x]===M[y][x-1]){run++;if(run===5)r+=3;else if(run>5)r++}else run=1}}
    for(x=0;x<N;x++){run=1;for(y=1;y<N;y++){if(M[y][x]===M[y-1][x]){run++;if(run===5)r+=3;else if(run>5)r++}else run=1}}
    for(y=0;y<N-1;y++)for(x=0;x<N-1;x++){c=M[y][x];if(c===M[y][x+1]&&c===M[y+1][x]&&c===M[y+1][x+1])r+=3}
    for(y=0;y<N;y++)for(x=0;x<N;x++){if(M[y][x])dark++;if(x+6<N&&M[y][x]&&!M[y][x+1]&&M[y][x+2]&&M[y][x+3]&&M[y][x+4]&&!M[y][x+5]&&M[y][x+6])r+=40;if(y+6<N&&M[y][x]&&!M[y+1][x]&&M[y+2][x]&&M[y+3][x]&&M[y+4][x]&&!M[y+5][x]&&M[y+6][x])r+=40}
    return r+Math.floor(Math.abs(dark*20-N*N*10)/(N*N))*10}
  var best=0,bp=1e9;for(var m=0;m<8;m++){msk(m);fmt(m);var pp=pen();if(pp<bp){bp=pp;best=m}msk(m)}
  msk(best);fmt(best);
  var q=4,W=N+q*2,d="";for(y=0;y<N;y++)for(x=0;x<N;x++)if(M[y][x])d+="M"+(x+q)+","+(y+q)+"h1v1h-1z";
  return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '+W+' '+W+'" width="'+(px||200)+'" height="'+(px||200)+'" shape-rendering="crispEdges" role="img" aria-label="Código QR"><rect width="100%" height="100%" fill="#fff"/><path d="'+d+'" fill="#000"/></svg>'}
JS;

/* Ojo para mostrar u ocultar contraseñas en el panel */
const LIC_OJO_JS = <<<'JS'
/* Ojo para mostrar u ocultar contraseñas: se agrega solo a cada campo de contraseña */
(function(){var OJO='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>',NO='<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.9 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  function poner(i){if(i.dataset.ojo)return;i.dataset.ojo="1";var w=document.createElement("span");w.className="pwdw";w.style.cssText="position:relative;display:block;width:100%";i.parentNode.insertBefore(w,i);w.appendChild(i);i.style.paddingRight="44px";i.style.width="100%";i.style.boxSizing="border-box";
    var b=document.createElement("button");b.type="button";b.className="ojo";b.setAttribute("aria-label","Mostrar contraseña");b.title="Mostrar contraseña";b.innerHTML=OJO;
    b.style.cssText="position:absolute;right:4px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:inherit;opacity:.65;cursor:pointer;padding:6px;line-height:0;min-height:0;box-shadow:none";
    b.addEventListener("click",function(e){e.preventDefault();e.stopPropagation();var ver=i.type==="password";i.type=ver?"text":"password";b.innerHTML=ver?NO:OJO;var t=ver?"Ocultar contraseña":"Mostrar contraseña";b.title=t;b.setAttribute("aria-label",t);i.focus()});w.appendChild(b)}
  function todos(r){[].forEach.call((r||document).querySelectorAll('input[type="password"]'),poner)}
  window.ojosClave=todos;
  if(document.readyState!=="loading")todos();else document.addEventListener("DOMContentLoaded",function(){todos()});
  try{new MutationObserver(function(){todos()}).observe(document.documentElement,{childList:true,subtree:true})}catch(e){}
})();

JS;

/* Selector de código de país para los teléfonos del panel (predeterminado Venezuela +58) */
const LIC_TEL_JS = <<<'JS'
(function(){var P=[["58","VE"],["57","CO"],["51","PE"],["593","EC"],["507","PA"],["52","MX"],["56","CL"],["54","AR"],["55","BR"],["506","CR"],["502","GT"],["504","HN"],["503","SV"],["505","NI"],["591","BO"],["595","PY"],["598","UY"],["1","US"],["34","ES"]];
function cc(v){v=String(v||"").replace(/\s/g,"");if(v[0]!=="+")return null;var m=null;P.forEach(function(p){if(v.indexOf("+"+p[0])===0&&(!m||p[0].length>m.length))m=p[0]});return m}
[].forEach.call(document.querySelectorAll('input[type="tel"]'),function(i){if(i.dataset.tp)return;i.dataset.tp=1;var c=cc(i.value)||"58",w=document.createElement("span");w.className="telw";var s=document.createElement("select");s.setAttribute("aria-label","Código de país");s.innerHTML=P.map(function(p){return '<option value="'+p[0]+'"'+(p[0]===c?" selected":"")+'>'+p[1]+' +'+p[0]+'</option>'}).join("");i.parentNode.insertBefore(w,i);w.appendChild(s);w.appendChild(i);
var ap=function(){var v=String(i.value||"").trim(),o=cc(v);if(o)v=v.replace(/\s/g,"").slice(o.length+1);v=v.replace(/\D/g,"").replace(/^0+/,"");i.value=v?"+"+s.value+" "+v:""};s.addEventListener("change",ap);i.addEventListener("blur",function(){if(i.value.trim())ap()})})})();
JS;

/* ----- Envío de códigos ----- */
const LIC_METODOS = ['app' => 'App de códigos (recomendado)', 'passkey' => 'Passkey o llave de seguridad', 'telegram' => 'Telegram', 'correo' => 'Correo electrónico', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

function lic_tel(string $t): string
{
    $n = preg_replace('/[^\d+]/', '', $t);
    if ($n === '') return '';
    if ($n[0] !== '+') $n = '+' . ltrim($n, '0');
    return strlen($n) >= 9 ? $n : '';
}
function lic_post(string $url, string $body, array $headers = [], ?string $basic = null): array
{
    if (!preg_match('#^https?://#i', $url)) throw new RuntimeException('URL de pasarela no válida.');
    if (!function_exists('curl_init')) throw new RuntimeException('El servidor no tiene la extensión cURL.');
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
    if ($basic) curl_setopt($ch, CURLOPT_USERPWD, $basic);
    $out = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $e = curl_error($ch);
    if (PHP_VERSION_ID < 80000) curl_close($ch); /* 1.8.6: obsoleta en PHP 8.5, sin efecto desde PHP 8 */
    if ($code === 0) throw new RuntimeException('Sin conexión con la pasarela: ' . $e);
    return [$code, $out];
}
/** Envía un código de 6 dígitos por el método elegido. Lanza RuntimeException si falla. */
function lic_enviar_codigo(array $d, string $metodo, string $destino, string $codigo): void
{
    $m = $d['msj'] ?? [];
    $txt = lic_t("Custodiapp · Panel de licencias\nSu código de acceso es: %s\nVence en 5 minutos. Si no fue usted, cambie su clave.", $codigo);
    if ($metodo === 'correo') {
        if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Correo no válido.');
        $host = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
        $vC = ['codigo' => $codigo, 'fecha' => date('d/m/Y h:i a'), 'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'sistema' => (string) (($d['proveedor'] ?? [])['sistema'] ?? 'Custodiapp')]; // 1.9.80: textos editables
        $html = lic_correo_html($d, lic_ce($d, 'codigo', 'titulo', $vC), lic_ce_html(lic_ce($d, 'codigo', 'texto', $vC)), htmlspecialchars(lic_t('Mensaje automático. No responda este correo.')), 560,
          ['tono' => 'info', 'etiqueta' => lic_ce($d, 'codigo', 'etiqueta', $vC), 'codigo' => $codigo, 'vence' => lic_t('Vence en 5 minutos'), 'filas' => [[lic_t('Fecha y hora'), date('d/m/Y h:i a')], [lic_t('Dirección IP'), (string) ($_SERVER['REMOTE_ADDR'] ?? '')]]])
          . '';
        $html = str_replace('</td></tr><tr><td class="ep" style="background-color', '<div style="margin-top:14px;background-color:#fdf0d6;border-left:4px solid #8a5a00;border-radius:8px;padding:10px 14px;font-size:13px;color:#6b4600">' . htmlspecialchars(lic_t('Si usted no intentó ingresar, no escriba el código y cambie su clave de inmediato.')) . '</div></td></tr><tr><td class="ep" style="background-color', $html);
        lic_mail($d, $destino, lic_ce($d, 'codigo', 'asunto', $vC), $html, '', 'Licencias RCC');
        return;
    }
    if ($metodo === 'sms') {
        $s = $m['sms'] ?? [];
        $to = lic_tel($destino);
        if (!$to) throw new RuntimeException('Número de teléfono no válido (use el formato internacional, ej. +57…).');
        $p = $s['proveedor'] ?? 'android';
        $clave = lic_descifrar($s['clave'] ?? '');
        if ($p === 'traccar') { // Traccar SMS Gateway: solo URL del teléfono y token
            $r = lic_post((string) ($s['url'] ?? ''), json_encode(['to' => $to, 'message' => $txt], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'Authorization: ' . $clave]);
        } elseif ($p === 'textbee') { // TextBee (código abierto): device ID + API key
            $r = lic_post('https://api.textbee.dev/api/v1/gateway/devices/' . rawurlencode((string) ($s['usuario'] ?? '')) . '/send-sms', json_encode(['recipients' => [$to], 'message' => $txt], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'x-api-key: ' . $clave]);
        } elseif ($p === 'twilio') {
            $sid = (string) ($s['usuario'] ?? '');
            $r = lic_post("https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json", http_build_query(['To' => $to, 'From' => $s['desde'] ?? '', 'Body' => $txt]), ['Content-Type: application/x-www-form-urlencoded'], $sid . ':' . $clave);
        } elseif ($p === 'http') {
            $r = lic_post((string) ($s['url'] ?? ''), json_encode(['to' => $to, 'message' => $txt], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'Authorization: Bearer ' . $clave]);
        } else {
            $r = lic_post((string) ($s['url'] ?? 'https://api.sms-gate.app/3rdparty/v1/message'), json_encode(['message' => $txt, 'phoneNumbers' => [$to]], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json'], ($s['usuario'] ?? '') . ':' . $clave);
        }
        if ($r[0] < 200 || $r[0] >= 300) throw new RuntimeException('La pasarela SMS respondió ' . $r[0] . '.');
        return;
    }
    if ($metodo === 'telegram') {
        $G = $m['tg'] ?? []; $tok = lic_descifrar($G['token'] ?? ''); $chat = preg_replace('/[^0-9-]/', '', $destino ?: ($G['chat'] ?? ''));
        if ($tok === '' || $chat === '') throw new RuntimeException('Configure el bot de Telegram (token y su chat ID) en Pasarelas.');
        $r = lic_post('https://api.telegram.org/bot' . $tok . '/sendMessage', http_build_query(['chat_id' => $chat, 'text' => $txt]), ['Content-Type: application/x-www-form-urlencoded']);
        if ($r[0] < 200 || $r[0] >= 300) throw new RuntimeException('Telegram respondió ' . $r[0] . '. Revise el token y que le haya escrito /start a su bot.');
        return;
    }
    if ($metodo === 'whatsapp') {
        $w = $m['wa'] ?? [];
        $to = ltrim(lic_tel($destino), '+');
        if (!$to || empty($w['phoneId']) || empty($w['token'])) throw new RuntimeException('Configure WhatsApp (Phone number ID, token y plantilla) en Pasarelas.');
        $body = ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => ['name' => $w['plantilla'] ?: 'codigo_acceso', 'language' => ['code' => $w['idioma'] ?: 'es'], 'components' => [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $codigo]]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $codigo]]]]]];
        $r = lic_post('https://graph.facebook.com/v20.0/' . rawurlencode((string) $w['phoneId']) . '/messages', json_encode($body, JSON_UNESCAPED_UNICODE), ['Content-Type: application/json', 'Authorization: Bearer ' . lic_descifrar($w['token'])]);
        if ($r[0] < 200 || $r[0] >= 300) throw new RuntimeException('WhatsApp respondió ' . $r[0] . '.');
        return;
    }
    throw new RuntimeException('Método no válido.');
}
/** Oculta parte del destino: e***@gmail.com · +57 ••• ••• 4521 */
function lic_oculto(string $metodo, string $x): string
{
    if ($metodo === 'correo') {
        [$u, $dom] = array_pad(explode('@', $x, 2), 2, '');
        return mb_substr($u, 0, 1) . '***@' . $dom;
    }
    return $x === '' ? '' : substr($x, 0, 3) . ' ••• ••• ' . substr($x, -4);
}
function lic_respaldo_nuevos(): array
{
    $a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $c = [];
    for ($i = 0; $i < 8; $i++) {
        $o = '';
        for ($j = 0; $j < 10; $j++) $o .= $a[random_int(0, 31)] . ($j === 4 ? '-' : '');
        $c[] = $o;
    }
    return $c;
}

/* ----- Actualizador del propio panel ----- */
// 1.7.4: todos los archivos del panel (antes solo 7: mp.php, pago.php, contacto.php, logo.php y las traducciones no se instalaban al actualizar)
const LIC_ARCHIVOS = ['index.php', 'api.php', 'lib.php', 'descargar.php', 'seguridad.php', 'contacto.php', 'pago.php', 'mp.php', 'logo.php', 'i18n_correo.php', 'rcc-i18n.js', 'geo.json', 'historial.json', '.htaccess', 'robots.txt'];

/** Lee un ZIP del panel: devuelve [nombre => contenido] solo de los archivos permitidos (nunca toca datos/). */
/** 1.9.43: lo que se publica para los clientes debe ser el paquete del SISTEMA (rastreo-instalador.zip). Devuelve '' si está bien o el motivo. */
function lic_zip_tipo_sistema(string $ruta, string $ver = ''): string
{
    if (!class_exists('ZipArchive')) return '';
    $z = new ZipArchive(); if ($z->open($ruta) !== true) return 'No se pudo abrir el ZIP.';
    $h = fn($n) => $z->locateName($n) !== false;
    $panel = $h('lib.php') && $h('api.php') && ($h('mp.php') || $h('descargar.php') || $h('pago.php'));
    $sis = $h('api/index.php') && $h('lib/version.php') && $h('index.html');
    $v = ''; if ($sis && preg_match("/RCC_VERSION = '([\\d.]+)'/", (string) $z->getFromName('lib/version.php'), $m)) $v = $m[1];
    $z->close();
    if ($panel) return 'Ese archivo es la actualización del PANEL DE LICENCIAS (rastreo-licencias.zip). Para los clientes se publica rastreo-instalador.zip. No se publicó nada. (El panel se actualiza en «Actualizar este panel».)';
    if (!$sis) return 'Ese ZIP no es la actualización del sistema Custodiapp (le falta index.html, api/index.php o lib/version.php). Use rastreo-instalador.zip. No se publicó nada.';
    if ($ver !== '' && $v !== '' && $v !== $ver) return "El archivo es la versión $v y escribió $ver. Revise que sea el archivo correcto. No se publicó nada.";
    return '';
}
function lic_zip_leer(string $ruta): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('El servidor no tiene la extensión ZIP de PHP (php-zip). Pídala a su hosting.');
    $z = new ZipArchive();
    if ($z->open($ruta) !== true) throw new RuntimeException('No se pudo abrir el ZIP.');
    $out = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = str_replace('\\', '/', (string) $z->getNameIndex($i));
        if ($n === '' || str_ends_with($n, '/')) continue;
        if (str_contains($n, '..') || $n[0] === '/' || preg_match('#^[a-z]:#i', $n)) throw new RuntimeException('El ZIP contiene rutas no permitidas.');
        $base = preg_replace('#^(licencias|rastreo-licencias)/#', '', $n); // admite el ZIP con o sin carpeta
        if (str_starts_with($base, 'datos/')) continue;                       // los datos del panel nunca se reemplazan
        if (!in_array($base, LIC_ARCHIVOS, true)) continue;
        $c = $z->getFromIndex($i);
        if ($c === false || strlen($c) > 4 * 1024 * 1024) throw new RuntimeException('Archivo dañado o demasiado grande: ' . $base);
        if (str_ends_with($base, '.php') && !str_starts_with(ltrim($c), '<?php')) throw new RuntimeException('Archivo PHP no válido: ' . $base);
        $out[$base] = $c;
    }
    $z->close();
    if (!isset($out['index.php'], $out['lib.php'])) throw new RuntimeException('Este ZIP no es del panel de licencias (falta index.php o lib.php). Use rastreo-licencias.zip.');
    return $out;
}
function lic_zip_version(array $archivos): string
{
    return preg_match("/const LIC_VERSION = '([\d.]+)'/", $archivos['lib.php'] ?? '', $m) ? $m[1] : '?';
}
/** Copia de seguridad de los archivos actuales en datos/respaldo-panel-AAAAMMDD-HHMMSS.zip */
function lic_respaldo_panel(): string
{
    $nombre = 'respaldo-panel-' . date('Ymd-His') . '.zip';
    $z = new ZipArchive();
    if ($z->open(__DIR__ . '/datos/' . $nombre, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('No se pudo crear la copia de seguridad.');
    foreach (LIC_ARCHIVOS as $f) if (is_file(__DIR__ . '/' . $f)) $z->addFile(__DIR__ . '/' . $f, $f);
    $z->close();
    @chmod(__DIR__ . '/datos/' . $nombre, 0600);
    // Se conservan las 5 copias más recientes
    $L = glob(__DIR__ . '/datos/respaldo-panel-*.zip') ?: [];
    rsort($L);
    foreach (array_slice($L, 5) as $v) @unlink($v);
    return $nombre;
}
/** Escribe los archivos de forma atómica (archivo temporal + rename) */
// Escribe un archivo probando varias estrategias (hostings con permisos, NFS o LOCK_EX restringidos)
function lic_escribir(string $dest, string $c): bool
{
    $dir = dirname($dest); $base = basename($dest);
    $tmp = $dir . '/' . ltrim($base, '.') . '.nuevo.tmp';
    // 1) temporal + rename (atómico)
    if (@file_put_contents($tmp, $c) === strlen($c)) { if (@rename($tmp, $dest)) return true; @unlink($tmp); }
    // 2) sobrescribir en el sitio (archivo escribible aunque la carpeta no lo sea)
    if (is_file($dest)) {
        if (!is_writable($dest)) @chmod($dest, 0644);
        if (($h = @fopen($dest, 'cb')) !== false) {
            $ok = @ftruncate($h, 0) && @fwrite($h, $c) === strlen($c); @fflush($h); @fclose($h);
            if ($ok) return true;
        }
        if (@file_put_contents($dest, $c) === strlen($c)) return true;
        // 3) borrar y crear de nuevo (carpeta escribible, archivo ajeno)
        if (@unlink($dest) && @file_put_contents($dest, $c) === strlen($c)) return true;
    } elseif (@file_put_contents($dest, $c) === strlen($c)) return true;
    return false;
}
function lic_datos_proteger(): void
{
    // 1.7.4: datos/ siempre con su .htaccess (aunque el panel se haya instalado sin él)
    $f = __DIR__ . '/datos/.htaccess';
    if (is_dir(__DIR__ . '/datos') && !is_file($f)) @file_put_contents($f, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
}
function lic_instalar(array $archivos): array
{
    lic_datos_proteger();
    // Respaldo en memoria: si algo falla a la mitad, se restaura lo ya reemplazado
    $previo = []; $fallo = null; $pend = [];
    foreach ($archivos as $n => $c) {
        $dest = __DIR__ . '/' . $n;
        $existe = is_file($dest);
        if ($existe) $previo[$n] = @file_get_contents($dest);
        if (!lic_escribir($dest, (string) $c)) {
            if ($n === '.htaccess') continue; // protección opcional del servidor web: se conserva la actual
            // 1.7.6: un archivo NUEVO que el servidor no deja crear (carpeta de otro usuario) no cancela la actualización:
            // los archivos nuevos son opcionales para que el panel funcione; se avisa cuáles subir a mano
            if (!$existe) { $pend[] = $n; continue; }
            $u = function_exists('posix_getpwuid') && function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : get_current_user();
            $pe = is_file($dest) ? substr(sprintf('%o', @fileperms($dest)), -4) : 'no existe';
            $pd = substr(sprintf('%o', @fileperms(__DIR__)), -4);
            $fallo = 'No se pudo escribir ' . $n . ' (permisos archivo ' . $pe . ', carpeta ' . $pd . ', usuario PHP ' . $u . '). Dé permiso de escritura (755/644 con el mismo propietario que PHP) a la carpeta licencias y sus .php desde el Administrador de archivos, o extraiga el zip allí manualmente.';
            break;
        }
    }
    if ($fallo !== null) {
        foreach ($previo as $n => $c) if ($c !== false) lic_escribir(__DIR__ . '/' . $n, $c);
        if (function_exists('opcache_reset')) @opcache_reset();
        throw new RuntimeException($fallo);
    }
    if (function_exists('opcache_reset')) @opcache_reset();
    return $pend;
}
function lic_respaldos_panel(): array
{
    $L = glob(__DIR__ . '/datos/respaldo-panel-*.zip') ?: [];
    rsort($L);
    return array_map('basename', $L);
}
/* ----- Passkey / llave de seguridad (WebAuthn) para el panel: verificación propia, sin librerías ----- */
function lpk_b64e($b) { return rtrim(strtr(base64_encode((string) $b), '+/', '-_'), '='); }
function lpk_b64d($s) { return (string) base64_decode(strtr((string) $s, '-_', '+/') . str_repeat('=', (4 - strlen((string) $s) % 4) % 4)); }
// CBOR mínimo (lo que usan las respuestas WebAuthn): enteros, bytes, texto, listas, mapas y simples
function lpk_cbor($d, &$o = 0) {
    $ib = ord($d[$o++]); $mt = $ib >> 5; $ai = $ib & 31;
    if ($ai < 24) $n = $ai;
    elseif ($ai === 24) $n = ord($d[$o++]);
    elseif ($ai === 25) { $n = unpack('n', substr($d, $o, 2))[1]; $o += 2; }
    elseif ($ai === 26) { $n = unpack('N', substr($d, $o, 4))[1]; $o += 4; }
    elseif ($ai === 27) { $h = unpack('N2', substr($d, $o, 8)); $n = ($h[1] << 32) | $h[2]; $o += 8; }
    else throw new Exception('cbor');
    switch ($mt) {
        case 0: return $n;
        case 1: return -1 - $n;
        case 2: $r = substr($d, $o, $n); $o += $n; return $r;
        case 3: $r = substr($d, $o, $n); $o += $n; return $r;
        case 4: $a = []; for ($i = 0; $i < $n; $i++) $a[] = lpk_cbor($d, $o); return $a;
        case 5: $m = []; for ($i = 0; $i < $n; $i++) { $k = lpk_cbor($d, $o); $m[$k] = lpk_cbor($d, $o); } return $m;
        case 6: return lpk_cbor($d, $o);
        case 7: return $ai === 20 ? false : ($ai === 21 ? true : null);
    }
    throw new Exception('cbor');
}
function lpk_dlen($n) { return $n < 128 ? chr($n) : ($n < 256 ? "\x81" . chr($n) : "\x82" . pack('n', $n)); }
function lpk_dint($b) { $b = ltrim($b, "\x00"); if ($b === '' || ord($b[0]) > 127) $b = "\x00" . $b; return "\x02" . lpk_dlen(strlen($b)) . $b; }
// Clave pública COSE (ES256 o RS256) → PEM
function lpk_pem($k) {
    $alg = $k[3] ?? 0;
    if ($alg === -7 && ($k[1] ?? 0) === 2) {
        $x = (string) ($k[-2] ?? ''); $y = (string) ($k[-3] ?? ''); if (strlen($x) !== 32 || strlen($y) !== 32) return null;
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
    } elseif ($alg === -257 && ($k[1] ?? 0) === 3) {
        $seq = lpk_dint((string) ($k[-1] ?? '')) . lpk_dint((string) ($k[-2] ?? '')); $rsa = "\x30" . lpk_dlen(strlen($seq)) . $seq;
        $bit = "\x03" . lpk_dlen(strlen($rsa) + 1) . "\x00" . $rsa; $ai = hex2bin('300d06092a864886f70d0101010500');
        $body = $ai . $bit; $der = "\x30" . lpk_dlen(strlen($body)) . $body;
    } else return null;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}
function lic_ip_en_rangos($ip, array $rangos) {
    $a = @inet_pton((string) $ip); if ($a === false) return false;
    foreach ($rangos as $r) { $r = trim((string) $r); if ($r === '') continue;
        if (strpos($r, '/') === false) { $b = @inet_pton($r); if ($b !== false && $a === $b) return true; continue; }
        [$net, $bits] = explode('/', $r, 2); $b = @inet_pton($net); if ($b === false || strlen($a) !== strlen($b)) continue;
        $bits = (int) $bits; $n = intdiv($bits, 8); $rem = $bits % 8;
        if (substr($a, 0, $n) !== substr($b, 0, $n)) continue;
        if ($rem === 0) return true; $m = (0xff << (8 - $rem)) & 0xff; if ((ord($a[$n]) & $m) === (ord($b[$n]) & $m)) return true; }
    return false;
}
const LIC_RANGOS_LOCALES = ['127.0.0.0/8', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'];
const LIC_RANGOS_CF = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];
/* 1.6.72 (auditoría §3): X-Forwarded-Host / -Proto solo si la conexión viene del mismo servidor, la red privada o Cloudflare */
function lic_proxy_ok(): bool { $r = (string) ($_SERVER['REMOTE_ADDR'] ?? ''); return $r !== '' && lic_ip_en_rangos($r, array_merge(LIC_RANGOS_LOCALES, LIC_RANGOS_CF)); }
function lic_host(): string { $h = lic_proxy_ok() && !empty($_SERVER['HTTP_X_FORWARDED_HOST']) ? trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_HOST'])[0]) : (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'); return strtolower(preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $h)) ?: 'localhost'; }
function lic_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (lic_proxy_ok() && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'); }
function lpk_host() { return preg_replace('/:\d+$/', '', lic_host()); }
function lpk_origen_ok($o) {
    $h = lic_host();
    $https = lic_https();
    $esp = [($https ? 'https' : 'http') . '://' . $h];
    return in_array(strtolower((string) $o), array_map('strtolower', $esp), true) && ($https || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $h));
}
function lpk_desafio(): string { return lpk_b64e(random_bytes(32)); }
function lpk_cliente($cdj, $tipo, $esp) {
    $c = json_decode($cdj, true);
    if (!is_array($c) || ($c['type'] ?? '') !== $tipo || !$esp || !hash_equals($esp, (string) ($c['challenge'] ?? ''))) throw new Exception('Desafío no válido o vencido. Intente de nuevo.');
    if (!lpk_origen_ok($c['origin'] ?? '')) throw new Exception('El origen del navegador no coincide con este panel (use https).');
}
function lpk_authdata($ad) {
    if (strlen($ad) < 37) throw new Exception('Datos de la llave incompletos.');
    if (!hash_equals(hash('sha256', lpk_host(), true), substr($ad, 0, 32))) throw new Exception('La llave pertenece a otro dominio.');
    $fl = ord($ad[32]); if (!($fl & 1)) throw new Exception('Falta la presencia del usuario (toque la llave).');
    return ['flags' => $fl, 'cnt' => unpack('N', substr($ad, 33, 4))[1]];
}
function lpk_registrar($esp, $in) {
    $cdj = lpk_b64d($in['cdj'] ?? ''); lpk_cliente($cdj, 'webauthn.create', $esp);
    $o = 0; $att = lpk_cbor(lpk_b64d($in['att'] ?? ''), $o); $ad = (string) ($att['authData'] ?? '');
    $info = lpk_authdata($ad); if (!($info['flags'] & 0x40)) throw new Exception('La llave no envió su clave pública.');
    $p = 53; $cl = unpack('n', substr($ad, $p, 2))[1]; $p += 2; $cid = substr($ad, $p, $cl); $p += $cl;
    $key = lpk_cbor($ad, $p); $pem = lpk_pem($key); if (!$pem) throw new Exception('Tipo de llave no compatible (se aceptan ES256 y RS256).');
    return ['id' => lpk_b64e($cid), 'pem' => $pem, 'cnt' => $info['cnt'], 't' => date('c')];
}
function lpk_verificar($esp, $in, array &$lista, bool $exigirUV = false) {
    $id = (string) ($in['id'] ?? ''); $idx = -1;
    foreach ($lista as $i => $c) if (hash_equals($c['id'], $id)) $idx = $i;
    if ($idx < 0) throw new Exception('Esa llave no está registrada en este panel.');
    $cdj = lpk_b64d($in['cdj'] ?? ''); lpk_cliente($cdj, 'webauthn.get', $esp);
    $ad = lpk_b64d($in['ad'] ?? ''); $info = lpk_authdata($ad);
    if ($exigirUV && !($info['flags'] & 4)) throw new Exception('La passkey no verificó su identidad (huella, rostro o PIN). Cancele e ingrese con su clave.');
    if (openssl_verify($ad . hash('sha256', $cdj, true), lpk_b64d($in['sig'] ?? ''), $lista[$idx]['pem'], OPENSSL_ALGO_SHA256) !== 1) throw new Exception('La firma de la llave no es válida.');
    $v = (int) ($lista[$idx]['cnt'] ?? 0); if ($info['cnt'] !== 0 || $v !== 0) { if ($info['cnt'] <= $v) throw new Exception('Llave rechazada (contador repetido).'); }
    $lista[$idx]['cnt'] = $info['cnt']; $lista[$idx]['uso'] = date('c');
}
/* JS del navegador: crear (reg) u obtener (ing) la credencial y enviar el formulario #pkf */
function lpk_js(string $modo, string $ch, array $ids, string $usuario): string {
    $o = ['ch' => $ch, 'host' => lpk_host(), 'ids' => $ids, 'u' => $usuario, 'm' => $modo];
    return '(function(){var O=' . json_encode($o) . ',b=document.getElementById("pkb"),f=document.getElementById("pkf"),e=document.getElementById("pke");
function d(s){s=s.replace(/-/g,"+").replace(/_/g,"/");while(s.length%4)s+="=";var r=atob(s),u=new Uint8Array(r.length);for(var i=0;i<r.length;i++)u[i]=r.charCodeAt(i);return u.buffer}
function c(x){var u=new Uint8Array(x),s="";for(var i=0;i<u.length;i++)s+=String.fromCharCode(u[i]);return btoa(s).replace(/\+/g,"-").replace(/\//g,"_").replace(/=+$/,"")}
function set(k,v){f.elements[k].value=v}
if(!b)return;if(!window.PublicKeyCredential||!navigator.credentials){e.textContent="Este navegador no admite passkey. Use un código de respaldo o otro método.";b.disabled=true;return}
b.addEventListener("click",function(){e.textContent="";b.disabled=true;var p=O.m==="reg"?navigator.credentials.create({publicKey:{challenge:d(O.ch),rp:{name:"Licencias",id:O.host},user:{id:new TextEncoder().encode("superadmin"),name:O.u,displayName:O.u},pubKeyCredParams:[{type:"public-key",alg:-7},{type:"public-key",alg:-257}],authenticatorSelection:{userVerification:"preferred",residentKey:"preferred"},timeout:60000,attestation:"none",excludeCredentials:O.ids.map(function(i){return{type:"public-key",id:d(i)}})}}):navigator.credentials.get({publicKey:{challenge:d(O.ch),rpId:O.host,userVerification:"preferred",timeout:60000,allowCredentials:O.ids.map(function(i){return{type:"public-key",id:d(i)}})}});
p.then(function(r){var q=r.response;if(O.m==="reg"){set("cdj",c(q.clientDataJSON));set("att",c(q.attestationObject))}else{set("id",c(r.rawId));set("cdj",c(q.clientDataJSON));set("ad",c(q.authenticatorData));set("sig",c(q.signature))}f.submit()}).catch(function(x){b.disabled=false;e.textContent="No se pudo completar: "+(x&&x.name==="NotAllowedError"?"cancelado o sin respuesta de la llave.":(x&&x.message||x))})})})()';
}

function lic_log(array &$d, string $accion, string $detalle = ''): void {
    $d['actividad'][] = ['t' => date('c'), 'a' => $accion, 'd' => mb_substr($detalle, 0, 80), 'ip' => $_SERVER['REMOTE_ADDR'] ?? ''];
    if (count($d['actividad']) > 500) $d['actividad'] = array_slice($d['actividad'], -500);
}

function lic_metodos(array $D2): array { $l = []; if (!empty($D2['metodo'])) $l[] = $D2; foreach ($D2['extra'] ?? [] as $x) if (!empty($x['metodo'])) $l[] = $x; return $l; }
function &lic_mref(array &$d, int $i) { if ($i === 0) return $d['admin']['2fa']; return $d['admin']['2fa']['extra'][$i - 1]; }

/* Añade (o reemplaza el del mismo tipo) un método de dos pasos adicional; si coincide con el principal, actualiza el principal */
function lic_metodo_agregar(array &$d, array $E): void {
    if (($d['admin']['2fa']['metodo'] ?? '') === $E['metodo']) { foreach (['destino', 'secreto', 'ult'] as $k) $d['admin']['2fa'][$k] = $E[$k]; if ($E['metodo'] === 'passkey') $d['admin']['2fa']['passkeys'] = array_merge($d['admin']['2fa']['passkeys'] ?? [], $E['passkeys']); return; }
    foreach ($d['admin']['2fa']['extra'] ?? [] as $i => $x) if (($x['metodo'] ?? '') === $E['metodo']) { if ($E['metodo'] === 'passkey') $E['passkeys'] = array_merge($x['passkeys'] ?? [], $E['passkeys']); $d['admin']['2fa']['extra'][$i] = $E; return; }
    $d['admin']['2fa']['extra'][] = $E;
}

/* ----- Correo de salida del panel: SMTP o servicio por API (Brevo / Resend); si no hay nada configurado se usa mail() del hosting ----- */
function lic_smtp_cfg(array $d): array { return ($d['msj']['smtp'] ?? []) + ['modo' => 'mail', 'host' => '', 'puerto' => 465, 'seg' => 'ssl', 'usuario' => '', 'clave' => '', 'api_proveedor' => 'brevo', 'api_clave' => '', 'nombre' => '']; }
function lic_smtp_dialogo($fp, string $envia, string $esp): string
{
    if ($envia !== '') fwrite($fp, $envia . "\r\n");
    $r = '';
    while (($l = fgets($fp, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; }
    if ($r === '' || !str_starts_with($r, $esp)) throw new RuntimeException('El servidor de correo respondió: ' . (trim(substr($r, 0, 180)) ?: 'sin respuesta (revise servidor, puerto y seguridad SSL/STARTTLS)'));
    return $r;
}
function lic_smtp_enviar(string $host, int $puerto, string $seg, string $usuario, string $clave, string $de, array $para, string $mensaje): void
{
    $dest = ($seg === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $puerto;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $fp = @stream_socket_client($dest, $en, $es, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException('No se pudo conectar al servidor de correo (' . $es . '). Su hosting puede estar bloqueando los puertos 465/587: pruebe otro puerto o el modo API.');
    stream_set_timeout($fp, 15);
    try {
        lic_smtp_dialogo($fp, '', '220');
        $yo = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
        lic_smtp_dialogo($fp, 'EHLO ' . $yo, '250');
        if ($seg === 'tls') {
            lic_smtp_dialogo($fp, 'STARTTLS', '220');
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('No se pudo activar STARTTLS (certificado o puerto).');
            lic_smtp_dialogo($fp, 'EHLO ' . $yo, '250');
        }
        if ($usuario !== '') {
            lic_smtp_dialogo($fp, 'AUTH LOGIN', '334'); lic_smtp_dialogo($fp, base64_encode($usuario), '334'); lic_smtp_dialogo($fp, base64_encode($clave), '235');
        }
        lic_smtp_dialogo($fp, 'MAIL FROM:<' . $de . '>', '250');
        $ok = 0; foreach ($para as $p) { try { lic_smtp_dialogo($fp, 'RCPT TO:<' . $p . '>', '25'); $ok++; } catch (Throwable $e) {} }
        if (!$ok) throw new RuntimeException('El servidor de correo no aceptó el destinatario.');
        lic_smtp_dialogo($fp, 'DATA', '354');
        fwrite($fp, preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], "\r\n", $mensaje)) . "\r\n.\r\n");
        lic_smtp_dialogo($fp, '', '250');
        @fwrite($fp, "QUIT\r\n");
    } finally { @fclose($fp); }
}
/* Envía un correo HTML con la configuración del panel. Lanza excepción con el motivo si falla. */
function lic_mail(array $d, string $para, string $asunto, string $html, string $responder = '', string $nombre = ''): void
{
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Correo de destino no válido.');
    require_once __DIR__ . '/lic_oscuro.php'; $html = correo_modo_oscuro($html); // 1.9.79: tema claro y oscuro
    $C = lic_smtp_cfg($d); $P = $d['proveedor'] ?? []; $nombre = $nombre !== '' ? $nombre : (($C['nombre'] ?? '') ?: ($P['sistema'] ?? 'Custodiapp'));
    $host = preg_replace('/^www\./', '', preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
    $de = filter_var($d['msj']['remitente'] ?? '', FILTER_VALIDATE_EMAIL) ?: (filter_var($C['usuario'] ?? '', FILTER_VALIDATE_EMAIL) ?: 'no-responder@' . $host);
    $nombre = str_replace(["\r", "\n"], '', $nombre); $asunto = str_replace(["\r", "\n"], ' ', $asunto);
    $texto = trim(html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/tr|/h\d)[^>]*>#i', "\n", preg_replace('#<(style|script|head)[^>]*>.*?</\1>#is', '', $html))), ENT_QUOTES, 'UTF-8'));
    if (($C['modo'] ?? 'mail') === 'api') {
        $clave = lic_descifrar($C['api_clave'] ?? ''); if ($clave === '') throw new RuntimeException('Falta la clave API del servicio de correo.');
        if (($C['api_proveedor'] ?? 'brevo') === 'resend') {
            [$cod, $out] = lic_post('https://api.resend.com/emails', json_encode(['from' => "$nombre <$de>", 'to' => [$para], 'subject' => $asunto, 'html' => $html, 'text' => $texto] + ($responder ? ['reply_to' => $responder] : [])), ['Content-Type: application/json', 'Authorization: Bearer ' . $clave]);
        } else {
            [$cod, $out] = lic_post('https://api.brevo.com/v3/smtp/email', json_encode(['sender' => ['name' => $nombre, 'email' => $de], 'to' => [['email' => $para]], 'subject' => $asunto, 'htmlContent' => $html, 'textContent' => $texto] + ($responder ? ['replyTo' => ['email' => $responder]] : [])), ['Content-Type: application/json', 'api-key: ' . $clave]);
        }
        if ($cod < 200 || $cod >= 300) throw new RuntimeException('El servicio de correo respondió ' . $cod . ': ' . mb_substr(trim(strip_tags($out)), 0, 160));
        return;
    }
    $b = 'b_' . bin2hex(random_bytes(8));
    $h = ['From: =?UTF-8?B?' . base64_encode($nombre) . "?= <$de>", 'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(10)) . "@$host>", 'MIME-Version: 1.0'];
    if ($responder && filter_var($responder, FILTER_VALIDATE_EMAIL)) $h[] = 'Reply-To: ' . $responder;
    $cuerpo = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto)) . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--\r\n";
    $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
    if (($C['modo'] ?? 'mail') === 'smtp' && ($C['host'] ?? '') !== '') {
        lic_smtp_enviar($C['host'], (int) $C['puerto'], $C['seg'], $C['usuario'], lic_descifrar($C['clave']), $de, [$para], implode("\r\n", $h) . "\r\nTo: $para\r\nSubject: =?UTF-8?B?" . base64_encode($asunto) . "?=\r\n\r\n" . $cuerpo);
        return;
    }
    if (!@mail($para, '=?UTF-8?B?' . base64_encode($asunto) . '?=', $cuerpo, implode("\r\n", $h), '-f' . $de)) throw new RuntimeException('El hosting no pudo enviar con mail(). Configure el correo por SMTP o API en Pasarelas → Correo.');
}
