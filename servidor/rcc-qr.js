function qrSvg(text,px){
  var ECC=[-1,10,16,26,18,24,16,18,22,22,26,30,22,22,24,24,28,28,26,26,26],NB=[-1,1,1,1,2,2,4,4,4,5,5,5,8,9,9,10,10,11,13,14,16];
  var data=[],s=unescape(encodeURIComponent(String(text)));for(var i=0;i<s.length;i++)data.push(s.charCodeAt(i));
  function rawMods(v){var r=(16*v+128)*v+64;if(v>=2){var n=Math.floor(v/7)+2;r-=(25*n-10)*n-55;if(v>=7)r-=36}return r}
  function dataCw(v){return Math.floor(rawMods(v)/8)-ECC[v]*NB[v]}
  var ver=1;for(;ver<=20;ver++){var cc=ver<10?8:16;if(4+cc+data.length*8<=dataCw(ver)*8)break}if(ver>20)return"";
  var bits=[],ap=function(v,n){for(var j=n-1;j>=0;j--)bits.push((v>>>j)&1)};
  ap(4,4);ap(data.length,ver<10?8:16);data.forEach(function(b){ap(b,8)});
  var cap=dataCw(ver)*8;ap(0,Math.min(4,cap-bits.length));ap(0,(8-bits.length%8)%8);for(var pad=0xEC;bits.length<cap;pad^=0xEC^0x11)ap(pad,8);
  var dcw=[];for(i=0;i<bits.length;i+=8){var b=0;for(var k=0;k<8;k++)b=(b<<1)|bits[i+k];dcw.push(b)}
  function mul(x,y){var z=0;for(var i=7;i>=0;i--){z=(z<<1)^((z>>>7)*0x11D);z^=((y>>>i)&1)*x}return z}
  function divisor(d){var r=[];for(var i=0;i<d-1;i++)r.push(0);r.push(1);var root=1;for(i=0;i<d;i++){for(var j=0;j<r.length;j++){r[j]=mul(r[j],root);if(j+1<r.length)r[j]^=r[j+1]}root=mul(root,2)}return r}
  function rem(d,dv){var r=dv.map(function(){return 0});d.forEach(function(b){var f=b^r.shift();r.push(0);dv.forEach(function(c,i){r[i]^=mul(c,f)})});return r}
  var nb=NB[ver],eb=ECC[ver],raw=Math.floor(rawMods(ver)/8),nsb=nb-raw%nb,sbl=Math.floor(raw/nb),dv=divisor(eb),blocks=[];
  for(i=0,k=0;i<nb;i++){var dat=dcw.slice(k,k+sbl-eb+(i<nsb?0:1));k+=dat.length;var ec=rem(dat,dv);if(i<nsb)dat.push(0);blocks.push(dat.concat(ec))}
  var all=[];for(i=0;i<blocks[0].length;i++)blocks.forEach(function(bl,j){if(i!==sbl-eb||j>=nsb)all.push(bl[i])});
  var N=ver*4+17,M=[],F=[];for(i=0;i<N;i++){M.push(new Array(N).fill(false));F.push(new Array(N).fill(false))}
  function set(x,y,d){M[y][x]=d;F[y][x]=true}
  for(i=0;i<N;i++){set(6,i,i%2===0);set(i,6,i%2===0)}
  function finder(x,y){for(var dy=-4;dy<=4;dy++)for(var dx=-4;dx<=4;dx++){var d=Math.max(Math.abs(dx),Math.abs(dy)),xx=x+dx,yy=y+dy;if(xx>=0&&xx<N&&yy>=0&&yy<N)set(xx,yy,d!==2&&d!==4)}}
  finder(3,3);finder(N-4,3);finder(3,N-4);
  var al=[];if(ver>1){var na=Math.floor(ver/7)+2,st=ver===32?26:Math.ceil((ver*4+4)/(na*2-2))*2;al=[6];for(var p=N-7;al.length<na;p-=st)al.splice(1,0,p)}
  al.forEach(function(a,ii){al.forEach(function(b,jj){if((ii===0&&jj===0)||(ii===0&&jj===al.length-1)||(ii===al.length-1&&jj===0))return;for(var dy=-2;dy<=2;dy++)for(var dx=-2;dx<=2;dx++)set(a+dx,b+dy,Math.max(Math.abs(dx),Math.abs(dy))!==1)})});
  function fmt(mask){var d=(0<<3)|mask,r=d;for(var i=0;i<10;i++)r=(r<<1)^((r>>>9)*0x537);var bt=((d<<10)|r)^0x5412,g=function(i){return((bt>>>i)&1)!==0};
    for(i=0;i<=5;i++)set(8,i,g(i));set(8,7,g(6));set(8,8,g(7));set(7,8,g(8));for(i=9;i<15;i++)set(14-i,8,g(i));
    for(i=0;i<8;i++)set(N-1-i,8,g(i));for(i=8;i<15;i++)set(8,N-15+i,g(i));set(8,N-8,true)}
  fmt(0);
  if(ver>=7){var r2=ver;for(i=0;i<12;i++)r2=(r2<<1)^((r2>>>11)*0x1F25);var vb=(ver<<12)|r2;for(i=0;i<18;i++){var bb=((vb>>>i)&1)!==0,a1=N-11+i%3,b1=Math.floor(i/3);set(a1,b1,bb);set(b1,a1,bb)}}
  var bi=0;for(var right=N-1;right>=1;right-=2){if(right===6)right=5;for(var vert=0;vert<N;vert++)for(var j2=0;j2<2;j2++){var x=right-j2,up=((right+1)&2)===0,y=up?N-1-vert:vert;if(!F[y][x]&&bi<all.length*8){M[y][x]=((all[bi>>>3]>>>(7-(bi&7)))&1)!==0;bi++}}}
  function msk(m){for(var y=0;y<N;y++)for(var x=0;x<N;x++){if(F[y][x])continue;var inv;switch(m){case 0:inv=(x+y)%2===0;break;case 1:inv=y%2===0;break;case 2:inv=x%3===0;break;case 3:inv=(x+y)%3===0;break;case 4:inv=(Math.floor(x/3)+Math.floor(y/2))%2===0;break;case 5:inv=x*y%2+x*y%3===0;break;case 6:inv=(x*y%2+x*y%3)%2===0;break;default:inv=((x+y)%2+x*y%3)%2===0}if(inv)M[y][x]=!M[y][x]}}
  function pen(){var r=0,x,y,c,run,dark=0;for(y=0;y<N;y++){run=1;for(x=1;x<N;x++){if(M[y][x]===M[y][x-1]){run++;if(run===5)r+=3;else if(run>5)r++}else run=1}}
    for(x=0;x<N;x++){run=1;for(y=1;y<N;y++){if(M[y][x]===M[y-1][x]){run++;if(run===5)r+=3;else if(run>5)r++}else run=1}}
    for(y=0;y<N-1;y++)for(x=0;x<N-1;x++){c=M[y][x];if(c===M[y][x+1]&&c===M[y+1][x]&&c===M[y+1][x+1])r+=3}
    for(y=0;y<N;y++)for(x=0;x<N;x++){if(M[y][x])dark++;if(x+6<N&&M[y][x]&&!M[y][x+1]&&M[y][x+2]&&M[y][x+3]&&M[y][x+4]&&!M[y][x+5]&&M[y][x+6])r+=40;if(y+6<N&&M[y][x]&&!M[y+1][x]&&M[y+2][x]&&M[y+3][x]&&M[y+4][x]&&!M[y+5][x]&&M[y+6][x])r+=40}
    return r+Math.floor(Math.abs(dark*20-N*N*10)/(N*N))*10}
  var best=0,bp=1e9;for(var m=0;m<8;m++){msk(m);fmt(m);var pp=pen();if(pp<bp){bp=pp;best=m}msk(m)}
  msk(best);fmt(best);
  var q=4,W=N+q*2,d="";for(y=0;y<N;y++)for(x=0;x<N;x++)if(M[y][x])d+="M"+(x+q)+","+(y+q)+"h1v1h-1z";
  return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '+W+' '+W+'" width="'+(px||200)+'" height="'+(px||200)+'" shape-rendering="crispEdges" role="img" aria-label="Código QR"><rect width="100%" height="100%" fill="#fff"/><path d="'+d+'" fill="#000"/></svg>'}
