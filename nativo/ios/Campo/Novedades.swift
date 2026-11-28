// Generado por herramientas/gen_textos_nativos.py (tabla NOVEDADES de app/rastreo.html): no editar a mano
import Foundation

struct Novedad: Hashable { let es: String; let en: String; let pt: String; let estado: String }
struct GrupoNovedad: Hashable { let es: String; let en: String; let pt: String; let items: [Novedad] }

let NOVEDADES: [GrupoNovedad] = [
    GrupoNovedad(es: "Ruta normal", en: "Normal route", pt: "Rota normal", items: [
        Novedad(es: "Sin novedad", en: "No incident", pt: "Sem novidade", estado: "ruta"),
        Novedad(es: "Inicio de ruta", en: "Route start", pt: "Início da rota", estado: "ruta"),
        Novedad(es: "Llegada a destino", en: "Arrival at destination", pt: "Chegada ao destino", estado: "entregado"),
        Novedad(es: "Desvío de ruta autorizado", en: "Authorized route detour", pt: "Desvio de rota autorizado", estado: "ruta"),
    ]),
    GrupoNovedad(es: "Antes de salir", en: "Before departure", pt: "Antes da saída", items: [
        Novedad(es: "Carga no lista, demora en el cargue", en: "Cargo not ready, loading delay", pt: "Carga não pronta, atraso no carregamento", estado: "cargue"),
        Novedad(es: "Servicio en espera (stand by)", en: "Service on hold (standby)", pt: "Serviço em espera (standby)", estado: "cargue"),
        Novedad(es: "Vehículo varado antes de salir", en: "Vehicle broken down before departure", pt: "Veículo quebrado antes da saída", estado: "novedad"),
        Novedad(es: "Servicio suspendido", en: "Service suspended", pt: "Serviço suspenso", estado: "novedad"),
        Novedad(es: "Servicio cancelado por el cliente", en: "Service cancelled by the client", pt: "Serviço cancelado pelo cliente", estado: "novedad"),
    ]),
    GrupoNovedad(es: "Paradas", en: "Stops", pt: "Paradas", items: [
        Novedad(es: "Parada autorizada (programada)", en: "Authorized stop (scheduled)", pt: "Parada autorizada (programada)", estado: "detenido"),
        Novedad(es: "Parada para descanso", en: "Rest stop", pt: "Parada para descanso", estado: "detenido"),
        Novedad(es: "Parada para comer", en: "Meal stop", pt: "Parada para comer", estado: "detenido"),
        Novedad(es: "Abastecimiento de combustible", en: "Fuel refill", pt: "Abastecimento de combustível", estado: "detenido"),
        Novedad(es: "Pernocta", en: "Overnight stop", pt: "Pernoite", estado: "detenido"),
        Novedad(es: "Espera de cargue / descargue", en: "Loading / unloading wait", pt: "Espera de carga / descarga", estado: "detenido"),
        Novedad(es: "Reanuda la marcha tras parada", en: "Resumes travel after a stop", pt: "Retoma a marcha após parada", estado: "ruta"),
    ]),
    GrupoNovedad(es: "Controles y vía", en: "Checkpoints and road", pt: "Controles e via", items: [
        Novedad(es: "Paso por punto de control", en: "Checkpoint passage", pt: "Passagem por ponto de controle", estado: "ruta"),
        Novedad(es: "Control de autoridades (alcabala)", en: "Authority control (checkpoint)", pt: "Controle de autoridades (barreira)", estado: "detenido"),
        Novedad(es: "Revisión de la carga por autoridades", en: "Cargo inspection by authorities", pt: "Inspeção da carga por autoridades", estado: "detenido"),
        Novedad(es: "Congestión vehicular", en: "Traffic congestion", pt: "Congestionamento", estado: "detenido"),
        Novedad(es: "Vía cerrada o derrumbe", en: "Closed road or landslide", pt: "Via fechada ou deslizamento", estado: "detenido"),
        Novedad(es: "Protesta o trancazo en la vía", en: "Protest or road blockade", pt: "Protesto ou bloqueio na via", estado: "detenido"),
        Novedad(es: "Lluvia fuerte o clima adverso", en: "Heavy rain or bad weather", pt: "Chuva forte ou clima adverso", estado: "ruta"),
        Novedad(es: "Escasez de combustible en la zona", en: "Fuel shortage in the area", pt: "Escassez de combustível na região", estado: "detenido"),
    ]),
    GrupoNovedad(es: "Vehículo", en: "Vehicle", pt: "Veículo", items: [
        Novedad(es: "Falla mecánica", en: "Mechanical failure", pt: "Falha mecânica", estado: "novedad"),
        Novedad(es: "Pinchazo o daño de llanta", en: "Flat or damaged tire", pt: "Pneu furado ou danificado", estado: "novedad"),
        Novedad(es: "Falla eléctrica o de batería", en: "Electrical or battery failure", pt: "Falha elétrica ou de bateria", estado: "novedad"),
        Novedad(es: "Sobrecalentamiento del motor", en: "Engine overheating", pt: "Superaquecimento do motor", estado: "novedad"),
        Novedad(es: "Accidente de tránsito", en: "Traffic accident", pt: "Acidente de trânsito", estado: "novedad"),
    ]),
    GrupoNovedad(es: "Seguridad", en: "Security", pt: "Segurança", items: [
        Novedad(es: "Parada no autorizada", en: "Unauthorized stop", pt: "Parada não autorizada", estado: "novedad"),
        Novedad(es: "Demora excesiva en parada", en: "Excessive stop delay", pt: "Demora excessiva na parada", estado: "novedad"),
        Novedad(es: "Precinto roto o alterado", en: "Broken or tampered seal", pt: "Lacre rompido ou violado", estado: "novedad"),
        Novedad(es: "Custodio separado del camión", en: "Escort separate from the truck", pt: "Escolta separado do caminhão", estado: "novedad"),
        Novedad(es: "Pérdida de comunicación con el chofer", en: "Loss of communication with the driver", pt: "Perda de comunicação com o motorista", estado: "novedad"),
        Novedad(es: "Falla de GPS / sin señal", en: "GPS failure / no signal", pt: "Falha de GPS / sem sinal", estado: "novedad"),
        Novedad(es: "Desvío de ruta no autorizado", en: "Unauthorized route detour", pt: "Desvio de rota não autorizado", estado: "novedad"),
        Novedad(es: "Vehículo sospechoso siguiendo", en: "Suspicious vehicle following", pt: "Veículo suspeito seguindo", estado: "novedad"),
        Novedad(es: "Intento de robo o asalto", en: "Attempted theft or robbery", pt: "Tentativa de roubo ou assalto", estado: "novedad"),
        Novedad(es: "Robo de mercancía", en: "Cargo theft", pt: "Roubo de mercadoria", estado: "novedad"),
    ]),
    GrupoNovedad(es: "Centro logístico y carga", en: "Logistics and cargo center", pt: "Centro logístico e de carga", items: [
        Novedad(es: "En el punto de salida, esperando la carga", en: "At the pickup point, waiting for the cargo", pt: "No ponto de saída, aguardando a carga", estado: "cargue"),
        Novedad(es: "Llegada a centro logístico", en: "Arrival at logistics center", pt: "Chegada ao centro logístico", estado: "detenido"),
        Novedad(es: "Pernocta en centro logístico", en: "Overnight at logistics center", pt: "Pernoite em centro logístico", estado: "detenido"),
        Novedad(es: "Recogiendo mercancía", en: "Picking up goods", pt: "Coletando mercadoria", estado: "detenido"),
        Novedad(es: "Cargando en origen", en: "Loading at origin", pt: "Carregando na origem", estado: "detenido"),
        Novedad(es: "Descargando en destino", en: "Unloading at destination", pt: "Descarregando no destino", estado: "detenido"),
        Novedad(es: "Entrega parcial de mercancía", en: "Partial delivery of goods", pt: "Entrega parcial de mercadoria", estado: "detenido"),
        Novedad(es: "Cambio de camión", en: "Truck change", pt: "Troca de caminhão", estado: "detenido"),
        Novedad(es: "Cambio de precintos", en: "Seal change", pt: "Troca de lacres", estado: "detenido"),
        Novedad(es: "Colocación de precinto en ruta", en: "Seal placement on route", pt: "Colocação de lacre em rota", estado: "detenido"),
        Novedad(es: "Trasbordo de carga", en: "Cargo transfer", pt: "Transbordo de carga", estado: "detenido"),
    ]),
    GrupoNovedad(es: "Otra", en: "Other", pt: "Outra", items: [
        Novedad(es: "Otra novedad", en: "Other incident", pt: "Outra ocorrência", estado: "novedad"),
    ]),
]
