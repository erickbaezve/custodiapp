package com.custodiapp.campo.ui

import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.ArrowDropDown
import androidx.compose.material.icons.rounded.Phone
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R
import com.custodiapp.campo.data.Campo
import com.custodiapp.campo.data.TEL_PAISES
import com.custodiapp.campo.data.telArmar
import com.custodiapp.campo.data.telCC
import com.custodiapp.campo.data.telNumero

/** País por defecto de los teléfonos: el de la empresa (marca.cc, como la web); si no hay, Venezuela. */
fun telPaisDefecto(): String = Campo.marca().optString("cc").filter { it.isDigit() }.ifEmpty { "58" }

/**
 * 1.5.40: campo de teléfono con el código de país delante (selector «VE +58»), como la web. Siempre entrega el número con indicativo
 * («+58 4141234567»); un número viejo sin indicativo se completa al abrir el formulario con el país de la empresa.
 */
@Composable
fun CampoTelefono(valor: String, cambiar: (String) -> Unit, etiqueta: String, modifier: androidx.compose.ui.Modifier = Modifier, error: String? = null) {
    var cc by remember { mutableStateOf(telCC(valor) ?: telPaisDefecto()) }
    var num by remember { mutableStateOf(telNumero(valor)) }
    var menu by remember { mutableStateOf(false) }
    LaunchedEffect(Unit) { if (valor.isNotBlank()) { val v = telArmar(cc, valor); if (v != valor) { num = telNumero(v); cambiar(v) } } }
    val abr = TEL_PAISES.firstOrNull { it.first == cc }?.second.orEmpty()
    OutlinedTextField(num, { n -> num = n.filter { it.isDigit() || it == ' ' }; cambiar(telArmar(cc, num)) }, label = { Text(etiqueta) }, singleLine = true, modifier = modifier,
        shape = MaterialTheme.shapes.large, isError = error != null, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
        supportingText = { Text(error ?: if (num.isNotBlank()) stringResource(R.string.tel_se_guarda, telArmar(cc, num)) else stringResource(R.string.tel_ayuda)) },
        leadingIcon = {
            TextButton({ menu = true }, modifier = Modifier.padding(start = 4.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Rounded.Phone, null, Modifier.size(18.dp)); Text(" $abr +$cc", style = MaterialTheme.typography.labelLarge)
                    Icon(Icons.Rounded.ArrowDropDown, stringResource(R.string.codigo_pais))
                }
            }
            DropdownMenu(menu, { menu = false }) {
                TEL_PAISES.forEach { (c, a) -> DropdownMenuItem(text = { Text("$a  +$c") }, onClick = { cc = c; menu = false; cambiar(telArmar(c, num)) }) }
            }
        })
}

/** 1.5.40: Telegram con «@» delante (se ve fijo y se guarda «@usuario»; un número queda tal cual). */
@Composable
fun CampoTelegram(valor: String, cambiar: (String) -> Unit, etiqueta: String, modifier: Modifier = Modifier) {
    var t by remember { mutableStateOf(valor.trim().trimStart('@')) }
    LaunchedEffect(Unit) { if (valor.isNotBlank()) { val v = com.custodiapp.campo.data.tgArmar(valor); if (v != valor) cambiar(v) } }
    OutlinedTextField(t, { n -> t = n.replace(" ", "").trimStart('@'); cambiar(com.custodiapp.campo.data.tgArmar(t)) }, label = { Text(etiqueta) }, singleLine = true, modifier = modifier,
        shape = MaterialTheme.shapes.large, prefix = { if (!t.trimStart('+').all { it.isDigit() } || t.isEmpty()) Text("@", color = MaterialTheme.colorScheme.primary) },
        leadingIcon = { Icon(Icons.AutoMirrored.Rounded.Send, null, tint = MaterialTheme.colorScheme.primary) },
        supportingText = { Text(if (t.isNotBlank()) stringResource(R.string.tel_se_guarda, com.custodiapp.campo.data.tgArmar(t)) else stringResource(R.string.tg_ayuda)) },
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Ascii, capitalization = androidx.compose.ui.text.input.KeyboardCapitalization.None, autoCorrectEnabled = false))
}

/** Nombre completo de un tipo de documento (V → Cédula venezolana…), los mismos de la web (TIPOS_DOC_L). */
@Composable
fun nombreTipoDoc(k: String): String = stringResource(when (k) { "V" -> R.string.doc_n_v; "E" -> R.string.doc_n_e; "CC" -> R.string.doc_n_cc; "CE" -> R.string.doc_n_ce
    "PA" -> R.string.doc_n_pa; "PPT" -> R.string.doc_n_ppt; "TI" -> R.string.doc_n_ti; "RIF" -> R.string.doc_n_rif; else -> R.string.doc_n_ot })

/** 1.5.40 (dueño: «en tipo de identificación no está la lista desplegable»): lista con los tipos de la web; por defecto V o CC según el país. */
@OptIn(androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
fun CampoTipoDoc(valor: String, cambiar: (String) -> Unit, modifier: Modifier = Modifier) {
    var abierto by remember { mutableStateOf(false) }
    val v = valor.ifBlank { if (Campo.marca().optString("cc") == "57") "CC" else "V" }
    LaunchedEffect(Unit) { if (valor.isBlank()) cambiar(v) }
    androidx.compose.material3.ExposedDropdownMenuBox(abierto, { abierto = it }, modifier) {
        OutlinedTextField(v, {}, readOnly = true, singleLine = true, label = { Text(stringResource(R.string.ingreso_tipo)) }, shape = MaterialTheme.shapes.large,
            trailingIcon = { androidx.compose.material3.ExposedDropdownMenuDefaults.TrailingIcon(abierto) },
            modifier = Modifier.menuAnchor(androidx.compose.material3.ExposedDropdownMenuAnchorType.PrimaryNotEditable).fillMaxWidth())
        DropdownMenu(abierto, { abierto = false }) {
            com.custodiapp.campo.data.TIPOS_DOC.forEach { k -> DropdownMenuItem(text = { Text("$k · " + nombreTipoDoc(k)) }, onClick = { cambiar(k); abierto = false }) }
        }
    }
}
