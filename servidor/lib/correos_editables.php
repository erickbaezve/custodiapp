<?php
/* 1.9.80: todos los correos se pueden editar desde «Correos del sistema» (solo coordinadores).
   Por cada correo: activar/desactivar, copias (hasta 5, en copia oculta), y textos en español, inglés y portugués:
   asunto, etiqueta, título y mensaje, con variables {nombre}, {usuario}, {empresa}, {fecha}, {ip}, {equipo}, {guia}, {cliente}…
   Se guarda en config/general → correosTx[clave] = {on, cc[], es:{asunto,etiqueta,titulo,texto}, en:{…}, pt:{…}}
   y el diseño de los correos del sistema en config/general → correosDis = {dis: tarjetas|franja|minimal, color: #hex}.
   Solo se guarda texto: al armar el correo todo se escapa, y cada campo tiene un largo máximo.
   Los códigos de verificación no se pueden apagar ni llevar copias (sin ellos nadie entra; un código es solo para quien lo pidió). */

const CE_LARGO = ['asunto' => 150, 'etiqueta' => 40, 'titulo' => 120, 'texto' => 1500];

function ce_cfg($nuevo = null) {
    static $c = null;
    if ($nuevo === false) $c = null; elseif ($nuevo !== null) { $c = $nuevo; return $c; } // false = volver a leer lo guardado
    if ($c === null) { $c = []; try { if (function_exists('doc_get')) { $g = doc_get('config/general') ?: []; $c = ['correos' => is_array($g['correosTx'] ?? null) ? $g['correosTx'] : [], 'dis' => is_array($g['correosDis'] ?? null) ? $g['correosDis'] : []]; } } catch (Throwable $e) { $c = []; } }
    return $c;
}
/* para la vista previa: usa un borrador sin guardarlo */
function ce_borrador($correos, $dis = null) { $c = ce_cfg(); if (is_array($correos)) $c['correos'] = $correos; if (is_array($dis)) $c['dis'] = $dis; ce_cfg($c); }
function ce_item($clave) { $c = ce_cfg(); $x = $c['correos'][$clave] ?? []; return is_array($x) ? $x : []; }

function ce_activo($clave) {
    $C = ce_catalogo(); if (isset($C[$clave]) && empty($C[$clave]['apagar'])) return true;
    return (ce_item($clave)['on'] ?? true) !== false;
}
function ce_copias($clave) {
    $C = ce_catalogo(); if (isset($C[$clave]) && empty($C[$clave]['copias'])) return [];
    $o = []; foreach ((array) (ce_item($clave)['cc'] ?? []) as $m) { $m = trim((string) $m); if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($m), $o, true)) $o[] = strtolower($m); if (count($o) >= 5) break; }
    return $o;
}
/* texto de un campo: el que escribió el coordinador (si hay) o el original; luego reemplaza las variables */
function ce_txt($clave, $campo, $L, $def, $vars = []) {
    $x = ce_item($clave); $L = in_array($L, ['es', 'en', 'pt'], true) ? $L : 'es';
    $v = is_array($x[$L] ?? null) ? trim((string) ($x[$L][$campo] ?? '')) : '';
    $v = $v !== '' ? mb_substr(str_replace(["\r\n", "\r"], "\n", $v), 0, CE_LARGO[$campo] ?? 300) : (string) $def;
    if ($campo !== 'texto') $v = str_replace("\n", ' ', $v);
    return ce_vars($v, $vars);
}
function ce_vars($s, $vars) { if (!$vars) return $s; $r = []; foreach ($vars as $k => $v) $r['{' . $k . '}'] = (string) $v; return strtr($s, $r); }
/* mensaje (texto plano con saltos de línea) → HTML seguro en párrafos */
function ce_html($texto) {
    $o = ''; foreach (preg_split("/\n{2,}/", trim((string) $texto)) as $p) if (trim($p) !== '') $o .= '<p style="margin:0 0 8px">' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8')) . '</p>';
    return $o;
}
/* envía respetando activar/desactivar y agregando las copias (en copia oculta, aparte) */
function ce_enviar($clave, $para, $asunto, $texto, $html, $adj = [], $oculto = false) {
    if (!ce_activo($clave)) return false;
    $para = array_values(array_filter((array) $para));
    if ($para) enviar_correo($para, $asunto, $texto, $html, $adj, $oculto);
    $cc = array_values(array_diff(ce_copias($clave), array_map('strtolower', $para)));
    if ($cc) { try { enviar_correo($cc, $asunto, $texto, $html, $adj, true); } catch (Throwable $e) { error_log('[rcc] copias de correo: ' . $e->getMessage()); } }
    return true;
}
function ce_empresa() { $c = ce_cfg(); static $n = null; if ($n === null) { $n = ''; try { $n = trim((string) (((doc_get('config/general') ?: [])['marca'] ?? [])['nombre'] ?? '')); } catch (Throwable $e) {} } return $n; }
function ce_dis() { $d = ce_cfg()['dis'] ?? []; $x = (string) ($d['dis'] ?? ''); return in_array($x, ['tarjetas', 'franja', 'minimal'], true) ? $x : 'tarjetas'; }
function ce_color() { $d = ce_cfg()['dis'] ?? []; $c = strtolower(trim((string) ($d['color'] ?? ''))); return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : ''; }

