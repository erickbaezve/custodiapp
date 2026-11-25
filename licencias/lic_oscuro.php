<?php
/* 1.9.79: copia de servidor/lib/correo_oscuro.php para el panel de licencias (se instala por separado). Mantener las dos iguales.
   1.9.78: modo oscuro de los correos. Todos los correos (reportes, cumplidos, códigos, avisos, respaldos) se arman con estilos en
   línea y fondo claro. Esta función los recorre una vez antes de enviarlos: a cada elemento con un color claro de fondo, un texto
   oscuro o un borde claro le agrega una clase (dkbN, dktN, dkdN) y crea la regla equivalente dentro de
   @media (prefers-color-scheme:dark). Así el mismo correo se ve claro en un teléfono con tema claro y oscuro (con buen contraste)
   en Apple Mail, iOS, Outlook y los clientes que respetan el tema; los que no lo respetan siguen viendo la versión clara.
   - Los fondos oscuros (barra de la marca, pie, botones de color) no se tocan.
   - El código de barras va en una caja con clase «bw» que sigue blanca en oscuro (los lectores necesitan fondo claro).
   - Los logos (clase «lg») llevan un fondo blanco para que un logo oscuro sin fondo no se pierda.
   No usa los colores de la marca de la empresa para decidir: decide por la luminosidad de cada color. */

function cos_hex($c) {
    $c = strtolower(trim($c));
    if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $c, $m)) return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
    if (preg_match('/^#[0-9a-f]{6}$/', $c)) return $c;
    if ($c === 'white') return '#ffffff';
    if ($c === 'black') return '#000000';
    return null;
}
function cos_hsl($hex) {
    $r = hexdec(substr($hex, 1, 2)) / 255; $g = hexdec(substr($hex, 3, 2)) / 255; $b = hexdec(substr($hex, 5, 2)) / 255;
    $mx = max($r, $g, $b); $mn = min($r, $g, $b); $l = ($mx + $mn) / 2; $d = $mx - $mn; $h = 0; $s = 0;
    if ($d > 0) { $s = $d / (1 - abs(2 * $l - 1));
        if ($mx === $r) $h = fmod(($g - $b) / $d, 6); elseif ($mx === $g) $h = ($b - $r) / $d + 2; else $h = ($r - $g) / $d + 4;
        $h *= 60; if ($h < 0) $h += 360; }
    return [$h, $s, $l];
}
function cos_rgb($h, $s, $l) {
    $c = (1 - abs(2 * $l - 1)) * $s; $x = $c * (1 - abs(fmod($h / 60, 2) - 1)); $m = $l - $c / 2;
    [$r, $g, $b] = $h < 60 ? [$c, $x, 0] : ($h < 120 ? [$x, $c, 0] : ($h < 180 ? [0, $c, $x] : ($h < 240 ? [0, $x, $c] : ($h < 300 ? [$x, 0, $c] : [$c, 0, $x]))));
    return sprintf('#%02x%02x%02x', round(($r + $m) * 255), round(($g + $m) * 255), round(($b + $m) * 255));
}
/* luminancia relativa (WCAG) */
function cos_lum($hex) {
    $f = function ($v) { $v = hexdec($v) / 255; return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4); };
    return 0.2126 * $f(substr($hex, 1, 2)) + 0.7152 * $f(substr($hex, 3, 2)) + 0.0722 * $f(substr($hex, 5, 2));
}
function cos_contraste($a, $b) { $x = cos_lum($a); $y = cos_lum($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); }

/* fondo claro → fondo oscuro: blanco = tarjeta (#16202b), casi blanco grisáceo = fondo de página (#0b1016), tintes de color = el mismo tono oscuro */
function cos_fondo($hex) {
    if (cos_lum($hex) < 0.55) return null;
    [$h, $s, $l] = cos_hsl($hex);
    if ($hex === '#ffffff' || $hex === '#fefefe' || $hex === '#fdfdfd') return '#16202b';
    if ($s < 0.3 || $l > 0.985) return $l >= 0.955 ? '#1f2a37' : '#0b1016';
    return cos_rgb($h, min(0.55, $s * 0.6), 0.17);
}
/* texto oscuro → texto claro con el mismo tono (los grises quedan grises claros) */
function cos_texto($hex) {
    if (cos_lum($hex) > 0.30) return null;
    [$h, $s, $l] = cos_hsl($hex);
    if ($l < 0.25 && $s < 0.45) return '#e7ecf2';
    if ($s < 0.2) return $l < 0.25 ? '#e7ecf2' : '#a9b6c4';
    return cos_rgb($h, min(0.85, max(0.55, $s)), 0.72);
}
function cos_borde($hex) {
    if (cos_lum($hex) >= 0.55) return '#2b3746';
    [$h, $s, $l] = cos_hsl($hex); return ($l < 0.3 && $s < 0.45) ? '#6b7a8b' : null; // borde oscuro neutro (casillas del código) → gris claro visible
}

