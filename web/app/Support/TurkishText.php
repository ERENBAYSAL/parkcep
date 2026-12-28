<?php

namespace App\Support;

/**
 * ASCII yazilmis Turkce sozcukleri dogru hallerine cevirir ("gecici" -> "geçici").
 *
 * Sozluk tabanlidir: yalnizca listedeki sozcuklere dokunur, zaten dogru yazilmis metni ve kod benzeri parcalari
 * (qr_code, :attribute) oldugu gibi birakir. API yanitlarindaki mesajlar TranslateApiMessages ara katmaniyla buradan gecer.
 * Yeni bir mesaj ASCII kalirsa, sozcugunu asagidaki listeye eklemek yeterlidir.
 */
final class TurkishText
{
    private const WORDS = [
        // a
        'abonelige' => 'aboneliğe', 'aboneligi' => 'aboneliği', 'aboneliginde' => 'aboneliğinde', 'acik' => 'açık',
        'acilis' => 'açılış', 'adi' => 'adı', 'alinamaz' => 'alınamaz', 'alinmis' => 'alınmış', 'arac' => 'araç',
        'araci' => 'aracı', 'aracin' => 'aracın', 'araclari' => 'araçları', 'aralik' => 'aralık', 'aralikta' => 'aralıkta',
        'arasinda' => 'arasında', 'artik' => 'artık', 'asamali' => 'aşamalı', 'atanmis' => 'atanmış', 'aylik' => 'aylık',
        'ayni' => 'aynı', 'ayrilan' => 'ayrılan', 'ayrilmis' => 'ayrılmış', 'ayrinti' => 'ayrıntı', 'ayrintisi' => 'ayrıntısı',
        // b
        'baglanti' => 'bağlantı', 'baglantisi' => 'bağlantısı', 'baglantiyi' => 'bağlantıyı', 'baska' => 'başka',
        'baskasinin' => 'başkasının', 'baslamis' => 'başlamış', 'baslangic' => 'başlangıç', 'baslangictan' => 'başlangıçtan',
        'baslayacak' => 'başlayacak', 'basarili' => 'başarılı', 'basvurusu' => 'başvurusu', 'onaylanmadi' => 'onaylanmadı', 'basarisiz' => 'başarısız', 'bitis' => 'bitiş',
        'bitmemis' => 'bitmemiş', 'bitmis' => 'bitmiş', 'birakin' => 'bırakın', 'bos' => 'boş', 'bolum' => 'bölüm',
        'bulunamadi' => 'bulunamadı', 'bulunamiyor' => 'bulunamıyor', 'buyuk' => 'büyük', 'butun' => 'bütün',
        // c
        'cakisiyor' => 'çakışıyor', 'cakisti' => 'çakıştı', 'cakisma' => 'çakışma', 'cakismasi' => 'çakışması',
        'calisma' => 'çalışma', 'calisan' => 'çalışan', 'calisir' => 'çalışır', 'cikis' => 'çıkış', 'cikti' => 'çıktı',
        'ciktisi' => 'çıktısı', 'cok' => 'çok',
        // d
        'degil' => 'değil', 'degisiklik' => 'değişiklik', 'degistirilemez' => 'değiştirilemez', 'degistirildi' => 'değiştirildi',
        'degistirilemedi' => 'değiştirilemedi', 'dis' => 'dış', 'disi' => 'dışı', 'disinda' => 'dışında', 'dogrulama' => 'doğrulama',
        'dogrulamaniz' => 'doğrulamanız', 'dogrulandi' => 'doğrulandı', 'dogrulanmis' => 'doğrulanmış',
        'dogrulanamadi' => 'doğrulanamadı', 'dogru' => 'doğru', 'dogum' => 'doğum', 'dolmus' => 'dolmuş', 'donem' => 'dönem',
        'donemde' => 'dönemde', 'donuk' => 'dönük', 'duzeltme' => 'düzeltme', 'duzeltmesi' => 'düzeltmesi',
        'duzenleme' => 'düzenleme', 'duzenlenemez' => 'düzenlenemez', 'duzey' => 'düzey', 'dusuk' => 'düşük',
        // e
        'edilmis' => 'edilmiş', 'erisim' => 'erişim', 'erisilemez' => 'erişilemez', 'ermis' => 'ermiş',
        // f
        'fiyati' => 'fiyatı',
        // g
        'gecerli' => 'geçerli', 'gecersiz' => 'geçersiz', 'gecerlilik' => 'geçerlilik', 'gecici' => 'geçici',
        'gecmise' => 'geçmişe', 'gecmisi' => 'geçmişi', 'gecmis' => 'geçmiş', 'gecmiste' => 'geçmişte', 'gecti' => 'geçti',
        'gerekce' => 'gerekçe', 'giris' => 'giriş', 'gonderildi' => 'gönderildi', 'gonderilemez' => 'gönderilemez',
        'gonder' => 'gönder', 'gonderim' => 'gönderim', 'gorme' => 'görme', 'gorunum' => 'görünüm', 'goruntule' => 'görüntüle',
        'gun' => 'gün', 'guncel' => 'güncel', 'guncellendi' => 'güncellendi', 'guncellenemez' => 'güncellenemez',
        'gunu' => 'günü', 'gunluk' => 'günlük', 'guvenlik' => 'güvenlik', 'guvenli' => 'güvenli',
        // h
        'haftalik' => 'haftalık', 'haftanin' => 'haftanın', 'hatali' => 'hatalı', 'hatirlatma' => 'hatırlatma',
        'hesaplayin' => 'hesaplayın',
        // i
        'iade' => 'iade', 'icerik' => 'içerik', 'iceride' => 'içeride', 'icinde' => 'içinde', 'icin' => 'için',
        'ikinci' => 'ikinci', 'iki' => 'iki', 'ilgili' => 'ilgili', 'ile' => 'ile', 'ilk' => 'ilk', 'iptal' => 'iptal',
        'islem' => 'işlem', 'islemde' => 'işlemde', 'islemi' => 'işlemi', 'islemin' => 'işlemin', 'islemler' => 'işlemler',
        'islemleri' => 'işlemleri', 'islemlerini' => 'işlemlerini', 'isletme' => 'işletme', 'isletmeler' => 'işletmeler',
        'isletmenin' => 'işletmenin', 'izin' => 'izin',
        // k
        'kaldirildi' => 'kaldırıldı', 'kaldirilamaz' => 'kaldırılamaz', 'kapali' => 'kapalı', 'kapanis' => 'kapanış',
        'karsilamiyor' => 'karşılamıyor', 'kaydi' => 'kaydı', 'kaydini' => 'kaydını', 'kayit' => 'kayıt',
        'kayitlari' => 'kayıtları', 'kayitlarini' => 'kayıtlarını', 'kayitli' => 'kayıtlı', 'kayitliysa' => 'kayıtlıysa', 'kismi' => 'kısmı',
        'kisi' => 'kişi', 'kisa' => 'kısa', 'kisitli' => 'kısıtlı', 'konumlarin' => 'konumların', 'kontrol' => 'kontrol',
        'kontrolu' => 'kontrolü', 'kucuk' => 'küçük', 'kullanici' => 'kullanıcı', 'kullanicilar' => 'kullanıcılar',
        'kullanicinin' => 'kullanıcının', 'kullanilabilir' => 'kullanılabilir', 'kullaniliyor' => 'kullanılıyor',
        'kullanilmis' => 'kullanılmış', 'kullanilamaz' => 'kullanılamaz', 'kullanim' => 'kullanım',
        'kullanimlik' => 'kullanımlık', 'kullanin' => 'kullanın',
        // l-m
        'lutfen' => 'lütfen', 'mudahale' => 'müdahale', 'musait' => 'müsait', 'musteri' => 'müşteri',
        'musterinin' => 'müşterinin', 'musteriyi' => 'müşteriyi', 'musteriler' => 'müşteriler',
        'musterilerin' => 'müşterilerin',
        // o
        'odeme' => 'ödeme', 'odemenin' => 'ödemenin', 'odemeyi' => 'ödemeyi', 'odemeler' => 'ödemeler',
        'odendi' => 'ödendi', 'odenen' => 'ödenen', 'odenmis' => 'ödenmiş', 'oldugu' => 'olduğu', 'olmali' => 'olmalı',
        'olmalidir' => 'olmalıdır', 'olmamali' => 'olmamalı', 'olmasi' => 'olması', 'olusturma' => 'oluşturma',
        'olusturuldu' => 'oluşturuldu', 'olusturulamaz' => 'oluşturulamaz', 'olusturulursa' => 'oluşturulursa',
        'olusturun' => 'oluşturun', 'onayli' => 'onaylı', 'once' => 'önce', 'onceki' => 'önceki', 'ornek' => 'örnek',
        'ozel' => 'özel', 'ozet' => 'özet', 'otoparki' => 'otoparkı', 'otoparkin' => 'otoparkın',
        // p-r
        'parolaniz' => 'parolanız', 'parolanizla' => 'parolanızla', 'plakali' => 'plakalı', 'plakanin' => 'plakanın',
        'plakasi' => 'plakası', 'postasi' => 'postası', 'rezervasyonlari' => 'rezervasyonları',
        // s
        'satilamaz' => 'satılamaz', 'satis' => 'satış', 'satisi' => 'satışı', 'satirda' => 'satırda',
        'secenegi' => 'seçeneği', 'secenek' => 'seçenek', 'secenekler' => 'seçenekler', 'seceneklerden' => 'seçeneklerden',
        'secilen' => 'seçilen', 'secilmelidir' => 'seçilmelidir', 'secimi' => 'seçimi', 'secin' => 'seçin',
        'sifir' => 'sıfır', 'sifirlama' => 'sıfırlama', 'sifre' => 'şifre', 'simdi' => 'şimdi', 'sinir' => 'sınır',
        'siniri' => 'sınırı', 'sinirlama' => 'sınırlama', 'sira' => 'sıra', 'sirasi' => 'sırası', 'sonrasi' => 'sonrası',
        'sonrasina' => 'sonrasına', 'su' => 'şu', 'sure' => 'süre', 'sureci' => 'süreci', 'surecini' => 'sürecini',
        'sureden' => 'süreden', 'suresi' => 'süresi', 'sureli' => 'süreli', 'sureyi' => 'süreyi', 'surum' => 'sürüm',
        // t
        'tamamlanmis' => 'tamamlanmış', 'tamamlanmadi' => 'tamamlanmadı', 'tanimlanmali' => 'tanımlanmalı',
        'tanimli' => 'tanımlı', 'tanimlanamaz' => 'tanımlanamaz', 'tanimlanmamis' => 'tanımlanmamış',
        'turkiye' => 'türkiye', 'tum' => 'tüm',
        // u
        'ucret' => 'ücret', 'ucreti' => 'ücreti', 'ucretsiz' => 'ücretsiz', 'uzatilabilir' => 'uzatılabilir',
        'uzatilamaz' => 'uzatılamaz', 'uretildi' => 'üretildi', 'uretilemedi' => 'üretilemedi', 'uye' => 'üye',
        'uyelik' => 'üyelik',
        // y
        'yakinda' => 'yakında', 'yalnizca' => 'yalnızca', 'yalniz' => 'yalnız', 'yanlis' => 'yanlış', 'yanit' => 'yanıt',
        'yaniti' => 'yanıtı', 'yapilamaz' => 'yapılamaz', 'yapildi' => 'yapıldı', 'yapilabilir' => 'yapılabilir',
        'yapilmis' => 'yapılmış', 'yapin' => 'yapın', 'yapmiyor' => 'yapmıyor', 'yazdir' => 'yazdır', 'yillik' => 'yıllık',
        'yil' => 'yıl', 'yonetici' => 'yönetici', 'yoneticiler' => 'yöneticiler', 'yoneticinin' => 'yöneticinin',
        'yoneticisi' => 'yöneticisi', 'yonetimi' => 'yönetimi', 'yonlendirin' => 'yönlendirin', 'yuksek' => 'yüksek',
        // eklemeler
        'zamani' => 'zamanı', 'zamanin' => 'zamanın', 'zamanini' => 'zamanını', 'zamanlari' => 'zamanları',
        'sayi' => 'sayı', 'sayisi' => 'sayısı', 'tutari' => 'tutarı', 'tutarin' => 'tutarın', 'orani' => 'oranı',
        'oranin' => 'oranın', 'yuzde' => 'yüzde', 'sonuc' => 'sonuç', 'sonucu' => 'sonucu', 'kodlari' => 'kodları',
        'kismen' => 'kısmen', 'tamami' => 'tamamı', 'deger' => 'değer', 'degeri' => 'değeri', 'degerler' => 'değerler',
        'sayfasi' => 'sayfası', 'adini' => 'adını', 'ucretlendirme' => 'ücretlendirme', 'gecis' => 'geçiş',
        'gecisi' => 'geçişi', 'bosluk' => 'boşluk', 'saglanamadi' => 'sağlanamadı', 'saglanamaz' => 'sağlanamaz',
        'yonlendir' => 'yönlendir', 'yonlendirildi' => 'yönlendirildi', 'gorunmuyor' => 'görünmüyor',
        'gorunur' => 'görünür', 'goruntulenemez' => 'görüntülenemez', 'kullanimda' => 'kullanımda',
        'kullanimi' => 'kullanımı', 'calistirildi' => 'çalıştırıldı', 'gerceklestirilemedi' => 'gerçekleştirilemedi',
        'gerceklesti' => 'gerçekleşti', 'bulunmaktadir' => 'bulunmaktadır', 'yapilandirma' => 'yapılandırma',
        'ayari' => 'ayarı', 'ayarlandi' => 'ayarlandı', 'dakikasi' => 'dakikası', 'bilgisi' => 'bilgisi',
        'tarifesi' => 'tarifesi', 'oturum' => 'oturum', 'aktif' => 'aktif', 'pasif' => 'pasif',
        'yetkisi' => 'yetkisi', 'kapasitesi' => 'kapasitesi', 'rezervasyonun' => 'rezervasyonun',
        'rezervasyonu' => 'rezervasyonu', 'durumunda' => 'durumunda', 'oldugunda' => 'olduğunda',
        'olmadigi' => 'olmadığı', 'oldu' => 'oldu', 'olusturulurken' => 'oluşturulurken', 'silinirken' => 'silinirken',
        'kaydedilirken' => 'kaydedilirken', 'guncellenirken' => 'güncellenirken', 'dogrulanirken' => 'doğrulanırken',
        'yetkiniz' => 'yetkiniz', 'yoktur' => 'yoktur', 'giremez' => 'giremez', 'cikamaz' => 'çıkamaz',
        'suresiz' => 'süresiz', 'surelidir' => 'süreli', 'gecerlidir' => 'geçerlidir', 'gecersizdir' => 'geçersizdir',
        'kapanmis' => 'kapanmış', 'cozuldu' => 'çözüldü', 'cozum' => 'çözüm', 'ilgilenilecek' => 'ilgilenilecek',
    ];

    public static function fix(string $text): string
    {
        // Yalnizca baska harfle bitisik olmayan ASCII sozcukler: "çıkış" gibi dogru yazilmis sozcuklerin parcalarina dokunulmaz.
        return (string) preg_replace_callback('/(?<!\p{L})[A-Za-z]+(?!\p{L})/u', function (array $match): string {
            $word = $match[0];
            $fixed = self::WORDS[strtolower($word)] ?? null;

            if ($fixed === null) {
                return $word;
            }

            if (strlen($word) > 1 && $word === strtoupper($word)) {
                return self::upper($fixed);
            }

            if (ctype_upper($word[0])) {
                return self::upper(mb_substr($fixed, 0, 1)).mb_substr($fixed, 1);
            }

            return $fixed;
        }, $text);
    }

    private static function upper(string $text): string
    {
        $out = '';

        foreach (mb_str_split($text) as $char) {
            $out .= match ($char) {
                'i' => 'İ',
                'ı' => 'I',
                default => mb_strtoupper($char),
            };
        }

        return $out;
    }
}
