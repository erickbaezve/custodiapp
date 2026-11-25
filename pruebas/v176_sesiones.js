// 1.7.6 (auditoría externa §9): sesión del teléfono que no caduca con uso, pero sí tras días sin uso; sesión revocada = acceso denegado.
// 1.9.68 (auditoría AUTH-02): el límite sin uso bajó de 90 a 30 días (y hay tope absoluto de 180 días: ver v1968_sesiones.php).
const {execFileSync}=require('child_process');const S=process.env.S;const {rs,cap}=require(process.env.P+'/pruebas/_entrar.js');const fs=require('fs');
const B='http://localhost:8095/api/index.php';const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';"+c]).toString();
async function api(r,b,h2,t){const h=Object.assign({'Content-Type':'application/json',Origin:'http://localhost:8095'},h2||{});if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:b?'POST':'GET',headers:h,body:b?JSON.stringify(b):undefined});return res.status}
async function entrar(app){const H=app?{'X-RCC-App':'1'}:{};fs.writeFileSync(S+'/cap.txt','');rs();const p=await (await fetch(B+'?r=login_paso',{method:'POST',headers:Object.assign({'Content-Type':'application/json',Origin:'http://localhost:8095'},H),body:JSON.stringify({usuario:'oper1'})})).json();
 await fetch(B+'?r=login',{method:'POST',headers:Object.assign({'Content-Type':'application/json',Origin:'http://localhost:8095'},H),body:JSON.stringify({usuario:'oper1',paso:p.paso,sin_clave:1})});rs();
 return (await (await fetch(B+'?r=login',{method:'POST',headers:Object.assign({'Content-Type':'application/json',Origin:'http://localhost:8095'},H),body:JSON.stringify({usuario:'oper1',paso:p.paso,sin_clave:1,codigo:cap()})})).json()).token}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK    ':'FALLA ')+m)};
const hs=t=>require('crypto').createHash('sha256').update(t).digest('hex');
(async()=>{
 const A=await entrar(true);T('sesión del teléfono abierta',(await api('yo',null,{'X-RCC-App':'1'},A))===200);
 php(`q('UPDATE sesiones SET visto=? WHERE token_hash=?', [ahora_ms() - 29 * 86400000, '${hs(A)}']);`);T('29 días sin uso: sigue válida',(await api('yo',null,{'X-RCC-App':'1'},A))===200);
 php(`q('UPDATE sesiones SET visto=? WHERE token_hash=?', [ahora_ms() - 31 * 86400000, '${hs(A)}']);`);T('31 días sin uso: acceso denegado',(await api('yo',null,{'X-RCC-App':'1'},A))===401);
 const W=await entrar(false);T('sesión del navegador abierta',(await api('yo',null,{},W))===200);
 php(`q('DELETE FROM sesiones WHERE token_hash=?', ['${hs(W)}']);`);T('sesión revocada (cerrada por el administrador): acceso denegado',(await api('yo',null,{},W))===401);
 console.log(ok+'/'+n);
})();
