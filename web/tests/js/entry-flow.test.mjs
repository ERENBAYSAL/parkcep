import assert from 'node:assert/strict';
import test from 'node:test';
import { entryKind, readyReservation } from '../../resources/js/entry-flow.js';
import { isPlate, plateHint, typingPlate } from '../../resources/js/plate.js';

const now = Date.parse('2026-12-28T12:00:00Z');
const at = (minutes) => new Date(now + minutes * 60000).toISOString();
const reservation = (from, until, status = 'confirmed') => ({ id: 1, status, entry_from: at(from), entry_until: at(until) });
const lookup = (extra = {}) => ({ inside: null, subscription: null, reservations: [], ...extra });

test('plaka yazılırken gruplanır, eksik plaka sorgulanmaz', () => {
    assert.equal(typingPlate('34abc123'), '34 ABC 123');
    assert.equal(typingPlate('34ı'), '34 I');
    assert.equal(isPlate('34 ABC 1'), false);
    assert.equal(isPlate('34 ABC 123'), true);
    assert.equal(isPlate('82 AB 1234'), false);
});

test('yönetmelikteki altı kalıp kabul edilir, fazlası yazılamaz', () => {
    for (const plate of ['34A1234', '34A12345', '34AB123', '34AB1234', '34ABC12', '34ABC123']) assert.equal(isPlate(plate), true, plate);
    for (const plate of ['34A123', '34AB12', '34ABC1', '34ABC1234', '34AB12345', '34A123456', '00ABC123', '34QBC123']) {
        assert.equal(isPlate(plate), false, plate);
    }

    assert.equal(typingPlate('34abc1234'), '34 ABC 123');
    assert.equal(typingPlate('34a123456'), '34 A 12345');
    assert.equal(typingPlate('82'), '8');
    assert.equal(typingPlate('34abcd'), '34 ABC');
    assert.equal(plateHint('34AB'), '2 harften sonra 3 veya 4 rakam gelir.');
    assert.equal(plateHint('34ABC123'), '');
});

test('yalnızca giriş penceresi açık rezervasyon hazır sayılır', () => {
    assert.equal(readyReservation([reservation(-10, 20)], now)?.id, 1);
    assert.equal(readyReservation([reservation(30, 60)], now), null);
    assert.equal(readyReservation([reservation(-60, -5)], now), null);
    assert.equal(readyReservation([reservation(-10, 20, 'in_progress')], now), null);
});

test('giriş türü plakaya göre belirlenir', () => {
    assert.equal(entryKind(null), null);
    assert.equal(entryKind(lookup({ inside: {}, subscription: {} }), true, now), 'inside');
    assert.equal(entryKind(lookup({ reservations: [reservation(-10, 20)], subscription: {} }), true, now), 'reservation');
    assert.equal(entryKind(lookup({ reservations: [reservation(-10, 20)] }), true, now, true), 'walkin');
    assert.equal(entryKind(lookup({ subscription: { parking_spot: { id: 2 } } }), false, now), 'fixed');
    assert.equal(entryKind(lookup({ subscription: { parking_spot: null } }), false, now), 'general');
    assert.equal(entryKind(lookup(), true, now), 'walkin');
    assert.equal(entryKind(lookup(), false, now), 'refused');
    assert.equal(entryKind(lookup({ blocked: { reason: 'x' }, reservations: [reservation(-10, 20)], subscription: {} }), true, now), 'blocked');
    assert.equal(entryKind(lookup({ blocked: { reason: 'x' }, inside: {} }), true, now), 'inside');
});
