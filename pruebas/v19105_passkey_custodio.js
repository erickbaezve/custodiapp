// 1.9.105 (app 1.5.34): custodios y choferes también entran con passkey (huella, rostro o PIN del teléfono) con su documento,
// sin captcha ni código. Registran y ven sus passkeys en «Mis datos» (dos_pasos acotado para ellos).
// Uso: S=<carpeta de trabajo del servidor de pruebas> node pruebas/v19105_passkey_custodio.js
const {execFileSync}=require('child_process'),crypto=require('crypto');const {S,rs}=require('./_entrar');rs();
const O='http://localhost:8095',B=O+'/api/index.php';let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const post=async(r,b,tok)=>{const h={'Content-Type':'application/json',Origin:O};if(tok)h.Authorization='Bearer '+tok;const x=await fetch(B+'?r='+r,{method:'POST',headers:h,body:JSON.stringify(b)});const j=await x.json().catch(()=>({}));j._s=x.status;return j};
const get=async(r,tok)=>{const x=await fetch(B+'?r='+r,{headers:{Authorization:'Bearer '+tok,Origin:O}});const j=await x.json().catch(()=>({}));j._s=x.status;return j};
const b64u=b=>Buffer.from(b).toString('base64').replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');
const {privateKey,publicKey}=crypto.generateKeyPairSync('ec',{namedCurve:'prime256v1'});const pem=publicKey.export({type:'spki',format:'pem'});
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';require_once 'lib/seguridad.php';"+c]).toString();
const DOC='87654321',DOC2='87654322';
const uid=php(`$ced=doc_norm('${DOC}','V');foreach([$ced,doc_norm('${DOC2}','V')] as $c){doc_put('invitaciones/'.hash('sha256','esc:'.$c),['rol'=>'escolta','nombre'=>'Custodio Passkey','correo'=>'pk@ejemplo.com','verif'=>['correo']],'servidor');}
 q("DELETE FROM usuarios WHERE cedula=? AND rol='escolta'",[$ced]);$id='pkesc'.getmypid();q('INSERT INTO usuarios (id, rol, cedula, nombre, creado, activo) VALUES (?,?,?,?,?,1)',[$id,'escolta',$ced,'Custodio Passkey',ahora_ms()]);
 passkeys_guardar($id,[['id'=>'credE','pem'=>${JSON.stringify(pem)},'cnt'=>0,'nombre'=>'Teléfono']]);echo $id;`).trim();
const firmar=(ch,flags=0x05,cnt=1)=>{const cdj=JSON.stringify({type:'webauthn.get',challenge:ch,origin:O});
  const ad=Buffer.concat([crypto.createHash('sha256').update('localhost').digest(),Buffer.from([flags]),Buffer.from([0,0,0,cnt])]);
  const sig=crypto.sign('sha256',Buffer.concat([ad,crypto.createHash('sha256').update(cdj).digest()]),privateKey);
  return {id:'credE',clientDataJSON:b64u(cdj),authenticatorData:b64u(ad),signature:b64u(sig)}};
(async()=>{
  const p1=await post('login_escolta',{cedula:DOC,tipo:'V',pk_directo:true});
  T('1) con passkey registrada, el servidor pide la passkey (sin captcha ni código) ('+p1._s+')',p1._s===200&&p1.requiere_passkey===true&&!!(p1.opciones||{}).challenge&&(p1.opciones.allowCredentials||[]).length===1);
  const mala=firmar(p1.opciones.challenge);mala.signature=b64u(crypto.randomBytes(64));
  const r0=await post('login_escolta',{cedula:DOC,tipo:'V',pk_directo:true,passkey:mala});
  T('2) firma falsa: no entra ('+r0._s+')',r0._s===401&&!r0.token);
  const p2=await post('login_escolta',{cedula:DOC,tipo:'V',pk_directo:true});
  const sinUV=await post('login_escolta',{cedula:DOC,tipo:'V',pk_directo:true,passkey:firmar(p2.opciones.challenge,0x01,2)});
  T('3) sin huella/PIN (solo presencia): no entra ('+sinUV._s+')',sinUV._s===401&&!sinUV.token);
  const p3=await post('login_escolta',{cedula:DOC,tipo:'V',pk_directo:true});
  const r=await post('login_escolta',{cedula:DOC,tipo:'V',pk_directo:true,passkey:firmar(p3.opciones.challenge,0x05,3)});
  T('4) passkey válida con huella: entra como custodio ('+r._s+')',r._s===200&&!!r.token&&(r.usuario||{}).rol==='escolta');
  const otro=await post('login_escolta',{cedula:DOC2,tipo:'V',pk_directo:true});
  T('5) documento sin passkey: se le indica entrar con código ('+otro._s+')',otro._s===401&&/código/.test(otro.mensaje||''));
  const s=await get('dos_pasos',r.token);
  T('6) el custodio ve sus passkeys',s._s===200&&(s.passkeys||[]).length===1&&s.escolta===true);
  const op=await post('dos_pasos',{accion:'passkey_opciones'},r.token);
  T('7) puede pedir las opciones para registrar otra',op._s===200&&!!op.challenge&&(op.excludeCredentials||[]).length===1);
  const m=await post('dos_pasos',{accion:'metodo',metodo:'correo'},r.token);
  T('8) no puede cambiar su método de código (lo define la sala) ('+m._s+')',m._s===400);
  const q=await post('dos_pasos',{accion:'passkey_quitar',id:'credE'},r.token);const s2=await get('dos_pasos',r.token);
  T('9) puede quitar su passkey',q._s===200&&(s2.passkeys||[]).length===0);
  console.log('\n'+ok+'/'+n);process.exit(ok===n?0:1)
})().catch(e=>{console.error(e);process.exit(1)});
