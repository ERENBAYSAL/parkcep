#!/usr/bin/env bash
# Bağımlılıkların bilinen güvenlik açıklarını tarar (PHP ve JavaScript).
# Kullanım: tools/audit.sh   (sorun bulunursa çıkış kodu 1)
set -u
status=0

echo "== Composer (PHP) =="
composer audit || status=1

echo
echo "== npm (JavaScript, yalnızca canlıya giden paketler) =="
npm audit --omit=dev || status=1

echo
if [ "$status" -eq 0 ]; then echo "Bilinen güvenlik açığı bulunmadı."; else echo "Yukarıdaki açıkları inceleyin."; fi
exit "$status"
