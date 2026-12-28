# Docker ile çalıştırma (yerel geliştirme / demo)

Docker kurulu bir bilgisayarda PHP, MySQL veya Node kurmadan projeyi tek komutla çalıştırır.

## Kutular
| Kutu | Ne yapar | Adres |
|---|---|---|
| app | Laravel uygulaması | http://localhost:8080 |
| db | MySQL 8 (veri kalıcıdır) | 127.0.0.1:3307 |
| scheduler | Zamanlanmış işler (hatırlatma, gelmedi) | — |
| mailpit | Gönderilen e-postaları yakalar | http://localhost:8025 |

## Komutlar
```bash
docker compose up --build -d          # başlat (ilk seferde indirme nedeniyle birkaç dakika sürer)
docker compose logs -f app            # uygulama günlüğünü izle (Ctrl+C: çık, kutu çalışmaya devam eder)
docker compose exec app php artisan list park   # projenin özel komutları (demo veri, yedek, ölçüm...)
docker compose exec app php artisan park:demo-accounts
docker compose exec app php artisan test --exclude-group=concurrency
docker compose down                   # durdur (veri korunur)
docker compose down -v                # durdur ve TÜM veriyi sil
```

Kodu değiştirdikten sonra `docker compose up --build -d` ile kutu yeniden kurulur.

## Notlar
- Bu düzen **yalnızca yerel geliştirme / demo** içindir; canlı ortam için değildir.
- Testler her zaman `park_yonetim_test` veritabanında çalışır (`phpunit.xml` bunu zorlar); geliştirme verisi silinmez.
- Veritabanı parolası, proje klasöründeki `.env` içindeki `DB_PASSWORD` değerinden alınır (yoksa `park_secret`).
