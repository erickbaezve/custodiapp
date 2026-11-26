plugins {
    id("com.android.application") version "9.5.3" apply false
    // AGP 9 trae Kotlin integrado; esta línea solo fija la versión de Kotlin (la misma del plugin de Compose)
    id("org.jetbrains.kotlin.android") version "2.4.21" apply false
    id("org.jetbrains.kotlin.plugin.compose") version "2.4.21" apply false
}
