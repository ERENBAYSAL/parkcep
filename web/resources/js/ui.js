import { money, TZ } from './format.js';

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * x-count="ifade"            -> tam sayı olarak sayarak günceller
 * x-count.percent="ifade"    -> %72 gibi
 * x-count.money="ifade"      -> kuruş değerini TL olarak gösterir
 * Değer boşsa "—" gösterir. Hareket azaltma tercihi açıksa animasyonsuz yazar.
 */
export function registerUi(Alpine) {
    /**
     * x-dialog="açık mı": pencere açılınca odağı içeri alır, Tab ile dışarı kaçmasını önler,
     * kapanınca odağı pencereyi açan düğmeye geri verir (klavye ve ekran okuyucu kullanımı).
     */
    Alpine.directive('dialog', (el, { expression }, { evaluateLater, effect, cleanup }) => {
        const read = evaluateLater(expression);
        let opener = null;
        let open = false;

        const items = () =>
            [...el.querySelectorAll('a[href], button, input, select, textarea, [tabindex="0"]')].filter(
                (node) => !node.disabled && node.offsetParent !== null,
            );

        const trap = (event) => {
            if (event.key !== 'Tab') {
                return;
            }

            const list = items();

            if (!list.length) {
                return;
            }

            const edge = event.shiftKey ? list[0] : list[list.length - 1];

            if (document.activeElement === edge || document.activeElement === el) {
                event.preventDefault();
                (event.shiftKey ? list[list.length - 1] : list[0]).focus();
            }
        };

        el.addEventListener('keydown', trap);

        effect(() => {
            read((value) => {
                if (Boolean(value) === open) {
                    return;
                }

                open = Boolean(value);

                if (open) {
                    opener = document.activeElement;
                    requestAnimationFrame(() => {
                        if (open && !el.contains(document.activeElement)) {
                            // Fareli/klavyeli cihazda ilk alan; dokunmatikte klavye kendiliğinden açılmasın diye pencere.
                            const field = window.matchMedia('(hover: hover)').matches
                                ? items().find((node) => node.matches('input, select, textarea'))
                                : null;

                            (field ?? el).focus({ preventScroll: true });
                        }
                    });
                } else if (opener?.isConnected) {
                    opener.focus({ preventScroll: true });
                }
            });
        });

        cleanup(() => el.removeEventListener('keydown', trap));
    });

    Alpine.directive('count', (el, { expression, modifiers }, { evaluateLater, effect, cleanup }) => {
        const read = evaluateLater(expression);
        const format = modifiers.includes('money')
            ? (value) => money(Math.round(value))
            : modifiers.includes('percent')
              ? (value) => `%${Math.round(value)}`
              : (value) => Math.round(value).toLocaleString('tr-TR');

        let current = 0;
        let frame = null;

        effect(() => {
            read((value) => {
                if (value === null || value === undefined || value === '' || Number.isNaN(Number(value))) {
                    el.textContent = '—';
                    current = 0;

                    return;
                }

                const target = Number(value);

                cancelAnimationFrame(frame);

                if (reducedMotion()) {
                    current = target;
                    el.textContent = format(target);

                    return;
                }

                const from = current;
                const started = performance.now();
                const duration = 700;

                const tick = (now) => {
                    const progress = Math.min(1, (now - started) / duration);
                    const eased = 1 - Math.pow(1 - progress, 3);

                    current = from + (target - from) * eased;
                    el.textContent = format(current);

                    if (progress < 1) {
                        frame = requestAnimationFrame(tick);
                    } else {
                        current = target;
                    }
                };

                frame = requestAnimationFrame(tick);
            });
        });

        cleanup(() => cancelAnimationFrame(frame));
    });
}

/** Aynı siteye giden bir bağlantıya tıklanınca üstte ilerleme çubuğu gösterir. */
export function enableNavProgress() {
    const root = document.documentElement;

    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[href]');

        if (
            !link ||
            event.defaultPrevented ||
            event.button !== 0 ||
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey ||
            (link.target && link.target !== '_self') ||
            link.hasAttribute('download')
        ) {
            return;
        }

        const url = new URL(link.href, window.location.href);

        if (url.origin !== window.location.origin) {
            return;
        }

        if (url.pathname === window.location.pathname && url.search === window.location.search) {
            return;
        }

        root.classList.add('nav-loading');
    });

    window.addEventListener('pageshow', () => root.classList.remove('nav-loading'));
}

