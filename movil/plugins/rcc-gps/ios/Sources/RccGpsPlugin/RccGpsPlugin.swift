import Foundation
import UIKit
import Capacitor
import CoreLocation

/// 1.6.96: GPS nativo propio para iPhone. Envía la ubicación directo al servidor con la app en segundo plano o la pantalla apagada.
/// Con «cambios significativos de ubicación», iOS vuelve a abrir la app en segundo plano después de un reinicio y el envío continúa.
/// Si el usuario cierra la app a la fuerza, iOS la reabre solo con un cambio significativo (≈500 m).
@objc(RccGpsPlugin)
public class RccGpsPlugin: CAPPlugin, CAPBridgedPlugin, CLLocationManagerDelegate {
    public let identifier = "RccGpsPlugin"
    public let jsName = "RccGps"
    public let pluginMethods: [CAPPluginMethod] = [
        CAPPluginMethod(name: "start", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "stop", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "estado", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "bateria", returnType: CAPPluginReturnPromise)
    ]
    private let lm = CLLocationManager()
    private let d = UserDefaults.standard
    private var ultimo = Date.distantPast
    private var enviando = false

    override public func load() {
        DispatchQueue.main.async {
            self.lm.delegate = self
            self.lm.desiredAccuracy = kCLLocationAccuracyBest
            self.lm.distanceFilter = 30
            self.lm.allowsBackgroundLocationUpdates = true
            self.lm.pausesLocationUpdatesAutomatically = false
            self.lm.showsBackgroundLocationIndicator = true
            if self.d.bool(forKey: "rcc_gps_activo") { self.iniciar() }
        }
    }

    @objc func start(_ call: CAPPluginCall) {
        guard let url = call.getString("url"), let imei = call.getString("imei"), let clave = call.getString("clave"), !url.isEmpty, !imei.isEmpty, !clave.isEmpty else {
            call.reject("Faltan datos del equipo"); return
        }
        d.set(url, forKey: "rcc_gps_url"); d.set(imei, forKey: "rcc_gps_imei"); d.set(clave, forKey: "rcc_gps_clave")
        d.set(max(10, call.getInt("segundos") ?? 30), forKey: "rcc_gps_seg"); d.set(true, forKey: "rcc_gps_activo"); d.set(false, forKey: "rcc_gps_clave_mala")
        DispatchQueue.main.async { self.lm.requestAlwaysAuthorization(); self.iniciar() }
        call.resolve()
    }

    @objc func stop(_ call: CAPPluginCall) {
        d.set(false, forKey: "rcc_gps_activo")
        DispatchQueue.main.async { self.lm.stopUpdatingLocation(); self.lm.stopMonitoringSignificantLocationChanges() }
        call.resolve()
    }

    @objc func estado(_ call: CAPPluginCall) {
        call.resolve(["activo": d.bool(forKey: "rcc_gps_activo"), "claveMala": d.bool(forKey: "rcc_gps_clave_mala"), "pendientes": cola().count, "ultimo": d.double(forKey: "rcc_gps_ultimo_ok")])
    }

    @objc func bateria(_ call: CAPPluginCall) { call.resolve() } // en iPhone no hay optimización de batería que desactivar

    private func iniciar() { lm.startUpdatingLocation(); lm.startMonitoringSignificantLocationChanges() }

    public func locationManagerDidChangeAuthorization(_ manager: CLLocationManager) {
        if d.bool(forKey: "rcc_gps_activo") && (manager.authorizationStatus == .authorizedAlways || manager.authorizationStatus == .authorizedWhenInUse) { iniciar() }
    }

    public func locationManager(_ manager: CLLocationManager, didUpdateLocations locations: [CLLocation]) {
        guard let l = locations.last, d.bool(forKey: "rcc_gps_activo") else { return }
        let seg = Double(max(10, d.integer(forKey: "rcc_gps_seg")))
        if Date().timeIntervalSince(ultimo) < seg { return }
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
        enviando = true
        var body = first; body["imei"] = d.string(forKey: "rcc_gps_imei") ?? ""; body["clave"] = d.string(forKey: "rcc_gps_clave") ?? ""
        var req = URLRequest(url: url, timeoutInterval: 15); req.httpMethod = "POST"; req.setValue("application/json", forHTTPHeaderField: "Content-Type")
        req.httpBody = try? JSONSerialization.data(withJSONObject: body)
        var tarea: UIBackgroundTaskIdentifier = .invalid
        tarea = UIApplication.shared.beginBackgroundTask { UIApplication.shared.endBackgroundTask(tarea) }
        URLSession.shared.dataTask(with: req) { _, resp, _ in
            let code = (resp as? HTTPURLResponse)?.statusCode ?? -1
            DispatchQueue.main.async {
                self.enviando = false
                if code == 200 || code == 400 {
                    q = self.cola(); if !q.isEmpty { q.removeFirst() }; self.guardar(q)
                    self.d.set(Date().timeIntervalSince1970 * 1000, forKey: "rcc_gps_ultimo_ok")
                    if !q.isEmpty { self.enviar() }
                } else if code == 401 { self.d.set(true, forKey: "rcc_gps_clave_mala") }
                UIApplication.shared.endBackgroundTask(tarea)
            }
        }.resume()
    }
}
