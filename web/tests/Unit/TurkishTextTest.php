<?php

namespace Tests\Unit;

use App\Support\TurkishText;
use PHPUnit\Framework\TestCase;

class TurkishTextTest extends TestCase
{
    public function test_ascii_turkish_words_get_their_proper_letters(): void
    {
        $this->assertSame('Otopark şu an geçici olarak kapalı.', TurkishText::fix('Otopark su an gecici olarak kapali.'));
        $this->assertSame('Başlangıç zamanı geçmişte olamaz.', TurkishText::fix('Baslangic zamani gecmiste olamaz.'));
        $this->assertSame('Süre en az 30 dakika olmalı.', TurkishText::fix('Sure en az 30 dakika olmali.'));
        $this->assertSame('Ödeme alınmış işlemde çıkış yapılamaz.', TurkishText::fix('Odeme alinmis islemde cikis yapilamaz.'));
    }

    public function test_capitals_follow_turkish_rules(): void
    {
        $this->assertSame('İptal edilemez.', TurkishText::fix('Iptal edilemez.'));
        $this->assertSame('İşlem tamamlanmadı.', TurkishText::fix('Islem tamamlanmadi.'));
        $this->assertSame('GİRİŞ', TurkishText::fix('GIRIS'));
        $this->assertSame('Giriş-çıkış', TurkishText::fix('Giris-cikis'));
        $this->assertSame('Türkiye saati', TurkishText::fix('Turkiye saati'));
    }

    public function test_already_correct_text_and_code_like_parts_are_left_alone(): void
    {
        foreach ([
            'Zaten doğru yazılmış çıkış metni.',
            'Park yeri qr_code ile doğrulanır.',
            'Hata :attribute alanında.',
            'E-posta veya parola hatalı.',
            'Plaka 34 ABC 123 geçersiz.',
        ] as $text) {
            $this->assertSame($text, TurkishText::fix($text));
        }
    }

    public function test_unknown_words_are_untouched(): void
    {
        $this->assertSame('Bilinmeyen kelime xyzzy kalir.', TurkishText::fix('Bilinmeyen kelime xyzzy kalir.'));
    }
}
