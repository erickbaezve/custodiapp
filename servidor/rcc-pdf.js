/* Generado por herramientas/construir_app.py desde app/rastreo.html (no editar a mano). PDF en el navegador, sin imprimir. */
(function(){var esc=function(s){return String(s==null?"":s).replace(/[&<>"']/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]})};
/*@@PDF-INI@@ 1.9.83: de aquí hasta @@PDF-FIN@@ se copia tal cual a servidor/rcc-pdf.js (link público) al compilar */
function pdfSvgImgs(root){var L=[].slice.call(root.querySelectorAll("image"));return Promise.all(L.map(function(n){var u=n.getAttribute("href")||n.getAttributeNS("http://www.w3.org/1999/xlink","href")||"";if(!u||/^data:/.test(u))return null;return fetch(u,{mode:"cors",credentials:"omit"}).then(function(r){if(!r.ok)throw 0;return r.blob()}).then(function(b){return new Promise(function(ok,ko){var fr=new FileReader();fr.onload=function(){n.setAttribute("href",fr.result);n.removeAttributeNS("http://www.w3.org/1999/xlink","href");ok()};fr.onerror=ko;fr.readAsDataURL(b)})}).catch(function(){n.parentNode&&n.parentNode.removeChild(n)})}))}
/* 1.9.2: cada imagen (logo, fotos, firma) se carga como en pantalla (con la cookie de fotos) y se reduce a 1400 px antes de armar el PDF.
   Antes se descargaba con fetch y, si fallaba o la foto del teléfono era muy pesada, quedaba en blanco (cumplido sin fotos ni logo). */
function pdfImgUna(i){var u=i.currentSrc||i.src;if(!u||/^data:/.test(u))return Promise.resolve();
  return new Promise(function(ok,ko){var im=new Image();im.onload=function(){try{var M=1400,w=im.naturalWidth,h=im.naturalHeight;if(!w||!h)throw 0;var k=Math.min(1,M/Math.max(w,h)),cv=document.createElement("canvas");cv.width=Math.round(w*k);cv.height=Math.round(h*k);var cx=cv.getContext("2d"),png=/\.png|image\/png|logo|\.webp|\.gif|\.svg/i.test(u)||!!(i.closest&&i.closest(".ibrand,.firma,.sig"));if(!png){cx.fillStyle="#fff";cx.fillRect(0,0,cv.width,cv.height)}cx.drawImage(im,0,0,cv.width,cv.height);i.setAttribute("src",cv.toDataURL(png?"image/png":"image/jpeg",.88));ok()/* 1.9.41: el logo con fondo transparente salía negro en el iPhone (JPEG sin transparencia): logos en PNG y, en JPEG, fondo blanco */}catch(e){ko(e)}};im.onerror=ko;im.src=u})
  .catch(function(){return fetch(u,{credentials:"same-origin"}).then(function(r){if(!r.ok)throw 0;return r.blob()}).then(function(b){return new Promise(function(ok,ko){var fr=new FileReader();fr.onload=function(){i.setAttribute("src",fr.result);ok()};fr.onerror=ko;fr.readAsDataURL(b)})})})
  .catch(function(){i.setAttribute("src","data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7")})}
/* 1.9.40: en el iPhone (Safari) el PDF recortaba el logo y no dibujaba el código de barras: se espera a que cada imagen esté
   decodificada, el logo lleva su ancho y alto exactos en píxeles (proporción original, sin recorte) y el código de barras
   pasa a imagen PNG dibujada aquí (Safari no pinta un <svg> dentro del documento del PDF). */
function pdfFijar(root){var im=[].slice.call(root.querySelectorAll("img"));
  return Promise.all(im.map(function(i){return i.decode?i.decode().catch(function(){}):0})).then(function(){
    [].slice.call(root.querySelectorAll(".ibrand img")).forEach(function(i){var w=i.naturalWidth,h=i.naturalHeight;if(!w||!h)return;var cs=getComputedStyle(i),mh=parseFloat(i.style.maxHeight)||parseFloat(cs.maxHeight)||46,mw=parseFloat(i.style.maxWidth)||parseFloat(cs.maxWidth)||150,k=Math.min(mh/h,mw/w);
      i.setAttribute("width",Math.round(w*k));i.setAttribute("height",Math.round(h*k));i.style.width=Math.round(w*k)+"px";i.style.height=Math.round(h*k)+"px";i.style.maxWidth="none";i.style.maxHeight="none";i.style.objectFit="contain";i.style.boxSizing="content-box"});
    [].slice.call(root.querySelectorAll("svg.barras")).forEach(function(sv){var vb=(sv.getAttribute("viewBox")||"").split(/\s+/).map(Number),W=vb[2],H=vb[3];if(!W||!H)return;var k=4,c=document.createElement("canvas");c.width=W*k;c.height=H*k;var x=c.getContext("2d");x.fillStyle="#fff";x.fillRect(0,0,c.width,c.height);x.fillStyle="#000";
      [].forEach.call(sv.querySelectorAll("g rect"),function(r){x.fillRect(+r.getAttribute("x")*k,0,+r.getAttribute("width")*k,c.height)});
      var bx=sv.getBoundingClientRect(),g=document.createElement("img");g.className="barras";g.alt=sv.getAttribute("aria-label")||"";g.src=c.toDataURL("image/png");g.style.cssText="display:block;width:"+(Math.round(bx.width)||190)+"px;height:"+(Math.round(bx.height)||34)+"px;border-radius:3px;background:#fff";sv.parentNode.replaceChild(g,sv)});
    return Promise.all([].slice.call(root.querySelectorAll("img.barras")).map(function(i){return i.decode?i.decode().catch(function(){}):0}))})}
function pdfImgsData(root){var im=[].slice.call(root.querySelectorAll("img"));return Promise.all(im.map(pdfImgUna)).then(function(){return Promise.all(im.map(function(i){return i.complete?0:new Promise(function(r){i.onload=i.onerror=r})}))})}
/* 1.9.107 (capturas del dueño: textos encimados y fuera del margen en el cumplido, el reporte y la trazabilidad): el documento se dibuja
   como imagen y ahí no están las fuentes web; con otra fuente el texto ocupa más y se salía de las alturas fijas copiadas. Ahora
   (1) todo el documento usa fuentes del sistema que existen en todos los teléfonos y computadores (pdfFuentes), y (2) a los cuadros con
   texto no se les copia la altura calculada: crecen con su contenido si la letra sale más ancha. */
var PDF_ALTO=/^(height|min-height|max-height|block-size|min-block-size|max-block-size)$/;
function pdfFuentes(root){var w=root.ownerDocument.defaultView||window;[root].concat([].slice.call(root.querySelectorAll("*"))).forEach(function(n){var f=w.getComputedStyle(n).fontFamily||"";n.style.setProperty("font-family",/mono|courier|consolas/i.test(f)?'"Courier New",Courier,monospace':'Arial,Helvetica,sans-serif',"important")})}
function pdfClonarEstilos(src,dst){var cs=(src.ownerDocument.defaultView||window).getComputedStyle(src),t="",fijo=/^(IMG|SVG|CANVAS|IFRAME|svg|image|path|rect|g)$/.test(src.tagName)||!!(src.style&&src.style.height);for(var k=0;k<cs.length;k++){var p=cs[k];if(!fijo&&PDF_ALTO.test(p))continue;t+=p+":"+cs.getPropertyValue(p)+";"}dst.setAttribute("style",t);var a=src.children,b=dst.children;for(var j=0;j<a.length&&j<b.length;j++)pdfClonarEstilos(a[j],b[j])}
function pdfBytes(u){var b=atob(u.split(",")[1]),a=new Uint8Array(b.length);for(var i=0;i<b.length;i++)a[i]=b.charCodeAt(i);return a}
function pdfArmar(pags,wpx){var enc=new TextEncoder(),W=612,H=792,parts=[],off=0,xr=[];
  function put(x){var u=typeof x==="string"?enc.encode(x):x;parts.push(u);off+=u.length}
  function obj(n,body){xr[n]=off;put(n+" 0 obj\n");put(body);put("\nendobj\n")}
  put("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");
  var n=pags.length,kids=[];for(var i=0;i<n;i++)kids.push((3+i*3)+" 0 R");
  obj(1,"<< /Type /Catalog /Pages 2 0 R >>");obj(2,"<< /Type /Pages /Kids ["+kids.join(" ")+"] /Count "+n+" >>");
  pags.forEach(function(p,i){var b=3+i*3,hp=p.h/wpx*W,tp=(p.top||0)/wpx*W;
    obj(b,"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 "+W+" "+H+"] /Resources << /XObject << /Im0 "+(b+2)+" 0 R >> >> /Contents "+(b+1)+" 0 R >>");
    var cont="q "+W+" 0 0 "+hp.toFixed(2)+" 0 "+(H-tp-hp).toFixed(2)+" cm /Im0 Do Q";obj(b+1,"<< /Length "+cont.length+" >>\nstream\n"+cont+"\nendstream");
    xr[b+2]=off;put((b+2)+" 0 obj\n<< /Type /XObject /Subtype /Image /Width "+p.w+" /Height "+p.ph+" /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "+p.d.length+" >>\nstream\n");put(p.d);put("\nendstream\nendobj\n")});
  var tot=3+n*3,xo=off;put("xref\n0 "+tot+"\n0000000000 65535 f \n");for(var k=1;k<tot;k++)put(("0000000000"+xr[k]).slice(-10)+" 00000 n \n");
  put("trailer\n<< /Size "+tot+" /Root 1 0 R >>\nstartxref\n"+xo+"\n%%EOF");
  var out=new Uint8Array(off),q=0;parts.forEach(function(u){out.set(u,q);q+=u.length});return out}
/* 1.9.9: marco aparte (iframe) de 816 px = ancho de una hoja carta, siempre en modo claro. Antes el documento tomaba los estilos de la
   pantalla de quien lo descargaba: en el teléfono entraban las reglas de pantallas angostas y en modo oscuro los colores del tema, y la tabla se salía del margen. */
function pdfMarco(WPX){return new Promise(function(ok){var f=document.createElement("iframe");f.setAttribute("aria-hidden","true");f.tabIndex=-1;f.style.cssText="position:fixed;left:-12000px;top:0;width:"+WPX+"px;height:1200px;border:0;visibility:hidden;pointer-events:none";document.body.appendChild(f);
  var d=f.contentDocument,css=[].slice.call(document.querySelectorAll('style,link[rel="stylesheet"]')).filter(function(n){return !/fonts\.googleapis/.test(n.href||"")}).map(function(n){return n.outerHTML}).join("");
  d.open();d.write('<!doctype html><html data-theme="light" lang="'+esc(window.rccLang||"es")+'"><head><meta charset="utf-8"><base href="'+esc(location.href)+'">'+css+'</head><body style="margin:0;background:#fff;color:#16202b"></body></html>');d.close();
  var L=[].slice.call(d.querySelectorAll('link[rel="stylesheet"]')),n=L.length,listo=false,t=setTimeout(fin,4000);function fin(){if(listo)return;listo=true;clearTimeout(t);setTimeout(function(){ok(f)},30)}
  if(!n)return fin();L.forEach(function(l){var u=function(){if(--n<=0)fin()};if(l.sheet)u();else{l.onload=u;l.onerror=u}})})}
/* el idioma se aplica a mano: el traductor de la pantalla no ve lo que está dentro del marco */
function pdfTraducir(root){if(!window.rccTr||(window.rccLang||"es")==="es")return;var w=root.ownerDocument.createTreeWalker(root,4),n;while((n=w.nextNode())){var r=window.rccTr(n.nodeValue);if(r!==null&&r!==n.nodeValue)n.nodeValue=r}}
/* puntos donde se puede cortar la página sin partir una fila, un cuadro ni una línea de texto */
function pdfCortes(box){var t0=box.getBoundingClientRect().top,Y=[];[].slice.call(box.querySelectorAll("header,section,h2,h3,table,tr,.ibox,.ik,.ifot,figure,img,p,dt,dd,li,footer,.icred")).forEach(function(n){var r=n.getBoundingClientRect();if(r.height>0){Y.push(r.top-t0);Y.push(r.bottom-t0)}});return Y.sort(function(a,b){return a-b})}
/* Safari (iPhone) dibuja la primera vez el documento sin las imágenes (logo, firma, fotos): se dibuja varias veces hasta que aparecen */
function pdfDibujar(svg,WPX,H){return new Promise(function(ok,ko){var im=new Image();im.onload=function(){
    var sc=Math.min(2,Math.sqrt(14e6/(WPX*H)));sc=Math.max(sc,.8);var cv=document.createElement("canvas");cv.width=Math.round(WPX*sc);cv.height=Math.round(H*sc);var cx=cv.getContext("2d");
    var pinta=function(){cx.fillStyle="#fff";cx.fillRect(0,0,cv.width,cv.height);cx.drawImage(im,0,0,cv.width,cv.height)};
    pinta();setTimeout(function(){pinta();setTimeout(function(){pinta();ok({cv:cv,sc:sc})},150)},300)};
  im.onerror=function(){ko(new Error("No se pudo dibujar el documento."))};im.src="data:image/svg+xml;charset=utf-8,"+encodeURIComponent(svg)})}
/* html: texto HTML del documento; devuelve Promise con los bytes del PDF (hoja carta, varias páginas) */
function pdfDesdeHtml(html){var WPX=816,PH=Math.round(WPX*792/612),MG=34,fr=null;
  var fin=function(){try{fr&&fr.remove()}catch(e){}};
  return pdfMarco(WPX).then(function(f){fr=f;var d=f.contentDocument,box=d.createElement("div");box.id="printArea";box.className="pdfoff pdfdoc";box.style.cssText="display:block;width:"+WPX+"px;background:#fff;color:#16202b;padding:"+MG+"px 40px;box-sizing:border-box;margin:0;overflow:hidden";box.innerHTML=html;d.body.appendChild(box);pdfTraducir(box);pdfFuentes(box);
    return pdfSvgImgs(box).then(function(){return pdfImgsData(box)}).then(function(){return pdfFijar(box)}).then(function(){return new Promise(function(r){setTimeout(r,150)})}).then(function(){
      var H=Math.max(box.scrollHeight,200),Y=pdfCortes(box),cl=box.cloneNode(true);pdfClonarEstilos(box,cl);cl.setAttribute("xmlns","http://www.w3.org/1999/xhtml");cl.style.position="static";cl.style.left="0";cl.style.top="0";
      var xml=new XMLSerializer().serializeToString(cl),svg='<svg xmlns="http://www.w3.org/2000/svg" width="'+WPX+'" height="'+H+'"><foreignObject x="0" y="0" width="100%" height="100%">'+xml+'</foreignObject></svg>';
      return pdfDibujar(svg,WPX,H).then(function(o){var cv=o.cv,sc=o.sc,pags=[],y=0,pri=true;
        while(y<H-1&&(pri||H-y>MG+2)){var top=pri?0:MG,cap=PH-MG-top,lim=y+cap,cut=lim;
          if(lim>=H)cut=H;else for(var k=Y.length-1;k>=0;k--){if(Y[k]<=lim&&Y[k]>y+cap*.4){cut=Y[k];break}}
          var y0=Math.round(y*sc),h=Math.max(1,Math.min(cv.height,Math.round(cut*sc))-y0),c2=document.createElement("canvas");c2.width=cv.width;c2.height=h;var x2=c2.getContext("2d");x2.fillStyle="#fff";x2.fillRect(0,0,c2.width,h);x2.drawImage(cv,0,y0,cv.width,h,0,0,cv.width,h);
          pags.push({w:cv.width,h:h,ph:h,top:Math.round(top*sc),d:pdfBytes(c2.toDataURL("image/jpeg",.92))});y=cut;pri=false}
        return pdfArmar(pags,cv.width)})})}).then(function(b){fin();return b},function(e){fin();throw e})}
/* 1.9.83: descarga directa del PDF en el navegador (sin pasar por imprimir) */
function pdfDescargarBlob(bytes,nombre){var b=new Blob([bytes],{type:"application/pdf"}),u=URL.createObjectURL(b),a=document.createElement("a");a.href=u;a.download=nombre;a.rel="noopener";a.style.display="none";document.body.appendChild(a);a.click();setTimeout(function(){try{a.remove()}catch(e){}URL.revokeObjectURL(u)},60000);return true}

window.rccPdf={desdeHtml:pdfDesdeHtml,descargar:pdfDescargarBlob};})();
