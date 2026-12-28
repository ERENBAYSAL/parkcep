import 'package:flutter_test/flutter_test.dart';
import 'package:park_yonetim_mobile/core/network/api_exception.dart';

void main() {
  test('sunucu hatasını kod, mesaj ve alan hatalarıyla çözer', () {
    final e = ApiException.fromResponse(422, {
      'message': 'Girilen bilgiler geçersiz.',
      'code': 'validation',
      'errors': {
        'plate': ['Plaka geçersiz.'],
        'brand': ['Marka çok uzun.'],
      },
    });

    expect(e.statusCode, 422);
    expect(e.code, 'validation');
    expect(e.firstError('plate'), 'Plaka geçersiz.');
    expect(e.firstError('model'), isNull);
    expect(e.displayMessage, 'Plaka geçersiz.');
  });

  test('gövde yoksa duruma göre Türkçe yedek mesaj verir', () {
    expect(ApiException.fromResponse(401, null).message, contains('Oturumunuz'));
    expect(ApiException.fromResponse(404, null).message, 'Kayıt bulunamadı.');
    expect(ApiException.fromResponse(500, 'bozuk').message, contains('Sunucuda'));
  });

  test('bağlantı hatası ayırt edilir', () {
    final e = ApiException.network();

    expect(e.isNetwork, isTrue);
    expect(e.isUnauthorized, isFalse);
  });
}
