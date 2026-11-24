import Foundation
import UIKit
import Capacitor
import CoreLocation
import Security

/// 1.9.68 (auditoría GPS-01): la clave del equipo GPS va en el Keychain (antes en UserDefaults, en texto plano).
/// Accesible «después del primer desbloqueo y solo en este dispositivo»: el rastreo sigue en segundo plano y tras reiniciar
/// (una vez desbloqueado el iPhone), y la clave no viaja en copias de iCloud ni a otro teléfono. Nunca se escribe en el registro.
enum RccKeychain {
    private static let servicio = "com.custodiapp.gps"
    private static func base(_ cuenta: String) -> [String: Any] {
        return [kSecClass as String: kSecClassGenericPassword, kSecAttrService as String: servicio, kSecAttrAccount as String: cuenta]
    }
    @discardableResult static func poner(_ cuenta: String, _ valor: String) -> Bool {
        let q = base(cuenta); SecItemDelete(q as CFDictionary)
        if valor.isEmpty { return true }
        var a = q; a[kSecValueData as String] = Data(valor.utf8); a[kSecAttrAccessible as String] = kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly
        return SecItemAdd(a as CFDictionary, nil) == errSecSuccess
    }
    static func leer(_ cuenta: String) -> String? {
        var q = base(cuenta); q[kSecReturnData as String] = true; q[kSecMatchLimit as String] = kSecMatchLimitOne
        var r: AnyObject?; guard SecItemCopyMatching(q as CFDictionary, &r) == errSecSuccess, let dt = r as? Data else { return nil }
        return String(data: dt, encoding: .utf8)
    }
}

/// 1.6.96: GPS nativo propio para iPhone. Envía la ubicación directo al servidor con la app en segundo plano o la pantalla apagada.
/// Con «cambios significativos de ubicación», iOS vuelve a abrir la app en segundo plano después de un reinicio y el envío continúa.
/// Si el usuario cierra la app a la fuerza, iOS la reabre solo con un cambio significativo (≈500 m).
/// 1.9.10: sin filtro de distancia (antes 30 m: con el vehículo detenido no llegaba ninguna posición y no se enviaba nada).
/// Cada cuánto se envía lo define el panel (cabecera «X-RCC-Cfg: seg=300;sms=30»). iPhone no permite enviar SMS solos.
@objc(RccGpsPlugin)
public class RccGpsPlugin: CAPPlugin, CAPBridgedPlugin, CLLocationManagerDelegate {
    public let identifier = "RccGpsPlugin"
    public let jsName = "RccGps"
    public let pluginMethods: [CAPPluginMethod] = [
        CAPPluginMethod(name: "start", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "stop", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "estado", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "bateria", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "estadoPermisos", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "ajustesApp", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "pedirSiempre", returnType: CAPPluginReturnPromise)
    ]
    private let lm = CLLocationManager()
    private let d = UserDefaults.standard
    private var ultimo = Date.distantPast
    private var enviando = false
    private var intento = Date.distantPast
    private var seg: Double { Double(min(3600, max(30, d.integer(forKey: "rcc_gps_seg") == 0 ? 300 : d.integer(forKey: "rcc_gps_seg")))) }

    override public func load() {
        DispatchQueue.main.async {
            self.lm.delegate = self
            self.lm.desiredAccuracy = kCLLocationAccuracyBest
            self.lm.distanceFilter = kCLDistanceFilterNone
            self.lm.allowsBackgroundLocationUpdates = true
            self.lm.pausesLocationUpdatesAutomatically = false
            self.lm.showsBackgroundLocationIndicator = true
            self.migrarClave()
            if self.d.bool(forKey: "rcc_gps_activo") { self.iniciar() }
        }
    }

