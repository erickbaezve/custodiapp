// Generado por herramientas/gen_textos_nativos.py (tabla NOVEDADES de app/rastreo.html): no editar a mano
package com.custodiapp.campo.data

/** Novedad: nombre en español (el que viaja al servidor), English, Português y el estado que deja al servicio. */
data class Novedad(val es: String, val en: String, val pt: String, val estado: String)
data class GrupoNovedad(val es: String, val en: String, val pt: String, val items: List<Novedad>)

val NOVEDADES = listOf(
    GrupoNovedad("Ruta normal", "Normal route", "Rota normal", listOf(
        Novedad("Sin novedad", "No incident", "Sem novidade", "ruta"),
        Novedad("Inicio de ruta", "Route start", "Início da rota", "ruta"),
        Novedad("Llegada a destino", "Arrival at destination", "Chegada ao destino", "entregado"),
        Novedad("Desvío de ruta autorizado", "Authorized route detour", "Desvio de rota autorizado", "ruta"),
    )),
    GrupoNovedad("Antes de salir", "Before departure", "Antes da saída", listOf(
        Novedad("Carga no lista, demora en el cargue", "Cargo not ready, loading delay", "Carga não pronta, atraso no carregamento", "cargue"),
        Novedad("Servicio en espera (stand by)", "Service on hold (standby)", "Serviço em espera (standby)", "cargue"),
        Novedad("Vehículo varado antes de salir", "Vehicle broken down before departure", "Veículo quebrado antes da saída", "novedad"),
        Novedad("Servicio suspendido", "Service suspended", "Serviço suspenso", "novedad"),
        Novedad("Servicio cancelado por el cliente", "Service cancelled by the client", "Serviço cancelado pelo cliente", "novedad"),
    )),
    GrupoNovedad("Paradas", "Stops", "Paradas", listOf(
        Novedad("Parada autorizada (programada)", "Authorized stop (scheduled)", "Parada autorizada (programada)", "detenido"),
        Novedad("Parada para descanso", "Rest stop", "Parada para descanso", "detenido"),
        Novedad("Parada para comer", "Meal stop", "Parada para comer", "detenido"),
        Novedad("Abastecimiento de combustible", "Fuel refill", "Abastecimento de combustível", "detenido"),
        Novedad("Pernocta", "Overnight stop", "Pernoite", "detenido"),
        Novedad("Espera de cargue / descargue", "Loading / unloading wait", "Espera de carga / descarga", "detenido"),
        Novedad("Reanuda la marcha tras parada", "Resumes travel after a stop", "Retoma a marcha após parada", "ruta"),
    )),
    GrupoNovedad("Controles y vía", "Checkpoints and road", "Controles e via", listOf(
        Novedad("Paso por punto de control", "Checkpoint passage", "Passagem por ponto de controle", "ruta"),
        Novedad("Control de autoridades (alcabala)", "Authority control (checkpoint)", "Controle de autoridades (barreira)", "detenido"),
        Novedad("Revisión de la carga por autoridades", "Cargo inspection by authorities", "Inspeção da carga por autoridades", "detenido"),
        Novedad("Congestión vehicular", "Traffic congestion", "Congestionamento", "detenido"),
        Novedad("Vía cerrada o derrumbe", "Closed road or landslide", "Via fechada ou deslizamento", "detenido"),
        Novedad("Protesta o trancazo en la vía", "Protest or road blockade", "Protesto ou bloqueio na via", "detenido"),
        Novedad("Lluvia fuerte o clima adverso", "Heavy rain or bad weather", "Chuva forte ou clima adverso", "ruta"),
        Novedad("Escasez de combustible en la zona", "Fuel shortage in the area", "Escassez de combustível na região", "detenido"),
    )),
    GrupoNovedad("Vehículo", "Vehicle", "Veículo", listOf(
        Novedad("Falla mecánica", "Mechanical failure", "Falha mecânica", "novedad"),
        Novedad("Pinchazo o daño de llanta", "Flat or damaged tire", "Pneu furado ou danificado", "novedad"),
        Novedad("Falla eléctrica o de batería", "Electrical or battery failure", "Falha elétrica ou de bateria", "novedad"),
        Novedad("Sobrecalentamiento del motor", "Engine overheating", "Superaquecimento do motor", "novedad"),
        Novedad("Accidente de tránsito", "Traffic accident", "Acidente de trânsito", "novedad"),
    )),
    GrupoNovedad("Seguridad", "Security", "Segurança", listOf(
        Novedad("Parada no autorizada", "Unauthorized stop", "Parada não autorizada", "novedad"),
        Novedad("Demora excesiva en parada", "Excessive stop delay", "Demora excessiva na parada", "novedad"),
        Novedad("Precinto roto o alterado", "Broken or tampered seal", "Lacre rompido ou violado", "novedad"),
        Novedad("Custodio separado del camión", "Escort separate from the truck", "Escolta separado do caminhão", "novedad"),
        Novedad("Pérdida de comunicación con el chofer", "Loss of communication with the driver", "Perda de comunicação com o motorista", "novedad"),
        Novedad("Falla de GPS / sin señal", "GPS failure / no signal", "Falha de GPS / sem sinal", "novedad"),
        Novedad("Desvío de ruta no autorizado", "Unauthorized route detour", "Desvio de rota não autorizado", "novedad"),
        Novedad("Vehículo sospechoso siguiendo", "Suspicious vehicle following", "Veículo suspeito seguindo", "novedad"),
        Novedad("Intento de robo o asalto", "Attempted theft or robbery", "Tentativa de roubo ou assalto", "novedad"),
        Novedad("Robo de mercancía", "Cargo theft", "Roubo de mercadoria", "novedad"),
    )),
    GrupoNovedad("Centro logístico y carga", "Logistics and cargo center", "Centro logístico e de carga", listOf(
        Novedad("En el punto de salida, esperando la carga", "At the pickup point, waiting for the cargo", "No ponto de saída, aguardando a carga", "cargue"),
        Novedad("Llegada a centro logístico", "Arrival at logistics center", "Chegada ao centro logístico", "detenido"),
        Novedad("Pernocta en centro logístico", "Overnight at logistics center", "Pernoite em centro logístico", "detenido"),
        Novedad("Recogiendo mercancía", "Picking up goods", "Coletando mercadoria", "detenido"),
        Novedad("Cargando en origen", "Loading at origin", "Carregando na origem", "detenido"),
        Novedad("Descargando en destino", "Unloading at destination", "Descarregando no destino", "detenido"),
        Novedad("Entrega parcial de mercancía", "Partial delivery of goods", "Entrega parcial de mercadoria", "detenido"),
        Novedad("Cambio de camión", "Truck change", "Troca de caminhão", "detenido"),
        Novedad("Cambio de precintos", "Seal change", "Troca de lacres", "detenido"),
        Novedad("Colocación de precinto en ruta", "Seal placement on route", "Colocação de lacre em rota", "detenido"),
        Novedad("Trasbordo de carga", "Cargo transfer", "Transbordo de carga", "detenido"),
    )),
    GrupoNovedad("Otra", "Other", "Outra", listOf(
        Novedad("Otra novedad", "Other incident", "Outra ocorrência", "novedad"),
    )),
)