/* Catálogo: grupo, nombre, a quién le llega, si se puede apagar o llevar copias, variables y textos originales (es, en, pt).
   Los textos originales salen de las mismas funciones que arman los correos (av_t, cod_motivo), así hay una sola fuente. */
function ce_catalogo() {
    static $C = null; if ($C !== null) return $C;
    require_once __DIR__ . '/avisos.php'; require_once __DIR__ . '/correo.php';
    $tr = function ($es) { return [$es, av_t($es, 'en'), av_t($es, 'pt')]; };
    $n = fn($s) => str_replace('{n}', '{nombre}', $s);
    $C = [];
    $C['reporte'] = ['g' => 'servicio', 'nombre' => ['Reporte de novedad', 'Incident report', 'Relatório de ocorrência'], 'quien' => ['Destinatarios del servicio', 'Service recipients', 'Destinatários do serviço'], 'apagar' => true, 'copias' => true, 'solo' => ['asunto'],
        'vars' => ['guia', 'cliente', 'evento', 'ruta', 'placa', 'empresa'], 'asunto' => ['', '', ''], 'nota' => ['El diseño se elige en «Diseño de correos y documentos». Deje el asunto vacío para usar el automático.', 'The design is chosen in «Email and document design». Leave the subject empty to use the automatic one.', 'O design é escolhido em «Design de e-mails e documentos». Deixe o assunto vazio para usar o automático.']];
    $C['cumplido'] = ['g' => 'servicio', 'nombre' => ['Cumplido (entrega)', 'Proof of delivery', 'Comprovante de entrega'], 'quien' => $C['reporte']['quien'], 'apagar' => true, 'copias' => true, 'solo' => ['asunto'], 'vars' => $C['reporte']['vars'], 'asunto' => ['', '', ''], 'nota' => $C['reporte']['nota']];
    $C['panico'] = ['g' => 'servicio', 'nombre' => ['Botón de pánico', 'Panic button', 'Botão de pânico'], 'quien' => ['Destinatarios automáticos', 'Automatic recipients', 'Destinatários automáticos'], 'apagar' => false, 'copias' => true, 'tono' => 'alerta',
        'vars' => ['nombre', 'guia', 'cliente', 'ruta', 'placa', 'fecha', 'empresa'],
        'asunto' => ['ALERTA · BOTÓN DE PÁNICO · Guía {guia} · {cliente}', 'ALERT · PANIC BUTTON · Waybill {guia} · {cliente}', 'ALERTA · BOTÃO DE PÂNICO · Guia {guia} · {cliente}'],
        'etiqueta' => ['AVISO IMPORTANTE', 'IMPORTANT NOTICE', 'AVISO IMPORTANTE'], 'titulo' => ['BOTÓN DE PÁNICO ACTIVADO', 'PANIC BUTTON ACTIVATED', 'BOTÃO DE PÂNICO ACIONADO'],
        'texto' => ['El custodio activó el botón de pánico. Atienda de inmediato: comuníquese con el custodio y el chofer y, si corresponde, con las autoridades.', 'The escort pressed the panic button. Act immediately: contact the escort and the driver and, if needed, the authorities.', 'O escolta acionou o botão de pânico. Atenda imediatamente: fale com o escolta e o motorista e, se for o caso, com as autoridades.']];
    $vI = ['nombre', 'usuario', 'fecha', 'equipo', 'ip', 'empresa'];
    $C['inicio'] = ['g' => 'seguridad', 'nombre' => ['Inicio de sesión', 'Sign-in', 'Acesso'], 'quien' => ['El usuario que entró', 'The user who signed in', 'O usuário que entrou'], 'apagar' => true, 'copias' => true, 'tono' => 'info', 'vars' => $vI,
        'asunto' => $tr('Nuevo inicio de sesión en su cuenta'), 'etiqueta' => $tr('SEGURIDAD DE SU CUENTA'), 'titulo' => $tr('Inicio de sesión en su cuenta'),
        'texto' => array_map($n, $tr('Hola {n}, se inició sesión en su cuenta. Si fue usted, no tiene que hacer nada. Si no reconoce este ingreso, cambie su clave de inmediato y avise al coordinador.'))];
    $C['equipo_nuevo'] = ['g' => 'seguridad', 'nombre' => ['Ingreso desde un equipo nuevo', 'Sign-in from a new device', 'Acesso de um dispositivo novo'], 'quien' => $C['inicio']['quien'], 'apagar' => true, 'copias' => true, 'tono' => 'alerta', 'vars' => $vI,
        'asunto' => $tr('Ingreso desde un equipo nuevo'), 'etiqueta' => $tr('SEGURIDAD DE SU CUENTA'), 'titulo' => $tr('Ingreso desde un equipo nuevo'),
        'texto' => array_map($n, $tr('Hola {n}, se inició sesión en su cuenta desde un equipo o una red que no había usado. Si fue usted, no tiene que hacer nada. Si no lo reconoce, cierre las demás sesiones en Seguridad de mi cuenta y avise al coordinador principal.'))];
    $C['coord_equipo'] = ['g' => 'seguridad', 'nombre' => ['Coordinador entró desde un equipo nuevo', 'Administrator signed in from a new device', 'Coordenador entrou de um dispositivo novo'], 'quien' => ['Coordinador principal', 'Main administrator', 'Coordenador principal'], 'apagar' => true, 'copias' => true, 'tono' => 'alerta', 'vars' => $vI,
        'asunto' => $tr('Coordinador que entró desde un equipo nuevo'), 'etiqueta' => $tr('AVISO DE SEGURIDAD'), 'titulo' => $tr('Coordinador que entró desde un equipo nuevo'),
        'texto' => array_map($n, $tr('El coordinador {n} inició sesión desde un equipo o una red que no había usado. Si no lo esperaba, revise la bitácora y, si hace falta, desactive su usuario.'))];
    $C['ataque'] = ['g' => 'seguridad', 'nombre' => ['Alerta de seguridad (intentos de acceso)', 'Security alert (access attempts)', 'Alerta de segurança (tentativas de acesso)'], 'quien' => ['Coordinadores', 'Administrators', 'Coordenadores'], 'apagar' => true, 'advertir' => true, 'copias' => true, 'tono' => 'alerta', 'vars' => ['evento', 'usuario', 'fecha', 'ip', 'equipo', 'empresa'],
        'asunto' => array_map(fn($x) => $x . ': {evento}', $tr('ALERTA de seguridad')), 'etiqueta' => $tr('ALERTA DE SEGURIDAD'), 'titulo' => $tr('Alerta de seguridad'),
        'texto' => array_map(fn($x) => str_replace('{t}', '{evento}', $x), $tr('Se detectó un posible intento de acceso no autorizado: {t}. El sistema ya aplicó el bloqueo temporal. Revise la bitácora.'))];
    $C['critico'] = ['g' => 'seguridad', 'nombre' => ['Avisos críticos (actualización, restauración, cambio de rol, error…)', 'Critical notices (update, restore, role change, error…)', 'Avisos críticos (atualização, restauração, mudança de função, erro…)'], 'quien' => ['Coordinadores', 'Administrators', 'Coordenadores'], 'apagar' => true, 'advertir' => true, 'copias' => true, 'tono' => 'alerta',
        'vars' => ['evento', 'explicacion', 'detalle', 'usuario', 'fecha', 'ip', 'empresa'],
        'asunto' => ['Aviso de seguridad: {evento}', 'Security notice: {evento}', 'Aviso de segurança: {evento}'], 'etiqueta' => $tr('AVISO DE SEGURIDAD'), 'titulo' => ['{evento}', '{evento}', '{evento}'], 'texto' => ['{explicacion}', '{explicacion}', '{explicacion}']];
    foreach (['ingreso', 'metodo', 'actualizar', 'deshacer', 'restaurar', 'restaurar_archivos', 'borrar_fotos', 'restablecer', 'contacto', 'dos_pasos', 'suprimir', 'telegram', 'confirmar'] as $m) {
        $e = cod_motivo($m, 'es'); $i = cod_motivo($m, 'en'); $p = cod_motivo($m, 'pt');
        $C['cod_' . $m] = ['g' => 'codigos', 'nombre' => [$e['titulo'], $i['titulo'], $p['titulo']], 'quien' => ['Quien pidió el código', 'Whoever requested the code', 'Quem pediu o código'], 'apagar' => false, 'copias' => false, 'tono' => $e['tono'], 'vars' => ['codigo', 'nombre', 'fecha', 'ip', 'equipo', 'empresa'],
            'asunto' => [$e['titulo'] . ': {codigo}', $i['titulo'] . ': {codigo}', $p['titulo'] . ': {codigo}'],
            'etiqueta' => $e['tono'] === 'alerta' ? ['CONFIRME UNA ACCIÓN DELICADA', 'CONFIRM A SENSITIVE ACTION', 'CONFIRME UMA AÇÃO SENSÍVEL'] : ['CÓDIGO DE SEGURIDAD', 'SECURITY CODE', 'CÓDIGO DE SEGURANÇA'],
            'titulo' => [$e['titulo'], $i['titulo'], $p['titulo']], 'texto' => [$e['texto'], $i['texto'], $p['texto']]];
    }
    $C['respaldo'] = ['g' => 'sistema', 'nombre' => ['Respaldo semanal o mensual', 'Weekly or monthly backup', 'Backup semanal ou mensal'], 'quien' => ['Correo de respaldos', 'Backup email', 'E-mail de backups'], 'apagar' => true, 'copias' => true, 'tono' => 'info', 'vars' => ['periodo', 'empresa', 'fecha', 'archivo'],
        'asunto' => ['Respaldo {periodo} · {empresa}', '{periodo} backup · {empresa}', 'Backup {periodo} · {empresa}'], 'etiqueta' => ['RESPALDO', 'BACKUP', 'BACKUP'], 'titulo' => ['Respaldo {periodo}', '{periodo} backup', 'Backup {periodo}'],
        'texto' => ['Adjuntamos la copia de seguridad del sistema. Información confidencial: guárdela en un lugar seguro y no la comparta.', 'The system backup is attached. Confidential information: keep it somewhere safe and do not share it.', 'Segue em anexo o backup do sistema. Informação confidencial: guarde-o em local seguro e não o compartilhe.']];
    $C['prueba_salida'] = ['g' => 'sistema', 'nombre' => ['Prueba del correo de salida', 'Outgoing email test', 'Teste do e-mail de saída'], 'quien' => ['Quien hace la prueba', 'Whoever runs the test', 'Quem faz o teste'], 'apagar' => false, 'copias' => false, 'tono' => 'ok', 'vars' => ['remitente', 'fecha', 'empresa'],
        'asunto' => ['Prueba de correo', 'Email test', 'Teste de e-mail'], 'etiqueta' => ['LISTO', 'DONE', 'PRONTO'], 'titulo' => ['Correo de salida conectado', 'Outgoing email connected', 'E-mail de saída conectado'],
        'texto' => ['Si recibe este mensaje, el correo de salida funciona correctamente.', 'If you receive this message, outgoing email works correctly.', 'Se você recebeu esta mensagem, o e-mail de saída funciona corretamente.']];
    $C['difusion'] = ['g' => 'sistema', 'nombre' => ['Difusión a contactos', 'Broadcast to contacts', 'Difusão para contatos'], 'quien' => ['Contactos elegidos', 'Selected contacts', 'Contatos escolhidos'], 'apagar' => true, 'copias' => false, 'solo' => [], 'vars' => [],
        'nota' => ['El asunto y el texto se escriben en cada mensaje, en «Difusión».', 'The subject and text are written in each message, in «Broadcast».', 'O assunto e o texto são escritos em cada mensagem, em «Difusão».']];
    return $C;
}
/* Lista para la pantalla (sin funciones): grupos y valores originales en los 3 idiomas */
function ce_catalogo_publico() {
    $o = []; foreach (ce_catalogo() as $k => $x) {
        $t = []; foreach (['asunto', 'etiqueta', 'titulo', 'texto'] as $c) if (isset($x[$c]) && (!isset($x['solo']) || in_array($c, $x['solo'], true))) $t[$c] = $x[$c];
        $o[] = ['clave' => $k, 'g' => $x['g'], 'nombre' => $x['nombre'], 'quien' => $x['quien'], 'apagar' => !empty($x['apagar']), 'advertir' => !empty($x['advertir']), 'copias' => !empty($x['copias']), 'vars' => $x['vars'] ?? [], 'textos' => $t, 'nota' => $x['nota'] ?? null, 'largo' => CE_LARGO];
    }
    return $o;
}

