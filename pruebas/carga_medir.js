// Prueba de carga (1.6.70): mide la sincronización inicial, la API, el bot y el uso del servidor con los datos de carga_generar.php
// Uso: S=<carpeta de trabajo del servidor de pruebas> node pruebas/carga_medir.js
const fs=require('fs'),{execSync}=require('child_process');const S=process.env.S,B='http://localhost:8095/api/index.php',O='http://localhost:8095';
const php=c=>execSync(`php -r "chdir('${S}/srv');require 'lib/auth.php';${c}"`).toString();
async function api(r,body,tok,extra=''){const h={'Content-Type':'application/json',Origin:O};if(tok)h.Authorization='Bearer '+tok;const t0=Date.now();const res=await fetch(B+'?r='+r+extra,{method:body?'POST':'GET',headers:h,body:body?JSON.stringify(body):undefined});const txt=await res.text();let j={};try{j=JSON.parse(txt)}catch(e){}j._s=res.status;j._ms=Date.now()-t0;j._kb=Math.round(txt.length/1024);return j}
async function entrar(u){php(`q(\\"DELETE FROM ajustes WHERE clave LIKE 'lim:%'\\");`);fs.writeFileSync(S+'/cap.txt','');const p=await api('login_paso',{usuario:u});let r=await api('login',{usuario:u,paso:p.paso,sin_clave:1});if(r.token)return r.token;const c=fs.readFileSync(S+'/cap.txt','utf8').trim().split('\n').pop().split(' ')[1];return (await api('login',{usuario:u,paso:p.paso,sin_clave:1,metodo:r.metodo,codigo:c})).token}
(async()=>{const A=await entrar('admin1');const R={};
 // 1) sincronización inicial completa de un equipo nuevo (administrador)
 let cur=0,pag=0,kb=0,docs=0,t0=Date.now(),max=0;for(;;){const r=await api('sync',{ops:[],cursor:cur},A);pag++;kb+=r._kb;docs+=(r.docs||[]).length;max=Math.max(max,r._ms);cur=r.cursor;if(!r.mas)break;if(pag>2000)break}
 R.sync_inicial={paginas:pag,documentos:docs,MB:+(kb/1024).toFixed(1),segundos:+((Date.now()-t0)/1000).toFixed(1),peor_pagina_ms:max};
 // 2) sincronización de rutina (sin cambios)
 let r=await api('sync',{ops:[],cursor:cur},A);R.sync_rutina_ms=r._ms;
 // 3) API externa
 r=await api('api_claves',{accion:'crear',nombre:'carga',alcances:['servicios','reportes','ubicacion']},A);const K=r.clave.clave;
 r=await api('v1',null,K,'&p=servicios&estado=todos&limite=50');R.api_lista={ms:r._ms,total:r.total};
 r=await api('v1',null,K,'&p=resumen');R.api_resumen_ms=r._ms;
 r=await api('v1',null,K,'&p=servicio&id=C-01234');R.api_detalle_ms=r._ms;
 // 4) bot (recorre los servicios de una empresa)
 R.bot_ms=+php(`require 'lib/bot.php';\\$t=microtime(true);bot_servicios(['Cliente 1']);echo round((microtime(true)-\\$t)*1000);`);
 // 5) uso del servidor y memoria de PHP al recorrer todo
 r=await api('uso_servidor',null,A);R.uso_servidor_ms=r._ms;R.bd_MB=+(r.bd/1048576).toFixed(1);
 R.memoria_pico_MB=+php(`foreach(q(\\"SELECT data FROM docs WHERE coll='servicios' AND eliminado=0\\") as \\$x){json_decode(\\$x['data'],true);} echo round(memory_get_peak_usage(true)/1048576,1);`);
 console.log(JSON.stringify(R,null,1));
})();
