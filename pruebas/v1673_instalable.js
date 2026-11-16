// 1.6.73: la app debe poder instalarse (Android, iPhone, Windows, Mac): manifiesto completo, íconos 192/512 y service worker con «fetch».
// Uso: node pruebas/v1673_instalable.js [http://127.0.0.1:8095/]
const B=process.argv[2]||'http://127.0.0.1:8095/';let ok=0,mal=0;const T=(n,c,x)=>{c?(ok++,console.log('  ✓',n)):(mal++,console.log('  ✗',n,x===undefined?'':JSON.stringify(x).slice(0,200)))};
(async()=>{const h=await (await fetch(B)).text();const ml=(h.match(/<link rel="manifest" href="([^"]+)"/)||[])[1];T('index.html enlaza el manifiesto',!!ml,ml);
 T('ícono para iPhone (apple-touch-icon)',/rel="apple-touch-icon"/.test(h));T('modo app en iPhone',/apple-mobile-web-app-capable/.test(h));
 const m=await (await fetch(new URL(ml,B))).json();
 for(const k of ['name','short_name','start_url','scope','id','display'])T('manifiesto: '+k,typeof m[k]==='string'&&m[k]!=='',m[k]);
 T('display standalone',m.display==='standalone',m.display);
 const tam=new Set();for(const i of m.icons||[]){const r=await fetch(new URL(i.src,new URL(ml,B)));const b=Buffer.from(await r.arrayBuffer());const w=b.readUInt32BE(16),hh=b.readUInt32BE(20);T('ícono '+i.sizes+' descarga PNG '+w+'×'+hh,r.status===200&&b.slice(1,4).toString()==='PNG'&&i.sizes===w+'x'+hh,{s:r.status,w,hh});tam.add(i.sizes)}
 T('íconos 192 y 512',tam.has('192x192')&&tam.has('512x512'),[...tam]);
 const sw=await (await fetch(new URL('sw.js',B))).text();T('service worker con fetch',/addEventListener\(["']fetch["']/.test(sw));
 console.log(`RESULTADO: ${ok} bien, ${mal} mal`);process.exit(mal?1:0)})();
