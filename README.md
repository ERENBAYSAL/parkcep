# ParkCep

[![Web testleri](https://github.com/ERENBAYSAL/parkcep/actions/workflows/web.yml/badge.svg)](https://github.com/ERENBAYSAL/parkcep/actions/workflows/web.yml) [![Mobil testleri](https://github.com/ERENBAYSAL/parkcep/actions/workflows/mobil.yml/badge.svg)](https://github.com/ERENBAYSAL/parkcep/actions/workflows/mobil.yml)

**Otopark yönetim sistemi.** Otopark işletmeleri için web paneli ve müşterileri için mobil uygulama. İşletme otoparkını, park yerlerini, tarifelerini ve personelini webden yönetir; müşteri telefondan yer seçip rezervasyon yapar ve girişte QR kodunu gösterir. Portföy projesidir.

| Klasör | İçerik | Teknolojiler |
|---|---|---|
| [`web/`](web) | Yönetim paneli, REST API ve veritabanı | PHP 8.5, Laravel 13, MySQL, Blade, Tailwind CSS 4, Alpine.js, Vite |
| [`mobil/`](mobil) | Müşteri uygulaması (iOS ve Android) | Flutter, Dart |

![Gösterge paneli](web/docs/screenshots/01-gosterge.jpg)

| Park yeri planı | Araç girişi |
|---|---|
| ![Park yeri planı](web/docs/screenshots/02-otopark-plani.jpg) | ![Araç girişi](web/docs/screenshots/03-giris-cikis.jpg) |

| Panel | Yer seçimi | Onay | QR kod |
|---|---|---|---|
| ![Panel](mobil/docs/screenshots/01-panel.png) | ![Yer seçimi](mobil/docs/screenshots/03-yer-secimi.png) | ![Onay](mobil/docs/screenshots/04-onay.png) | ![QR kod](mobil/docs/screenshots/05-qr.png) |

Görüntülerdeki kişi, plaka ve tutarlar örnek veridir.

## Neler yapıyor?

- **Çok işletmeli:** işletmeler birbirinin verisini göremez; dört rol vardır (platform yöneticisi, işletme yöneticisi, personel, müşteri).
- **Rezervasyon:** yer geçici olarak ayrılır, aynı yere aynı anda gelen istekler veritabanı kilitleriyle önlenir.
- **Giriş-çıkış:** plakadan abonelik ve rezervasyon bulunur; ücret, kampanya ve teslim kodu denetlenir.
- **Güvenlik:** yöneticilere zorunlu iki aşamalı doğrulama, değiştirilemez denetim kaydı, içerik güvenlik politikası.
- **Raporlar:** Excel, CSV ve PDF.

Kart ile gerçek ödeme alınmaz; ödeme yalnızca kayıt olarak tutulur.

## Nasıl çalışıyor?

```mermaid
flowchart LR
    M["Müşteri<br>Flutter uygulaması"] -->|REST API, belirteç| A
    P["İşletme, personel, platform<br>web paneli"] -->|aynı API, oturum| A
    A["Laravel API<br>/api/v1"] --> S["Servisler<br>iş kuralları"]
    S --> V[("MySQL")]
    Z["Zamanlanmış işler<br>hatırlatma, gelmeme, yedek"] --> S
```

## Çözülen başlıca sorunlar

| Sorun | Çözüm |
|---|---|
| İki kişi aynı yeri aynı anda ayırtmak isterse | Yer 5 dakikalığına kilitlenir; satır kilitleri ve benzersiz indeksler ikinci isteği reddeder. |
| Araç içerideyken tarife veya kampanya değişirse | Ücret koşulları girişte sabitlenir; eski tarife sürümleri değiştirilemez. |
| Kapıda yanlış ücret alınırsa | Asıl kayıt değişmez; gerekçeli düzeltme kaydı eklenir ve gelir raporuna yansır. |
| Biri başkasının plakasıyla rezervasyon yaparsa | Personel kapıda "Rezervasyon bu kişinin değil" diyerek aracı alır; işlem denetim kaydına düşer. |
| Bir işletme başka işletmenin kaydını isterse | Sorgular işletmeye göre süzülür, yanıt `404` olur; her rota rollere göre test edilir. |

## Testler

Web tarafında 500, mobilde 61 otomatik test vardır. GitHub Actions her değişiklikte testleri, kod denetimini ve web paketlerinin güvenlik taramasını çalıştırır.

## Başlangıç

1. Arka uç ve web paneli: [web/README.md](web/README.md) (Docker ile: [web/docs/DOCKER.md](web/docs/DOCKER.md))
2. Mobil uygulama: [mobil/README.md](mobil/README.md)

Belgeler: [API](web/docs/API.md) · [Veritabanı şeması](web/docs/DATABASE.md)

## Lisans

Tüm hakları saklıdır. Kod yalnızca incelenmek üzere paylaşılmıştır; izinsiz kullanılamaz, kopyalanamaz ve dağıtılamaz. Ayrıntı: [LICENSE](LICENSE).
