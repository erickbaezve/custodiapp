// 1.9.15: barrido de pantallas. Recorre todas las vistas de la app (código fuente app/rastreo.html) como coordinador, operador, custodio
// y visitante, en 375, 768 y 1366 px, modo oscuro y claro, con datos de ejemplo. Falla si hay errores de JavaScript o si la página
// se desborda a lo ancho. Uso: P=<raíz del proyecto> node pruebas/barrido.js   (opcional: SOLO=vista1,vista2)
const fs=require('fs'),http=require('http'),path=require('path');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;if(!c||process.env.VERBOSO)console.log((c?'OK   ':'FALLA')+' '+m)};
const fuente=fs.readFileSync(P+'/app/rastreo.html','utf8').replace('var st={','window.__ev=function(x){return eval(x)};var st={');
const srv=http.createServer((q,s)=>{const u=q.url.split('?')[0];if(u==='/'){s.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});s.end(fuente);return}
  const f=path.join(P,'servidor',path.normalize(u).replace(/^(\.\.[\/\\])+/,''));if(f.startsWith(path.join(P,'servidor'))&&fs.existsSync(f)&&fs.statSync(f).isFile()){s.writeHead(200);s.end(fs.readFileSync(f));return}s.writeHead(404);s.end()});
const VISTAS={admin:['dashboard','programados','servicios','reportes','entregados','entlista','mapa','gpsmapa','clientes','destinatarios','conductores','escoltas','camiones','rutas','personal','estadisticas','archivo','minutas','bitacora','centro','config','integraciones','almacen','uso','membresia','mensajes','chats','chatsadm','difusion','push','whatsapp','sugerencias','perfil','tv','detalle','nuevo'],
  operador:['dashboard','programados','servicios','reportes','entregados','mapa','gpsmapa','minutas','chats','perfil','detalle'],escolta:['escolta','pvesc','perfil'],visitante:['servicios','entregados','perfil']};
function preparar(rol,vista,tema){const st=__ev('st');document.documentElement.setAttribute('data-theme',tema);const now=Date.now(),iso=ms=>new Date(ms).toISOString();
  const mk=(i,est,x)=>Object.assign({id:'s'+i,numero:'EJ-26'+(10+i),cliente:['Cementos del Norte','Courier Nacional C.A.','Plásticos Unidos C.A. con un nombre bastante largo'][i%3],origen:'Maracaibo (Zulia)',destino:'Barinas (Barinas)',estado:est,placa:'AB1'+i+'CD',marca:'Fuso Canter',carga:'Repuestos',precintos:['P-1'+i],
    conductor:{nombre:'Chofer '+i,cedula:'V-1'+i,tel:'0414-0000001'},escolta:{nombre:'Custodio '+i,escId:'e1',tel:'0424-0000002',tipoVeh:'moto'},creado:iso(now-864e5*(i+1)),actualizado:iso(now-36e5*i),ubicacion:'Calle 1 N, La Parada, Villa del Rosario',ultimaNovedad:'Sin novedad',ultimoNivel:['ok','prec','crit'][i%3],coords:'7.8380, -72.4759'},x||{});
  st.servicios=[mk(0,'programado',{salidaProg:iso(now-3*864e5)}),mk(1,'programado',{salidaProg:iso(now+30*36e5)}),mk(2,'ruta',{inicioRuta:iso(now-864e5)}),mk(3,'detenido',{inicioRuta:iso(now-2*864e5),detenidoDesde:iso(now-36e5)}),mk(4,'novedad',{inicioRuta:iso(now-864e5)}),mk(5,'entregado',{inicioRuta:iso(now-5*864e5),entregadoEn:iso(now-4*864e5)})];
  const Q={where:()=>Q,orderBy:()=>Q,limit:()=>Q,startAfter:()=>Q,get:()=>Promise.resolve({docs:[],empty:true,size:0,forEach(){}}),onSnapshot:()=>()=>{},add:()=>Promise.resolve({id:'x'}),doc:()=>D},D={get:()=>Promise.resolve({exists:false,data:()=>({})}),update:()=>Promise.resolve(),set:()=>Promise.resolve(),delete:()=>Promise.resolve(),onSnapshot:()=>()=>{},collection:()=>Q};
  st.db={collection:()=>Q,doc:()=>D,batch:()=>({set(){},update(){},delete(){},commit:()=>Promise.resolve()})};st.fase='ok';st.srvOk=true;st.logged=true;st.uid='u1';st.perfilOk=true;st.selId=vista==='detalle'?'s2':null;
  st.isOwner=rol==='admin';st.canEdit=rol!=='visitante';st.canWrite=rol!=='visitante';st.aprob={u1:true};
  st.perfil=rol==='escolta'?{rol:'escolta',nombre:'Custodio 2',escoltaId:'e1'}:{rol:rol,nombre:'Persona '+rol,empresas:['Cementos del Norte']};
  st.view=vista==='detalle'?'servicios':vista;window.claude=Object.assign(window.claude||{},{});try{__ev('render')()}catch(e){window.__errR=(window.__errR||[]).concat([vista+': '+e.message])}}
