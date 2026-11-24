<?php
/* Tarea programada (opcional, recomendada). En cPanel → Trabajos de cron, cada 15 minutos:
   php /home/SU_USUARIO/public_html/cron.php
   Hace: reintenta correos y Telegram pendientes, respaldo diario y verificación de licencia. */
$__ck = (string) getenv('RCC_CRON_CLAVE'); // sin clave configurada, por web no se ejecuta nunca (antes aceptaba clave=-)
if (PHP_SAPI !== 'cli' && ($__ck === '' || strlen($__ck) < 16 || !hash_equals($__ck, (string) ($_GET['clave'] ?? '')))) { http_response_code(403); exit('Solo por cron.'); }
require_once __DIR__ . '/lib/correo.php';
require_once __DIR__ . '/lib/respaldo.php';
require_once __DIR__ . '/lib/licencia.php';
try { migrar_sin_claves(); } catch (Throwable $e) {} // 1.7.4
if (!instalado()) exit("No instalado\n");
ajuste_guardar('cron_ultimo', (string) time()); // 1.6.77: el monitoreo avisa si el cron se detiene
$r = correo_procesar_cola(20); echo 'Correos procesados: ' . count($r) . "\n";
$b = respaldo_auto(); echo 'Respaldo: ' . ($b ?: 'al día') . "\n";
// 1.9.69 (BAK-03): reintenta las copias externas que fallaron (máximo 6 intentos por archivo en 48 h)
try { $rx = respaldo_externo_reintentar(); if ($rx) echo 'Copias externas reintentadas: ' . $rx . "\n"; } catch (Throwable $e) { echo 'Copia externa: ' . $e->getMessage() . "\n"; }
// 1.9.68 (BAK-02): cada 7 días, respaldo de archivos (fotos, audios y documentos) con huella de cada uno; se copia al almacenamiento externo si hay
try { if ((int) (json_decode((string) ajuste('respaldo_arc_ultimo', ''), true)['t'] ?? 0) < time() - 7 * 86400 && ajuste('respaldo_arc_auto', '1') !== '0') { $ra = respaldo_archivos_crear(); respaldo_externo($ra['archivo']); echo 'Respaldo de archivos: ' . $ra['n'] . "\n"; } } catch (Throwable $e) { echo 'Respaldo de archivos: ' . $e->getMessage() . "\n"; if (function_exists('auditar')) auditar('respaldo_archivos_fallido', mb_substr($e->getMessage(), 0, 200), null, 'critico'); }
require_once __DIR__ . '/lib/limpieza.php'; $lm = limpieza_auto(); $cp = chats_purgar_auto(); echo 'Chats borrados (48 h): ' . $cp . "\n";
echo 'Limpieza: ' . ($lm ? 'ejecutada' : 'no toca') . "\n";
$l = licencia_estado(); echo 'Licencia: ' . ($l['estado'] ?? '-') . "\n";
// 1.6.65: verificación diaria de la cadena de la bitácora de seguridad (avisa a los coordinadores si fue alterada)
if ((int) ajuste('aud_verif_dia', 0) < time() - 86000) { ajuste_guardar('aud_verif_dia', (string) time()); try { $av = auditoria_verificar(); ajuste_guardar('aud_verif', json_encode($av + ['cuando' => time()])); echo 'Bitácora: ' . ($av['ok'] ? 'íntegra (' . $av['n'] . ' registros)' : 'ALTERADA en el registro ' . $av['roto']) . "\n"; if (!$av['ok']) auditar('bitacora_alterada', 'Registro ' . $av['roto'] . ': ' . $av['motivo'], null, 'critico'); } catch (Throwable $e) { echo 'Bitácora: ' . $e->getMessage() . "\n"; } }
// 1.6.57: bot de Telegram sin webhook: lee y responde los mensajes pendientes
$bc = json_decode((string) ajuste('bot_cfg', ''), true); if (!empty($bc['tg']) && cfg('telegram_token')) { require_once __DIR__ . '/lib/telegram.php'; try { tg_actualizar(); echo "Bot Telegram: mensajes leídos\n"; } catch (Throwable $e) { echo 'Bot Telegram: ' . $e->getMessage() . "\n"; } }

