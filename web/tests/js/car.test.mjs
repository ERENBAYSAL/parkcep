import assert from 'node:assert/strict';
import test from 'node:test';
import { bayStates, carPaint } from '../../resources/js/car.js';

test('araç kendi renginde çizilir, bilinmeyen renk gridir', () => {
    assert.notEqual(carPaint('Kırmızı'), carPaint(null));
    assert.equal(carPaint('KIRMIZI'), carPaint('Kırmızı'));
    assert.notEqual(carPaint('Koyu Gri'), carPaint('Gri'));
    assert.equal(carPaint('bilinmeyen'), carPaint(''));
});

test('yer şeridi doluluğu gösterir, büyük otoparkta oranı koruyarak kısalır', () => {
    const small = bayStates({ total: 5, occupied: 2, reserved: 0, available: 2, out_of_service: 1 });

    assert.deepEqual(small, ['occupied', 'occupied', 'available', 'available', 'out_of_service']);

    const large = bayStates({ total: 400, occupied: 200, reserved: 1, available: 199, out_of_service: 0 });

    assert.ok(large.length <= 34);
    assert.ok(large.includes('reserved'));
    assert.equal(bayStates({ total: 0, occupied: 0, reserved: 0, available: 0, out_of_service: 0 }).length, 0);
});