    @objc func start(_ call: CAPPluginCall) {
        guard let url = call.getString("url"), let imei = call.getString("imei"), let clave = call.getString("clave"), !url.isEmpty, !imei.isEmpty, !clave.isEmpty else {
            call.reject("Faltan datos del equipo"); return
        }
        d.set(url, forKey: "rcc_gps_url"); d.set(imei, forKey: "rcc_gps_imei")
        if RccKeychain.poner("clave", clave) { d.removeObject(forKey: "rcc_gps_clave") } else { d.set(clave, forKey: "rcc_gps_clave") } // sin Keychain no se corta el rastreo
        d.set(min(3600, max(30, call.getInt("segundos") ?? 300)), forKey: "rcc_gps_seg"); d.set(true, forKey: "rcc_gps_activo"); d.set(false, forKey: "rcc_gps_clave_mala")
        DispatchQueue.main.async { self.lm.requestAlwaysAuthorization(); self.iniciar() }
        call.resolve()
    }

    /// 1.9.68: migración de instalaciones viejas: copia la clave de UserDefaults al Keychain, comprueba que se lee igual y borra la vieja.
    private func migrarClave() {
        guard let vieja = d.string(forKey: "rcc_gps_clave"), !vieja.isEmpty else { return }
        if RccKeychain.poner("clave", vieja), RccKeychain.leer("clave") == vieja { d.removeObject(forKey: "rcc_gps_clave") }
    }
    private func claveEquipo() -> String {
        if let k = RccKeychain.leer("clave"), !k.isEmpty { return k }
        return d.string(forKey: "rcc_gps_clave") ?? ""
    }

    @objc func stop(_ call: CAPPluginCall) {
        d.set(false, forKey: "rcc_gps_activo")
        DispatchQueue.main.async { self.lm.stopUpdatingLocation(); self.lm.stopMonitoringSignificantLocationChanges() }
        call.resolve()
    }

    @objc func estado(_ call: CAPPluginCall) {
        call.resolve(["activo": d.bool(forKey: "rcc_gps_activo"), "claveMala": d.bool(forKey: "rcc_gps_clave_mala"), "pendientes": cola().count, "ultimo": d.double(forKey: "rcc_gps_ultimo_ok"), "segundos": Int(seg)])
    }

