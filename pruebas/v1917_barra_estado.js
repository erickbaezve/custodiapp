// 1.9.17: la barra de estado (hora, batería, notificaciones) de las apps nativas en blanco sobre el encabezado oscuro.
// Corre movil/configurar-nativo.js sobre copias de las plantillas de Capacitor 8 (pruebas/datos_v1917) dos veces y revisa el resultado.
// Uso: P=<raíz del proyecto> node pruebas/v1917_barra_estado.js
const fs=require('fs'),path=require('path'),os=require('os'),{execFileSync}=require('child_process');const P=process.env.P||path.resolve(__dirname,'..');
let ok=0,n=0;const T=(m,c)=>{n++;if(c)ok++;console.log((c?'OK   ':'FALLA')+' '+m)};
const W=fs.mkdtempSync(path.join(os.tmpdir(),'rcc-barra-')),Dt=P+'/pruebas/datos_v1917';
const pon=(rel,src)=>{fs.mkdirSync(path.dirname(path.join(W,rel)),{recursive:true});fs.copyFileSync(src,path.join(W,rel))};
pon('android/app/src/main/res/values/styles.xml',Dt+'/styles.xml');pon('android/app/src/main/AndroidManifest.xml',Dt+'/AndroidManifest.xml');pon('ios/App/App/Info.plist',Dt+'/Info.plist');
T('las plantillas originales tienen el problema (texto oscuro)',!fs.readFileSync(Dt+'/styles.xml','utf8').includes('windowLightStatusBar')&&/UIViewControllerBasedStatusBarAppearance<\/key>\s*<true\/>/.test(fs.readFileSync(Dt+'/Info.plist','utf8')));
for(let i=0;i<2;i++)execFileSync('node',[P+'/movil/configurar-nativo.js'],{cwd:W});
const sty=fs.readFileSync(W+'/android/app/src/main/res/values/styles.xml','utf8'),pl=fs.readFileSync(W+'/ios/App/App/Info.plist','utf8');
const tema=(sty.match(/<style name="AppTheme\.NoActionBar"[\s\S]*?<\/style>/)||[''])[0];
T('Android: el tema de la app pide íconos claros en la barra de estado',/windowLightStatusBar">false</.test(tema)&&/statusBarColor">#16202b</.test(tema));
T('Android: sin atributos que exigen Android 8.1 (la app admite versiones anteriores)',!sty.includes('windowLightNavigationBar'));
T('Android: correr el script dos veces no duplica nada',(sty.match(/windowLightStatusBar/g)||[]).length===1);
T('iPhone: barra de estado con texto blanco (UIStatusBarStyleLightContent)',/<key>UIStatusBarStyle<\/key>\s*<string>UIStatusBarStyleLightContent<\/string>/.test(pl));
T('iPhone: la app decide el estilo de la barra (UIViewControllerBasedStatusBarAppearance = false), una sola vez',/UIViewControllerBasedStatusBarAppearance<\/key>\s*<false\/>/.test(pl)&&(pl.match(/UIViewControllerBasedStatusBarAppearance/g)||[]).length===1&&(pl.match(/<key>UIStatusBarStyle<\/key>/g)||[]).length===1);
T('iPhone: se conservan la ubicación «Siempre» y el segundo plano',pl.includes('NSLocationAlwaysAndWhenInUseUsageDescription')&&/UIBackgroundModes<\/key>\s*<array>[\s\S]*?location/.test(pl));
T('iPhone: el Info.plist sigue bien formado',(pl.match(/<dict>/g)||[]).length===(pl.match(/<\/dict>/g)||[]).length&&pl.trim().endsWith('</plist>'));
const J=fs.readFileSync(P+'/movil/plugins/rcc-gps/android/src/main/java/com/custodiapp/gps/RccGpsPlugin.java','utf8');
T('complemento Android: refuerza los íconos claros al abrir y al volver a la app',/public void load\(\) \{ barrasClaras\(\); \}/.test(J)&&/handleOnResume\(\) \{ super\.handleOnResume\(\); barrasClaras\(\); \}/.test(J)&&/setAppearanceLightStatusBars\(false\)/.test(J));
T('complemento Android: no usa getActivity() (exige AppCompat, que el complemento no tiene: rompía la compilación)',!/[^.]getActivity\(\)/.test(J.replace(/PendingIntent\.getActivity/g,'')));
fs.rmSync(W,{recursive:true,force:true});
console.log(`\n${ok}/${n}`);process.exit(ok===n?0:1);
