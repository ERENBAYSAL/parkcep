import assert from 'node:assert/strict';
import { test } from 'node:test';
import { OTHER, brandOptions, colorOptions, modelOptions } from '../../resources/js/vehicle-catalog.js';

test('marka seçilmeden model, model seçilmeden renk çıkmaz', () => {
    assert.deepEqual(modelOptions(''), []);
    assert.deepEqual(colorOptions('Renault', ''), []);
});

test('her markanın yinelenmeyen modelleri ve her modelin renkleri vardır', () => {
    for (const brand of brandOptions()) {
        const models = modelOptions(brand);

        assert.equal(new Set(models).size, models.length, brand);
        assert.equal(models.at(-1), OTHER);
        assert.ok(brand === OTHER || models.length > 1, brand);

        for (const model of models) {
            assert.ok(colorOptions(brand, model).length > 5, `${brand} ${model}`);
        }
    }
});

test('markanın yalnızca kendi modelleri gelir; listede olmayan eski kayıt korunur', () => {
    assert.ok(modelOptions('Renault').includes('Clio'));
    assert.ok(!modelOptions('Fiat').includes('Clio'));
    assert.equal(modelOptions('Renault', 'Eski Model')[0], 'Eski Model');
});
