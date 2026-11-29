package com.custodiapp.campo

import org.json.JSONObject
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** 1.5.34: opciones de seguridad que elige la empresa en la web (Configuración → Seguridad) y que la app aplica. */
class SeguridadEmpresaTest {
    private fun docs(seg: String?) = JSONObject().apply { if (seg != null) put("config/general", JSONObject().put("seguridad", JSONObject(seg))) }
    @Test fun pedirPasskeyPorOmision() {
        assertTrue(pkCampoEmpresa(docs(null))); assertTrue(pkCampoEmpresa(docs("{}"))); assertTrue(pkCampoEmpresa(docs("""{"pkCampo":true}""")))
        assertFalse(pkCampoEmpresa(docs("""{"pkCampo":false}""")))
    }
    @Test fun bloqueoSoloSiLaEmpresaLoPide() {
        assertFalse(bloqueoEmpresa(docs(null))); assertFalse(bloqueoEmpresa(docs("{}")))
        assertTrue(bloqueoEmpresa(docs("""{"bloqueoApp":true}""")))
    }
}
