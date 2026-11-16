const fs=require('fs'),{execSync}=require('child_process');
const B='http://localhost:8095/api/index.php';let ok=0,bad=0;const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(bad++,console.log('  ✗',n,x?JSON.stringify(x).slice(0,250):''))};
const {rs,entrarCon}=require('./_entrar'); // 1.6.78: ingreso sin clave
async function api(r,body,tok){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(tok)h.Authorization='Bearer '+tok;const res=await fetch(B+'?r='+r,{method:body?'POST':'GET',headers:h,body:body?JSON.stringify(body):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}

async function entrar(u){return entrarCon(u)}
const q=(sql)=>JSON.parse(execSync(`php -r "chdir('${process.env.S}/srv');require 'lib/auth.php';echo json_encode(q1(\\"${sql}\\"));"`).toString());
(async()=>{
 const A=await entrar('admin1');
 const o=q("SELECT id FROM usuarios WHERE usuario='oper1'");
 let r=await api('usuario_editar',{uid:o.id,nombre:'Oper Uno',tel:'584141112233',correo:'o@x.com',telegram:'@operuno',usuario:'oper.nuevo',foto:'abc123'},A);T('admin cambia usuario',r.ok,r);
 T('BD actualizada',q("SELECT usuario FROM usuarios WHERE id='"+o.id+"'").usuario==='oper.nuevo');
 r=await api('usuario_editar',{uid:o.id,nombre:'Oper Uno',tel:'584141112233',correo:'o@x.com',telegram:'@operuno',usuario:'vis1'},A);T('usuario duplicado rechazado',r._s===409,r);
 r=await api('usuario_editar',{uid:o.id,nombre:'Oper Uno',tel:'584141112233',correo:'o@x.com',telegram:'@operuno',usuario:'a b'},A);T('usuario inválido rechazado',r._s===400,r);
 const O=await entrarCon('oper.nuevo');T('entra con el nuevo usuario',!!O,O);
 const a=q("SELECT id FROM usuarios WHERE usuario='admin1'");
 r=await api('usuario_editar',{uid:a.id,nombre:'Admin Uno',tel:'584141112233',correo:'a@x.com',telegram:'@adminuno',usuario:'admin1'},A);T('admin se edita a sí mismo',r.ok,r);
 console.log(ok,'ok',bad,'mal');
})();
