package com.custodiapp.campo.ui

import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.ArrowDropDown
import androidx.compose.material.icons.rounded.Phone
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
