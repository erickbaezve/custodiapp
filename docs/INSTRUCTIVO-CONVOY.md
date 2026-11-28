# Instructivo: convoy (varios camiones que salen juntos)

**Custodiapp 1.9.94 · App «Custodiapp Ruta» 1.3.0**

Un **convoy** es un grupo de servicios (un camión por servicio) que salen y viajan juntos, normalmente con el mismo custodio o equipo de custodia.

Cada camión sigue siendo un servicio aparte, con sus propios datos:
- guía,
- precintos,
- chofer,
- destinatarios,
- cumplido.

El convoy sirve para tres cosas:
- reportar una sola vez para todos los camiones;
- aprobar esos reportes de una sola vez;
- ver juntos los camiones en las pantallas.

> **Plan.** Funciona si el plan de la empresa incluye **«Reporte para todo el convoy»**. Sin esa función, cada camión se reporta por separado.

---

## 1. Armar el convoy (sala de control)

1. Cree o edite cada servicio como siempre: **Itinerario → Nuevo servicio** o **Editar servicio**.
2. En el bloque **Servicio**, llene el campo **«Convoy (opcional: camiones que salen juntos)»** con un nombre corto.
   - Ejemplo: `Convoy Valencia 24-nov`.
3. Escriba **el mismo nombre** en todos los servicios del grupo.
   - Al escribir, el campo le sugiere los convoys que ya están en curso. Elija de la lista para no equivocarse con una letra.
   - No importa si usa mayúsculas o minúsculas.
4. Asigne a cada servicio **su propio chofer** y sus precintos.
   - El custodio puede ser el mismo en todos los camiones.

**Reglas:**
- **Un chofer maneja un solo camión.** Desde la versión 1.9.94, el sistema no deja asignar un chofer que ya tiene otro servicio sin entregar. Sale el aviso: *«El chofer … ya tiene el servicio … sin entregar»*.
- **Un custodio sí puede llevar dos o más camiones.** Es lo normal en un convoy.
- **Máximo 2 precintos por camión.**
- **Para sacar un camión del convoy**, borre el nombre del campo «Convoy» en ese servicio.
- Cuando un camión se entrega, deja de contar en el convoy. Los demás siguen.

---

## 2. Lo que ve el custodio o el chofer

### Panel web (PWA)
- Los camiones del convoy aparecen **juntos en un bloque**: «🚚 Convoy Valencia 24-nov · 3 camiones · origen → destino».
- Dentro del bloque se ve cada camión con su guía, precintos y chofer.
- Arriba del bloque hay un botón grande:
  - **«Reporte de inicio para todo el convoy»**, antes de salir;
  - **«Reporte para todo el convoy»**, en ruta.

### App nativa (Android)
- La tarjeta de cada servicio muestra **«🚚 nombre del convoy»**.
- Al abrir el servicio aparece la tarjeta **Convoy** con las placas de los demás camiones.
- En **Enviar reporte** aparece el interruptor **«Reporte para todo el convoy»**, encendido de entrada.
  - Debajo dice a cuántos camiones va y sus placas.
  - Si un reporte es solo para ese camión (por ejemplo, una falla mecánica), apague el interruptor.

### Qué se puede reportar a todo el convoy
Se puede reportar una sola vez para todos los camiones:
- inicio de ruta;
- ubicación;
- paradas (llegada y salida);
- novedades;
- vía cerrada;
- reanudar la marcha.

Para las paradas, el sistema marca en cada camión la parada **con el mismo nombre**, aunque esté en otra posición de su lista.

### La entrega va camión por camión
La entrega **nunca** se registra para todo el convoy. Cada camión lleva su propia entrega con:
- quién recibe;
- documento;
- firma;
- estado de la carga;
- precintos;
- fotos.

Si alguien intenta registrar la entrega con el convoy marcado, el sistema lo impide y lo explica.

---

## 3. Lo que ve la sala de control

- En **En Ruta** y en **Itinerario**, cada servicio del grupo lleva la etiqueta **«🚚 nombre del convoy»**.
- En **Reportes en Ruta** (por aprobar), cada reporte enviado al convoy llega una vez por camión, marcado con el mismo grupo.
  - El botón **«🚚 Aprobar todo el convoy (N)»** aprueba y envía de una vez los reportes de todos los camiones.
  - También se puede revisar y aprobar cada uno por separado, por ejemplo para corregir la ubicación de un camión.
- **Por Telegram**, el aviso de reporte pendiente trae el mismo botón **«🚚 Aprobar todo el convoy (N)»**.
- Cada cliente recibe solo el reporte **de su camión**, con sus destinatarios, por correo, Telegram o WhatsApp. El cumplido también es por camión.

---

## 4. Paso a paso de un viaje en convoy

| Momento | Quién | Qué hace |
|---|---|---|
| Programación | Sala | Crea los 3 servicios con el mismo «Convoy» y un chofer distinto en cada uno. |
| Llegada al punto de salida | Custodio | «Ya estoy en el punto de salida» → reporte para todo el convoy. |
| Llegada al punto de salida | Sala | Si lo registra la sala, marca **quién está** (chofer y/o custodio). |
| Salida | Custodio | «Reporte de inicio para todo el convoy». |
| Salida | Sala | Aprueba todo el convoy de una vez. |
| En ruta | Custodio | Reportes, paradas y novedades para todo el convoy, o solo para un camión si la novedad es de uno. |
| Llegada a destino | Custodio | Registra **la entrega de cada camión**: firma, quién recibe y fotos. |
| Cierre | Sala | Descarga el cumplido de cada servicio. |

---

## 5. Preguntas frecuentes

- **¿Un camión puede ir a otro destino?** Sí. Cada servicio tiene su destino. El reporte al convoy llega a todos; la entrega se hace en el destino de cada uno.
- **¿Qué pasa si un camión se queda atrás?** Apague «Reporte para todo el convoy» y reporte ese camión solo. Si se separa del todo, la sala le borra el nombre del convoy.
- **¿Y si el convoy lleva dos custodios?** Asigne «Custodio» y «Custodio 2» en los servicios. Cualquiera de los dos puede reportar al convoy.
- **¿Se puede usar sin custodio?** Sí, pero cada chofer reporta solo su camión. El chofer ve únicamente su propio servicio, así que el botón «Reporte para todo el convoy» lo tiene quien lleva varios camiones: el custodio. La sala sí ve y aprueba el grupo junto.
