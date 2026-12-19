#!/bin/bash
# ⭐ Managio-র সই-করা APK — managio ফ্লেভার, com.ubosbd.managio (মালিক, ২০ ডিসেম্বর ২০২৬)।
#
# side-এর মতোই অফিসের লিংকের APK আর একই চাবি (abos-release.jks / key.properties); কেবল নাম, আইকন, applicationId আর
# সার্ভার (https://managio.ubosbd.com) আলাদা। ⓘ চাবি এই স্ক্রিপ্ট পড়ে না, ছাপে না — Gradle নিজে পড়ে।
# ⛔ এই স্ক্রিপ্ট কিছু আপলোড করে না।
set -euo pipefail
cd "$(dirname "$0")/.."

# ⛔ পুরো টেস্ট সবুজ না হলে বিল্ডই নয় (release.sh-এর একই নিয়ম)
flutter test

VERSION=$(grep -E '^version:' pubspec.yaml | awk '{print $2}')
flutter build apk --release --flavor managio --dart-define=ABOS_CHANNEL=managio --obfuscate --split-debug-info="symbols/$VERSION-managio"
echo "চিহ্নের ফাইল: symbols/$VERSION-managio — এই সংস্করণের Managio-ক্র্যাশ পড়তে রেখে দিন, মুছবেন না"

APK=build/app/outputs/flutter-apk/app-managio-release.apk
SDK="${ANDROID_SDK_ROOT:-/c/Android/Sdk}"
BT=$(ls -d "$SDK"/build-tools/* | sort -V | tail -1)
CERT=$("$BT"/apksigner.bat verify --print-certs "$APK")
echo "$CERT" | grep "SHA-256"
if echo "$CERT" | grep -q "CN=Android Debug"; then
  echo "⛔ debug চাবিতে সই — android/key.properties নেই। এই APK বিলি করবেন না।"; exit 1
fi
"$BT"/aapt.exe dump badging "$APK" | head -1
echo "MANAGIO_ANDROID_APK_SHA256=$(sha256sum "$APK" | cut -d' ' -f1)"
echo "MANAGIO_ANDROID_APK_SIZE_BYTES=$(stat -c %s "$APK")"
echo "MANAGIO_ANDROID_VERSION_CODE=$(grep -E '^version:' pubspec.yaml | sed 's/.*+//')"
