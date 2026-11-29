plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.plugin.compose")
}

android {
    namespace = "com.custodiapp.campo"
    compileSdk { version = release(37) { minorApiLevel = 1 } }
    defaultConfig {
        // App nativa del custodio y del chofer (la app de la sala de control sigue siendo com.rastreocargacritica.app)
        applicationId = "com.custodiapp.campo"
        minSdk = 26
        targetSdk = 37
        versionCode = 53
        versionName = "1.5.34"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }
    // 1.5.29: la app se firma siempre con la misma llave (firma/custodiapp.keystore, no va al repositorio; el dueño guarda una copia).
    // Si la llave cambia, la app no se instala encima de la anterior y las passkeys de la app dejan de servir. Huella SHA-256: DC:A0:…:08:3E.
    val llave = rootProject.file("firma/custodiapp.keystore")
    signingConfigs { if (llave.exists()) create("custodiapp") { storeFile = llave; storePassword = "android"; keyAlias = "androiddebugkey"; keyPassword = "android" } }
    buildTypes {
        debug { if (llave.exists()) signingConfig = signingConfigs.getByName("custodiapp") }
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            // Firma: variables RCC_KS (archivo), RCC_KS_CLAVE, RCC_KS_ALIAS (las pone el workflow de GitHub). Sin ellas sale sin firmar.
            System.getenv("RCC_KS")?.let { ks ->
                signingConfig = signingConfigs.create("rcc") {
                    storeFile = file(ks); storePassword = System.getenv("RCC_KS_CLAVE"); keyAlias = System.getenv("RCC_KS_ALIAS") ?: "custodiapp"; keyPassword = System.getenv("RCC_KS_CLAVE")
                }
            }
        }
    }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    buildFeatures { compose = true; buildConfig = true }
    testOptions {
        unitTests.isReturnDefaultValues = true
        unitTests.isIncludeAndroidResources = true
        // capturas de pantalla con Robolectric (gráficos nativos) + Roborazzi: se guardan en app/build/capturas
        unitTests.all { it.systemProperty("robolectric.graphicsMode", "NATIVE"); it.systemProperty("roborazzi.test.record", "true"); it.systemProperty("robolectric.pixelCopyRenderMode", "hardware"); it.systemProperty("kotlinx.coroutines.debug", "off") }
    }
}

dependencies {
    val bom = platform("androidx.compose:compose-bom:2026.11.01")
    implementation(bom)
    implementation("androidx.compose.material3:material3")          // 1.5.0: Material 3 Expressive
    implementation("androidx.compose.material:material-icons-extended:1.7.8")
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.ui:ui-tooling-preview")
    implementation("androidx.activity:activity-compose:1.13.0")
    implementation("androidx.biometric:biometric:1.1.0")
    implementation("com.google.firebase:firebase-messaging:24.1.1")               // 1.5.29: avisos al instante (configuración desde el servidor)
    implementation("com.google.zxing:core:3.5.3")                                // 1.5.28: QR de las etiquetas adhesivas
    implementation("androidx.credentials:credentials:1.5.0")                     // 1.5.23: passkeys dentro de la app
    implementation("androidx.credentials:credentials-play-services-auth:1.5.0")
    implementation("androidx.work:work-runtime-ktx:2.10.0") // 1.5.17: avisos de la sala con la app cerrada
    // 1.3.2: biometric trae fragment 1.2, cuya FragmentActivity rechaza los códigos de la cámara y la galería
    // («Can only use lower 16 bits for requestCode»): con fragment 1.8 abren bien (Mis datos, reportes y entrega)
    implementation("androidx.fragment:fragment-ktx:1.8.9")
    implementation("org.osmdroid:osmdroid-android:6.1.20")         // 1.3.2: navegación dentro de la app (mapa de OpenStreetMap, como la web)           // 1.3.1: bloqueo con huella, rostro o PIN del teléfono
    implementation("androidx.navigation:navigation-compose:2.10.2")
    implementation("androidx.lifecycle:lifecycle-viewmodel-compose:2.11.1")
    implementation("androidx.lifecycle:lifecycle-runtime-compose:2.11.1")
    implementation("androidx.core:core-ktx:1.19.1")
    implementation("androidx.exifinterface:exifinterface:1.4.2")
    implementation("com.google.android.gms:play-services-location:21.4.0")
    implementation("com.google.android.gms:play-services-code-scanner:16.1.0")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.11.0")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-play-services:1.11.0")
    debugImplementation("androidx.compose.ui:ui-tooling")
    testImplementation("junit:junit:4.13.2")
    testImplementation("org.json:json:20250517")
    testImplementation("org.robolectric:robolectric:4.18.1")
    testImplementation("io.github.takahirom.roborazzi:roborazzi:1.79.0")
    testImplementation("io.github.takahirom.roborazzi:roborazzi-compose:1.79.0")
    testImplementation("io.github.takahirom.roborazzi:roborazzi-junit-rule:1.79.0")
    testImplementation(platform("androidx.compose:compose-bom:2026.11.01"))
    testImplementation("androidx.compose.ui:ui-test-junit4")
    debugImplementation("androidx.compose.ui:ui-test-manifest")
}
