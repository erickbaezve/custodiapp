// Prueba de la 1.6.50: respaldos cifrados (AES-256-GCM): crear, que no se lea en claro, descargar, restaurar y rechazar otra clave.
// Uso: W=<carpeta del servidor de pruebas> PHP=php node pruebas/v1650_respaldo_cifrado.js   (servidor limpio: pruebas/preparar_servidor_local.sh)
const fs = require('fs'), { execFileSync } = require('child_process');
const W = process.env.W, PHP = process.env.PHP || 'php';
let ok = 0, bad = 0; const T = (n, c, x) => { if (c) { ok++; console.log('  ✓', n) } else { bad++; console.log('  ✗', n, x ? JSON.stringify(x).slice(0, 300) : '') } };
const php = code => execFileSync(PHP, ['-r', "chdir('" + W + "/srv');require 'lib/auth.php';require 'lib/respaldo.php';" + code]).toString();
const n = php("doc_put('clientes/zz1', ['nombre' => 'Cliente Secreto XYZ'], 'test'); echo respaldo_crear('prueba');").trim();
T('el respaldo nuevo usa la extensión .rccenc', /^rcc-\d{8}-\d{6}-prueba\.rccenc$/.test(n), n);
const f = W + '/srv/datos/respaldos/' + n, b = fs.readFileSync(f);
T('empieza con la marca RCCENC1', b.slice(0, 7).toString() === 'RCCENC1');
T('no contiene el texto en claro', !b.includes('Cliente Secreto XYZ') && !b.includes('rastreo-carga-critica'));
T('aparece en la lista', php("echo json_encode(array_column(respaldo_listar(), 'nombre'));").includes(n));
php("doc_put('clientes/zz1', null, 'test');");
T('el dato se borró antes de restaurar', php("$d = doc_get('clientes/zz1'); echo $d ? 'si' : 'no';").trim() === 'no');
const r = php("echo respaldo_restaurar(respaldo_leer_gz(file_get_contents(respaldo_dir() . '/" + n + "')), 'test');");
T('restaura', +r > 0, r);
T('el dato vuelve tras restaurar', php("echo json_encode(doc_get('clientes/zz1'));").includes('Cliente Secreto XYZ'));
fs.writeFileSync(W + '/manip.bin', Buffer.concat([b.slice(0, b.length - 1), Buffer.from([b[b.length - 1] ^ 1])]));
let e = php("try { respaldo_leer_gz(file_get_contents('" + W + "/manip.bin')); echo 'acepto'; } catch (Throwable $e) { echo $e->getMessage(); }");
T('un archivo alterado se rechaza', /descifrar/.test(e), e);
e = execFileSync(PHP, ['-r', "putenv('RCC_CLAVE_MAESTRA=otra');chdir('" + W + "/srv');require 'lib/auth.php';require 'lib/respaldo.php';try { respaldo_leer_gz(file_get_contents('" + f + "')); echo 'acepto'; } catch (Throwable $e) { echo $e->getMessage(); }"]).toString();
T('con otra clave maestra no se abre', /otra clave maestra/.test(e), e);
const viejo = php("$g = gzencode(json_encode(['sistema' => 'rastreo-carga-critica', 'docs' => []])); file_put_contents(respaldo_dir() . '/rcc-20200101-000000-x.json.gz', $g); echo count(respaldo_leer_gz($g)['docs']) === 0 ? 'ok' : 'no';");
T('los .json.gz antiguos se siguen leyendo', viejo.trim() === 'ok', viejo);
T('y se listan', php("echo json_encode(array_column(respaldo_listar(), 'nombre'));").includes('rcc-20200101-000000-x.json.gz'));
console.log(`\n${ok} correctas, ${bad} fallidas`); process.exit(bad ? 1 : 0);
