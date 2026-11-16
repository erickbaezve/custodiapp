// 1.6.86: agrega a los proyectos nativos los permisos de ubicación que necesita el GPS del teléfono
// (@capacitor-community/background-geolocation). Ejecutar después de «npx cap add android» / «npx cap add ios»
// y antes de «npx cap sync». Se puede correr varias veces: no duplica nada.
const fs = require("fs");
const MSG = {
  uso: "Custodiapp usa su ubicación para que la sala de control vea dónde va el servicio que usted custodia.",
  siempre: "Custodiapp comparte su ubicación con la sala de control mientras tiene un servicio en curso, también con la pantalla apagada."
};
let hecho = false;
const man = "android/app/src/main/AndroidManifest.xml";
if (fs.existsSync(man)) {
  let x = fs.readFileSync(man, "utf8");
  const perms = ["ACCESS_COARSE_LOCATION", "ACCESS_FINE_LOCATION", "FOREGROUND_SERVICE", "FOREGROUND_SERVICE_LOCATION", "POST_NOTIFICATIONS", "WAKE_LOCK"];
  const add = perms.filter(p => !x.includes(`android.permission.${p}"`)).map(p => `    <uses-permission android:name="android.permission.${p}" />`);
  if (!x.includes("android.hardware.location.gps")) add.push('    <uses-feature android:name="android.hardware.location.gps" android:required="false" />');
  if (add.length) { x = x.replace("</manifest>", add.join("\n") + "\n</manifest>"); fs.writeFileSync(man, x); }
  console.log("Android: permisos de ubicación listos (" + add.length + " agregados).");
  hecho = true;
}
const pl = "ios/App/App/Info.plist";
if (fs.existsSync(pl)) {
  let x = fs.readFileSync(pl, "utf8"); const add = [];
  if (!x.includes("NSLocationWhenInUseUsageDescription")) add.push(`\t<key>NSLocationWhenInUseUsageDescription</key>\n\t<string>${MSG.uso}</string>`);
  if (!x.includes("NSLocationAlwaysAndWhenInUseUsageDescription")) add.push(`\t<key>NSLocationAlwaysAndWhenInUseUsageDescription</key>\n\t<string>${MSG.siempre}</string>`);
  if (!x.includes("UIBackgroundModes")) add.push("\t<key>UIBackgroundModes</key>\n\t<array>\n\t\t<string>location</string>\n\t</array>");
  else if (!/UIBackgroundModes<\/key>\s*<array>[\s\S]*?<string>location<\/string>/.test(x)) x = x.replace(/(<key>UIBackgroundModes<\/key>\s*<array>)/, "$1\n\t\t<string>location</string>");
  if (add.length) x = x.replace(/<\/dict>\s*<\/plist>\s*$/, add.join("\n") + "\n</dict>\n</plist>\n");
  fs.writeFileSync(pl, x);
  console.log("iPhone: textos de permiso y ubicación en segundo plano listos (" + add.length + " agregados).");
  hecho = true;
}
if (!hecho) console.log("No hay proyectos nativos todavía. Primero: npx cap add android (o ios).");
