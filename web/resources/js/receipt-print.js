/** Fiş yazıcısı kağıdı: 80 mm rulo. */
const PAPER_MM = 80;

/**
 * Yalnızca fişi yazdırır. Fiş görünmez bir çerçeveye kopyalanır ve sayfa boyu fişin kendi boyuna göre ayarlanır;
 * böylece A4'ün köşesinde değil, gerçek fiş ölçüsünde tek sayfa çıkar.
 */
export function printReceipt(receipt) {
    if (!receipt) {
        return;
    }

    document.getElementById('receipt-frame')?.remove();

    const frame = document.createElement('iframe');
    frame.id = 'receipt-frame';
    frame.title = 'Fiş yazdırma';
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = `position:fixed;left:-200mm;top:0;width:${PAPER_MM}mm;height:10mm;border:0;visibility:hidden`;

    const styles = [...document.querySelectorAll('link[rel="stylesheet"]')]
        .map((link) => `<link rel="stylesheet" href="${link.href}">`)
        .join('');

    frame.addEventListener('load', async () => {
        const page = frame.contentDocument;

        await page.fonts?.ready;

        const height = Math.ceil((page.querySelector('.receipt').getBoundingClientRect().height * 25.4) / 96) + 2;
        const size = page.createElement('style');

        size.textContent = `@page { size: ${PAPER_MM}mm ${height}mm; margin: 0; }`;
        page.head.append(size);

        frame.contentWindow.addEventListener('afterprint', () => frame.remove());
        frame.contentWindow.focus();
        frame.contentWindow.print();
    });

    frame.srcdoc = `<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>Fiş</title>${styles}</head><body class="receipt-page">${receipt.outerHTML}</body></html>`;
    document.body.append(frame);
}
