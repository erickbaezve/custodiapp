package com.custodiapp.campo.ui

import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.custodiapp.campo.R

/** 1.5.15: buscador único de la app: compacto, una sola línea, texto normal, lupa y «✕» para limpiar. */
@Composable
fun CampoBusqueda(valor: String, cambiar: (String) -> Unit, pista: String, modifier: Modifier = Modifier.fillMaxWidth()) {
    OutlinedTextField(valor, cambiar, modifier = modifier.heightIn(min = 48.dp), singleLine = true, shape = MaterialTheme.shapes.extraLarge,
        textStyle = MaterialTheme.typography.bodyMedium,
        placeholder = { Text(pista, style = MaterialTheme.typography.bodyMedium, maxLines = 1, overflow = TextOverflow.Ellipsis) },
        leadingIcon = { Icon(Icons.Rounded.Search, null) },
        trailingIcon = if (valor.isNotEmpty()) ({ IconButton({ cambiar("") }) { Icon(Icons.Rounded.Close, stringResource(R.string.quitar)) } }) else null)
}
