# Bot de consultas (WhatsApp y Telegram) — desde 1.6.57

Los visitantes y destinatarios consultan sus servicios escribiendo al bot, sin entrar al sistema.

## Qué responde
| Mensaje | Respuesta |
|---|---|
| `hola`, `menu`, `/start` | Saludo y opciones |
| `1` | Servicios en ruta de sus empresas (máx. 10) |
| `2` | Entregados en las últimas 24 h |
| Número de guía o placa | Estado, ruta, salida, último reporte, entrega y enlace de seguimiento (si el plan lo incluye) |

Solo responde a personas **registradas**:
- un visitante con ese celular o usuario de Telegram;
- o un destinatario, si se elige «Visitantes y destinatarios».

Solo muestra servicios de **sus** empresas. Hay un límite de 20 mensajes cada 10 minutos por persona.

## Costo
- **Telegram:** gratis.
- **WhatsApp (Cloud API de Meta):** cuando la persona escribe primero, la conversación es «de servicio» y Meta no la cobra. El bot contesta con texto libre dentro de esa ventana de 24 h, sin plantillas pagas. Se usa la misma cuenta y número que ya están en «WhatsApp API».

## Activar Telegram
1. Integraciones → Bot de Telegram: ponga el token del bot (@BotFather).
2. Integraciones → Bot de consultas: marque «Responder consultas por Telegram» y guarde.
3. **Respuesta inmediata:** con HTTPS, pulse «Activar respuesta inmediata». Esto registra el webhook `api/index.php?r=telegram` con un secreto.
   Sin webhook, el bot lee los mensajes cada 20 s mientras alguien usa el sistema y en cada ejecución de `cron.php`.
4. El visitante abre el bot y pulsa *Iniciar*. Si no lo reconoce por su usuario, pulsa «Compartir mi número».

## Activar WhatsApp
1. Integraciones → WhatsApp API configurada (ID del número y token permanente).
2. Integraciones → Bot de consultas: marque «Responder consultas por WhatsApp» y guarde. Aparecen la URL del webhook y el token de verificación.
3. developers.facebook.com → su app → WhatsApp → Configuración → Webhook:
   - pegue la URL y el token;
   - suscríbase al campo `messages`.
4. Su app → Configuración básica: copie la **clave secreta de la app**, péguela en el sistema y guarde. Sin ella el webhook rechaza todo (firma `X-Hub-Signature-256`).

## Técnico
- `servidor/lib/bot.php`:
  - `bot_persona`, `bot_responder`;
  - `bot_wa_webhook`, `bot_tg_mensaje`;
  - configuración en `ajustes.bot_cfg`.
- Rutas:
  - `api/index.php?r=wa_webhook`: GET para la verificación de Meta; POST firmado, responde 200 y luego procesa;
  - `?r=bot_config`: solo administrador.
- `wa_app_secreto` y `telegram_secreto` se guardan cifrados (`RCC_SECRETOS`).
