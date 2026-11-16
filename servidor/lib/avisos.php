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
    ];
    if ($i === 'es' || !isset($D[$es])) return $es; return $D[$es][$i === 'en' ? 0 : 1];
}
function av_enviar($perfil, $asunto, $titulo, $cuerpo, $filas, $tono, $tg) {
    $correo = trim((string) ($perfil['correo'] ?? ''));
    if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        try { enviar_correo([$correo], $asunto, $cuerpo . "\n" . implode("\n", array_map(fn($f) => $f[0] . ': ' . $f[1], $filas)), correo_plantilla($titulo, '<p style="margin:0 0 6px">' . htmlspecialchars($cuerpo) . '</p>', $tono, $filas)); } catch (Throwable $e) { error_log('[rcc] aviso correo: ' . $e->getMessage()); }
    }
    $t = trim((string) ($perfil['telegram'] ?? ''));
    if ($t !== '') { try { require_once __DIR__ . '/telegram.php'; tg_enviar([$t], $tg, [], $tg); } catch (Throwable $e) {} }
}
function av_diferir($fn) {
    register_shutdown_function(function () use ($fn) { if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); try { $fn(); } catch (Throwable $e) { error_log('[rcc] aviso: ' . $e->getMessage()); } });
}
function aviso_ingreso($u, $perfil) {
    $seg = (doc_get('config/general') ?: [])['seguridad'] ?? []; if (($seg['avisoIngreso'] ?? true) === false) return;
    $ip = ip_cliente(); $eq = av_equipo(); $hora = hora_local(); $L = av_idioma($perfil);
    av_diferir(function () use ($u, $perfil, $ip, $eq, $hora, $L) {
        $t = fn($x) => av_t($x, $L); $nom = (string) ($u['nombre'] ?? $u['usuario']);
        av_enviar($perfil, $t('Nuevo inicio de sesión en su cuenta'), $t('Inicio de sesión en su cuenta'),
            str_replace('{n}', $nom, $t('Hola {n}, se inició sesión en su cuenta. Si fue usted, no tiene que hacer nada. Si no reconoce este ingreso, cambie su clave de inmediato y avise al coordinador.')),
            [[$t('Usuario'), $u['usuario']], [$t('Fecha y hora'), $hora], [$t('Equipo'), $eq], [$t('Dirección IP'), $ip]], 'info',
            "🔐 <b>" . $t('Inicio de sesión') . "</b>\n" . $t('Usuario') . ": " . htmlspecialchars((string) $u['usuario']) . "\n" . $t('Fecha') . ": $hora\n" . $t('Equipo') . ": " . htmlspecialchars($eq) . "\nIP: $ip\n" . $t('Si no fue usted, cambie su clave y avise al coordinador.'));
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
                "🚨 <b>" . $t('ALERTA de seguridad') . "</b>\n" . htmlspecialchars($tipoT) . "\n" . $t('Cuenta') . ": " . htmlspecialchars($det !== '' ? $det : '—') . "\n" . $t('Fecha') . ": $hora\nIP: $ip\n" . $t('Equipo') . ": " . htmlspecialchars($eq));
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
/* 1.6.63: eventos críticos (restaurar copia, actualizar, cambio de rol, borrado de datos, error del sistema…) avisan por Telegram y correo a los coordinadores.
   Máx. 1 aviso cada 10 min por tipo de evento. Se apaga en config/general → seguridad.avisoCritico = false. */
function aviso_critico($accion, $detalle = '', $uid = null) {
    try {
        $seg = (doc_get('config/general') ?: [])['seguridad'] ?? []; if (($seg['avisoCritico'] ?? true) === false) return;
        $k = 'av_crit:' . substr(hash('sha256', $accion), 0, 20); if ((int) ajuste($k, 0) > time() - 600) return; ajuste_guardar($k, (string) time());
        $N = ['restaurar' => 'Se restauró una copia de seguridad', 'respaldo_restaurado' => 'Se restauró una copia de seguridad', 'actualizacion' => 'Se actualizó el sistema', 'rol_cambio' => 'Se cambió el rol de un usuario',
              'desactivar' => 'Se desactivó un usuario', 'clave_admin' => 'Cambio de acceso de un coordinador', 'datos_suprimidos' => 'Se suprimieron datos personales', 'error_sistema' => 'Error del sistema',
              'captcha_no_disponible' => 'La verificación anti-spam no está disponible', 'fotos_borradas' => 'Se borraron fotos en lote', 'actualizacion_fallida' => 'Falló una actualización', 'bitacora_alterada' => 'La bitácora de seguridad fue alterada', 'monitor_disco_lleno' => 'El disco del servidor está casi lleno', 'monitor_respaldo_atrasado' => 'Los respaldos automáticos están atrasados', 'monitor_correos_atascados' => 'Hay correos sin enviar', 'monitor_errores_frecuentes' => 'Se repiten errores del sistema', 'monitor_cron_detenido' => 'La tarea programada no está corriendo'];
        $tit = $N[$accion] ?? ('Evento crítico: ' . $accion);
        $quien = ''; if ($uid) { $u = q1('SELECT usuario, nombre FROM usuarios WHERE id=?', [$uid]); if ($u) $quien = (string) ($u['nombre'] ?: $u['usuario']); }
        $admins = av_admins(); if (!$admins) return; $ip = ip_cliente(); $hora = hora_local(); $det = mb_substr((string) $detalle, 0, 120);
        av_diferir(function () use ($admins, $tit, $det, $quien, $ip, $hora) { require_once __DIR__ . '/correo.php'; foreach ($admins as $p) {
            av_enviar($p, 'Aviso de seguridad: ' . $tit, 'Aviso de seguridad', $tit . '.', [['Evento', $tit], ['Detalle', $det !== '' ? $det : '—'], ['Hecho por', $quien !== '' ? $quien : '—'], ['Fecha y hora', $hora], ['Dirección IP', $ip]], 'alerta',
                "🛡 <b>Aviso de seguridad</b>\n" . htmlspecialchars($tit) . ($det !== '' ? "\n" . htmlspecialchars($det) : '') . ($quien !== '' ? "\nPor: " . htmlspecialchars($quien) : '') . "\nFecha: $hora\nIP: $ip");
        } });
    } catch (Throwable $e) {}
}
