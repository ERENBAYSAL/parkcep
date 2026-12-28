# Park Yönetim Mobil

Park Yönetim Sistemi'nin müşteri uygulaması (Flutter, iOS ve Android). Arka uç ve yönetim paneli aynı depodadır: [`web/`](../web). İkisi aynı REST API'yi (`/api/v1`) kullanır. Portföy projesidir.

## Özellikler

- **Hesap:** kayıt, giriş, parola sıfırlama bağlantısı isteme, e-posta doğrulama hatırlatması, parola değiştirme ve hesap silme.
- **Otopark bulma:** ada veya adrese göre arama, çalışma saatleri, tarife, iptal kuralı ve geçerli kampanyalar.
- **Rezervasyon:** tarih, süre, araç ve yerleşim planından park yeri seçimi; yer 5 dakikalığına ayrılır, varsa kampanya indirimi düşülmüş tahmini ücret gösterilir ve geri sayımla onaylanır. Vazgeçilirse yer hemen bırakılır.
- **Rezervasyonlarım:** duruma göre filtre, girişte gösterilecek QR kod, süre uzatma (çakışmada mümkün olan en uzun süre önerilir) ve iptal.
- **Araçlarım:** plaka kurallarına göre denetim, listeden marka, model ve renk seçimi.
- **Teslim yetkilileri:** rezervasyonla veya abonelikle giren aracı teslim alabilecek kişiler.
- **Abonelikler ve bildirimler.** Açık ve koyu tema.

Henüz yok: anlık (push) bildirim. Android sürümü henüz denenmedi. Gerçek ödeme alınmaz.

| Panel | Otopark | Yer seçimi | Onay | QR kod |
|---|---|---|---|---|
| ![Panel](docs/screenshots/01-panel.png) | ![Otopark](docs/screenshots/02-otopark.png) | ![Yer seçimi](docs/screenshots/03-yer-secimi.png) | ![Onay](docs/screenshots/04-onay.png) | ![QR kod](docs/screenshots/05-qr.png) |

Uygulama yalnızca müşteri hesapları içindir; personel ve yöneticiler web panelini kullanır.

## Çalıştırma

Önce `web/` klasöründe arka ucu `php artisan serve` ile başlatın, sonra bu klasörde:

```bash
flutter pub get
flutter run
```

Sunucu adresi varsayılan olarak iOS simülatöründe `http://127.0.0.1:8000`, Android emülatöründe `http://10.0.2.2:8000` adresidir. Gerçek telefonda (bilgisayarla aynı Wi-Fi'da) sunucuyu ağa açın ve bilgisayarınızın yerel ağ adresini verin:

```bash
php artisan serve --host=0.0.0.0 --port=8000                              # web/ klasöründe
flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000
```

iPhone'da ayrıca Xcode'a Apple hesabı eklenmeli, telefonda Geliştirici Modu açık olmalı ve takım kimliği `ios/Flutter/Signing.xcconfig` dosyasına (git dışında) `DEVELOPMENT_TEAM = ...` olarak yazılmalıdır. `flutter run` hata ayıklayıcıyı bağlarken takılırsa uygulama onsuz yüklenebilir:

```bash
flutter build ios --profile --dart-define=API_BASE_URL=http://192.168.1.20:8000
xcrun devicectl device install app --device <cihaz-kimliği> build/ios/iphoneos/Runner.app
```

Kabloyla bağlı Android telefonda ağ gerekmez: `adb reverse tcp:8000 tcp:8000` komutundan sonra adres olarak `http://127.0.0.1:8000` verilir.

Yayın sürümü yalnızca `https` adresiyle çalışır; adres verilmezse uygulama uyarı gösterir ve hiçbir istek göndermez:

```bash
flutter build ipa --dart-define=API_BASE_URL=https://ornek.com
```

## Testler

```bash
flutter analyze
flutter test
```

## Mimari

- `lib/core`: ağ istemcisi, hata modeli, belirteç saklama, tema ve ortak bileşenler.
- `lib/features/<özellik>`: `data` (API ve modeller) ile `presentation` (ekranlar ve ViewModel'ler).
- Belirteç cihazın güvenli deposunda tutulur; sunucu 401 döndürürse oturum kapanır.

## Lisans

Tüm hakları saklıdır. Kod yalnızca incelenmek üzere paylaşılmıştır; izinsiz kullanılamaz, kopyalanamaz ve dağıtılamaz. Ayrıntı: [LICENSE](../LICENSE).
