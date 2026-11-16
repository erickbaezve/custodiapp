// 1.7.8: Centro de Seguridad y Estado del Sistema. Pruebas reales contra el servidor local de pruebas (puerto 8095).
// Uso: S=<carpeta del servidor de pruebas> P=<raíz del proyecto> node pruebas/v178_centro.js
const fs=require('fs');const S=process.env.S;const {rs,entrarCon}=require(process.env.P+'/pruebas/_entrar.js');
const B='http://localhost:8095/api/index.php';
async function api(r,b,t,metodo){const h={'Content-Type':'application/json',Origin:'http://localhost:8095'};if(t)h.Authorization='Bearer '+t;const res=await fetch(B+'?r='+r,{method:metodo||(b?'POST':'GET'),headers:h,body:b?JSON.stringify(b):undefined});const j=await res.json().catch(()=>({}));j._s=res.status;return j}
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
(async()=>{
 const adm=await entrarCon('admin1');const adm2=await entrarCon('admin1');const op=await entrarCon('oper1');
 T('se obtuvieron sesiones de prueba',!!adm&&!!adm2&&!!op&&adm!==adm2);
 let c=await api('centro_seguridad',null,adm);
 T('admin abre el Centro (200, versión '+(c.salud||{}).version+', BD ok)',c._s===200&&c.salud&&c.salud.bd.ok===true&&/^\d+\.\d+\.\d+$/.test(c.salud.version));
 T('la lista de sesiones marca la sesión actual',(c.sesiones||[]).some(s=>s.actual)&&(c.sesiones||[]).filter(s=>s.actual).length===1);
 T('la lista de sesiones no expone el token (solo 12 caracteres de la huella)',(c.sesiones||[]).every(s=>/^[a-f0-9]{12}$/.test(s.id)&&!('token_hash' in s)));
 let o=await api('centro_seguridad',null,op);T('un operador no puede abrirlo (403)',o._s===403);
 o=await api('centro_seguridad');T('sin sesión no se puede abrir (401)',o._s===401);
 // Actividad sospechosa: 4 códigos de verificación incorrectos desde la misma IP (el sistema no usa contraseñas)
 const pa0=(((await api('centro_seguridad',null,adm)).sospechosos||{}).por_accion||{}).dos_pasos_fallido||0;
 rs();const pp=await api('login_paso',{usuario:'vis1'});const r1=await api('login',{usuario:'vis1',paso:pp.paso,sin_clave:1});
 for(let i=0;i<4;i++){rs();await api('login',{usuario:'vis1',paso:pp.paso,sin_clave:1,metodo:r1.metodo,codigo:'00000'+i});}
 c=await api('centro_seguridad',null,adm);const ips=(c.sospechosos||{}).ips||[],pa1=((c.sospechosos||{}).por_accion||{}).dos_pasos_fallido||0;
 T('detecta los códigos incorrectos ('+pa0+' → '+pa1+')',pa1-pa0===4);
 T('agrupa por dirección IP con 3 o más intentos',ips.some(x=>x.n>=4&&x.acciones.dos_pasos_fallido>=4));
 // Cierre de una sesión
 const otra=(c.sesiones||[]).filter(s=>!s.actual&&s.nombre&&s.rol==='admin');
 let antes=await api('centro_seguridad',null,adm2);T('la segunda sesión funciona antes de cerrarla',antes._s===200);
 const id2=(antes.sesiones||[]).find(s=>s.actual).id;
 let x=await api('centro_sesion_cerrar',{id:id2},adm);T('admin cierra la otra sesión ('+x.cerradas+')',x._s===200&&x.cerradas===1);
 x=await api('centro_seguridad',null,adm2);T('la sesión cerrada ya no entra (401)',x._s===401);
 x=await api('centro_seguridad',null,adm);T('la sesión propia sigue activa',x._s===200);
 x=await api('centro_sesion_cerrar',{id:"' OR 1=1 --"},adm);T('identificador inválido rechazado (400) y no borra nada',x._s===400&&(await api('centro_seguridad',null,adm))._s===200);
 x=await api('centro_sesion_cerrar',{id:id2},op);T('un operador no puede cerrar sesiones (403)',x._s===403);
 // Integridad
 x=await api('centro_integridad',null,adm);T('la revisión de integridad exige POST (405)',x._s===405);
 x=await api('centro_integridad',{},adm);T('integridad sin cambios ('+x.revisados+' archivos)',x._s===200&&x.ok===true&&x.revisados>20&&x.manifiesto==='ok');
 const fcss=S+'/srv/seguimiento.css',orig=fs.readFileSync(fcss);fs.appendFileSync(fcss,'\n/* cambio no autorizado */');
 x=await api('centro_integridad',{},adm);T('detecta un archivo modificado ('+(x.cambiados||[]).join(',')+')',x.ok===false&&(x.cambiados||[]).includes('seguimiento.css'));
 fs.writeFileSync(fcss,orig);
 const fjs=S+'/srv/rcc-qr.js',oj=fs.readFileSync(fjs);fs.unlinkSync(fjs);
 x=await api('centro_integridad',{},adm);T('detecta un archivo que falta',x.ok===false&&(x.faltan||[]).includes('rcc-qr.js'));
 fs.writeFileSync(fjs,oj);
 const fm=S+'/srv/lib/integridad.json',om=fs.readFileSync(fm,'utf8');const M=JSON.parse(om);M.archivos['seguimiento.css']='0'.repeat(64);fs.writeFileSync(fm,JSON.stringify(M));
 x=await api('centro_integridad',{},adm);T('detecta el manifiesto alterado ('+x.manifiesto+')',x.ok===false&&x.manifiesto==='alterado');
 fs.writeFileSync(fm,om);
 x=await api('centro_integridad',{},adm);T('restaurado: integridad otra vez OK',x.ok===true);
 // Número de incidente: se inyecta un error en la copia de prueba (no en el código del proyecto)
 const zz=ms=>new Promise(r=>setTimeout(r,ms));// opcache revisa los archivos cada 2 s
 const fc=S+'/srv/lib/centro.php',oc=fs.readFileSync(fc,'utf8');fs.writeFileSync(fc,oc.replace('function centro_salud() {','function centro_salud() { throw new RuntimeException(\'falla de prueba 178\');'));await zz(3000);
 x=await api('centro_seguridad',null,adm);fs.writeFileSync(fc,oc);await zz(3000);
 T('un error devuelve 500 con número de incidente ('+x.incidente+')',x._s===500&&/^E-\d{6}-[A-F0-9]{4}$/.test(x.incidente||''));
 T('el mensaje al usuario no revela el detalle interno',!/falla de prueba/.test(x.mensaje||''));
 c=await api('centro_seguridad',null,adm);const e=(c.errores||[]).find(z=>z.incidente===x.incidente);
 T('el incidente aparece en el Centro con su detalle',!!e&&/falla de prueba 178/.test(e.detalle));
 const log=fs.existsSync(S+'/php.log')?fs.readFileSync(S+'/php.log','utf8'):'';T('el incidente queda en el log de PHP',log.includes(x.incidente));
 console.log(ok+'/'+n);process.exit(ok===n?0:1);
})().catch(e=>{console.log('ERROR',e);process.exit(1)});
