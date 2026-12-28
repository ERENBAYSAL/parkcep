import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:park_yonetim_mobile/core/utils/formatters.dart';

void main() {
  setUpAll(() async {
    await initializeDateFormatting('tr_TR');
  });

  test('UTC zamanı Türkiye saatine çevirir', () {
    expect(Formatters.clock('2026-11-04T16:00:00+00:00'), '19:00');
    expect(Formatters.dateTime('2026-11-04T16:00:00Z'), '4 Kasım 2026, 19:00');
    // Gece yarısını aşan çeviri günü de ilerletir.
    expect(Formatters.dateTime('2026-11-04T22:30:00Z'), '5 Kasım 2026, 01:30');
  });

  test('seçilen Türkiye saati UTC olarak gönderilir', () {
    final utc = Formatters.istanbulToUtc(DateTime(2026, 11, 5, 1, 30));

    expect(utc.isUtc, isTrue);
    expect(utc, DateTime.utc(2026, 11, 4, 22, 30));
  });

  test('selamlama günün saatine göre değişir', () {
    expect(Formatters.greeting(4), 'İyi geceler');
    expect(Formatters.greeting(5), 'Günaydın');
    expect(Formatters.greeting(11), 'Günaydın');
    expect(Formatters.greeting(12), 'İyi günler');
    expect(Formatters.greeting(17), 'İyi günler');
    expect(Formatters.greeting(18), 'İyi akşamlar');
    expect(Formatters.greeting(22), 'İyi geceler');
  });

  test('plaka okunur biçime çevrilir', () {
    expect(Formatters.plate('34ABC123'), '34 ABC 123');
    expect(Formatters.plate('06 ab 1234'), '06 AB 1234');
    expect(Formatters.plate('geçersiz'), 'geçersiz');
  });
}
