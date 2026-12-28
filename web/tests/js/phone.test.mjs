import assert from 'node:assert/strict';
import { test } from 'node:test';
import { formatPhone, isCompletePhone } from '../../resources/js/phone.js';

test('rakamlar şablona oturur ve fazlası alınmaz', () => {
    assert.equal(formatPhone('5321112233'), '0532 111 22 33');
    assert.equal(formatPhone('0532111223399999'), '0532 111 22 33');
    assert.equal(formatPhone('+90 (532) 111-22-33'), '0532 111 22 33');
    assert.equal(formatPhone('0532a1'), '0532 1');
    assert.equal(formatPhone('5'), '05');
    assert.equal(formatPhone(''), '');
    assert.equal(formatPhone(null), '');
});

test('eksik numara tamam sayılmaz', () => {
    assert.ok(isCompletePhone('0532 111 22 33'));
    assert.ok(!isCompletePhone('0532 111 22 3'));
    assert.ok(!isCompletePhone('0132 111 22 33'));
});
