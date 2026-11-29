// 1.9.87: auditoría de seguridad (método «buscar → intentar explotar → confirmar»). (1) Ninguna ruta de la API responde datos sin sesión
// salvo las públicas a propósito; los roles sin permiso (custodio, visitante, cliente) reciben 403 en las rutas de la sala y de
// configuración. (2) La sincronización no entrega ni deja escribir datos ajenos, y nadie se sube el rol. (3) Las fotos se guardan sin
// datos ocultos (ubicación GPS del teléfono). (4) El empaquetador se niega si hay una clave pegada en el código.
// Uso: S=<carpeta del servidor de prueba> P=<proyecto> [PORT=8095] node pruebas/v1987_seguridad.js
const {execFileSync}=require('child_process'),fs=require('fs'),path=require('path'),os=require('os');
const S=process.env.S,P=process.env.P||path.resolve(__dirname,'..'),PORT=process.env.PORT||'8095';
const B='http://127.0.0.1:'+PORT+'/api/index.php',O='http://127.0.0.1:'+PORT;
const php=c=>execFileSync('php',['-r',"chdir('"+S+"/srv');require 'lib/auth.php';require_once 'lib/docs.php';"+c]).toString();
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const src=fs.readFileSync(P+'/servidor/api/index.php','utf8')+fs.readFileSync(P+'/servidor/api/extra.php','utf8');
const RUTAS=[...new Set([...src.matchAll(/case '([a-z0-9_]+)'/g)].map(m=>m[1]))];
// rutas que cambian o borran todo: no se llaman (su permiso se revisa en el código)
const PELIGRO=/^(logout|sistema_restablecer|actualizar|actualizacion_deshacer|respaldo_restaurar|respaldo_archivos_restaurar|usuario_eliminar|suprimir_datos|limpieza_ejecutar|difusion_enviar|difusion_procesar)$/;
// públicas a propósito (sin sesión): ingreso, contacto, webhooks con su propia firma y la baja de difusión con su enlace
const PUBLICAS=new Set(['login_paso','login','login_escolta','activar','contacto','gps','telegram','sms_entrante','difusion_baja']);
// con sesión, cualquier rol puede usarlas porque solo tocan lo propio
const PROPIAS=new Set(['yo','espera','sync','foto_subir','foto','reportes_servicio','contacto_cambiar','panico','gps_app','gps_sms_clave','dos_pasos','nav_ruta','push_clave','push_suscribir','push_baja','push_fcm_app','push_fcm_registrar','consentimiento','mis_datos','ficha_mia','ficha_solicitar','app_fallo','enlace_servicio']);
(async()=>{try{
 const tok=JSON.parse(php(`$o=[];foreach(['escolta','visitante','cliente'] as $r){q("DELETE FROM usuarios WHERE id='au_$r'");q('INSERT INTO usuarios (id, rol, usuario, cedula, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,?,1)',["au_$r",$r,"au_$r","au_$r",'',"Audit $r",ahora_ms()]);$o[$r]=crear_sesion(q1("SELECT * FROM usuarios WHERE id='au_$r'"));}
   q("DELETE FROM usuarios WHERE id='au_op'");q('INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado, activo) VALUES (?,?,?,?,?,?,1)',['au_op','operador','au_op','','Audit op',ahora_ms()]);$o['operador']=crear_sesion(q1("SELECT * FROM usuarios WHERE id='au_op'"));echo json_encode($o);`));
 const call=async(r,who,body)=>{const h={'Content-Type':'application/json',Origin:O};if(who)h.Authorization='Bearer '+tok[who];const x=await fetch(B+'?r='+r,{method:'POST',headers:h,body:JSON.stringify(body||{})});let j={};try{j=await x.json()}catch(e){}return [x.status,j]};
 const sinSesion=[],escalada=[];
 for(const r of RUTAS){if(PELIGRO.test(r))continue;
   const [st]=await call(r,null);if(st===200&&!PUBLICAS.has(r))sinSesion.push(r);
   if(!PUBLICAS.has(r)&&!PROPIAS.has(r))for(const w of ['escolta','visitante','cliente']){const [s2]=await call(r,w);if(s2===200)escalada.push(r+'('+w+')')}}
 T('(1) ninguna ruta responde datos sin sesión, salvo las públicas a propósito ('+RUTAS.length+' rutas)'+(sinSesion.length?' → '+sinSesion.join(','):''),sinSesion.length===0);
 T('(1) custodio, visitante y cliente reciben «sin permiso» en las rutas de la sala y de configuración'+(escalada.length?' → '+escalada.join(','):''),escalada.length===0);
 const [pa]=await call('primer_admin','escolta'),[te]=await call('telegram_estado','cliente');
 T('(1) hallazgos corregidos: «primer_admin» y «telegram_estado» ya no responden a custodios ni clientes',pa===403&&te===403);
 // (2) datos ajenos
 php(`doc_put('servicios/au_ajeno',['numero'=>'AJENO-87','cliente'=>'Otra','estado'=>'ruta','creado'=>gmdate('c')],'t');doc_put('servicios/au_ajeno/reportes/r1',['t'=>gmdate('c'),'ubicacion'=>'LUGAR-SECRETO-87'],'t');`);
 let fuga=[],esc=[];
 for(const w of ['escolta','visitante','cliente']){const [,j]=await call('sync',w,{cursor:0,ops:[]});if(/AJENO-87|LUGAR-SECRETO-87/.test(JSON.stringify(j)))fuga.push(w);
   const [,k]=await call('sync',w,{cursor:0,ops:[{id:'a'+w+Date.now(),k:'update',path:'servicios/au_ajeno',data:{estado:'entregado'},t:Date.now()},{id:'b'+w+Date.now(),k:'set',path:'config/general',data:{marca:{nombre:'HACK-87'}},t:Date.now()},{id:'c'+w+Date.now(),k:'set',path:'perfiles/au_'+w,data:{rol:'admin',nombre:'x'},t:Date.now()}]});
   const R=(k.resultados||[]);if(R[0]&&R[0].ok||R[1]&&R[1].ok)esc.push(w)}
 T('(2) la sincronización no entrega a custodio, visitante ni cliente un servicio ajeno ni sus reportes'+(fuga.length?' → '+fuga:''),fuga.length===0);
 const st2=php(`echo doc_get('servicios/au_ajeno')['estado'],'|',(doc_get('config/general')['marca']['nombre']??''),'|',q1("SELECT rol FROM usuarios WHERE id='au_escolta'")['rol'],'|',json_encode(doc_get('perfiles/au_escolta')['rol']??null);`);
 T('(2) no pueden cambiar un servicio ajeno ni la configuración, ni subirse el rol ('+st2+')',esc.length===0&&/^ruta\|(?!HACK-87)[^|]*\|escolta\|null$/.test(st2));
 // (3) foto con ubicación GPS oculta (EXIF): se guarda sin ella y sin girar
 const tmp=path.join(os.tmpdir(),'au_exif_'+process.pid+'.jpg');
 execFileSync('python3',['-c',`from PIL import Image\nim=Image.new('RGB',(120,60),(200,30,30))\nex=Image.Exif()\nex[0x0112]=6\ngps={1:'N',2:(10.0,30.0,0.0),3:'W',4:(66.0,55.0,0.0)}\nex[0x8825]=gps\nim.save('${tmp}','JPEG',exif=ex.tobytes())`]);
 const orig=fs.readFileSync(tmp);const id=require('crypto').randomBytes(16).toString('hex');
 const fd=new FormData();fd.append('id',id);fd.append('carpeta','general');fd.append('archivo',new Blob([orig],{type:'image/jpeg'}),'f.jpg');
 const up=await fetch(B+'?r=foto_subir',{method:'POST',headers:{Origin:O,Authorization:'Bearer '+tok.operador},body:fd});
 const g=await fetch(B+'?r=foto&id='+id,{headers:{Origin:O,Authorization:'Bearer '+tok.operador}});const got=Buffer.from(await g.arrayBuffer());fs.unlinkSync(tmp);
 const dim=execFileSync('python3',['-c',`import sys,io\nfrom PIL import Image\nim=Image.open(io.BytesIO(sys.stdin.buffer.read()))\nprint(im.size[0],im.size[1],len(im.getexif()))`],{input:got}).toString().trim();
 T('(3) la foto subida tenía ubicación GPS oculta: se guarda sin datos ocultos ('+orig.includes('Exif')+' → '+got.includes('Exif')+')',up.status===200&&orig.includes('Exif')&&!got.includes('Exif'));
 T('(3) y con la orientación aplicada (no queda girada): '+dim,dim==='60 120 0');
 // (4) el empaquetador revisa las claves
 const d=fs.mkdtempSync(path.join(os.tmpdir(),'au_sec_'));const tg='7'+'123456789:AA'+'Gx9Lq2Vb7Hm4Tz8Kd1Wf5Rn3Yc6Pj0Su_';
 fs.writeFileSync(path.join(d,'mal.php'),"<?php $tok = '"+tg+"';");fs.writeFileSync(path.join(d,'bien.php'),"<?php $tok = str_repeat('A', 35);");
 let det='';try{execFileSync('python3',[P+'/herramientas/buscar_secretos.py',d]);det='nada'}catch(e){det=e.stdout.toString()}
 const limpio=(()=>{try{execFileSync('python3',[P+'/herramientas/buscar_secretos.py']);return true}catch(e){console.log(e.stdout.toString());return false}})();
 fs.rmSync(d,{recursive:true});
 T('(4) detecta una clave real pegada en el código y no los ejemplos de prueba',/token de bot de Telegram/.test(det)&&!/bien\.php/.test(det));
 T('(4) el proyecto no tiene claves pegadas y el empaquetador se niega si las hubiera',limpio&&/buscar_secretos\.py/.test(fs.readFileSync(P+'/herramientas/empaquetar.py','utf8')));
 }catch(e){console.log('ERROR '+(e.stack||e));n++}finally{try{php(`foreach(['au_escolta','au_visitante','au_cliente','au_op'] as $x){q('DELETE FROM sesiones WHERE usuario_id=?',[$x]);q('DELETE FROM usuarios WHERE id=?',[$x]);}doc_put('servicios/au_ajeno',null,'t');`)}catch(e){}
 console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1)}})();
