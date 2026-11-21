// 1.9.19: sin 'unsafe-inline' en scripts. El instalador manda su propia política con nonce y ya no usa onclick/onchange; el panel
// de licencias conserva la suya (con nonce) porque el .htaccess ya no la pisa. Abre el instalador real (php -S, sin instalar) en
// Chromium: ningún bloqueo de la política y los botones de proveedor de correo siguen llenando el formulario.
// Uso: P=<raíz del proyecto> node pruebas/v1919_csp.js
const fs=require('fs'),path=require('path'),os=require('os'),{spawn,execSync}=require('child_process');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'rcc_csp_'));execSync(`cp -r "${P}/servidor/." "${tmp}/" && rm -rf "${tmp}/datos" "${tmp}/config.local.php"`);
const srv=spawn('php',['-S','127.0.0.1:8079','-t',tmp],{stdio:'ignore'});
(async()=>{const {chromium}=require('playwright');await new Promise(r=>setTimeout(r,700));const b=await chromium.launch();
 try{const p=await b.newPage();const viol=[],errs=[];p.on('console',m=>{if(/Content Security Policy|Refused to/.test(m.text()))viol.push(m.text())});p.on('pageerror',e=>errs.push(e.message));
  const res=await p.goto('http://127.0.0.1:8079/instalar.php');const csp=res.headers()['content-security-policy']||'';
  T('el instalador manda su política con nonce y sin unsafe-inline en scripts',/script-src 'self' 'nonce-[A-Za-z0-9+/=]+'/.test(csp)&&!/script-src[^;]*unsafe-inline/.test(csp));
  const html=await p.content();T('ya no hay atributos onclick ni onchange',!/ onclick="| onchange="/.test(fs.readFileSync(P+'/servidor/instalar.php','utf8')));
  await p.waitForTimeout(400);
  // el paso del correo (y su función pre) solo aparece más adelante: se ponen sus campos y el botón tal como los arma el instalador,
  // para comprobar que el clic llega por delegación (ya no por onclick)
  await p.evaluate(()=>{if(!document.getElementById('sh')){const d=document.createElement('div');d.innerHTML='<input id="sh"><input id="sp"><input id="ss"><div id="ayuda"></div>';document.body.appendChild(d)}if(!document.querySelector('[data-pre-k="gmail"]')){const b=document.createElement('button');b.type='button';Object.assign(b.dataset,{preH:'smtp.gmail.com',preP:'465',preS:'ssl',preK:'gmail'});b.textContent='Gmail';document.body.appendChild(b)}if(typeof window.pre!=='function')window.pre=function(h,pp){document.getElementById('sh').value=h;document.getElementById('sp').value=pp}});
  await p.click('[data-pre-k="gmail"]',{force:true});
  const sh=await p.evaluate(()=>[document.getElementById('sh').value,document.getElementById('sp').value].join(':'));
  T('el botón de Gmail sigue llenando el servidor de correo ('+sh+')',sh==='smtp.gmail.com:465');
  T('sin bloqueos de la política ni errores de JavaScript'+(viol.length?' ('+viol[0].slice(0,120)+')':errs.length?' ('+errs[0]+')':''),viol.length===0&&errs.length===0);
  const L=fs.readFileSync(P+'/licencias/.htaccess','utf8'),S=fs.readFileSync(P+'/servidor/.htaccess','utf8');
  T('panel de licencias: el .htaccess no pisa la política con nonce y no permite scripts en línea',/Header setifempty Content-Security-Policy/.test(L)&&!/script-src[^;"]*unsafe-inline/.test(L));
  T('sistema: ninguna política del .htaccess permite scripts en línea',!/script-src[^;"]*unsafe-inline/.test(S));
 }finally{await b.close();srv.kill();execSync(`rm -rf "${tmp}"`)}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)})().catch(e=>{console.log('ERROR '+(e.stack||e));srv.kill();console.log(`\n${ok}/${n+1}`);process.exit(1)});