(async()=>{let chromium;try{({chromium}=require('playwright'))}catch(e){throw new Error('falta el paquete playwright')}
 await new Promise(r=>srv.listen(8089,'127.0.0.1',r));const b=await chromium.launch();const SOLO=(process.env.SOLO||'').split(',').filter(Boolean);
 try{for(const W of [375,768,1366]){const c=await b.newContext({viewport:{width:W,height:860}}),p=await c.newPage();let errs=[];
   p.on('pageerror',e=>errs.push('pageerror: '+e.message));p.on('console',m=>{if(m.type()==='error'&&!/Failed to load resource|net::ERR|404/.test(m.text()))errs.push('console: '+m.text().slice(0,160))});
   await p.goto('http://127.0.0.1:8089/');await p.waitForFunction(()=>typeof window.__ev==='function',null,{timeout:15000});await p.waitForTimeout(400);errs=[];
   for(const rol of Object.keys(VISTAS))for(const v of VISTAS[rol]){if(SOLO.length&&!SOLO.includes(v))continue;for(const tema of ['dark','light']){errs=[];
     await p.evaluate(`window.__errR=[];(${preparar.toString()})(${JSON.stringify(rol)},${JSON.stringify(v)},${JSON.stringify(tema)})`);await p.waitForTimeout(250);
     const r=await p.evaluate(()=>({sw:document.documentElement.scrollWidth,iw:window.innerWidth,errR:window.__errR||[],vacia:(document.querySelector('main')||document.body).innerText.trim().length<5,
       anchos:[...document.querySelectorAll('main *')].filter(e=>{const x=e.getBoundingClientRect();return x.width>0&&x.right>window.innerWidth+2&&!e.closest('.tbl,.tvl,[style*="overflow"],.mapa,.leaflet-container,.gpsbox,.scrollx,pre,table')&&getComputedStyle(e).position!=='fixed'}).slice(0,3).map(e=>e.tagName.toLowerCase()+'.'+String(e.className).split(' ').slice(0,2).join('.')+'('+Math.round(e.getBoundingClientRect().right)+')')}));
     const id=`${W}px ${tema} ${rol} ${v}`;
     T(id+': sin errores'+(errs.length||r.errR.length?' → '+errs.concat(r.errR).slice(0,2).join(' | '):''),!errs.length&&!r.errR.length);
     T(id+': sin desborde horizontal'+(r.sw>r.iw+1?' ('+r.sw+' > '+r.iw+': '+r.anchos.join(', ')+')':''),r.sw<=r.iw+1);
     T(id+': la pantalla tiene contenido',!r.vacia)}}
   await c.close()}
 }finally{await b.close();srv.close()}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR '+(e.stack||e));try{srv.close()}catch(x){}console.log(`\n${ok}/${n+1}`);process.exit(1)});