function correo_modo_oscuro($html) {
    if (!is_string($html) || $html === '' || strpos($html, 'data-oscuro') !== false) return $html;
    $B = []; $T = []; $D = []; $reglas = [];
    $clase = function (&$mapa, $pre, $orig, $nuevo) { $k = $orig . '>' . $nuevo; if (!isset($mapa[$k])) $mapa[$k] = [$pre . count($mapa), $nuevo]; return $mapa[$k][0]; };
    $out = preg_replace_callback('/<([a-z][a-z0-9]*)\b([^>]*)>/i', function ($m) use (&$B, &$T, &$D, $clase) {
        $tag = $m[1]; $at = $m[2];
        $cl = []; $esImg = strtolower($tag) === 'img'; $fondoPropio = false;
        // iconos oscuros (…-k.png) sobre fondo que se vuelve oscuro: en el tema oscuro se invierten a blanco
        if ($esImg && preg_match('/\ssrc\s*=\s*"[^"]*-k\.png"/i', $at)) $cl[] = 'ibk';
        if (preg_match('/\sstyle\s*=\s*"([^"]*)"/i', $at, $st)) {
            $sty = html_entity_decode($st[1], ENT_QUOTES, 'UTF-8');
            foreach (explode(';', $sty) as $dec) {
                $p = strpos($dec, ':'); if ($p === false) continue;
                $prop = strtolower(trim(substr($dec, 0, $p))); $val = strtolower(trim(str_replace('!important', '', substr($dec, $p + 1))));
                if ($prop === 'background' || $prop === 'background-color') {
                    // un botón o una franja de color propio (fondo oscuro o medio) se queda como está, con su texto
                    if (strpos($val, 'gradient') !== false || strpos($val, 'url(') !== false) { $fondoPropio = true; continue; }
                    if (!preg_match('/#[0-9a-f]{3,6}\b|\bwhite\b/', $val, $c) || !($h = cos_hex($c[0]))) continue;
                    // una imagen (firma, logo) conserva su fondo blanco: la tinta oscura de una firma no se perdería
                    if ($esImg) continue;
                    if ($n = cos_fondo($h)) $cl[] = $clase($B, 'dkb', $h, $n); else $fondoPropio = true;
                } elseif ($prop === 'color') {
                    if ($fondoPropio) continue;
                    if (($h = cos_hex($val)) && ($n = cos_texto($h))) $cl[] = $clase($T, 'dkt', $h, $n);
                } elseif (in_array($prop, ['border', 'border-top', 'border-bottom', 'border-left', 'border-right', 'border-color'], true)) {
                    if (preg_match('/#[0-9a-f]{3,6}\b/', $val, $c) && ($h = cos_hex($c[0])) && ($n = cos_borde($h))) $cl[] = $clase($D, 'dkd', $h, $n);
                }
            }
        }
        if (preg_match('/\sbgcolor\s*=\s*"([^"]*)"/i', $at, $bg) && ($h = cos_hex($bg[1])) && ($n = cos_fondo($h))) $cl[] = $clase($B, 'dkb', $h, $n);
        if (!$cl) return $m[0];
        $cl = implode(' ', array_unique($cl));
        if (preg_match('/\sclass\s*=\s*"([^"]*)"/i', $at)) $at = preg_replace('/(\sclass\s*=\s*")([^"]*)"/i', '$1$2 ' . $cl . '"', $at, 1);
        else $at = ' class="' . $cl . '"' . $at;
        return '<' . $tag . $at . '>';
    }, $html);
    if ($out === null) return $html;
    foreach ($B as [$c, $v]) $reglas[] = '.' . $c . '{background:' . $v . '!important;background-color:' . $v . '!important}';
    foreach ($T as [$c, $v]) $reglas[] = '.' . $c . '{color:' . $v . '!important}';
    foreach ($D as [$c, $v]) $reglas[] = '.' . $c . '{border-color:' . $v . '!important}';
    // el código de barras y su número siguen en blanco y negro; el logo lleva fondo blanco
    $reglas[] = '.bw,.bw [class*=dkb]{background:#ffffff!important;background-color:#ffffff!important}.bw [class*=dkt]{color:#16202b!important}img.ibk{filter:invert(1)!important}img.lg{background:#ffffff!important;background-color:#ffffff!important;border-radius:6px}';
    $css = '<style data-oscuro="1">:root{color-scheme:light dark;supported-color-schemes:light dark}@media (prefers-color-scheme:dark){' . implode('', $reglas) . '}</style>';
    // el correo deja de pedir «solo claro»
    $out = str_replace(['content="light only"', 'color-scheme:light only;supported-color-schemes:light only'], ['content="light dark"', 'color-scheme:light dark;supported-color-schemes:light dark'], $out);
    if (stripos($out, '</head>') !== false) return preg_replace('/<\/head>/i', $css . '</head>', $out, 1);
    if (preg_match('/<meta name="supported-color-schemes"[^>]*>/', $out, $mm, PREG_OFFSET_CAPTURE)) { $p = $mm[0][1] + strlen($mm[0][0]); return substr($out, 0, $p) . $css . substr($out, $p); }
    return '<meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark">' . $css . $out;
}
