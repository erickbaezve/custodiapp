#!/bin/sh
# 1.9.68 (auditoría GPS-01, prueba 8.7): RccSecreto.java se compila contra las clases REALES de Android 14 (android-all de Robolectric,
# verificado por SHA-1) y la migración se ejecuta en la JVM con un «AndroidKeyStore» simulado (pruebas/jvm/PruebaSecreto.java).
# No reemplaza instalar la app en un teléfono. Si no hay Java o no se puede bajar android-all, la prueba FALLA (no se da por pasada).
# Uso: sh pruebas/v1968_android_jvm.sh <raíz del proyecto>
R="${1:-.}"; V=14-robolectric-10818077; SHA=94b1490a891e9be559aa35c87cd8a0c163f32d83
C="${XDG_CACHE_HOME:-$HOME/.cache}/custodiapp"; J="$C/android-all-$V.jar"; mkdir -p "$C"
command -v javac >/dev/null && command -v java >/dev/null || { echo "FALLA no hay Java (javac/java) para compilar contra Android"; echo "0/1"; exit 1; }
if [ "$(sha1sum "$J" 2>/dev/null | cut -c1-40)" != "$SHA" ]; then
  for B in https://maven-central.storage-download.googleapis.com/maven2 https://repo1.maven.org/maven2; do
    curl -s -f -o "$J.tmp" "$B/org/robolectric/android-all/$V/android-all-$V.jar" && [ "$(sha1sum "$J.tmp" | cut -c1-40)" = "$SHA" ] && mv "$J.tmp" "$J" && break; done
fi
[ "$(sha1sum "$J" 2>/dev/null | cut -c1-40)" = "$SHA" ] || { echo "FALLA no se pudo bajar android-all $V (SHA-1 verificado)"; echo "0/1"; exit 1; }
O=$(mktemp -d); trap 'rm -rf "$O"' EXIT
if ! javac -nowarn -encoding UTF-8 -d "$O" -cp "$J" "$R/movil/plugins/rcc-gps/android/src/main/java/com/custodiapp/gps/RccSecreto.java" "$R/pruebas/jvm/PruebaSecreto.java" > "$O/err.txt" 2>&1; then
  grep -v "Picked up" "$O/err.txt" | head -5; echo "FALLA RccSecreto.java no compila contra Android 14"; echo "0/1"; exit 1; fi
echo "OK    RccSecreto.java compila contra las clases reales de Android 14"
java -Dstdout.encoding=UTF-8 -Dfile.encoding=UTF-8 -cp "$O:$J" com.custodiapp.gps.PruebaSecreto 2>&1 | grep -v "Picked up" > "$O/s.txt"; rc=$?
grep -v '^[0-9]*/[0-9]*$' "$O/s.txt" | grep -v '^$'
ok=$(grep -c '^OK' "$O/s.txt"); n=$(grep -c '^OK\|^FALLA' "$O/s.txt"); echo; echo "$((ok+1))/$((n+1))"
