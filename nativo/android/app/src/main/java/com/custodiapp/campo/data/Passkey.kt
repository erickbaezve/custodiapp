package com.custodiapp.campo.data

import android.content.Context
import androidx.credentials.CreatePublicKeyCredentialRequest
import androidx.credentials.CreatePublicKeyCredentialResponse
import androidx.credentials.CredentialManager
import androidx.credentials.GetCredentialRequest
import androidx.credentials.GetPublicKeyCredentialOption
import androidx.credentials.PublicKeyCredential
import androidx.credentials.exceptions.CreateCredentialCancellationException
import androidx.credentials.exceptions.GetCredentialCancellationException
import androidx.credentials.exceptions.NoCredentialException
import org.json.JSONArray
import org.json.JSONObject

/**
 * 1.5.23: passkeys dentro de la app (Credential Manager de Android: huella, rostro o PIN del teléfono, o el gestor de contraseñas de Google).
 * El servidor 1.9.103 publica /.well-known/assetlinks.json con esta app y acepta su origen «android:apk-key-hash:…».
 */
object Passkey {
    class Cancelada : Exception()
    class SinPasskey : Exception()

    /** Opciones del servidor (challenge, rpId, allowCredentials…) → pedido JSON de WebAuthn que entiende Android. */
    fun pedidoIngreso(op: JSONObject): String = JSONObject().put("challenge", op.optString("challenge")).put("rpId", op.optString("rpId"))
        .put("timeout", op.optInt("timeout", 60000)).put("userVerification", op.optString("userVerification", "required"))
        .put("allowCredentials", op.optJSONArray("allowCredentials") ?: JSONArray()).toString()

    /** Respuesta de Android → lo que lee wa_verificar() en el servidor (id, clientDataJSON, authenticatorData, signature). */
    fun respuestaIngreso(json: String): JSONObject { val j = JSONObject(json); val r = j.getJSONObject("response")
        return JSONObject().put("id", j.optString("id")).put("clientDataJSON", r.optString("clientDataJSON")).put("authenticatorData", r.optString("authenticatorData"))
            .put("signature", r.optString("signature")).put("userHandle", r.optString("userHandle")) }

    /** Respuesta de registro → lo que lee wa_registrar() (clientDataJSON y attestationObject). */
    fun respuestaRegistro(json: String): JSONObject { val j = JSONObject(json); val r = j.getJSONObject("response")
        return JSONObject().put("id", j.optString("id")).put("clientDataJSON", r.optString("clientDataJSON")).put("attestationObject", r.optString("attestationObject")) }

    /** Firma el desafío del servidor con la passkey del teléfono. */
    suspend fun firmar(ctx: Context, opciones: JSONObject): JSONObject {
        val cm = CredentialManager.create(ctx)
        try {
            val r = cm.getCredential(ctx, GetCredentialRequest(listOf(GetPublicKeyCredentialOption(pedidoIngreso(opciones)))))
            val c = r.credential as? PublicKeyCredential ?: throw SinPasskey()
            return respuestaIngreso(c.authenticationResponseJson)
        } catch (e: GetCredentialCancellationException) { throw Cancelada() } catch (e: NoCredentialException) { throw SinPasskey() }
    }

    /** Crea una passkey nueva con las opciones del servidor (dos_pasos → passkey_opciones). */
    suspend fun crear(ctx: Context, opciones: JSONObject): JSONObject {
        val cm = CredentialManager.create(ctx)
        try {
            val r = cm.createCredential(ctx, CreatePublicKeyCredentialRequest(opciones.toString())) as CreatePublicKeyCredentialResponse
            return respuestaRegistro(r.registrationResponseJson)
        } catch (e: CreateCredentialCancellationException) { throw Cancelada() }
    }
}
