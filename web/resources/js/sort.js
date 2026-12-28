const collator = new Intl.Collator('tr', { numeric: true, sensitivity: 'base' });

const NUMERIC_TYPES = ['money', 'int', 'duration'];

const isEmpty = (value) => value === null || value === undefined || value === '';

/**
 * Satırları bir sütuna göre sıralar (kararlı sıralama; boş değerler her iki yönde de sonda).
 * - money / int / duration: sayı olarak
 * - bool: hayır < evet
 * - diğerleri: Türkçe harf sırasına göre metin (zaman damgaları ISO biçiminde olduğu için doğru sıralanır)
 */
export function sortRows(rows, column, direction = 'asc') {
    if (!column) {
        return rows;
    }

    const factor = direction === 'desc' ? -1 : 1;

    return rows
        .map((row, index) => ({ row, index }))
        .sort((a, b) => {
            const x = a.row[column.key];
            const y = b.row[column.key];

            if (isEmpty(x) && isEmpty(y)) return a.index - b.index;
            if (isEmpty(x)) return 1;
            if (isEmpty(y)) return -1;

            let result;

            if (NUMERIC_TYPES.includes(column.type)) {
                result = Number(x) - Number(y);
            } else if (column.type === 'bool') {
                result = Number(Boolean(x)) - Number(Boolean(y));
            } else {
                result = collator.compare(String(x), String(y));
            }

            return result !== 0 ? result * factor : a.index - b.index;
        })
        .map(({ row }) => row);
}

/** Aynı sütuna tekrar tıklanınca yön değişir; yeni sütun artan başlar. */
export function nextDirection(currentKey, currentDirection, key) {
    if (currentKey !== key) {
        return 'asc';
    }

    return currentDirection === 'asc' ? 'desc' : 'asc';
}