// 1.9.0: si cambian los datos de la empresa, el bot de Telegram se actualiza solo (nombre, descripción y contactos)
require_once __DIR__ . '/lib/telegram.php'; try { if (tg_token()) { $pz = tg_personalizar(); if (empty($pz['sin_cambios'])) echo 'Bot de Telegram: ' . ($pz['mensaje'] ?? '') . "\n"; } } catch (Throwable $e) { echo 'Bot de Telegram: ' . $e->getMessage() . "\n"; }

// 1.8.0: difusión por correo y Telegram: envía lo pendiente de las campañas en curso (por tandas, máx. 50 s)
require_once __DIR__ . '/lib/difusion.php'; require_once __DIR__ . '/lib/licencia.php'; try { if (ajuste('dif_esq', '') === '1' && licencia_funcion('difusion')) { $dn = 0; $t0 = time(); do { $h = dif_procesar(25, 20); $dn += $h; } while ($h > 0 && time() - $t0 < 50); if ($dn) echo 'Difusión: ' . $dn . " mensajes\n"; } } catch (Throwable $e) { echo 'Difusión: ' . $e->getMessage() . "\n"; }

// 1.7.8: verificación diaria de integridad de archivos (avisa a los coordinadores si algo cambió)
require_once __DIR__ . '/lib/centro.php'; try { $ig = centro_integridad_auto(); if ($ig) echo 'Integridad: ' . ($ig['ok'] ? 'sin cambios (' . $ig['revisados'] . ' archivos)' : 'ALTERADA · cambiados ' . count($ig['cambiados']) . ' · faltan ' . count($ig['faltan']) . ' · manifiesto ' . $ig['manifiesto']) . "\n"; } catch (Throwable $e) { echo 'Integridad: ' . $e->getMessage() . "\n"; }

// 1.6.77 (auditoría §6): monitoreo y limpieza diaria del historial GPS
require_once __DIR__ . '/lib/monitor.php'; try { $mp = monitor_revisar(); echo 'Monitoreo: ' . ($mp ? implode(', ', array_keys($mp)) : 'todo en orden') . "\n"; echo 'GPS purgado: ' . gps_purgar_auto() . " posiciones\n"; } catch (Throwable $e) { echo 'Monitoreo: ' . $e->getMessage() . "\n"; }
/* 1.9.53: geocercas: aviso a la sala por Telegram cuando un servicio entra en zona de riesgo o se detiene en una prohibida */
require_once __DIR__ . '/lib/campo.php'; try { $gz = campo_geo_avisar(); if ($gz) echo "Geocercas: $gz avisos\n"; } catch (Throwable $e) { echo 'Geocercas: ' . $e->getMessage() . "\n"; }

// 1.9.44: cuenta normal de Telegram (TelegramApiServer): si el webhook falla, cada 5 min se traen los chats y mensajes recientes
require_once __DIR__ . '/lib/mensajeria.php'; require_once __DIR__ . '/lib/tg_cuenta.php'; try { if (tgu_listo() && (int) ajuste('tgu_sinc', '0') < ahora_ms() - 290000) { $ts = tgu_sincronizar(60); echo 'Telegram (cuenta): ' . $ts['chats'] . ' chats, ' . $ts['mensajes'] . " mensajes nuevos\n"; } } catch (Throwable $e) { echo 'Telegram (cuenta): ' . $e->getMessage() . "\n"; }
// 1.9.43: si quedaron archivos del panel de licencias en la carpeta del sistema (actualización equivocada), se quitan
require_once __DIR__ . '/lib/licencia.php'; try { $lp = act_limpiar_panel(); if ($lp) echo 'Archivos del panel quitados: ' . implode(', ', $lp) . "\n"; } catch (Throwable $e) {}

// 1.9.48: copia nocturna en Google Drive (fotos y correos por guía; libera el disco del VPS si está activado)
require_once __DIR__ . '/lib/gdrive.php'; try { if (gd_cfg()['activo'] && gd_conectado() && gd_hora_ok()) { $gd = gd_copiar(45); echo 'Google Drive: ' . $gd['fotos'] . ' fotos, ' . $gd['correos'] . ' correos, ' . $gd['liberadas'] . " liberadas\n"; } } catch (Throwable $e) { echo 'Google Drive: ' . $e->getMessage() . "\n"; }
