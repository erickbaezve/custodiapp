package com.custodiapp.campo.ui.pantallas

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
fun RecaptchaWeb(servidor: String, clave: String, v3: Boolean, oscuro: Boolean, idioma: String, alToken: (String) -> Unit, alError: () -> Unit) {
    val k = JSONObject.quote(clave)
    val html = """<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<style>html,body{margin:0;background:transparent;display:flex;justify-content:center}</style>
<script>
function ini(){try{${if (v3) "grecaptcha.ready(function(){grecaptcha.execute($k,{action:'login'}).then(function(t){RCC.token(t)})})" else "grecaptcha.render('c',{sitekey:$k,theme:'${if (oscuro) "dark" else "light"}',callback:function(t){RCC.token(t)},'expired-callback':function(){RCC.token('')}})"}}catch(e){RCC.error()}}
</script>
<script src="https://www.google.com/recaptcha/api.js?hl=$idioma&${if (v3) "render=" + java.net.URLEncoder.encode(clave, "UTF-8") + "&onload=ini" else "render=explicit&onload=ini"}" async defer onerror="RCC.error()"></script>
</head><body><div id="c"></div></body></html>"""
    val principal = Handler(Looper.getMainLooper())
    AndroidView(modifier = Modifier.fillMaxWidth().height(if (v3) 1.dp else 90.dp), factory = { ctx ->
        WebView(ctx).apply {
            settings.javaScriptEnabled = true; settings.domStorageEnabled = true
            setBackgroundColor(0)
            webChromeClient = WebChromeClient(); webViewClient = WebViewClient()
            addJavascriptInterface(object {
                @JavascriptInterface fun token(t: String) { principal.post { alToken(t) } }
                @JavascriptInterface fun error() { principal.post { alError() } }
            }, "RCC")
            loadDataWithBaseURL(servidor.trimEnd('/') + "/", html, "text/html", "utf-8", null)
        }
    })
}
