package com.custodiapp.campo

import com.custodiapp.campo.data.porAprobar
import com.custodiapp.campo.data.chatsSala
import com.custodiapp.campo.data.fichasPendientes
import com.custodiapp.campo.data.Vigia
import com.custodiapp.campo.data.registros
import com.custodiapp.campo.data.duplicado
import com.custodiapp.campo.data.conAcceso
import com.custodiapp.campo.data.serviciosSala
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Test

/** 1.4.0: panel de la sala en la app: reportes por aprobar (el que más espera primero) y servicios por pestaña. */
class SalaTest {
    private val d = JSONObject()
        .put("servicios/a", JSONObject("""{"numero":"A","estado":"ruta","inicioRuta":"2026-11-28T08:00:00Z"}"""))
        .put("servicios/b", JSONObject("""{"numero":"B","estado":"cargue"}"""))
        .put("servicios/c", JSONObject("""{"numero":"C","estado":"programado"}"""))
        .put("servicios/d", JSONObject("""{"numero":"D","estado":"entregado","inicioRuta":"x"}"""))
        .put("servicios/a/reportes/r1", JSONObject("""{"t":"x"}"""))
        .put("propuestas/u1/items/p1", JSONObject("""{"servicioId":"b","t":"2026-11-28T10:00:00Z","rev":"pendiente"}"""))
        .put("propuestas/u2/items/p2", JSONObject("""{"servicioId":"a","t":"2026-11-28T09:00:00Z","rev":"pendiente"}"""))
        .put("propuestas/u2/items/p3", JSONObject("""{"servicioId":"a","t":"2026-11-28T07:00:00Z","rev":"aprobado"}"""))

    @Test fun porAprobarSoloPendientesElMasViejoPrimero() {
        assertEquals(listOf("propuestas/u2/items/p2", "propuestas/u1/items/p1"), porAprobar(d).map { it.first })
    }
    @Test fun pestanasDeServicios() {
        // en ruta: iniciados o en cargue, sin entregados ni programados; ambos tienen pendientes y se ordenan por número
        assertEquals(listOf("a", "b"), serviciosSala(d, "ruta").map { it.id })
        assertEquals(listOf("c"), serviciosSala(d, "programados").map { it.id })
    }

    @Test fun chatsNoLeidosPrimero() {
        val c = JSONObject().put("chats/e1", JSONObject("""{"nombre":"Ana","ultimo":"2026-11-28T10:00:00Z","noLeidoSala":0}"""))
            .put("chats/e2", JSONObject("""{"nombre":"Beto","ultimo":"2026-11-28T08:00:00Z","noLeidoSala":2}"""))
            .put("chats/e1/msgs/m1", JSONObject("""{"de":"escolta","texto":"hola"}"""))
        assertEquals(listOf("e2", "e1"), chatsSala(c).map { it.cid })
    }
    @Test fun cambiosDeDatosPendientes() {
        val f = JSONObject().put("fichacambios/u1", JSONObject("""{"estado":"pendiente","t":"2"}""")).put("fichacambios/u2", JSONObject("""{"estado":"aprobado"}""")).put("fichacambios/u3", JSONObject("""{"estado":"pendiente","t":"1"}"""))
        assertEquals(listOf("u3", "u1"), fichasPendientes(f).map { it.first })
    }
    @Test fun avisosParaLaSala() {
        val antes = JSONObject().put("chats/e1", JSONObject("""{"nombre":"Ana"}"""))
        val despues = JSONObject(antes.toString()).put("propuestas/u1/items/p9", JSONObject("""{"rev":"pendiente","numero":"G-1","novedadTipo":"Inicio de ruta","porNombre":"Ana"}"""))
            .put("chats/e1/msgs/m2", JSONObject("""{"de":"escolta","texto":"Salimos"}""")).put("chats/e1/msgs/m3", JSONObject("""{"de":"sala","texto":"Ok"}"""))
            .put("fichacambios/u1", JSONObject("""{"estado":"pendiente","nombre":"Ana"}"""))
        val A = Vigia.avisosSala(antes, despues).map { it.tipo to it.texto }.toSet()
        assertEquals(setOf("por_aprobar" to "G-1 · Inicio de ruta · Ana", "mensaje_de" to "Ana: Salimos", "ficha" to "Ana"), A)
    }

    @Test fun registrosYDuplicados() {
        val d = JSONObject().put("escoltas/a", JSONObject("""{"nombre":"Zoe","cedula":"V-12.345.678"}""")).put("escoltas/b", JSONObject("""{"nombre":"Ana","cedula":"999999"}"""))
            .put("camiones/c", JSONObject("""{"placa":"AB123CD"}""")).put("invitaciones/h1", JSONObject("""{"rol":"escolta","escoltaId":"a"}"""))
        assertEquals(listOf("b", "a"), registros(d, "escoltas").map { it.first }) // por nombre
        assertEquals("Zoe", duplicado(d, "escoltas", "cedula", "v12345678", null))  // mismo documento con otro formato
        assertEquals(null, duplicado(d, "escoltas", "cedula", "V12345678", "a"))    // editarse a sí mismo no choca
        assertEquals("AB123CD", duplicado(d, "camiones", "placa", "ab-123-cd", null))
        assertEquals(setOf("a"), conAcceso(d))
    }
}
