{{-- Yeni giriş masası (gatePage + handoverTools + qrScanTools). Plaka yazılınca abonelik ve rezervasyon kendiliğinden bulunur. --}}
<section x-show="perms.entry" x-cloak class="card entry-desk">
    <form @submit.prevent="submitEntry()" novalidate>
        <div class="grid lg:grid-cols-[23rem_minmax(0,1fr)]">
            {{-- Plaka ve sonuç --}}
            <div class="p-5 sm:p-6">
                <h2 class="font-semibold">Yeni giriş</h2>

                <label for="e-plate" class="sr-only">Plaka</label>
                <div class="plate-box mt-4" :class="(fieldError('plate') || lookupError) && 'is-error'">
                    <span aria-hidden="true">TR</span>
                    <input id="e-plate" type="text" :value="entry.plate" @input="typePlate($event)" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="34 ABC 123">
                </div>
                <p class="field-error" role="alert" x-show="fieldError('plate') || lookupError" x-cloak x-text="fieldError('plate') || lookupError"></p>

                <div class="mt-3 flex items-center gap-2">
                    <button type="button" class="btn btn-secondary flex-1" @click="openScan()">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 8h3v3H8zM13.500 13.500H16V16h-2.500zM13.500 8H16M8 13.500V16" /></svg>
                        Rezervasyon QR’ı okut
                    </button>
                    <button type="button" class="btn btn-secondary" x-show="lookup || entry.plate" x-cloak @click="clearEntry()">Temizle</button>
                </div>

                <div class="mt-4 min-h-16 text-sm" aria-live="polite">
                    <p x-show="plateNote && !lookup && !lookupBusy" x-cloak class="font-semibold" x-text="plateNote"></p>
                    <p x-show="!plateNote && !lookup && !lookupBusy" class="text-slate-500 dark:text-slate-400">Plakayı yazın. Aboneliği veya rezervasyonu varsa sistem kendisi bulur.</p>
                    <p x-show="lookupBusy" x-cloak class="text-slate-500 dark:text-slate-400">Plaka sorgulanıyor…</p>

                    <template x-if="lookup && !lookupBusy">
                        <div class="entry-result" :data-kind="kind()">
                            <template x-if="kind() === 'inside'">
                                <div>
                                    <p class="font-semibold">Bu araç zaten içeride</p>
                                    <p class="mt-0.5" x-text="(lookup.inside.parking_spot ? lookup.inside.parking_spot.code + ' · ' : '') + 'giriş ' + when(lookup.inside.entry_at) + ' · ' + elapsed(lookup.inside.entry_at)"></p>
                                    <p class="mt-1" x-show="lookup.blocked" x-text="lookup.blocked ? 'İstenmeyen plaka: ' + lookup.blocked.reason + '. Çıkışı normal yapılır.' : ''"></p>
                                    <button type="button" class="btn btn-primary mt-3 w-full" @click="openExit(lookup.inside)">Çıkış işlemine geç</button>
                                </div>
                            </template>

                            <template x-if="kind() === 'blocked'">
                                <div>
                                    <p class="font-semibold">İstenmeyen plaka, içeri almayın</p>
                                    <p class="mt-0.5" x-text="'Neden: ' + lookup.blocked.reason"></p>
                                    <p class="mt-1 text-slate-500 dark:text-slate-400">Bir yanlışlık varsa işletme yöneticisi plakayı listeden çıkarabilir.</p>
                                </div>
                            </template>

                            <template x-if="kind() === 'reservation'">
                                <div>
                                    <p class="font-semibold">Rezervasyonlu müşteri</p>
                                    <p class="mt-0.5" x-text="(ready().customer ? ready().customer.name + ' · ' : '') + time(ready().starts_at) + '–' + time(ready().ends_at)"></p>
                                    <button type="button" class="link mt-2" @click="disown(true)">Rezervasyon bu kişinin değil</button>
                                </div>
                            </template>

                            <template x-if="kind() === 'fixed' || kind() === 'general'">
                                <div>
                                    <p class="font-semibold" x-text="kind() === 'fixed' ? 'Abone · sabit yeri var' : 'Abone · genel kullanım'"></p>
                                    <p class="mt-0.5" x-text="(lookup.subscription.customer ? lookup.subscription.customer.name + ' · ' : '') + when(lookup.subscription.ends_at) + ' tarihine kadar geçerli'"></p>
                                </div>
                            </template>

                            <template x-if="kind() === 'walkin'">
                                <div>
                                    <p class="font-semibold">Normal giriş</p>
                                    <p class="mt-0.5" x-text="lookup.last ? 'Son çıkış ' + when(lookup.last.exit_at) + '. Bilgileri dolduruldu, kontrol edin.' : 'Aboneliği veya rezervasyonu yok, ilk kez geliyor.'"></p>
                                </div>
                            </template>

                            <template x-if="kind() === 'refused'">
                                <div>
                                    <p class="font-semibold">Giriş yapılamaz</p>
                                    <p class="mt-0.5">Bu otopark yalnızca abone ve rezervasyonlu araçları kabul ediyor.</p>
                                </div>
                            </template>

                            <template x-if="entry.disowned">
                                <p class="mt-2">Plakadaki rezervasyon kullanılmayacak ve kayda geçecek. <button type="button" class="link" @click="disown(false)">Geri al</button></p>
                            </template>

                            <template x-if="!['inside', 'reservation', 'blocked'].includes(kind()) && laterReservation()">
                                <p class="mt-2" x-text="'Ayrıca ' + when(laterReservation().starts_at) + ' için rezervasyonu var.'"></p>
                            </template>
                        </div>
                    </template>
                </div>
            </div>

            <div class="entry-side @container p-5 sm:p-6">
                {{-- Boştayken: bugün gelecekler --}}
                <div x-show="!lookup || !canEnter()" class="flex flex-wrap gap-6">
                    <div class="free-sign" role="img" :aria-label="spots.length + ' boş park yeri'">
                        <span x-text="spots.length > 0 ? 'BOŞ YER' : 'DOLU'"></span>
                        <b x-text="spots.length"></b>
                    </div>
                    <div class="min-w-60 flex-1">
                    <h3 class="text-base font-semibold">Bugün beklenen rezervasyonlar</h3>
                    <div x-show="arrivals.length > 0" class="mt-3 grid grid-cols-[repeat(auto-fill,minmax(min(100%,13rem),1fr))] gap-2">
                        <template x-for="r in arrivals.slice(0, 6)" :key="r.id">
                            <button type="button" class="arrival" @click="pickPlate(r.vehicle.plate)">
                                <span class="arrival-time" x-text="time(r.starts_at)"></span>
                                <span class="min-w-0 flex-1 text-left">
                                    <span class="plate" x-text="r.vehicle.plate_formatted"></span>
                                    <span class="mt-1 block truncate text-xs text-slate-500 dark:text-slate-400" x-text="(r.customer ? r.customer.name : '') + (r.parking_spot ? ' · ' + r.parking_spot.code : '')"></span>
                                </span>
                            </button>
                        </template>
                    </div>
                    <p x-show="arrivals.length > 6" x-cloak class="mt-2 text-xs text-slate-500 dark:text-slate-400" x-text="'ve ' + (arrivals.length - 6) + ' rezervasyon daha'"></p>
                    <p x-show="arrivals.length === 0" class="mt-2 text-sm text-slate-500 dark:text-slate-400">Bugün için bekleyen rezervasyon yok.</p>
                    </div>
                </div>

                <div x-show="lookup && canEnter()" x-cloak class="space-y-5">
                    <div x-show="entryError" x-cloak class="alert-error" role="alert" x-text="entryError"></div>

                    {{-- Park yeri --}}
                    <div>
                        <template x-if="needsSpot()">
                            <div>
                                <p id="e-spot-label" class="label">Park yeri <span class="font-normal text-slate-500 dark:text-slate-400" x-text="'· ' + spots.length + ' boş yer, ilki önerildi'"></span></p>
                                <div class="spot-strip" role="group" aria-labelledby="e-spot-label" :class="fieldError('spot_id') && 'is-error'">
                                    <template x-for="s in spots" :key="s.id">
                                        <button type="button" class="spot-pick" :class="Number(entry.spotId) === s.id && 'is-on'" :aria-pressed="Number(entry.spotId) === s.id" @click="entry.spotId = s.id" x-text="s.code"></button>
                                    </template>
                                    <p x-show="spots.length === 0" class="px-2 py-3 text-sm text-white">Boş park yeri yok.</p>
                                </div>
                                <p class="field-error" x-show="fieldError('spot_id')" x-text="fieldError('spot_id')"></p>
                            </div>
                        </template>

                        <template x-if="kind() === 'fixed'">
                            <div class="flex items-center gap-4">
                                <span class="spot-sign" x-text="lookup.subscription.parking_spot.code"></span>
                                <p class="text-sm">Araç, aboneye ayrılmış yere alınır. Yer seçmeniz gerekmez.</p>
                            </div>
                        </template>

                        <template x-if="kind() === 'reservation'">
                            <div class="flex flex-wrap items-center gap-4">
                                <span class="spot-sign" x-text="ready().parking_spot ? ready().parking_spot.code : '—'"></span>
                                <div class="min-w-48 flex-1 text-sm">
                                    <p x-show="entry.code" class="font-semibold text-emerald-700 dark:text-emerald-300">QR kodu doğrulandı.</p>
                                    <div x-show="!entry.code">
                                        <p>Müşteriden rezervasyon QR kodunu isteyip okutun.</p>
                                        <label class="mt-2 flex items-start gap-2"><input type="checkbox" class="mt-0.5" x-model="entry.waive"> QR gösteremiyor; kimliğini kontrol ettim</label>
                                        <p class="field-error" x-show="fieldError('code') && !entry.waive" x-text="fieldError('code')"></p>
                                    </div>
                                </div>
                                <button type="button" x-show="!entry.code && !entry.waive" class="btn btn-secondary" @click="openScan()">QR okut</button>
                            </div>
                        </template>
                    </div>

                    <fieldset class="grid grid-cols-2 gap-3 @xl:grid-cols-3">
                        <legend class="sr-only">Araç bilgileri</legend>
                        <div class="col-span-2 @xl:col-span-1">
                            <label for="e-brand" class="label">Marka</label>
                            <select id="e-brand" class="input" :class="fieldError('vehicle_brand') && 'input-error'" @change="entryExtra.brand = $event.target.value; entryExtra.model = ''; entryExtra.color = ''">
                                <option value="">Marka seçin</option>
                                <template x-for="o in brandOptions(entryExtra.brand)" :key="o"><option :value="o" :selected="o === entryExtra.brand" x-text="o"></option></template>
                            </select>
                            <p class="field-error" x-show="fieldError('vehicle_brand')" x-text="fieldError('vehicle_brand')"></p>
                        </div>
                        <div>
                            <label for="e-model" class="label">Model</label>
                            <select id="e-model" class="input" :disabled="!entryExtra.brand" :class="fieldError('vehicle_model') && 'input-error'" @change="entryExtra.model = $event.target.value; entryExtra.color = ''">
                                <option value="" x-text="entryExtra.brand ? 'Model seçin' : 'Önce marka seçin'"></option>
                                <template x-for="o in modelOptions(entryExtra.brand, entryExtra.model)" :key="o"><option :value="o" :selected="o === entryExtra.model" x-text="o"></option></template>
                            </select>
                            <p class="field-error" x-show="fieldError('vehicle_model')" x-text="fieldError('vehicle_model')"></p>
                        </div>
                        <div>
                            <label for="e-color" class="label">Renk</label>
                            <select id="e-color" class="input" :disabled="!entryExtra.model" :class="fieldError('vehicle_color') && 'input-error'" @change="entryExtra.color = $event.target.value">
                                <option value="" x-text="entryExtra.model ? 'Renk seçin' : 'Önce model seçin'"></option>
                                <template x-for="o in colorOptions(entryExtra.brand, entryExtra.model, entryExtra.color)" :key="o"><option :value="o" :selected="o === entryExtra.color" x-text="o"></option></template>
                            </select>
                            <p class="field-error" x-show="fieldError('vehicle_color')" x-text="fieldError('vehicle_color')"></p>
                        </div>
                    </fieldset>

                    <div class="grid gap-3 @xl:grid-cols-3">
                        <div>
                            <label for="e-drop-name" class="label">Aracı bırakan kişi</label>
                            <input id="e-drop-name" type="text" x-model="entryExtra.dropName" maxlength="120" autocomplete="off" placeholder="Ad soyad" class="input" :class="fieldError('drop_off_name') && 'input-error'">
                            <p class="field-error" x-show="fieldError('drop_off_name')" x-text="fieldError('drop_off_name')"></p>
                        </div>
                        <div>
                            <label for="e-drop-phone" class="label">Telefon</label>
                            <input id="e-drop-phone" type="tel" x-phone x-model="entryExtra.dropPhone" autocomplete="off" class="input" :class="fieldError('drop_off_phone') && 'input-error'">
                            <p class="field-error" x-show="fieldError('drop_off_phone')" x-text="fieldError('drop_off_phone')"></p>
                        </div>
                        <div class="@xl:pt-[1.7rem]">
                            <button type="submit" class="btn btn-paint w-full" :disabled="entryBusy" x-text="entryBusy ? 'Kaydediliyor…' : 'Girişi kaydet'"></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</section>
