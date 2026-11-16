const crypto=require('crypto'),fs=require('fs');
const B='http://localhost:8095/api/index.php';
const H={'Content-Type':'application/json','Origin':'http://localhost:8095'};
let TOKEN='';
async function api(r,body,tok,method){const h=Object.assign({},H);if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r,{method:method||(body?'POST':'GET'),headers:h,body:body?JSON.stringify(body):undefined});const j=await res.json().catch(()=>({}));return Object.assign({_s:res.status},j)}
const {rs:rsL,S}=require('./_entrar'); // 1.6.81: ingreso sin clave
const cap=()=>{try{return fs.readFileSync(S+'/cap.txt','utf8').trim().split('\n').pop().split(' ')}catch(e){return[]}};
let ok=0,bad=0;const T=(n,c,x)=>{if(c){ok++;console.log('  ✓',n)}else{bad++;console.log('  ✗',n,x?JSON.stringify(x):'')}};
// TOTP
function b32d(s){const a='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';let bits='';for(const c of s.replace(/[^A-Z2-7]/gi,'').toUpperCase())bits+=a.indexOf(c).toString(2).padStart(5,'0');const o=[];for(let i=0;i+8<=bits.length;i+=8)o.push(parseInt(bits.slice(i,i+8),2));return Buffer.from(o)}
function totp(sec,off=0){const p=Math.floor(Date.now()/30000)+off,b=Buffer.alloc(8);b.writeBigUInt64BE(BigInt(p));const h=crypto.createHmac('sha1',b32d(sec)).update(b).digest();const o=h[19]&15;const n=((h[o]&127)<<24)|(h[o+1]<<16)|(h[o+2]<<8)|h[o+3];return String(n%1e6).padStart(6,'0')}
// CBOR encode mínimo
function cb(v){if(Buffer.isBuffer(v))return Buffer.concat([hd(2,v.length),v]);if(typeof v==='string'){const b=Buffer.from(v);return Buffer.concat([hd(3,b.length),b])}if(typeof v==='number'){return v>=0?hd(0,v):hd(1,-1-v)}if(Array.isArray(v))return Buffer.concat([hd(4,v.length),...v.map(cb)]);const k=Object.keys(v);return Buffer.concat([hd(5,k.length),...k.flatMap(x=>[cb(isNaN(x)?x:+x),cb(v[x])])])}
function hd(t,n){if(n<24)return Buffer.from([t<<5|n]);if(n<256)return Buffer.from([t<<5|24,n]);const b=Buffer.alloc(3);b[0]=t<<5|25;b.writeUInt16BE(n,1);return b}
const b64u=b=>Buffer.from(b).toString('base64url');
class Key{constructor(alg){this.alg=alg;this.cnt=0;this.kp=alg==='ES'?crypto.generateKeyPairSync('ec',{namedCurve:'P-256'}):crypto.generateKeyPairSync('rsa',{modulusLength:2048});this.id=crypto.randomBytes(32)}
 cose(){const j=this.kp.publicKey.export({format:'jwk'});if(this.alg==='ES')return cb({1:2,3:-7,'-1':1,'-2':Buffer.from(j.x,'base64url'),'-3':Buffer.from(j.y,'base64url')});return cb({1:3,3:-257,'-1':Buffer.from(j.n,'base64url'),'-2':Buffer.from(j.e,'base64url')})}
 rp(host){return crypto.createHash('sha256').update(host).digest()}
 create(o,origin,host,{badOrigin}={}){const cd=JSON.stringify({type:'webauthn.create',challenge:o.challenge,origin:badOrigin?'http://evil.com':origin});const cnt=Buffer.alloc(4);const cl=Buffer.alloc(2);cl.writeUInt16BE(this.id.length);const ad=Buffer.concat([this.rp(host),Buffer.from([0x45]),cnt,Buffer.alloc(16),cl,this.id,this.cose()]);return{id:b64u(this.id),clientDataJSON:b64u(cd),attestationObject:b64u(cb({fmt:'none',attStmt:{},authData:ad}))}}
 get(o,origin,host,{bad,cnt}={}){this.cnt=cnt!=null?cnt:this.cnt+1;const cd=JSON.stringify({type:'webauthn.get',challenge:o.challenge,origin});const c=Buffer.alloc(4);c.writeUInt32BE(this.cnt);const ad=Buffer.concat([this.rp(host),Buffer.from([0x05]),c]);const msg=Buffer.concat([ad,crypto.createHash('sha256').update(cd).digest()]);let sig=crypto.sign('sha256',msg,this.kp.privateKey);if(bad)sig=Buffer.from(sig.map(x=>x^1));return{id:b64u(this.id),clientDataJSON:b64u(cd),authenticatorData:b64u(ad),signature:b64u(sig)}}}
