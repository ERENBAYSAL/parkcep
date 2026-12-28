import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:park_yonetim_mobile/core/utils/phone.dart';
import 'package:park_yonetim_mobile/core/utils/plate.dart';
import 'package:park_yonetim_mobile/features/vehicles/data/vehicle_catalog.dart';

void main() {
  test('yönetmelikteki altı plaka kalıbı kabul edilir', () {
    for (final plate in ['34A1234', '34A12345', '34AB123', '34AB1234', '34ABC12', '34ABC123']) {
      expect(PlateInput.read(plate).hint, isNull, reason: plate);
    }

    for (final plate in ['', '34A123', '34AB12', '34ABC1', '34ABC1234', '34AB12345', '34A123456', '00ABC123', '34QBC123']) {
      expect(PlateInput.read(plate).hint, isNotNull, reason: plate);
    }
  });

  test('plaka yazarken biçimlenir ve fazlası yazılamaz', () {
    TextEditingValue type(String text, [int? cursor]) => const PlateTextFormatter().formatEditUpdate(
      TextEditingValue.empty,
      TextEditingValue(text: text, selection: TextSelection.collapsed(offset: cursor ?? text.length)),
    );

    expect(type('34abc1234').text, '34 ABC 123');
    expect(type('34ı').text, '34 I');
    expect(type('82').text, '8');
    // Ortadan düzeltirken imleç yerinde kalır.
    expect(type('34 ABC 123', 4).selection.end, 4);
  });

  test('telefon şablonu', () {
    expect(formatPhone('5321112233'), '0532 111 22 33');
    expect(formatPhone('+90 532 111 22 33 44'), '0532 111 22 33');
    expect(isCompletePhone('0532 111 22'), isFalse);
    expect(isCompletePhone('0532 111 22 33'), isTrue);
  });

  test('araç listesi: marka, model ve renk zinciri', () {
    expect(modelOptions(null), isEmpty);
    expect(colorOptions('Renault', null), isEmpty);
    expect(modelOptions('Peugeot').take(4), ['106', '107', '108', '206']);
    expect(brandOptions().last, otherOption);
    // Eski kayıttaki liste dışı değer kaybolmaz.
    expect(modelOptions('Renault', 'Eski Model').first, 'Eski Model');

    for (final brand in brandOptions()) {
      final models = modelOptions(brand);

      expect(models.toSet(), hasLength(models.length), reason: brand);

      for (final model in models) {
        expect(colorOptions(brand, model).length, greaterThan(5), reason: '$brand $model');
      }
    }
  });
}
