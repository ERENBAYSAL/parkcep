{{-- Aydınlatma metni: /privacy sayfası ve açılır pencere aynı metni kullanır. --}}
<section>
    <h2 class="text-base font-semibold">1. Veri sorumlusu</h2>
    <p class="mt-2">6698 sayılı Kişisel Verilerin Korunması Kanunu (“KVKK”) kapsamında veri sorumlusu <b>{{ config('legal.company') }}</b>’dir.
        @if (config('legal.address')) Adres: {{ config('legal.address') }}. @endif
        İletişim: <a href="mailto:{{ config('legal.contact_email') }}" class="link">{{ config('legal.contact_email') }}</a></p>
    <p class="mt-2">Bu sistem birden fazla otopark işletmesine hizmet verir. Rezervasyon, giriş-çıkış ve ödeme kayıtlarınız, hizmeti aldığınız otopark işletmesiyle ilişkilendirilir ve o işletme tarafından da görülebilir.</p>
</section>

<section>
    <h2 class="text-base font-semibold">2. İşlenen kişisel veriler</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5">
        <li><b>Hesap bilgileri:</b> ad soyad, e-posta adresi, parola (yalnızca geri döndürülemez özet olarak saklanır).</li>
        <li><b>İşletme bilgileri (kurumsal hesaplar):</b> firma adı, şirket türü, vergi dairesi ve numarası, telefon, e-posta ve adres.</li>
        <li><b>Araç bilgileri:</b> plaka, marka, model, renk.</li>
        <li><b>İşlem bilgileri:</b> rezervasyonlar, giriş ve çıkış zamanları, park yeri, ücret ve ödeme kayıtları, abonelikler, araç teslim alan kişinin bilgileri (ad, telefon, yakınlık) ve teslim kayıtları.</li>
        <li><b>İstenmeyen plaka kaydı:</b> otopark işletmesi, yaşanan bir olay nedeniyle hizmet vermek istemediği aracın plakasını ve nedenini kendi listesinde tutabilir; bu kayıt yalnızca o işletmede görünür.</li>
        <li><b>Teslim yetkilileri:</b> araç sahibinin tanımladığı kişilerin adı, telefonu ve yakınlık bilgisi. Bu kişilerin bilgilerini girmeden önce kendilerini bilgilendirmeniz gerekir.</li>
        <li><b>Güvenlik kayıtları:</b> giriş zamanları, IP adresi, tarayıcı ve cihaz türü, hesabınızda yapılan önemli işlemlerin kaydı.</li>
        <li><b>İletişim ve tercihler:</b> uygulama içi bildirimler, bildirim tercihleri, tarafımıza ilettiğiniz geri bildirim mesajları.</li>
    </ul>
</section>

<section>
    <h2 class="text-base font-semibold">3. İşleme amaçları ve hukuki sebepler</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5">
        <li>Hesabınızı oluşturmak, rezervasyon ve otopark hizmetini sunmak, ücret ve ödemeyi kayda geçirmek: <i>sözleşmenin kurulması ve ifası</i> (KVKK m.5/2-c).</li>
        <li>Muhasebe, vergi ve diğer mevzuattan doğan saklama yükümlülükleri: <i>hukuki yükümlülük</i> (m.5/2-ç).</li>
        <li>Hesap güvenliği, otopark güvenliği (istenmeyen plaka kaydı dahil), yetkisiz erişim ve kötüye kullanımın önlenmesi, hata ayıklama: <i>meşru menfaat</i> (m.5/2-f).</li>
        <li>Hizmetle ilgili bildirimler (rezervasyon onayı, hatırlatma, güvenlik uyarıları) göndermek.</li>
    </ul>
</section>

<section>
    <h2 class="text-base font-semibold">4. Verilerin aktarımı</h2>
    <p class="mt-2">Verileriniz; hizmeti aldığınız otopark işletmesiyle, e-posta gönderim hizmeti gibi altyapı sağlayıcılarıyla ve yasal bir yükümlülük doğduğunda yetkili kurumlarla paylaşılabilir. Verileriniz reklam veya pazarlama amacıyla satılmaz ya da üçüncü kişilere devredilmez.</p>
</section>

<section>
    <h2 class="text-base font-semibold">5. Saklama ve silme</h2>
    <p class="mt-2">Hesap bilgileriniz hesabınız açık olduğu sürece saklanır. <b>Hesabınızı sildiğinizde</b> adınız ve e-posta adresiniz sistemden kaldırılır (anonimleştirilir), araçlarınız ve teslim yetkilileriniz hesabınızdan çıkarılır, tüm oturumlarınız kapatılır. Park işlemleri, ödemeler ve plaka gibi işletmenin yasal kayıtları, ilgili mevzuatın öngördüğü süre boyunca işletmede saklanmaya devam eder.</p>
</section>

<section>
    <h2 class="text-base font-semibold">6. Güvenlik önlemleri</h2>
    <p class="mt-2">Parolalar özetlenerek saklanır; işletme yöneticileri için iki aşamalı doğrulama zorunludur; işletmeler birbirinin verisini göremez; önemli işlemler denetim kaydına yazılır; yeni bir cihazdan girişte ve parola değişikliğinde size e-posta gönderilir; yedekler sıkıştırılmış ve erişimi kısıtlı olarak tutulur.</p>
</section>

<section>
    <h2 class="text-base font-semibold">7. Çerezler</h2>
    <p class="mt-2">Yalnızca hizmetin çalışması için gerekli çerezler kullanılır: oturumunuzu açık tutan oturum çerezi ve sahte istekleri engelleyen güvenlik çerezi. Analiz, reklam veya takip çerezi kullanılmaz.</p>
</section>

<section>
    <h2 class="text-base font-semibold">8. Haklarınız</h2>
    <p class="mt-2">KVKK m.11 uyarınca; verilerinizin işlenip işlenmediğini öğrenme, bilgi talep etme, düzeltilmesini veya silinmesini isteme, işlemeye itiraz etme ve zarara uğramanız hâlinde tazminat talep etme haklarına sahipsiniz.</p>
    <ul class="mt-2 list-disc space-y-1 pl-5">
        <li><b>Düzeltme:</b> Hesabım → Profil bilgileri.</li>
        <li><b>Silme:</b> Hesabım → Hesabı sil (müşteri hesapları).</li>
        <li><b>Diğer başvurular:</b> <a href="mailto:{{ config('legal.contact_email') }}" class="link">{{ config('legal.contact_email') }}</a> adresine yazabilirsiniz.</li>
    </ul>
</section>

<section>
    <h2 class="text-base font-semibold">9. Değişiklikler</h2>
    <p class="mt-2">Bu metin güncellenebilir; güncel sürüm her zaman bu sayfada yayımlanır ve yukarıdaki tarih değişir.</p>
</section>