(async()=>{
 const O='http://localhost:8095',HOST='localhost';
 const rs=rsL;const PASO={};
 const login=async(u,x)=>{x=x||{};rs();if(!x.codigo&&!x.passkey){const p=await api('login_paso',{usuario:u});PASO[u]=p.paso}return api('login',Object.assign({usuario:u,sin_clave:1,paso:PASO[u]},x))};
 console.log('1) Correo (por defecto)');fs.writeFileSync(S+'/cap.txt','');
 let r=await login('admin1');T('pide código por correo',r.requiere_codigo&&r.metodo==='correo',r);let c=cap();T('código capturado',c[0]==='correo'&&c[1].length===6);
 let r2=await login('admin1',{codigo:'000000'});T('código malo rechazado',r2._s===401,r2);
 r2=await login('admin1',{codigo:c[1]});T('código bueno entra',!!r2.token,r2);TOKEN=r2.token;
 let I=await api('dos_pasos',null,TOKEN);T('info: método correo',I.metodo==='correo'&&I.canales.includes('correo'),I);
 for(const canal of ['sms','telegram','whatsapp']){if(!I.canales.includes(canal)){console.log('2) Método '+canal+': omitido (no configurado en este servidor)');continue}console.log('2) Método '+canal);
  r=await api('dos_pasos',{accion:'probar',canal},TOKEN);T('prueba enviada',r.ok,r);c=cap();T('código de prueba por '+canal,c[0]===canal);
  r=await api('dos_pasos',{accion:'metodo',metodo:canal,codigo:'111111'},TOKEN);T('método con código malo rechazado',r._s===401,r);
  r=await api('dos_pasos',{accion:'metodo',metodo:canal,codigo:c[1]},TOKEN);T('método guardado',r.ok,r);
  fs.writeFileSync(S+'/cap.txt','');r=await login('admin1');T('ingreso pide '+canal,r.requiere_codigo&&r.metodo===canal,r);c=cap();r2=await login('admin1',{codigo:c[1]});T('ingreso con código '+canal,!!r2.token,r2)}
 console.log('3) App de códigos (TOTP)');
 r=await api('dos_pasos',{accion:'iniciar'},TOKEN);T('secreto generado',!!r.secreto,r);const sec=r.secreto.replace(/ /g,'');
 r2=await api('dos_pasos',{accion:'activar',codigo:'000000'},TOKEN);T('activar con código malo falla',r2._s===400,r2);
 r2=await api('dos_pasos',{accion:'activar',codigo:totp(sec)},TOKEN);T('activar con código bueno',r2.ok,r2);
 r=await login('admin1',{metodo:'app'});T('ingreso ofrece la app',r.requiere_codigo&&r.metodo==='app',r);
 r2=await login('admin1',{metodo:'app',codigo:totp(sec,1)});T('ingreso con código de la app',!!r2.token,r2);
 r=await login('admin1',{metodo:'app'});r2=await login('admin1',{metodo:'app',codigo:totp(sec,1)});T('mismo código no se reutiliza',!r2.token,r2);
 console.log('4) Passkey');
 for(const alg of ['ES','RS']){const K=new Key(alg);
  let o=await api('dos_pasos',{accion:'passkey_opciones'},TOKEN);T(alg+': opciones de registro',!!o.challenge&&o.rp.id===HOST,o);
  r=await api('dos_pasos',Object.assign({accion:'passkey_registrar',nombre:'Llave '+alg},K.create(o,O,HOST,{badOrigin:true})),TOKEN);T(alg+': origen falso rechazado',r._s===400,r);
  o=await api('dos_pasos',{accion:'passkey_opciones'},TOKEN);
  r=await api('dos_pasos',Object.assign({accion:'passkey_registrar',nombre:'Llave '+alg},K.create(o,O,HOST)),TOKEN);T(alg+': registro correcto',r.ok,r);
  r=await login('admin1',{metodo:'passkey'});T(alg+': ingreso pide passkey',r.requiere_codigo&&r.metodo==='passkey'&&r.opciones.allowCredentials.length>=1,r);
  let a=await login('admin1',{metodo:'passkey',passkey:K.get(r.opciones,O,HOST,{bad:true})});T(alg+': firma falsa rechazada',a._s===401,a);
  r=await login('admin1',{metodo:'passkey'});a=await login('admin1',{metodo:'passkey',passkey:K.get(r.opciones,O,HOST)});T(alg+': ingreso con passkey',!!a.token,a);
  r=await login('admin1',{metodo:'passkey'});a=await login('admin1',{metodo:'passkey',passkey:K.get(r.opciones,O,HOST,{cnt:1})});T(alg+': contador repetido rechazado',a._s===401,a);
  r=await login('admin1',{metodo:'passkey'});const K2=new Key('ES');a=await login('admin1',{metodo:'passkey',passkey:K2.get(r.opciones,O,HOST)});T(alg+': llave no registrada rechazada',a._s===401,a);
  r=await login('admin1',{metodo:'passkey'});const g=K.get(r.opciones,O,HOST);const r3=await login('admin1',{metodo:'passkey'});a=await login('admin1',{metodo:'passkey',passkey:g});T(alg+': desafío viejo rechazado',a._s===401,a);
  I=await api('dos_pasos',null,TOKEN);T(alg+': lista de passkeys',I.passkeys.length>=1,I);
  K.lastId=b64u(K.id);globalThis['K'+alg]=K}
 console.log('5) Quitar passkeys y volver a correo');
 I=await api('dos_pasos',null,TOKEN);for(const p of I.passkeys){rs();fs.writeFileSync(S+'/cap.txt','');r=await api('dos_pasos',{accion:'passkey_quitar',id:p.id},TOKEN);T('quitar pide confirmar con código',r._s===403&&r.error==='confirmar',r);r=await api('dos_pasos',{accion:'passkey_quitar',id:p.id,conf:'000000'},TOKEN);T('quitar con código malo falla',r._s===401||r._s===403,r);const cc=cap();r=await api('dos_pasos',{accion:'passkey_quitar',id:p.id,conf:(cc[1]||'')},TOKEN);T('quitar passkey con código',r.ok,r)}
 I=await api('dos_pasos',null,TOKEN);T('sin passkeys vuelve a un método de mensaje',['correo','telegram','sms','whatsapp'].includes(I.metodo),I);
 console.log('6) Reinicio por el administrador');
 r=await api('dos_pasos',{accion:'iniciar'},TOKEN);const s2=r.secreto.replace(/ /g,'');await api('dos_pasos',{accion:'activar',codigo:totp(s2)},TOKEN);
 const ad=await (async()=>{fs.writeFileSync(S+'/cap.txt','');const x=await login('oper1');return x})();T('otro usuario (oper1) tiene SU propio método',ad.requiere_codigo&&ad.metodo==='correo',ad);
 const cp=cap();T('el código de oper1 va a su correo',cp[0]==='correo');
 console.log(`\nRESULTADO: ${ok} bien, ${bad} mal`);process.exit(bad?1:0)})();
