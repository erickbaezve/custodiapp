// 1.6.78 (auditoría §7): ingreso sin clave para las pruebas (usuario + código que el servidor de pruebas guarda en cap.txt).
// Uso en cada prueba: const {rs,cap,entrarCon}=require('./_entrar'); con S=<carpeta de trabajo del servidor de pruebas>.
const fs=require('fs'),{execFileSync}=require('child_process');const S=process.env.S||process.env.W;
const B='http://localhost:8095/api/index.php',H={'Content-Type':'application/json',Origin:'http://localhost:8095'};
const rs=()=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';q(\"DELETE FROM ajustes WHERE clave LIKE 'lim:%' OR clave LIKE 'envio:%'\");@touch('datos/sin_captcha.txt');"]);
const cap=()=>{try{return fs.readFileSync(S+'/cap.txt','utf8').trim().split('\n').pop().split(' ')[1]}catch(e){return ''}};
async function post(r,b){const res=await fetch(B+'?r='+r,{method:'POST',headers:H,body:JSON.stringify(b)});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
async function entrarCon(u){fs.writeFileSync(S+'/cap.txt','');rs();const p=await post('login_paso',{usuario:u});let r=await post('login',{usuario:u,paso:p.paso,sin_clave:1});if(r.token)return r.token;rs();return (await post('login',{usuario:u,paso:p.paso,sin_clave:1,metodo:r.metodo,codigo:cap()})).token}
module.exports={rs,cap,entrarCon,S};
