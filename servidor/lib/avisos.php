<?php
/* Avisos de seguridad por correo (con formato) y Telegram:
   - al usuario cuando alguien inicia sesión con su cuenta;
   - al superadministrador (primer coordinador) cuando se detecta un posible ataque (bloqueos, demasiados intentos).
   Nunca interrumpen el ingreso: cualquier error se ignora. Se pueden apagar en config/general → seguridad (avisoIngreso / avisoAtaque = false). */
function av_equipo() {
    $ag = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $so = preg_match('/Android/i', $ag) ? 'Android' : (preg_match('/iPhone|iPad/i', $ag) ? 'iPhone / iPad' : (preg_match('/Windows/i', $ag) ? 'Windows' : (preg_match('/Mac OS/i', $ag) ? 'Mac' : (preg_match('/Linux/i', $ag) ? 'Linux' : 'Equipo desconocido'))));
    $nv = preg_match('/Edg\//', $ag) ? 'Edge' : (preg_match('/Chrome\//', $ag) ? 'Chrome' : (preg_match('/Firefox\//', $ag) ? 'Firefox' : (preg_match('/Safari\//', $ag) ? 'Safari' : '')));
    return trim($so . ($nv ? ' · ' . $nv : ''));
}

/* Idioma del aviso: el del perfil, o el del navegador de quien inicia sesión; español por defecto */
function av_idioma($perfil = []) { $i = strtolower(substr((string) ($perfil['idioma'] ?? ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')), 0, 2)); return in_array($i, ['en', 'pt'], true) ? $i : 'es'; }
function av_t($es, $i) {
    static $D = [
        'Nuevo inicio de sesión en su cuenta' => ['New sign-in to your account', 'Novo acesso à sua conta'],
        'Inicio de sesión en su cuenta' => ['Sign-in to your account', 'Acesso à sua conta'],
        'Hola {n}, se inició sesión en su cuenta. Si fue usted, no tiene que hacer nada. Si no reconoce este ingreso, cambie su clave de inmediato y avise al coordinador.' => ['Hello {n}, someone signed in to your account. If it was you, no action is needed. If you do not recognize this sign-in, change your password immediately and tell the administrator.', 'Olá {n}, houve um acesso à sua conta. Se foi você, não precisa fazer nada. Se não reconhece este acesso, altere sua senha imediatamente e avise o coordinador.'],
        'Usuario' => ['User', 'Usuário'], 'Fecha y hora' => ['Date and time', 'Data e hora'], 'Equipo' => ['Device', 'Dispositivo'], 'Dirección IP' => ['IP address', 'Endereço IP'],
        'Inicio de sesión' => ['Sign-in', 'Acesso'], 'Fecha' => ['Date', 'Data'], 'IP' => ['IP', 'IP'],
        'Si no fue usted, cambie su clave y avise al coordinador.' => ['If it was not you, change your password and tell the administrator.', 'Se não foi você, altere sua senha e avise o coordinador.'],
        'ALERTA de seguridad' => ['SECURITY ALERT', 'ALERTA de segurança'], 'Alerta de seguridad' => ['Security alert', 'Alerta de segurança'],
        'Se detectó un posible intento de acceso no autorizado: {t}. El sistema ya aplicó el bloqueo temporal. Revise la bitácora.' => ['A possible unauthorized access attempt was detected: {t}. The system has applied a temporary block. Check the activity log.', 'Foi detectada uma possível tentativa de acesso não autorizado: {t}. O sistema aplicou um bloqueio temporário. Verifique o registro de atividades.'],
        'Evento' => ['Event', 'Evento'], 'Cuenta o dato' => ['Account or data', 'Conta ou dado'], 'Cuenta' => ['Account', 'Conta'],
        'Cuenta bloqueada por 5 intentos fallidos' => ['Account locked after 5 failed attempts', 'Conta bloqueada após 5 tentativas falhas'],
        'Demasiados intentos seguidos' => ['Too many consecutive attempts', 'Muitas tentativas seguidas'],
        // 1.9.19: ingreso desde un equipo o una red que la cuenta no había usado
        'Ingreso desde un equipo nuevo' => ['Sign-in from a new device', 'Acesso de um dispositivo novo'],
        'Hola {n}, se inició sesión en su cuenta desde un equipo o una red que no había usado. Si fue usted, no tiene que hacer nada. Si no lo reconoce, cierre las demás sesiones en Seguridad de mi cuenta y avise al coordinador principal.' => ['Hello {n}, someone signed in to your account from a device or network it had not used before. If it was you, no action is needed. If you do not recognize it, close the other sessions in My account security and tell the main administrator.', 'Olá {n}, houve um acesso à sua conta de um dispositivo ou rede que ela não tinha usado. Se foi você, não precisa fazer nada. Se não reconhece, encerre as outras sessões em Segurança da minha conta e avise o coordenador principal.'],
        'Coordinador que entró desde un equipo nuevo' => ['Administrator who signed in from a new device', 'Coordenador que acessou de um dispositivo novo'],
        'El coordinador {n} inició sesión desde un equipo o una red que no había usado. Si no lo esperaba, revise la bitácora y, si hace falta, desactive su usuario.' => ['The administrator {n} signed in from a device or network not used before. If you did not expect it, check the activity log and, if needed, deactivate the user.', 'O coordenador {n} acessou de um dispositivo ou rede que não tinha usado. Se não esperava, revise o registro de atividades e, se necessário, desative o usuário.'],
        'Equipo nuevo' => ['New device', 'Dispositivo novo'],
        'SEGURIDAD DE SU CUENTA' => ['ACCOUNT SECURITY', 'SEGURANÇA DA CONTA'], 'AVISO DE SEGURIDAD' => ['SECURITY NOTICE', 'AVISO DE SEGURANÇA'], 'ALERTA DE SEGURIDAD' => ['SECURITY ALERT', 'ALERTA DE SEGURANÇA'],
        'Si no fue usted, cierre las demás sesiones y avise al coordinador principal.' => ['If it was not you, close the other sessions and tell the main administrator.', 'Se não foi você, encerre as outras sessões e avise o coordenador principal.'],
    ];
    if ($i === 'es' || !isset($D[$es])) return $es; return $D[$es][$i === 'en' ? 0 : 1];
}
/* 1.9.80: $clave = correo editable en «Correos del sistema» (textos, activar/desactivar y copias); $vars = variables de los textos */
function av_enviar($perfil, $asunto, $titulo, $cuerpo, $filas, $tono, $tg, $etiqueta = null, $clave = null, $vars = []) {
    $correo = trim((string) ($perfil['correo'] ?? ''));
    if ($clave) { require_once __DIR__ . '/correos_editables.php'; $L = av_idioma($perfil); $vars += ['empresa' => ce_empresa()];
        $asunto = ce_txt($clave, 'asunto', $L, $asunto, $vars); $titulo = ce_txt($clave, 'titulo', $L, $titulo, $vars); $cuerpo = ce_txt($clave, 'texto', $L, $cuerpo, $vars); $etiqueta = ce_txt($clave, 'etiqueta', $L, (string) $etiqueta, $vars) ?: null; }
    if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        try { $html = correo_plantilla($titulo, $clave ? ce_html($cuerpo) : '<p style="margin:0 0 6px">' . htmlspecialchars($cuerpo) . '</p>', $tono, $filas, null, '', $etiqueta); $txt = $cuerpo . "\n" . implode("\n", array_map(fn($f) => $f[0] . ': ' . $f[1], $filas));
            if ($clave) ce_enviar($clave, [$correo], $asunto, $txt, $html); else enviar_correo([$correo], $asunto, $txt, $html); } catch (Throwable $e) { error_log('[rcc] aviso correo: ' . $e->getMessage()); }
    }
    $t = trim((string) ($perfil['telegram'] ?? ''));
    if ($t !== '') { try { require_once __DIR__ . '/telegram.php'; tg_enviar([$t], $tg, [], $tg); } catch (Throwable $e) {} }
}
function av_diferir($fn) {
    register_shutdown_function(function () use ($fn) { if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); try { $fn(); } catch (Throwable $e) { error_log('[rcc] aviso: ' . $e->getMessage()); } });
}
/* 1.9.19: huella del equipo y de la red (los 3 primeros bloques de la IP): si la cuenta nunca entró así, el aviso lo destaca y, si es
   un coordinador, también avisa al coordinador principal. Se recuerdan las últimas 20 huellas por usuario. */
function av_red($ip) { if (strpos($ip, ':') !== false) return implode(':', array_slice(explode(':', $ip), 0, 4)); return implode('.', array_slice(explode('.', $ip), 0, 3)); }
function av_es_nuevo($uid, $eq, $ip) {
    $h = substr(hash('sha256', $eq . '|' . av_red($ip)), 0, 20); $L = json_decode((string) ajuste('av_eq:' . $uid, '[]'), true) ?: [];
    $nuevo = $L && !in_array($h, $L, true); // la primera vez de todas no se considera «nuevo»
    if (!in_array($h, $L, true)) { $L[] = $h; ajuste_guardar('av_eq:' . $uid, json_encode(array_slice($L, -20))); }
    return $nuevo;
}
function aviso_ingreso($u, $perfil) {
    $seg = (doc_get('config/general') ?: [])['seguridad'] ?? []; if (($seg['avisoIngreso'] ?? true) === false) return;
    $ip = ip_cliente(); $eq = av_equipo(); $hora = hora_local(); $L = av_idioma($perfil);
    $nuevo = false; try { $nuevo = av_es_nuevo((string) $u['id'], $eq, $ip); } catch (Throwable $e) {}
    if ($nuevo) auditar('ingreso_equipo_nuevo', ($u['usuario'] ?? '') . ' · ' . $eq . ' · ' . $ip, (string) $u['id'], ($u['rol'] ?? '') === 'admin' ? 'aviso' : null);
    $jefe = null; if ($nuevo && ($u['rol'] ?? '') === 'admin' && ($pid = primer_admin_id()) && $pid !== (string) $u['id']) $jefe = doc_get('perfiles/' . $pid) ?: null;
    av_diferir(function () use ($u, $perfil, $ip, $eq, $hora, $L, $nuevo, $jefe) {
        $t = fn($x) => av_t($x, $L); $nom = (string) ($u['nombre'] ?? $u['usuario']);
        $vI = ['nombre' => $nom, 'usuario' => (string) ($u['usuario'] ?? ''), 'fecha' => $hora, 'equipo' => $eq, 'ip' => $ip]; // 1.9.80: variables de los textos editables
        $filas = [[$t('Usuario'), $u['usuario']], [$t('Fecha y hora'), $hora], [$t('Equipo'), $eq . ($nuevo ? ' · ' . $t('Equipo nuevo') : '')], [$t('Dirección IP'), $ip]];
        $tgTxt = fn($tt, $tit) => ($nuevo ? '⚠️ ' : '🔐 ') . '<b>' . $tit . "</b>\n" . $tt('Usuario') . ': ' . htmlspecialchars((string) $u['usuario']) . "\n" . $tt('Fecha') . ": $hora\n" . $tt('Equipo') . ': ' . htmlspecialchars($eq) . ($nuevo ? ' · ' . $tt('Equipo nuevo') : '') . "\nIP: $ip\n" . $tt('Si no fue usted, cierre las demás sesiones y avise al coordinador principal.');
        if ($nuevo) av_enviar($perfil, $t('Ingreso desde un equipo nuevo'), $t('Ingreso desde un equipo nuevo'), str_replace('{n}', $nom, $t('Hola {n}, se inició sesión en su cuenta desde un equipo o una red que no había usado. Si fue usted, no tiene que hacer nada. Si no lo reconoce, cierre las demás sesiones en Seguridad de mi cuenta y avise al coordinador principal.')), $filas, 'alerta', $tgTxt($t, $t('Ingreso desde un equipo nuevo')), $t('SEGURIDAD DE SU CUENTA'), 'equipo_nuevo', $vI);
        else av_enviar($perfil, $t('Nuevo inicio de sesión en su cuenta'), $t('Inicio de sesión en su cuenta'),
            str_replace('{n}', $nom, $t('Hola {n}, se inició sesión en su cuenta. Si fue usted, no tiene que hacer nada. Si no reconoce este ingreso, cambie su clave de inmediato y avise al coordinador.')), $filas, 'info', $tgTxt($t, $t('Inicio de sesión')), $t('SEGURIDAD DE SU CUENTA'), 'inicio', $vI);
        if ($jefe) { $Lj = av_idioma($jefe); $tj = fn($x) => av_t($x, $Lj);
            av_enviar($jefe, $tj('Coordinador que entró desde un equipo nuevo'), $tj('Coordinador que entró desde un equipo nuevo'), str_replace('{n}', $nom, $tj('El coordinador {n} inició sesión desde un equipo o una red que no había usado. Si no lo esperaba, revise la bitácora y, si hace falta, desactive su usuario.')), $filas, 'alerta', $tgTxt($tj, $tj('Coordinador que entró desde un equipo nuevo')), $tj('AVISO DE SEGURIDAD'), 'coord_equipo', $vI); }
    });
}
/* $tipo: texto corto (ej. «Cuenta bloqueada por intentos fallidos»); $detalle: usuario o clave afectada. Máx. 1 aviso cada 30 min por tipo+IP. */
function aviso_ataque($tipo, $detalle = '') {
    try {
        $seg = (doc_get('config/general') ?: [])['seguridad'] ?? []; if (($seg['avisoAtaque'] ?? true) === false) return;
        $ip = ip_cliente(); $k = 'av_atq:' . substr(hash('sha256', $tipo . '|' . $ip), 0, 24);
        if ((int) ajuste($k, 0) > time() - 1800) return; ajuste_guardar($k, (string) time());
        $admins = av_admins(); if (!$admins) return; $perfil = $admins[0];
        $eq = av_equipo(); $hora = hora_local(); $det = mb_substr((string) $detalle, 0, 80); $L = av_idioma($perfil);
        av_diferir(function () use ($admins, $tipo, $det, $ip, $eq, $hora, $L) { foreach ($admins as $perfil) {
            $t = fn($x) => av_t($x, $L); $tipoT = preg_match('/^(.*?)( \\(.*\\))?$/u', $tipo, $mm) ? $t($mm[1]) . ($mm[2] ?? '') : $t($tipo);
            av_enviar($perfil, $t('ALERTA de seguridad') . ': ' . $tipoT, $t('Alerta de seguridad'),
                str_replace('{t}', $tipoT, $t('Se detectó un posible intento de acceso no autorizado: {t}. El sistema ya aplicó el bloqueo temporal. Revise la bitácora.')),
                [[$t('Evento'), $tipoT], [$t('Cuenta o dato'), $det !== '' ? $det : '—'], [$t('Fecha y hora'), $hora], [$t('Dirección IP'), $ip], [$t('Equipo'), $eq]], 'alerta', 
                "🚨 <b>" . $t('ALERTA de seguridad') . "</b>\n" . htmlspecialchars($tipoT) . "\n" . $t('Cuenta') . ": " . htmlspecialchars($det !== '' ? $det : '—') . "\n" . $t('Fecha') . ": $hora\nIP: $ip\n" . $t('Equipo') . ": " . htmlspecialchars($eq), $t('ALERTA DE SEGURIDAD'), 'ataque', ['evento' => $tipoT, 'usuario' => $det, 'fecha' => $hora, 'ip' => $ip, 'equipo' => $eq]);
        } });
        auditar('alerta_seguridad', $tipo . ' · ' . $ip, null, 'aviso');
    } catch (Throwable $e) {}
}

/* 1.6.63: todos los coordinadores activos (perfil con correo o Telegram) reciben los avisos de seguridad */
function av_admins() {
    $o = [];
    try { foreach (q("SELECT id FROM usuarios WHERE rol='admin' AND activo=1")->fetchAll() as $r) { $p = doc_get('perfiles/' . $r['id']) ?: []; if (trim((string) ($p['correo'] ?? '')) !== '' || trim((string) ($p['telegram'] ?? '')) !== '') $o[] = $p; } } catch (Throwable $e) {}
    if (!$o && ($id = primer_admin_id())) $o[] = doc_get('perfiles/' . $id) ?: [];
    return $o;
}
/* 1.9.77: explicación según el evento (antes solo repetía el título) */
function av_critico_texto($tit) {
    $E = ['Se restauró una copia de seguridad' => 'Se reemplazaron los datos del sistema por los de una copia de seguridad. Si nadie del equipo lo pidió, revise la bitácora de inmediato.',
          'Se actualizó el sistema' => 'Se instaló una nueva versión del sistema. Antes de actualizar se guardó una copia de seguridad.',
          'Falló una actualización' => 'No se pudo completar la actualización del sistema. El sistema sigue en la versión anterior; revise el detalle o pida soporte.',
          'Error del sistema' => 'El sistema registró un error. El detalle técnico va abajo para el soporte; si se repite, envíelo a soporte.',
          'Se cambió el rol de un usuario' => 'Cambiaron los permisos de un usuario. Si no lo esperaba, revise la bitácora.',
          'Se desactivó un usuario' => 'Un usuario ya no puede ingresar al sistema.',
          'Se borraron fotos en lote' => 'Se borraron fotos del almacenamiento. Esto no se puede deshacer.',
          'Se suprimieron datos personales' => 'Se eliminaron datos personales a pedido de un usuario.',
          'La bitácora de seguridad fue alterada' => 'La bitácora de seguridad no coincide con su firma. Revise quién tuvo acceso al servidor.'];
    return $E[$tit] ?? ($tit . '. Revise la bitácora si no lo esperaba.');
}
/* 1.9.79: versión escrita en los archivos (puede ser más nueva que la cargada en memoria durante una actualización) */
function av_version_disco() { $t = @file_get_contents(__DIR__ . '/version.php'); return ($t && preg_match("/RCC_VERSION\\s*=\\s*'([^']+)'/", $t, $m)) ? $m[1] : ''; }
/* 1.9.79: envía el aviso de actualización que quedó pendiente (lo llama la sincronización, ya con el código nuevo) */
function aviso_critico_pendiente() {
    $j = ajuste('av_crit_pend', ''); if ($j === '' || $j === null) return; ajuste_guardar('av_crit_pend', '');
    $p = json_decode((string) $j, true); if (is_array($p) && !empty($p['a'])) aviso_critico((string) $p['a'], (string) ($p['d'] ?? ''), $p['u'] ?? null, $p);
}
/* 1.6.63: eventos críticos (restaurar copia, actualizar, cambio de rol, borrado de datos, error del sistema…) avisan por Telegram y correo a los coordinadores.
   Máx. 1 aviso cada 10 min por tipo de evento. Se apaga en config/general → seguridad.avisoCritico = false. */
function aviso_critico($accion, $detalle = '', $uid = null, $pend = null) {
    try {
        $seg = (doc_get('config/general') ?: [])['seguridad'] ?? []; if (($seg['avisoCritico'] ?? true) === false) return;
        /* 1.9.79: al actualizar, esta petición todavía corre el código de la versión anterior (ya cargado en memoria) y el aviso salía con el
           diseño viejo. Si los archivos ya son de otra versión, el aviso queda pendiente y lo envía la siguiente petición con el código nuevo. */
        if ($pend === null && $accion === 'actualizacion' && ($vd = av_version_disco()) !== '' && $vd !== RCC_VERSION) {
            ajuste_guardar('av_crit_pend', json_encode(['a' => $accion, 'd' => (string) $detalle, 'u' => $uid, 'ip' => ip_cliente(), 'h' => hora_local()], JSON_UNESCAPED_UNICODE)); return; }
        $k = 'av_crit:' . substr(hash('sha256', $accion), 0, 20); if ((int) ajuste($k, 0) > time() - 600) return; ajuste_guardar($k, (string) time());
        $N = ['restaurar' => 'Se restauró una copia de seguridad', 'respaldo_restaurado' => 'Se restauró una copia de seguridad', 'actualizacion' => 'Se actualizó el sistema', 'rol_cambio' => 'Se cambió el rol de un usuario',
              'desactivar' => 'Se desactivó un usuario', 'clave_admin' => 'Cambio de acceso de un coordinador', 'datos_suprimidos' => 'Se suprimieron datos personales', 'error_sistema' => 'Error del sistema',
              'captcha_no_disponible' => 'La verificación anti-spam no está disponible', 'fotos_borradas' => 'Se borraron fotos en lote', 'actualizacion_fallida' => 'Falló una actualización', 'bitacora_alterada' => 'La bitácora de seguridad fue alterada', 'monitor_disco_lleno' => 'El disco del servidor está casi lleno', 'monitor_respaldo_atrasado' => 'Los respaldos automáticos están atrasados', 'monitor_correos_atascados' => 'Hay correos sin enviar', 'monitor_errores_frecuentes' => 'Se repiten errores del sistema', 'monitor_cron_detenido' => 'La tarea programada no está corriendo'];
        $tit = $N[$accion] ?? ('Evento crítico: ' . $accion);
        $quien = ''; if ($uid) { $u = q1('SELECT usuario, nombre FROM usuarios WHERE id=?', [$uid]); if ($u) $quien = (string) ($u['nombre'] ?: $u['usuario']); }
        $admins = av_admins(); if (!$admins) return; $ip = $pend['ip'] ?? ip_cliente(); $hora = $pend['h'] ?? hora_local(); $det = mb_substr((string) $detalle, 0, 120);
        av_diferir(function () use ($admins, $tit, $det, $quien, $ip, $hora) { require_once __DIR__ . '/correo.php'; foreach ($admins as $p) {
            av_enviar($p, 'Aviso de seguridad: ' . $tit, $tit, av_critico_texto($tit), [['Evento', $tit], ['Detalle', $det !== '' ? $det : '—'], ['Hecho por', $quien !== '' ? $quien : '—'], ['Fecha y hora', $hora], ['Dirección IP', $ip]], 'alerta',
                "🛡 <b>Aviso de seguridad</b>\n" . htmlspecialchars($tit) . ($det !== '' ? "\n" . htmlspecialchars($det) : '') . ($quien !== '' ? "\nPor: " . htmlspecialchars($quien) : '') . "\nFecha: $hora\nIP: $ip", 'AVISO DE SEGURIDAD', 'critico', ['evento' => $tit, 'explicacion' => av_critico_texto($tit), 'detalle' => $det, 'usuario' => $quien, 'fecha' => $hora, 'ip' => $ip]);
        } });
    } catch (Throwable $e) {}
}
