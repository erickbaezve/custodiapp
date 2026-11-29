package com.custodiapp.campo

import com.custodiapp.campo.data.Passkey
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Test

/** 1.5.23: lo que el servidor manda y espera para la passkey, tal como lo usa Android (Credential Manager). */
class PasskeyTest {
    @Test fun pedidoDeIngreso() {
        val p = JSONObject(Passkey.pedidoIngreso(JSONObject("""{"challenge":"abc","rpId":"empresa.com","timeout":60000,"userVerification":"required","allowCredentials":[{"type":"public-key","id":"k1"}]}""")))
        assertEquals("abc", p.getString("challenge")); assertEquals("empresa.com", p.getString("rpId")); assertEquals("required", p.getString("userVerification"))
        assertEquals("k1", p.getJSONArray("allowCredentials").getJSONObject(0).getString("id"))
        assertEquals(0, JSONObject(Passkey.pedidoIngreso(JSONObject("""{"challenge":"x","rpId":"e.com"}"""))).getJSONArray("allowCredentials").length())
    }
    @Test fun respuestasParaElServidor() {
        val a = Passkey.respuestaIngreso("""{"id":"k1","rawId":"k1","type":"public-key","response":{"clientDataJSON":"cd","authenticatorData":"ad","signature":"sg","userHandle":"uh"}}""")
        assertEquals(listOf("k1", "cd", "ad", "sg"), listOf("id", "clientDataJSON", "authenticatorData", "signature").map { a.getString(it) })
        val r = Passkey.respuestaRegistro("""{"id":"k2","rawId":"k2","type":"public-key","response":{"clientDataJSON":"cd2","attestationObject":"ao"}}""")
        assertEquals(listOf("k2", "cd2", "ao"), listOf("id", "clientDataJSON", "attestationObject").map { r.getString(it) })
    }
}