/** Canlı saat ve tarih (Türkiye saati). Selamlama, günün saatine göre: sabah/öğle/akşam/gece. */
export function liveClock() {
    return {
        now: new Date(),

        init() {
            setInterval(() => (this.now = new Date()), 1000);
        },

        hour() {
            return Number(
                new Intl.DateTimeFormat('tr-TR', { hour: 'numeric', hourCycle: 'h23', timeZone: TZ }).format(this.now),
            );
        },

        greeting() {
            const h = this.hour();

            if (h >= 5 && h < 12) {
                return 'Günaydın';
            }

            if (h >= 12 && h < 18) {
                return 'İyi günler';
            }

            if (h >= 18 && h < 22) {
                return 'İyi akşamlar';
            }

            return 'İyi geceler';
        },

        time() {
            return this.now.toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit', timeZone: TZ });
        },

        seconds() {
            return String(this.now.getSeconds()).padStart(2, '0');
        },

        date() {
            return this.now.toLocaleDateString('tr-TR', {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric',
                timeZone: TZ,
            });
        },
    };
}

/**
 * Dar ekranda tabloları karta çevirmek için hücrelere sütun adını yazar (görünüm: app.css, table.is-stacked).
 * Satırlar sonradan yüklendiği için tablo gövdesi izlenir. data-no-stack olan tabloya dokunulmaz.
 */
/** Sağ üstte beliren, kendiliğinden kapanan bilgi bildirimi. Üzerine gelince veya odaklanınca kapanmayı bekler. */
export function toast(title, message = '', duration = 8000) {
    let area = document.getElementById('toasts');

    if (!area) {
        area = document.createElement('div');
        area.id = 'toasts';
        area.setAttribute('role', 'status');
        area.setAttribute('aria-live', 'polite');
        document.body.append(area);
    }

    const box = document.createElement('div');
    box.className = 'toast';
    box.innerHTML = `
        <svg class="toast-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
        <div><p class="toast-title"></p><p class="toast-text"></p></div>
        <button type="button" class="toast-close" aria-label="Bildirimi kapat"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg></button>`;
    box.querySelector('.toast-title').textContent = title;
    box.querySelector('.toast-text').textContent = message;

    let timer;
    const close = () => box.remove();
    const start = () => (timer = setTimeout(close, duration));
    const wait = () => clearTimeout(timer);

    box.querySelector('.toast-close').addEventListener('click', close);
    box.addEventListener('mouseenter', wait);
    box.addEventListener('focusin', wait);
    box.addEventListener('mouseleave', start);
    box.addEventListener('focusout', start);

    // Canlı bölge önce sayfaya girsin ki ekran okuyucu metni duyursun.
    requestAnimationFrame(() => {
        area.append(box);
        start();
    });
}

/** data-privacy-open bağlantıları metni yeni sayfa yerine ortadaki pencerede açar. */
export function enableLegalDialog() {
    document.addEventListener('click', (event) => {
        // Hata sayfalarındaki "Geri git".
        if (event.target.closest('[data-go-back]')) {
            history.back();
        }

        const dialog = document.getElementById('privacy-dialog');

        if (!dialog) {
            return;
        }

        if (event.target.closest('[data-privacy-open]')) {
            event.preventDefault();
            dialog.showModal();
            dialog.querySelector('.legal-dialog-body').scrollTop = 0;
        } else if (event.target.closest('[data-dialog-close]')) {
            dialog.close();
        }
    });
}

export function enableStackedTables() {
    const label = (table) => {
        const heads = [...table.querySelectorAll('thead th')].map((th) => th.textContent.replace(/[▲▼⇅]/g, '').trim());

        table.querySelectorAll('tbody > tr').forEach((row) => {
            [...row.children].forEach((cell, index) => {
                if (cell.tagName !== 'TD' || cell.colSpan > 1 || !heads[index]) {
                    return;
                }

                if (cell.dataset.label !== heads[index]) {
                    cell.dataset.label = heads[index];
                }
            });
        });
    };

    const attach = (table) => {
        if (table.classList.contains('is-stacked') || 'noStack' in table.dataset || !table.tHead) {
            return;
        }

        table.classList.add('is-stacked');
        label(table);
        new MutationObserver(() => label(table)).observe(table, { childList: true, subtree: true, characterData: true });
    };

    const scan = () => document.querySelectorAll('main table').forEach(attach);

    scan();
    new MutationObserver(scan).observe(document.querySelector('main') ?? document.body, { childList: true, subtree: true });
}
