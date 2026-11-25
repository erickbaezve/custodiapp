package com.custodiapp.gps;

import android.content.SharedPreferences;
import android.security.keystore.KeyGenParameterSpec;
import java.security.*;
import java.security.cert.Certificate;
import java.security.spec.AlgorithmParameterSpec;
import java.util.*;
import javax.crypto.*;
import javax.crypto.spec.SecretKeySpec;

/** 1.9.68 (auditoría GPS-01, pruebas 8.7): ejecuta RccSecreto (compilado contra las clases reales de Android 14, android-all de
 *  Robolectric) en la JVM, con un «AndroidKeyStore» simulado en memoria. Prueba la migración desde texto plano, el cifrado, la lectura
 *  tras «reiniciar» y que, si el Keystore falla, el rastreo no se corta. NO reemplaza la prueba en un teléfono real. */
public class PruebaSecreto {
    static int ok = 0, n = 0;
    static void T(String m, boolean c) { n++; if (c) ok++; System.out.println((c ? "OK    " : "FALLA ") + m); }

    // ---- SharedPreferences en memoria (lo que Android guarda en el XML de preferencias) ----
    static class Prefs implements SharedPreferences {
        final Map<String, Object> m = new HashMap<>();
        public String getString(String k, String d) { Object v = m.get(k); return v == null ? d : (String) v; }
        public Map<String, ?> getAll() { return m; }
        public Set<String> getStringSet(String k, Set<String> d) { return d; }
        public int getInt(String k, int d) { return d; } public long getLong(String k, long d) { return d; }
        public float getFloat(String k, float d) { return d; } public boolean getBoolean(String k, boolean d) { return d; }
        public boolean contains(String k) { return m.containsKey(k); }
        public void registerOnSharedPreferenceChangeListener(OnSharedPreferenceChangeListener l) {}
        public void unregisterOnSharedPreferenceChangeListener(OnSharedPreferenceChangeListener l) {}
        public Editor edit() { final Map<String, Object> p = new HashMap<>(); final Set<String> r = new HashSet<>(); return new Editor() {
            public Editor putString(String k, String v) { p.put(k, v); r.remove(k); return this; }
            public Editor putStringSet(String k, Set<String> v) { return this; } public Editor putInt(String k, int v) { return this; }
            public Editor putLong(String k, long v) { return this; } public Editor putFloat(String k, float v) { return this; }
            public Editor putBoolean(String k, boolean v) { return this; }
            public Editor remove(String k) { r.add(k); p.remove(k); return this; } public Editor clear() { return this; }
            public boolean commit() { apply(); return true; } public void apply() { for (String k : r) m.remove(k); m.putAll(p); } }; }
    }
    // ---- «AndroidKeyStore» simulado: la llave no sale del almacén (solo se usa por referencia) ----
    static final Map<String, SecretKey> LLAVES = new HashMap<>();
    static boolean fallar = false;
    public static class KS extends KeyStoreSpi {
        public Key engineGetKey(String a, char[] p) { return LLAVES.get(a); }
        public KeyStore.Entry engineGetEntry(String a, KeyStore.ProtectionParameter p) { SecretKey k = LLAVES.get(a); return k == null ? null : new KeyStore.SecretKeyEntry(k); }
        public Certificate[] engineGetCertificateChain(String a) { return null; } public Certificate engineGetCertificate(String a) { return null; }
        public Date engineGetCreationDate(String a) { return new Date(); }
        public void engineSetKeyEntry(String a, Key k, char[] p, Certificate[] c) {} public void engineSetKeyEntry(String a, byte[] k, Certificate[] c) {}
        public void engineSetCertificateEntry(String a, Certificate c) {} public void engineDeleteEntry(String a) { LLAVES.remove(a); }
        public Enumeration<String> engineAliases() { return Collections.enumeration(LLAVES.keySet()); }
        public boolean engineContainsAlias(String a) { return LLAVES.containsKey(a); } public int engineSize() { return LLAVES.size(); }
        public boolean engineIsKeyEntry(String a) { return LLAVES.containsKey(a); } public boolean engineIsCertificateEntry(String a) { return false; }
        public String engineGetCertificateAlias(Certificate c) { return null; }
        public void engineStore(java.io.OutputStream s, char[] p) {}
        public void engineLoad(java.io.InputStream s, char[] p) throws java.io.IOException { if (fallar) throw new java.io.IOException("Keystore roto (simulado)"); }
    }
    public static class KG extends KeyGeneratorSpi {
        String alias; int bits = 256;
        protected void engineInit(SecureRandom r) {} protected void engineInit(int b, SecureRandom r) { bits = b; }
        protected void engineInit(AlgorithmParameterSpec s, SecureRandom r) { KeyGenParameterSpec k = (KeyGenParameterSpec) s; alias = k.getKeystoreAlias(); bits = k.getKeySize(); }
        protected SecretKey engineGenerateKey() { byte[] b = new byte[bits / 8]; new SecureRandom().nextBytes(b); SecretKey k = new SecretKeySpec(b, "AES"); LLAVES.put(alias, k); return k; }
    }

