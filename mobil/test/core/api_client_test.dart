import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:park_yonetim_mobile/core/network/api_client.dart';
import 'package:park_yonetim_mobile/core/network/api_exception.dart';

http.Response jsonResponse(Object body, int status) => http.Response.bytes(
      utf8.encode(jsonEncode(body)),
      status,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );

void main() {
  test('kimlik doğrulamalı istek belirteci ve doğru adresi gönderir', () async {
    late http.Request seen;

    final client = ApiClient(
      baseUrl: 'http://sunucu',
      readToken: () async => 'abc123',
      client: MockClient((request) async {
        seen = request;

        return jsonResponse({'data': []}, 200);
      }),
    );

    final json = await client.get('/vehicles');

    expect(seen.url.toString(), 'http://sunucu/api/v1/vehicles');
    expect(seen.headers['Authorization'], 'Bearer abc123');
    expect(seen.headers['Accept'], 'application/json');
    expect(json['data'], isEmpty);
  });

  test('giriş gibi açık isteklerde belirteç gönderilmez', () async {
    late http.Request seen;

    final client = ApiClient(
      baseUrl: 'http://sunucu',
      readToken: () async => 'abc123',
      client: MockClient((request) async {
        seen = request;

        return jsonResponse({'ok': true}, 200);
      }),
    );

    await client.post('/auth/login', authenticated: false, body: {'email': 'a@b.com'});

    expect(seen.headers.containsKey('Authorization'), isFalse);
    expect(jsonDecode(seen.body), {'email': 'a@b.com'});
  });

  test('doğrulama hatası alan hatalarıyla fırlatılır', () async {
    final client = ApiClient(
      baseUrl: 'http://sunucu',
      readToken: () async => null,
      client: MockClient((_) async => jsonResponse({
            'message': 'Girilen bilgiler geçersiz.',
            'errors': {
              'plate': ['Plaka geçersiz.'],
            },
          }, 422)),
    );

    await expectLater(
      client.post('/vehicles', body: {}),
      throwsA(isA<ApiException>().having((e) => e.firstError('plate'), 'plate', 'Plaka geçersiz.')),
    );
  });

  test('bağlantı hatası ağ hatasına çevrilir', () async {
    final client = ApiClient(
      baseUrl: 'http://sunucu',
      readToken: () async => null,
      client: MockClient((_) async => throw http.ClientException('bağlantı yok')),
    );

    await expectLater(client.get('/vehicles'), throwsA(isA<ApiException>().having((e) => e.isNetwork, 'ağ', isTrue)));
  });

  test('401 yanıtı oturum düştü bildirimini tetikler', () async {
    var called = 0;

    final client = ApiClient(
      baseUrl: 'http://sunucu',
      readToken: () async => 'eski',
      client: MockClient((_) async => jsonResponse({'message': 'Unauthenticated.'}, 401)),
    )..onUnauthorized = () => called++;

    await expectLater(client.get('/auth/me'), throwsA(isA<ApiException>()));

    expect(called, 1);
  });
}