    /// 1.9.10: con «Mientras se usa» iOS detiene el GPS al pasar a segundo plano: la app debe pedir «Siempre».
    @objc func estadoPermisos(_ call: CAPPluginCall) {
        let st = lm.authorizationStatus
        let precisa: Bool = { if #available(iOS 14.0, *) { return lm.accuracyAuthorization == .fullAccuracy } else { return true } }()
        call.resolve(["ubicacion": st == .authorizedAlways || st == .authorizedWhenInUse, "siempre": st == .authorizedAlways, "precisa": precisa,
                      "notificaciones": true, "sms": true, "bateria": !ProcessInfo.processInfo.isLowPowerModeEnabled, "ios": true,
                      "segundoPlano": UIApplication.shared.backgroundRefreshStatus == .available])
    }

    /// 1.9.14: pide la ubicación «Siempre». iOS muestra la pregunta una sola vez; si ya se respondió, la app abre Ajustes.
    @objc func pedirSiempre(_ call: CAPPluginCall) {
        DispatchQueue.main.async {
            let st = self.lm.authorizationStatus
            if st == .notDetermined || st == .authorizedWhenInUse { self.lm.requestAlwaysAuthorization(); call.resolve(["abrioAjustes": false]) }
            else if st == .authorizedAlways { call.resolve(["abrioAjustes": false]) }
            else { if let u = URL(string: UIApplication.openSettingsURLString) { UIApplication.shared.open(u) }; call.resolve(["abrioAjustes": true]) }
        }
    }

    @objc func ajustesApp(_ call: CAPPluginCall) {
        DispatchQueue.main.async { if let u = URL(string: UIApplication.openSettingsURLString) { UIApplication.shared.open(u) } }
        call.resolve()
    }

    @objc func bateria(_ call: CAPPluginCall) { call.resolve() } // en iPhone no hay optimización de batería que desactivar

    private func iniciar() { lm.startUpdatingLocation(); lm.startMonitoringSignificantLocationChanges() }

    public func locationManagerDidChangeAuthorization(_ manager: CLLocationManager) {
        if d.bool(forKey: "rcc_gps_activo") && (manager.authorizationStatus == .authorizedAlways || manager.authorizationStatus == .authorizedWhenInUse) { iniciar() }
    }

    public func locationManager(_ manager: CLLocationManager, didUpdateLocations locations: [CLLocation]) {
        guard let l = locations.last, d.bool(forKey: "rcc_gps_activo") else { return }
        if !cola().isEmpty && !enviando && Date().timeIntervalSince(intento) > 60 { enviar() } // reintento de lo pendiente (sin señal)
        if Date().timeIntervalSince(ultimo) < seg * 0.95 { return }
        ultimo = Date()
        var p: [String: Any] = ["lat": (l.coordinate.latitude * 1e6).rounded() / 1e6, "lon": (l.coordinate.longitude * 1e6).rounded() / 1e6, "t": Int(l.timestamp.timeIntervalSince1970)]
        if l.speed >= 0 { p["vel"] = (l.speed * 36).rounded() / 10 }
        if l.course >= 0 { p["course"] = Int(l.course) }
        p["alt"] = Int(l.altitude)
        var q = cola(); q.append(p); guardar(q)
        enviar()
    }

    private func cola() -> [[String: Any]] { return (d.array(forKey: "rcc_gps_cola") as? [[String: Any]]) ?? [] }
    private func guardar(_ q: [[String: Any]]) { d.set(Array(q.suffix(500)), forKey: "rcc_gps_cola") }

    private func enviar() {
        if enviando { return }
        var q = cola()
        guard let first = q.first, let s = d.string(forKey: "rcc_gps_url"), let url = URL(string: s) else { return }
        enviando = true; intento = Date()
        var body = first; body["imei"] = d.string(forKey: "rcc_gps_imei") ?? ""; body["clave"] = claveEquipo()
        var req = URLRequest(url: url, timeoutInterval: 15); req.httpMethod = "POST"; req.setValue("application/json", forHTTPHeaderField: "Content-Type")
        req.httpBody = try? JSONSerialization.data(withJSONObject: body)
        var tarea: UIBackgroundTaskIdentifier = .invalid
        tarea = UIApplication.shared.beginBackgroundTask { UIApplication.shared.endBackgroundTask(tarea) }
        URLSession.shared.dataTask(with: req) { _, resp, _ in
            let code = (resp as? HTTPURLResponse)?.statusCode ?? -1
            let h = resp as? HTTPURLResponse
            let cfg = h?.value(forHTTPHeaderField: "X-RCC-Cfg"), parar = h?.value(forHTTPHeaderField: "X-RCC-Detener") == "1"
            DispatchQueue.main.async {
                self.enviando = false
                if let c = cfg { self.aplicarCfg(c) }
                if code == 200 && parar { self.detener(); UIApplication.shared.endBackgroundTask(tarea); return }
                if code == 200 || code == 400 {
                    q = self.cola(); if !q.isEmpty { q.removeFirst() }; self.guardar(q)
                    self.d.set(Date().timeIntervalSince1970 * 1000, forKey: "rcc_gps_ultimo_ok")
                    if !q.isEmpty { self.enviar() }
                } else if code == 401 { self.d.set(true, forKey: "rcc_gps_clave_mala") }
                UIApplication.shared.endBackgroundTask(tarea)
            }
        }.resume()
    }

    /// 1.9.10: «seg=300;sms=30» del panel (el SMS no aplica en iPhone).
    private func aplicarCfg(_ v: String) {
        for par in v.split(separator: ";") {
            let kv = par.split(separator: "=").map { $0.trimmingCharacters(in: .whitespaces) }
            if kv.count == 2, kv[0] == "seg", let n = Int(kv[1]) { d.set(min(3600, max(30, n)), forKey: "rcc_gps_seg") }
        }
    }

    /// 1.9.10: el servidor avisa que ya no hay servicio en curso: se apaga el GPS y se vacía la cola (igual que en Android).
    private func detener() {
        d.set(false, forKey: "rcc_gps_activo"); guardar([])
        lm.stopUpdatingLocation(); lm.stopMonitoringSignificantLocationChanges()
    }
}
