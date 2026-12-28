import assert from 'node:assert/strict';
import { test } from 'node:test';
import { nextDirection, sortRows } from '../../resources/js/sort.js';

const money = { key: 'amount', type: 'money' };
const text = { key: 'name', type: 'text' };
const rows = (key, values) => values.map((value, i) => ({ id: i, [key]: value }));
const ids = (list) => list.map((row) => row.id);

test('tutarlar sayı olarak sıralanır (9, 10 den önce gelir)', () => {
    const data = rows('amount', [1000, 900, 5000, 150]);

    assert.deepEqual(sortRows(data, money, 'asc').map((r) => r.amount), [150, 900, 1000, 5000]);
    assert.deepEqual(sortRows(data, money, 'desc').map((r) => r.amount), [5000, 1000, 900, 150]);
});

test('metinler Türkçe harf sırasına göre sıralanır', () => {
    const data = rows('name', ['Zeynep', 'Çağla', 'Ayşe', 'Şule', 'Cemal', 'Ömer']);

    assert.deepEqual(sortRows(data, text, 'asc').map((r) => r.name), ['Ayşe', 'Cemal', 'Çağla', 'Ömer', 'Şule', 'Zeynep']);
});

test('boş değerler her iki yönde de en sonda kalır', () => {
    const data = rows('name', ['b', null, 'a', '', 'c']);

    assert.deepEqual(sortRows(data, text, 'asc').map((r) => r.name), ['a', 'b', 'c', null, '']);
    assert.deepEqual(sortRows(data, text, 'desc').map((r) => r.name), ['c', 'b', 'a', null, '']);
});

test('eşit değerlerin özgün sırası korunur (kararlı sıralama)', () => {
    const data = rows('name', ['a', 'a', 'a']);

    assert.deepEqual(ids(sortRows(data, text, 'asc')), [0, 1, 2]);
    assert.deepEqual(ids(sortRows(data, text, 'desc')), [0, 1, 2]);
});

test('zaman damgaları ISO biçiminde doğru sıralanır', () => {
    const data = rows('at', ['2026-12-03T10:00:00+00:00', '2026-12-01T09:30:00+00:00', '2026-12-02T23:59:00+00:00']);

    assert.deepEqual(ids(sortRows(data, { key: 'at', type: 'datetime' }, 'asc')), [1, 2, 0]);
});

test('evet/hayır sütunu hayır önce gelir', () => {
    const data = rows('ok', [true, false, true, false]);

    assert.deepEqual(ids(sortRows(data, { key: 'ok', type: 'bool' }, 'asc')), [1, 3, 0, 2]);
});

test('sütun yoksa liste olduğu gibi döner ve özgün liste değişmez', () => {
    const data = rows('name', ['b', 'a']);
    const copy = [...data];

    assert.equal(sortRows(data, undefined, 'asc'), data);

    sortRows(data, text, 'asc');

    assert.deepEqual(data, copy);
});

test('aynı sütuna tıklayınca yön değişir, yeni sütun artan başlar', () => {
    assert.equal(nextDirection(null, 'asc', 'a'), 'asc');
    assert.equal(nextDirection('a', 'asc', 'a'), 'desc');
    assert.equal(nextDirection('a', 'desc', 'a'), 'asc');
    assert.equal(nextDirection('a', 'desc', 'b'), 'asc');
});