/* Vista previa de un correo con datos de demostración y el borrador del coordinador (sin guardarlo). Devuelve [asunto, html]. */
function ce_vista($clave, $L = 'es') {
    $C = ce_catalogo(); if (!isset($C[$clave])) throw new RuntimeException('Correo no válido.');
    $L = in_array($L, ['es', 'en', 'pt'], true) ? $L : 'es'; $ix = ['es' => 0, 'en' => 1, 'pt' => 2][$L]; $x = $C[$clave];
    $v = ['nombre' => 'Ana Ejemplo', 'usuario' => 'ana.ejemplo', 'empresa' => ce_empresa() ?: 'Su Empresa', 'fecha' => date('d/m/Y h:i a'), 'ip' => '181.55.10.4', 'equipo' => 'Android · Chrome',
        'guia' => 'EJ-261124-001', 'cliente' => 'Cliente de ejemplo', 'evento' => $clave === 'critico' ? 'Se actualizó el sistema' : ($clave === 'ataque' ? 'Demasiados intentos seguidos' : 'Congestión vehicular'), 'ruta' => 'Cali → Bogotá', 'placa' => 'ABC123',
        'codigo' => '482913', 'periodo' => ['semanal', 'Weekly', 'semanal'][$ix], 'archivo' => 'respaldo-ejemplo.rcc', 'remitente' => 'sala@ejemplo.com', 'detalle' => '1.9.80'];
    $v['explicacion'] = function_exists('av_critico_texto') ? av_critico_texto($v['evento']) : '';
    $f = fn($c) => ce_txt($clave, $c, $L, $x[$c][$ix] ?? '', $v);
    if ($clave === 'reporte' || $clave === 'cumplido') { require_once __DIR__ . '/docs_ejemplo.php'; $g = (doc_get('config/general') ?: [])['marca']['docs'] ?? []; $tpl = (string) ($g[$clave === 'reporte' ? 'nov' : 'cum'] ?? 'clasico');
        $e = docs_ejemplo_correo($clave === 'reporte' ? 'nov' : 'cum', in_array($tpl, CREP_TPLS, true) ? $tpl : 'clasico'); $as = ce_txt($clave, 'asunto', 'es', preg_replace('/^\[Ejemplo\] /', '', $e['asunto']), $v); return [$as, $e['html']]; }
    if (strpos($clave, 'cod_') === 0) { [$as, , $h] = cod_correo(substr($clave, 4), '482913', $L, ['usuario' => 'Ana Ejemplo', 'equipo' => $v['equipo'], 'ip' => $v['ip']]); return [$as, correo_modo_oscuro_si($h)]; }
    if ($clave === 'difusion') return ['Mensaje de ejemplo', correo_modo_oscuro_si(correo_plantilla('Mensaje de ejemplo', '<p style="margin:0">Hola Ana Ejemplo, este es un mensaje de difusión de ejemplo. El texto lo escribe el coordinador en «Difusión».</p>', 'info', [], ['Abrir', 'https://ejemplo.com'], '', null))];
    $fil = ['panico' => [['Custodio', $v['nombre']], ['Guía', $v['guia']], ['Cliente', $v['cliente']], ['Ruta', $v['ruta']]], 'respaldo' => [['Empresa / Company', $v['empresa']], ['Archivo / File', $v['archivo']]], 'prueba_salida' => [['Remitente', $v['remitente']], ['Fecha', $v['fecha']]],
        'critico' => [['Evento', $v['evento']], ['Detalle', $v['detalle']], ['Hecho por', $v['nombre']], ['Fecha y hora', $v['fecha']], ['Dirección IP', $v['ip']]], 'ataque' => [['Evento', $v['evento']], ['Cuenta o dato', $v['usuario']], ['Fecha y hora', $v['fecha']], ['Dirección IP', $v['ip']]]][$clave]
        ?? [['Usuario', $v['usuario']], ['Fecha y hora', $v['fecha']], ['Equipo', $v['equipo']], ['Dirección IP', $v['ip']]];
    return [$f('asunto'), correo_modo_oscuro_si(correo_plantilla($f('titulo'), ce_html($f('texto')), $x['tono'] ?? 'info', $fil, null, '', $f('etiqueta') ?: null))];
}
function correo_modo_oscuro_si($h) { require_once __DIR__ . '/correo_oscuro.php'; return correo_modo_oscuro($h); }
