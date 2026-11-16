// swift-tools-version: 5.9
// 1.6.96: plugin local de Capacitor 8 (Swift Package Manager) · GPS nativo propio de Custodiapp
import PackageDescription

let package = Package(
    name: "RccGps",
    platforms: [.iOS(.v15)],
    products: [.library(name: "RccGps", targets: ["RccGpsPlugin"])],
    dependencies: [.package(url: "https://github.com/ionic-team/capacitor-swift-pm.git", from: "8.0.0")],
    targets: [
        .target(
            name: "RccGpsPlugin",
            dependencies: [
                .product(name: "Capacitor", package: "capacitor-swift-pm"),
                .product(name: "Cordova", package: "capacitor-swift-pm")
            ],
            path: "ios/Sources/RccGpsPlugin")
    ]
)
