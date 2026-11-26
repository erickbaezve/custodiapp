# Apps nativas del custodio y del chofer — contrato con el servidor

Las apps nativas (`nativo/android`, Kotlin + Jetpack Compose + Material 3 Expressive, y `nativo/ios`, SwiftUI + Liquid Glass)
usan la **misma API** que la app web (`servidor/api/index.php`). No hay rutas nuevas: si algo cambia en la API, revise esta hoja.

Base: `https://<servidor>/api/index.php?r=<ruta>`. Cuerpo JSON (`Content-Type: application/json`) salvo `foto_subir` (multipart).

## Cabeceras

| Cabecera | Valor | Para qué |
|---|---|---|
| `Authorization` | `Bearer <token>` | sesión (tras el ingreso) |
| `X-RCC-App` | `1` | sesión larga de app móvil (hasta 180 días) |
| `X-RCC-Rota` | `1` | la app guarda el token nuevo que manda el servidor en `X-RCC-Token` (rotación AUTH-05). Guardarlo **siempre** que llegue y sea distinto (64 hex). |

Errores: HTTP ≠ 200 con `{"error": "...", "mensaje": "..."}`. `402` + `licencia` = sistema bloqueado por licencia. `401` = sesión vencida → volver al ingreso.

## Ingreso (custodio o chofer)

1. `GET r=estado` → `{recaptcha, recaptcha_v, captcha_propio, ...}`.
2. Captcha propio: `GET r=captcha_img` → `{id, img (data:image/png;base64), texto}`; el token es `propio:<id>:<lo que escribió>`.
   Con reCAPTCHA de Google activo: la app abre la página web de ingreso (WebView) para resolverlo (Google no tiene captcha nativo).
3. `POST r=login_paso {usuario: <documento>, captcha}` → `{paso, escolta: true}`.
4. `POST r=login_escolta {cedula, tipo, usuario: <documento>, paso}` → `{requiere_codigo, metodo, correo, alternos[]}` (se envía el código).
   Otro método: repetir con `metodo`.
5. `POST r=login_escolta {cedula, tipo, usuario, paso, codigo, metodo}` → `{token, usuario: {id, rol: "escolta", nombre}}`.

## Sincronización

`POST r=sync {cursor, ops: [...]}` cada ~20 s y al volver la señal. El custodio recibe siempre **su conjunto completo** (`completo: true`)
cuando algo cambió: `docs: [{p: <ruta>, d: <datos>}]`, `cursor`, `hora`. Si nada cambió, `docs` llega vacío.

Documentos que recibe: `config/*` (marca: nombre, colores, `fotoCalidad`), `catalogo/*`, `perfiles/<uid>` (nombre, `escoltaId`, `chofer`),
`invitaciones/*`, `servicios/<id>` (solo los asignados), `servicios/<id>/reportes/*`, `propuestas/<uid>/items/*`, `chats/...`.

Servicios propios: `escolta.escId`, `escolta2.escId`, `conductor.conId` o `conductor2.conId` igual a `perfil.escoltaId`
(o por cédula); los activos son los que no están `entregado`.

Operaciones (`ops`): `{id: <único>, k: "set"|"update"|"delete", path, data, t}`. Respuesta en `resultados: [{id, ok, error, retry}]`;
con `retry` la operación queda en la cola. El custodio solo puede escribir:
- `propuestas/<uid>` → `{nombre, escoltaId, t}`
- `propuestas/<uid>/items/<id>` → el reporte (ver abajo), `rev: "pendiente"`. La sala lo aprueba (o lo publica el bot).
- `chats/<uid>/msgs/<id>`

### Reporte (propuesta)

```json
{"servicioId": "...", "placa": "...", "numero": "...", "cliente": "...", "t": "2026-11-26T18:00:00.000Z",
 "ubicacion": "Peaje Norte", "coords": "10.123456,-67.123456", "estado": "ruta|cargue|detenido|novedad|entregado",
 "novedadTipo": "Sin novedad", "novedad": "detalle", "porId": "<uid>", "porNombre": "...", "rev": "pendiente",
 "fotos": ["<id32>"], "parada": {"i": 0, "a": "llego|salio", "n": "Nombre"}, "fuenteGps": "app", "vel": 54,
 "firma": "<id32>", "recibeNombre": "...", "recibeDocTipo": "V", "recibeDoc": "..."}
```

- Novedades y su estado: tabla `NOVEDADES` de `app/rastreo.html` (copiada en las apps; si el coordinador agrega novedades, llegan en `catalogo`).
- Paradas: `servicio.paradasP` (programadas) y `servicio.paradasEst` (marcas). «Registrar parada» = `Parada autorizada (programada)` + `parada.a = llego`;
  «Reanudar marcha» = `Reanuda la marcha tras parada` + `parada.a = salio`; `i = -1` = parada no programada.
- Entrega: `estado = entregado` exige `recibeNombre`, `recibeDoc` y la firma o al menos una foto.

## Fotos y firma

`POST r=foto_subir` multipart: `id` (32 hex generado en el teléfono), `carpeta` (`reportes` o `firmas`), `archivo` (JPEG 1280 px al 72 %, o PNG
para la firma), `sello` (JSON `{t, canal, sid, lat, lon}`: el servidor dibuja quién, lugar, hora y mini mapa). Respuesta `{id, ok}`.
**Subir las fotos antes** del reporte que las nombra (la cola espera a que suban).

## GPS en segundo plano

1. `POST r=gps_app {}` → `{imei, clave, url, segundos, sms_min}`.
2. Cada `segundos`: `POST <url>` con `{lat, lon, t (unix s), vel (km/h), course, alt, imei, clave}`.
   Cabeceras de respuesta: `X-RCC-Detener: 1` = ya no hay servicio en curso (apagar el GPS); `X-RCC-Cfg: seg=300;sms=30` = nueva frecuencia.
3. Sin datos (solo Android): `POST r=gps_sms_clave {}` → `{sms, eid, sk, minutos}` y SMS firmado (ver `RccGpsService.smsSinRed`).

## Pánico

`POST r=panico {servicioId, coords}` → `{ok, telegram, correo}`. Límite: 6 cada 10 min.
