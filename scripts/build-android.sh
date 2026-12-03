#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
app="$root/android"
build="$app/build"
sdk="${ANDROID_HOME:?Set ANDROID_HOME to the Android SDK directory}"
tools="$sdk/build-tools/35.0.0"
platform="$sdk/platforms/android-35/android.jar"

mkdir -p "$build"
scratch="$(mktemp -d "$build/build.XXXXXXXX")"
trap 'rm -rf -- "$scratch"' EXIT
mkdir "$scratch/classes" "$scratch/generated" "$scratch/dex"

"$tools/aapt2" compile --dir "$app/src/res" -o "$scratch/resources.zip"
"$tools/aapt2" link -I "$platform" --manifest "$app/src/AndroidManifest.xml" \
  --java "$scratch/generated" -A "$app/src/assets" -o "$scratch/unsigned.apk" "$scratch/resources.zip"

mapfile -d '' sources < <(find "$app/src/org" "$scratch/generated" -name '*.java' -print0)
javac -encoding UTF-8 --release 8 -classpath "$platform" -d "$scratch/classes" "${sources[@]}"
jar cf "$scratch/classes.jar" -C "$scratch/classes" .
"$tools/d8" --lib "$platform" --min-api 26 --output "$scratch/dex" "$scratch/classes.jar"
jar uf "$scratch/unsigned.apk" -C "$scratch/dex" classes.dex
"$tools/zipalign" -p -f 4 "$scratch/unsigned.apk" "$scratch/aligned.apk"

# Local acceptance builds use a dedicated, disposable key.
keystore="$build/debug.keystore"
if [[ ! -f "$keystore" ]]; then
  keytool -genkeypair -keystore "$keystore" -storetype PKCS12 -storepass android -keypass android \
    -alias erthi-test -keyalg RSA -keysize 2048 -validity 365 -dname "CN=Erthi test build"
fi
"$tools/apksigner" sign --ks "$keystore" --ks-key-alias erthi-test --ks-pass pass:android \
  --out "$scratch/erthi-debug.apk" "$scratch/aligned.apk"
"$tools/apksigner" verify "$scratch/erthi-debug.apk"
mv "$scratch/erthi-debug.apk" "$build/erthi-debug.apk"
printf 'Built %s\n' "$build/erthi-debug.apk"
