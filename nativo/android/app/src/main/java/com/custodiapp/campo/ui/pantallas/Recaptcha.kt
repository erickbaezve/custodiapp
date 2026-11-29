package com.custodiapp.campo.ui.pantallas

import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.setValue
import androidx.compose.runtime.getValue
import android.annotation.SuppressLint
import android.os.Handler
import android.os.Looper
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.Alignment
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.foundation.layout.wrapContentHeight
import androidx.compose.foundation.layout.requiredHeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import org.json.JSONObject

/**
 * reCAPTCHA de Google dentro de la app (antes se abría el navegador). La página se carga con la dirección del servidor como
 * origen (loadDataWithBaseURL): Google la reconoce como el dominio registrado. v2 = casilla «No soy un robot»; v3 = invisible,
 * se resuelve sola con la acción «login» (la que comprueba el servidor). El token vuelve por un puente de JavaScript.
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun RecaptchaWeb(servidor: String, clave: String, v3: Boolean, oscuro: Boolean, idioma: String, alToken: (String) -> Unit, pantalla: Boolean = false, alError: () -> Unit) {
    val k = JSONObject.quote(clave)
    val html = """<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<style>html,body{margin:0;background:transparent;display:flex;justify-content:center}body{padding-top:16px}</style>
<script>
function ini(){try{${if (v3) "grecaptcha.ready(function(){grecaptcha.execute($k,{action:'login'}).then(function(t){RCC.token(t)})})" else "grecaptcha.render('c',{sitekey:$k,theme:'${if (oscuro) "dark" else "light"}',callback:function(t){RCC.token(t)},'expired-callback':function(){RCC.token('')}})"}}catch(e){RCC.error()}}
// 1.4.1: cuando Google abre el desafío de imágenes, el cuadro crece para que se vea completo; al cerrarse vuelve a la casilla
setInterval(function(){try{var f=document.querySelector('iframe[src*="bframe"]'),v=false;if(f){var p=f;while(p&&p!==document.body){var cs=getComputedStyle(p);if(cs.visibility==='hidden'||cs.display==='none'||cs.opacity==='0'){v=false;break}v=true;p=p.parentElement}}RCC.alto(v?1:0)}catch(e){}},300);
</script>
<script src="https://www.google.com/recaptcha/api.js?hl=$idioma&${if (v3) "render=" + java.net.URLEncoder.encode(clave, "UTF-8") + "&onload=ini" else "render=explicit&onload=ini"}" async defer onerror="RCC.error()"></script>
</head><body><div id="c"></div></body></html>"""
    val principal = Handler(Looper.getMainLooper())
    var desafio by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    // 1.4.1 (captura del dueño: «el captcha no se ve»): el desafío de imágenes necesita ~600 dp; el cuadro fijo de 90 dp lo cortaba
    // 1.5.33 (captura del dueño: el desafío salía cortado arriba): Google mide el desafío con el alto de la vista web al abrirlo;
    // si la vista medía 104 dp, el desafío quedaba de ese alto aunque luego creciera. Ahora la vista web mide siempre 620 dp
    // (el desafío se arma completo) y solo se recorta lo visible: 104 dp con la casilla, 620 dp con el desafío.
    val visible by androidx.compose.animation.core.animateDpAsState(if (v3) 1.dp else if (desafio) 620.dp else 104.dp, label = "cap")
    androidx.compose.foundation.layout.Box(if (pantalla) Modifier.fillMaxSize() else Modifier.fillMaxWidth().height(visible).clipToBounds()) {
    AndroidView(modifier = if (pantalla) Modifier.fillMaxSize() else Modifier.fillMaxWidth().wrapContentHeight(Alignment.Top, unbounded = true).requiredHeight(if (v3) 1.dp else 620.dp), factory = { ctx ->
        WebView(ctx).apply {
            settings.javaScriptEnabled = true; settings.domStorageEnabled = true
            setBackgroundColor(0)
            webChromeClient = WebChromeClient(); webViewClient = WebViewClient()
            addJavascriptInterface(object {
                @JavascriptInterface fun token(t: String) { principal.post { alToken(t) } }
                @JavascriptInterface fun error() { principal.post { alError() } }
                @JavascriptInterface fun alto(d: Int) { principal.post { desafio = d == 1 } }
            }, "RCC")
            loadDataWithBaseURL(servidor.trimEnd('/') + "/", html, "text/html", "utf-8", null)
        }
    })
    }
}
