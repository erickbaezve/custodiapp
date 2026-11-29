pluginManagement {
    repositories { google(); mavenCentral(); gradlePluginPortal() }
}
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories {
        // 1.5.28: ZXing (QR de las etiquetas) desde el espejo de Maven Central (repo.maven.apache.org a veces responde 429)
        exclusiveContent { forRepository { maven("https://repo1.maven.org/maven2/") }; filter { includeGroup("com.google.zxing") } }
        google(); mavenCentral()
    }
}
rootProject.name = "CustodiappCampo"
include(":app")