    public static void main(String[] a) throws Exception {
        Provider pr = new Provider("AndroidKeyStore", "1.0", "simulado para pruebas") {};
        pr.put("KeyStore.AndroidKeyStore", KS.class.getName()); pr.put("KeyGenerator.AES", KG.class.getName());
        Security.addProvider(pr);
        // 1) instalación vieja: clave en texto plano → migración
        Prefs p = new Prefs(); p.m.put("clave", "clave-del-equipo-123"); p.m.put("sms_sk", "firma-sms-456");
        RccSecreto.migrar(new android.content.ContextWrapper(null) { public SharedPreferences getSharedPreferences(String nom, int modo) { return p; } });
        T("8.7 migración: la clave vieja en texto plano desaparece", !p.m.containsKey("clave") && !p.m.containsKey("sms_sk"));
        T("8.7 migración: quedan cifradas (y el texto no se ve en lo guardado)", p.m.containsKey("clave_enc") && p.m.containsKey("sms_sk_enc") && !((String) p.m.get("clave_enc")).contains("clave-del-equipo"));
        T("8.7 después de migrar se leen igual", "clave-del-equipo-123".equals(RccSecreto.leer(p, "clave")) && "firma-sms-456".equals(RccSecreto.leer(p, "sms_sk")));
        T("la llave quedó en el Keystore (no en las preferencias)", LLAVES.containsKey("rcc_gps_secreto_v1") && p.m.keySet().stream().noneMatch(k -> k.contains("llave")));
        // 2) cada cifrado usa un IV distinto (AES-GCM)
        RccSecreto.poner(p, "clave", "otra"); String c1 = (String) p.m.get("clave_enc"); RccSecreto.poner(p, "clave", "otra"); String c2 = (String) p.m.get("clave_enc");
        T("cifrar dos veces lo mismo da textos distintos (IV aleatorio) y se lee bien", !c1.equals(c2) && "otra".equals(RccSecreto.leer(p, "clave")));
        // 3) «reinicio del teléfono»: preferencias y Keystore persisten, la app arranca de cero
        Prefs p2 = new Prefs(); p2.m.putAll(p.m);
        T("tras reiniciar la app, la clave se lee desde lo guardado (el rastreo sigue)", "otra".equals(RccSecreto.leer(p2, "clave")));
        // 4) texto cifrado alterado: no se acepta
        String b = (String) p2.m.get("clave_enc"); byte[] x = android.util.Base64.decode(b, android.util.Base64.NO_WRAP); x[x.length - 1] ^= 1;
        p2.m.put("clave_enc", android.util.Base64.encodeToString(x, android.util.Base64.NO_WRAP));
        T("un texto cifrado alterado no se acepta (GCM detecta el cambio)", "".equals(RccSecreto.leer(p2, "clave")));
        // 5) Keystore roto: no se corta el rastreo
        fallar = true; Prefs p3 = new Prefs(); p3.m.put("clave", "vieja");
        T("si el Keystore falla, la clave vieja sigue sirviendo (no se borra)", "vieja".equals(RccSecreto.leer(p3, "clave")) && p3.m.containsKey("clave"));
        RccSecreto.poner(p3, "clave", "nueva");
        T("si el Keystore falla al guardar, se guarda como antes para no cortar el rastreo", "nueva".equals(p3.m.get("clave")) && !p3.m.containsKey("clave_enc"));
        fallar = false;
        RccSecreto.poner(p3, "clave", "");
        T("borrar la clave quita la versión cifrada y la vieja", !p3.m.containsKey("clave") && !p3.m.containsKey("clave_enc"));
        System.out.println("\n" + ok + "/" + n); System.exit(ok == n ? 0 : 1);
    }
}
