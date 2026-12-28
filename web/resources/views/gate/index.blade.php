@extends('layouts.app')

@section('title', 'Giriş-Çıkış')
@section('heading', 'Giriş-Çıkış')

@section('content')
    @php
        $user = auth()->user();
        $perms = [
            'entry' => $user->hasStaffPermission(\App\Enums\StaffPermission::VehicleEntryExit),
            'pay' => $user->hasStaffPermission(\App\Enums\StaffPermission::RecordPayment),
            'admin' => $user->isBusinessAdmin(),
        ];
    @endphp

    <div x-data="gatePage(@js($perms))" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-500 dark:text-slate-400">Araç girişi, ücret hesaplama, ödeme kaydı ve çıkış.</p>
            @include('partials.lot-picker')
        </div>

        @include('partials.no-lots')

        <div x-show="lotsError" x-cloak class="alert-error mt-4" role="alert" x-text="lotsError"></div>

        <div x-show="lotId !== null" x-cloak>
            <div x-show="currentLot() && currentLot().working_hours && !currentLot().working_hours.open_now" x-cloak class="alert-warning mt-4">Otopark şu an çalışma saatleri dışında; araç girişi yapılamaz. İçerideki araçların çıkışı etkilenmez.</div>

            <div x-show="currentLot() && currentLot().closure_now" x-cloak class="alert-warning mt-4 flex flex-wrap items-center justify-between gap-2" role="alert">
                <span><b>Otopark şu an geçici kapanışta</b>; yeni araç girişi yapılamaz<span x-text="currentLot() && currentLot().closure_now ? (currentLot().closure_now.reason ? ' (' + currentLot().closure_now.reason + ')' : '') + ' · bitiş: ' + when(currentLot().closure_now.ends_at) : ''"></span>. İçerideki araçların çıkışı etkilenmez.</span>
                <a href="{{ route('closures.index') }}" class="link text-sm">Kapanışlar</a>
            </div>

            <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
                <span x-text="notice"></span>
                <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
            </div>

            <div class="mt-5 space-y-4">
                @include('gate.partials.entry')

                {{-- Araç listesi --}}
                <section class="card min-w-0 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4">
                        <div class="flex gap-1">
                            <button type="button" @click="setTab('inside')" :class="tab === 'inside' ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">İçerideki araçlar</button>
                            <button type="button" @click="setTab('done')" :class="tab === 'done' ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">Tamamlananlar</button>
                        </div>

                        <form @submit.prevent="loadSessions(1)" class="flex gap-2">
                            <input type="text" x-plate x-model="plateFilter" placeholder="Plaka ara" aria-label="Plaka ara" class="input w-36 uppercase">
                            <button type="submit" class="btn btn-secondary px-3 py-1.5">Ara</button>
                        </form>
                    </div>

                    <div x-show="error" x-cloak class="alert-error m-5" role="alert" x-text="error"></div>

                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                                <tr>
                                    <th scope="col" class="px-2 py-3 first:pl-5 font-medium">Plaka</th>
                                    <th scope="col" class="px-2 py-3 first:pl-5 font-medium">Yer</th>
                                    <th scope="col" class="px-2 py-3 first:pl-5 font-medium">Giriş</th>
                                    <th scope="col" class="px-2 py-3 first:pl-5 font-medium" x-text="tab === 'inside' ? 'Süre' : 'Çıkış'"></th>
                                    <th scope="col" class="px-2 py-3 first:pl-5 font-medium" x-text="tab === 'inside' ? 'Tür' : 'Ücret'"></th>
                                    <th scope="col" class="cell-actions px-3 py-3 text-right font-medium">İşlem</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <template x-if="loading">
                                    <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                                </template>

                                <template x-for="s in sessions" :key="s.id">
                                    <tr>
                                        <td class="whitespace-nowrap px-2 py-3 first:pl-5">
                                            <span class="plate" x-text="s.plate_formatted"></span>
                                            <span x-show="vehicleText(s)" x-cloak class="block text-xs text-slate-500 dark:text-slate-400" x-text="vehicleText(s)"></span>
                                        </td>
                                        <td class="px-2 py-3" x-text="s.parking_spot ? s.parking_spot.code : '—'"></td>
                                        <td class="min-w-24 px-2 py-3 text-slate-500 dark:text-slate-400" x-text="when(s.entry_at)"></td>

                                        <td class="whitespace-nowrap px-2 py-3 first:pl-5">
                                            <span x-show="tab === 'inside'" :class="longStay(s) && 'font-semibold text-amber-700 dark:text-amber-300'" :title="longStay(s) ? '24 saatten uzun süredir içeride' : ''" x-text="elapsed(s.entry_at)"></span>
                                            <span x-show="tab !== 'inside'" x-cloak class="text-slate-500 dark:text-slate-400" x-text="s.exit_at ? when(s.exit_at) : ''"></span>
                                        </td>

                                        <td class="whitespace-nowrap px-2 py-3 first:pl-5">
                                            <span x-show="tab === 'inside'" class="badge" :class="source(s).cls" x-text="source(s).label"></span>
                                            <span x-show="tab !== 'inside'" x-cloak class="font-medium" x-text="s.fee ? s.fee.formatted : ''"></span>
                                            <span x-show="tab !== 'inside' && corrected(s)" x-cloak class="badge badge-amber ml-1" x-text="'Düzeltildi · ' + correctedFee(s)"></span>
                                        </td>

                                        <td class="cell-actions whitespace-nowrap px-2.5 py-3 text-right">
                                            <button type="button" x-show="tab === 'inside' && canAct(s)" x-cloak class="btn btn-secondary px-3 py-1.5" @click="openExit(s)" x-text="perms.entry ? 'Çıkış' : 'Ödeme'"></button>
                                            <button type="button" x-show="tab !== 'inside' && (perms.admin || corrected(s))" x-cloak class="btn btn-secondary px-3 py-1.5" @click="openCorrection(s)" x-text="perms.admin ? 'Düzelt' : 'Geçmiş'"></button>
                                            <button type="button" x-cloak class="btn btn-secondary px-3 py-1.5" @click="openReceipt(s)">Fiş</button>
                                        </td>
                                    </tr>
                                </template>

                                <template x-if="!loading && !error && sessions.length === 0">
                                    <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400" x-text="plateFilter ? 'Bu plakayla eşleşen kayıt yok.' : tab === 'inside' ? 'İçeride araç yok.' : 'Tamamlanmış işlem bulunamadı.'"></td></tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div x-show="meta.last_page > 1" x-cloak class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
                        <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + meta.current_page + ' / ' + meta.last_page + ' · ' + meta.total + ' kayıt'"></span>
                        <div class="flex gap-2">
                            <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page <= 1 || loading" @click="loadSessions(meta.current_page - 1)">Önceki</button>
                            <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page >= meta.last_page || loading" @click="loadSessions(meta.current_page + 1)">Sonraki</button>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <section x-show="perms.admin && lotId !== null" x-cloak class="card mt-5 p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="max-w-2xl">
                    <h2 class="font-semibold">Teslim güvenliği</h2>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Girişte araç sahibine 6 haneli teslim kodu verilir (fişte yazar). Çıkışta kod sorulur; kod yoksa veya araç başkasına teslim ediliyorsa personel teslim alanı kayda geçirir ve kimlik kontrolünü onaylar. İstisnalar denetim kayıtlarına düşer.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select x-model="hoSettings.mode" aria-label="Teslim güvenliği" class="input w-72">
                        <template x-for="m in handoverModes" :key="m.key">
                            <option :value="m.key" x-text="m.label"></option>
                        </template>
                    </select>
                    <button type="button" class="btn btn-primary" :disabled="hoSettings.busy" @click="saveHandoverMode()" x-text="hoSettings.busy ? 'Kaydediliyor…' : 'Kaydet'"></button>
                </div>
            </div>
            <p x-show="hoSettings.ok" x-cloak class="alert-success mt-3" x-text="hoSettings.ok"></p>
            <p x-show="hoSettings.error" x-cloak class="field-error" x-text="hoSettings.error"></p>
        </section>

        {{-- Çıkış ve ödeme --}}
        <x-modal show="exit.open" title="Çıkış ve ödeme" max="max-w-lg" close="closeExit()">
            <template x-if="exit.session">
                <div class="mt-4 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p><span class="plate plate-lg" x-text="exit.session.plate_formatted"></span></p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400" x-text="(exit.session.parking_spot ? exit.session.parking_spot.code + ' · ' : '') + 'Giriş ' + when(exit.session.entry_at) + ' · ' + elapsed(exit.session.entry_at)"></p>
                        </div>
                        <span class="badge shrink-0" :class="source(exit.session).cls" x-text="source(exit.session).label"></span>
                    </div>

                    <div x-show="exit.error" x-cloak class="alert-error" role="alert" x-text="exit.error"></div>

                    <p x-show="exit.loading" class="text-sm text-slate-500 dark:text-slate-400">Ücret hesaplanıyor…</p>

                    {{-- Ücret --}}
                    <div x-show="fee() !== null" x-cloak class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                        <div class="flex items-end justify-between gap-3">
                            <div>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Park ücreti</p>
                                <p class="text-3xl font-semibold" x-text="feeText()"></p>
                                <template x-if="exit.session.checkout && exit.session.checkout.campaign">
                                    <p class="mt-1 text-sm"><s class="text-slate-500 dark:text-slate-400" x-text="exit.session.checkout.campaign.gross_formatted"></s> <b class="text-emerald-700 dark:text-emerald-300" x-text="exit.session.checkout.campaign.name + ': -' + exit.session.checkout.campaign.discount_formatted"></b></p>
                                </template>
                            </div>
                            <div class="text-right text-xs">
                                <p x-show="quoteLeft() > 0" class="text-slate-500 dark:text-slate-400" x-text="'Fiyat yaklaşık ' + quoteLeft() + ' dk daha geçerli'"></p>
                                <p x-show="quoteLeft() === 0" x-cloak class="text-amber-600 dark:text-amber-400">Fiyat süresi doldu</p>
                                <button type="button" x-show="perms.entry && !payment()" x-cloak class="link mt-1" :disabled="exit.loading" @click="calc()">Yeniden hesapla</button>
                            </div>
                        </div>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Ücret, hesaplandığı andaki süreye göre 15 dakika sabitlenir; bu süre içinde çıkışta aynı tutar uygulanır.</p>
                    </div>

                    {{-- Ödeme --}}
                    <div x-show="fee() === 0" x-cloak class="alert-success">Ücret 0,00 TL — ödeme kaydı gerekmez.</div>

                    <div x-show="fee() > 0 && payment()" x-cloak class="rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-700">
                        <template x-if="payment()">
                            <div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="font-medium" x-text="payment().formatted + ' · ' + methodLabel(payment().method)"></p>
                                    <span class="badge" :class="payment().status === 'paid' ? 'badge-green' : 'badge-amber'" x-text="payment().status === 'paid' ? 'Ödendi' : 'Beklemede'"></span>
                                </div>

                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" x-show="payment().status === 'pending' && perms.pay" class="btn btn-primary px-3 py-1.5" :disabled="exit.busy" @click="markPaid()">Ödendi olarak işaretle</button>
                                    <button type="button" x-show="perms.pay && (payment().status === 'pending' || perms.admin)" class="btn btn-outline-danger px-3 py-1.5" @click="exit.cancelOpen = !exit.cancelOpen">Ödeme kaydını iptal et</button>
                                </div>

                                <div x-show="exit.cancelOpen" x-cloak class="mt-3">
                                    <label for="x-cancel" class="label">İptal gerekçesi</label>
                                    <textarea id="x-cancel" rows="2" maxlength="255" x-model="exit.cancelReason" class="input"></textarea>
                                    <button type="button" class="btn btn-danger mt-2 px-3 py-1.5" :disabled="exit.busy" @click="cancelPayment()">İptali onayla</button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <form x-show="fee() > 0 && !payment() && perms.pay" x-cloak @submit.prevent="savePayment()" class="rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-700">
                        <p class="font-medium">Ödeme kaydı oluştur</p>

                        <div class="mt-3 flex gap-4">
                            <label class="flex items-center gap-2"><input type="radio" value="cash" x-model="exit.method"> Nakit</label>
                            <label class="flex items-center gap-2"><input type="radio" value="card" x-model="exit.method"> Kart</label>
                        </div>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Kart seçeneği yalnızca kartla ödeme alındığının kaydıdır; sistem gerçek kart işlemi yapmaz.</p>

                        <label class="mt-3 flex items-center gap-2 text-xs"><input type="checkbox" x-model="exit.pending"> Ödeme henüz alınmadı (beklemede kaydet)</label>

                        <button type="submit" class="btn btn-primary mt-3 w-full" :disabled="exit.busy">Ödeme kaydını oluştur</button>
                    </form>

                    <p x-show="fee() > 0 && !payment() && !perms.pay" x-cloak class="text-sm text-slate-500 dark:text-slate-400">Bu işlem için ödeme kaydı girilmesi gerekiyor; ödeme yetkisi olan bir personele yönlendirin.</p>

                    {{-- Teslim kontrolü --}}
                    <div x-show="perms.entry && handoverMode() !== 'off'" x-cloak class="rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-700">
                        <p class="font-medium">Teslim kontrolü</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="exit.session.drop_off && exit.session.drop_off.name ? 'Aracı bırakan: ' + exit.session.drop_off.name + (exit.session.drop_off.phone ? ' · ' + exit.session.drop_off.phone : '') : 'Aracı bırakan kişi kayıtlı değil.'"></p>
                        <p x-show="vehicleText(exit.session)" x-cloak class="text-xs text-slate-500 dark:text-slate-400" x-text="'Araç: ' + vehicleText(exit.session)"></p>

                        <div x-show="ho.error" x-cloak class="alert-error mt-3" role="alert" x-text="ho.error"></div>
                        <p x-show="!exit.session.has_pickup_code" x-cloak class="alert-warning mt-3">Bu araca girişte teslim kodu verilmemiş. Çıkış için teslim alan kişinin bilgilerini girin.</p>

                        <div class="mt-3" x-show="!ho.exception">
                            <label for="x-code" class="label">Teslim kodu</label>
                            <input id="x-code" type="text" inputmode="numeric" maxlength="6" autocomplete="off" x-model="ho.code" @input="ho.code = ho.code.replace(/\D/g, '')" placeholder="6 haneli kod" class="input font-mono tracking-widest">
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Kod, giriş fişinde araç sahibine verilmiştir. Kod doğru girilmeden çıkış yapılamaz.</p>

                            <label for="x-name" class="label mt-3">Teslim alan</label>
                            <input id="x-name" type="text" maxlength="120" x-model="ho.name" class="input">
                        </div>

                        <div x-show="ho.authorizedList.length > 0 && !ho.exception" x-cloak class="mt-3 rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60">
                            <label for="x-auth" class="label">Aracın sahibinin tanımladığı teslim yetkilisi</label>
                            <select id="x-auth" x-model="ho.authorizedId" class="input">
                                <option value="">Seçilmedi (teslim kodu kullanılıyor)</option>
                                <template x-for="a in ho.authorizedList" :key="a.id">
                                    <option :value="a.id" x-text="a.name + (a.relation ? ' · ' + a.relation : '') + (a.phone ? ' · ' + a.phone : '')"></option>
                                </template>
                            </select>
                            <label x-show="ho.authorizedId" x-cloak class="mt-2 flex items-center gap-2 text-xs"><input type="checkbox" x-model="ho.idChecked"> Teslim alanın kimliğini kontrol ettim</label>
                        </div>

                        <label x-show="exit.session.has_pickup_code" class="mt-3 flex items-center gap-2 text-xs"><input type="checkbox" x-model="ho.exception"> Kod yok / araç başkasına teslim ediliyor</label>

                        <div x-show="ho.exception" x-cloak class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div><label for="x-pname" class="label">Teslim alan (ad soyad)</label><input id="x-pname" type="text" maxlength="120" x-model="ho.name" class="input"></div>
                            <div><label for="x-pphone" class="label">Telefon</label><input id="x-pphone" type="tel" x-phone maxlength="20" x-model="ho.phone" class="input"></div>
                            <div><label for="x-prel" class="label">Aracın sahibine yakınlığı</label><input id="x-prel" type="text" maxlength="60" x-model="ho.relation" placeholder="Örn. eşi, şoförü" class="input"></div>
                            <div class="sm:col-span-2"><label for="x-preason" class="label">Gerekçe</label><textarea id="x-preason" rows="2" maxlength="255" x-model="ho.reason" placeholder="Örn. Kodu kaybetti, sahibi telefonla onay verdi" class="input"></textarea></div>
                            <label class="flex items-center gap-2 text-xs sm:col-span-2"><input type="checkbox" x-model="ho.idChecked"> Teslim alanın kimliğini kontrol ettim</label>
                            <p class="text-xs text-amber-600 dark:text-amber-400 sm:col-span-2">İstisna teslimler işlem kaydında ve denetim kayıtlarında görünür.</p>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="btn btn-secondary" @click="closeExit()">Kapat</button>
                        <button type="button" x-show="perms.entry" class="btn btn-primary" :disabled="!canComplete() || exit.busy" @click="completeExit()" x-text="exit.busy ? 'İşleniyor…' : 'Çıkışı tamamla'"></button>
                    </div>
                </div>
            </template>
        </x-modal>
        @include('gate.partials.corrections')
        @include('gate.partials.receipt')
        @include('gate.partials.scan')
    </div>
@endsection
