package com.custodiapp.gps;

import android.content.Context;
import android.content.SharedPreferences;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import android.util.Base64;

import java.nio.charset.StandardCharsets;
import java.security.KeyStore;

import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

/**
 * 1.9.68 (auditoría GPS-01): la clave del equipo GPS y la de firma de SMS ya no quedan en texto plano en SharedPreferences.
 * Se cifran con AES-256-GCM usando una llave que vive en el Android Keystore (no se puede extraer del teléfono) y en las
 * preferencias solo queda el texto cifrado («nombre_enc» = Base64(iv[12] + cifrado)).
 * La llave no pide desbloqueo del usuario: el servicio de GPS debe seguir enviando en segundo plano y después de reiniciar.
 * Migración: si encuentra el valor viejo en texto plano, lo cifra, comprueba que se descifra igual y solo entonces borra el viejo.
 * Si el Keystore falla (teléfonos con fallas del fabricante), conserva el valor como estaba para no cortar el rastreo.
 * Nunca escribe claves ni tokens en el registro (Log).
 */
final class RccSecreto {
    private static final String ALIAS = "rcc_gps_secreto_v1";
    private static final String KS = "AndroidKeyStore";
    private RccSecreto() {}

    private static SecretKey llave() throws Exception {
        KeyStore ks = KeyStore.getInstance(KS); ks.load(null);
        KeyStore.Entry e = ks.getEntry(ALIAS, null);
        if (e instanceof KeyStore.SecretKeyEntry) return ((KeyStore.SecretKeyEntry) e).getSecretKey();
        KeyGenerator g = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KS);
        g.init(new KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT | KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256).setRandomizedEncryptionRequired(true).build());
        return g.generateKey();
    }
    static String cifrar(String claro) throws Exception {
        Cipher c = Cipher.getInstance("AES/GCM/NoPadding"); c.init(Cipher.ENCRYPT_MODE, llave());
        byte[] iv = c.getIV(), ct = c.doFinal(claro.getBytes(StandardCharsets.UTF_8));
        byte[] o = new byte[iv.length + ct.length]; System.arraycopy(iv, 0, o, 0, iv.length); System.arraycopy(ct, 0, o, iv.length, ct.length);
        return Base64.encodeToString(o, Base64.NO_WRAP);
    }
    static String descifrar(String b64) throws Exception {
        byte[] b = Base64.decode(b64, Base64.NO_WRAP); if (b.length < 13) throw new IllegalArgumentException("corto");
        Cipher c = Cipher.getInstance("AES/GCM/NoPadding"); c.init(Cipher.DECRYPT_MODE, llave(), new GCMParameterSpec(128, b, 0, 12));
        return new String(c.doFinal(b, 12, b.length - 12), StandardCharsets.UTF_8);
    }
    /** Guarda el secreto cifrado y borra cualquier copia en texto plano. Si el Keystore falla, lo deja en texto plano (como antes). */
    static void poner(SharedPreferences p, String nombre, String valor) {
        SharedPreferences.Editor ed = p.edit();
        if (valor == null || valor.isEmpty()) { ed.remove(nombre).remove(nombre + "_enc").apply(); return; }
        try { ed.putString(nombre + "_enc", cifrar(valor)).remove(nombre).apply(); }
        catch (Exception e) { ed.putString(nombre, valor).remove(nombre + "_enc").apply(); }
    }
    /** Lee el secreto. Si solo existe la copia vieja en texto plano, la migra (cifra, verifica y borra la vieja). */
    static String leer(SharedPreferences p, String nombre) {
        String enc = p.getString(nombre + "_enc", "");
        if (!enc.isEmpty()) { try { return descifrar(enc); } catch (Exception e) { /* llave perdida (p. ej. restauración en otro teléfono): se usa la vieja si queda */ } }
        String viejo = p.getString(nombre, "");
        if (viejo.isEmpty()) return "";
        try { String c = cifrar(viejo); if (viejo.equals(descifrar(c))) p.edit().putString(nombre + "_enc", c).remove(nombre).apply(); }
        catch (Exception e) { /* sin Keystore: se sigue con el valor viejo para no cortar el rastreo */ }
        return viejo;
    }
    /** Migración al abrir la app o al arrancar el teléfono: cifra las claves viejas que existan. */
    static void migrar(Context c) {
        SharedPreferences p = c.getSharedPreferences("rcc_gps", Context.MODE_PRIVATE);
        for (String n : new String[] { "clave", "sms_sk" }) if (!p.getString(n, "").isEmpty()) leer(p, n);
    }
}
