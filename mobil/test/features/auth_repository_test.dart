import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:park_yonetim_mobile/core/network/api_client.dart';
import 'package:park_yonetim_mobile/core/network/api_exception.dart';
import 'package:park_yonetim_mobile/core/storage/token_store.dart';
import 'package:park_yonetim_mobile/features/auth/data/auth_repository.dart';

http.Response jsonResponse(Object body, int status) => http.Response.bytes(
      utf8.encode(jsonEncode(body)),
      status,
      headers: {'content-type': 'application/json; charset=utf-8'},
    );

Map<String, dynamic> sessionBody(String role) => {
      'token': '$role-token',
      'token_type': 'Bearer',
      'user': {'id': 7, 'name': 'Ali Veli', 'email': 'ali@example.com', 'email_verified': true, 'role': role},
    };

void main() {
  late InMemoryTokenStore store;
  late List<http.Request> requests;

  AuthRepository build(http.Response Function(http.Request request) handler) {
    store = InMemoryTokenStore();
    requests = [];

    final api = ApiClient(
      baseUrl: 'http://sunucu',
      readToken: store.read,
      client: MockClient((request) async {
        requests.add(request);

        return handler(request);
      }),
    );

    return AuthRepository(api: api, tokenStore: store, deviceName: 'test');
  }

  test('müşteri girişi belirteci saklar ve kullanıcıyı döndürür', () async {
    final repository = build((_) => jsonResponse(sessionBody('customer'), 200));

    final user = await repository.login(email: 'ali@example.com', password: 'gizli');

    expect(user.name, 'Ali Veli');
    expect(user.isCustomer, isTrue);
    expect(user.firstName, 'Ali');
    expect(await store.read(), 'customer-token');
    expect(jsonDecode(requests.first.body)['device_name'], 'test');
  });

  test('personel hesabı reddedilir ve verilen belirteç iptal edilir', () async {
    final repository = build((request) {
      if (request.url.path.endsWith('/auth/logout')) {
        return jsonResponse({'message': 'Çıkış yapıldı.'}, 200);
      }

      return jsonResponse(sessionBody('staff'), 200);
    });

    await expectLater(
      repository.login(email: 'p@example.com', password: 'gizli'),
      throwsA(isA<ApiException>().having((e) => e.message, 'mesaj', contains('müşteri'))),
    );

    expect(await store.read(), isNull);

    final logout = requests.last;

    expect(logout.url.path, '/api/v1/auth/logout');
    expect(logout.headers['Authorization'], 'Bearer staff-token');
  });

  test('ikinci adım isteyen yönetici hesabı reddedilir', () async {
    final repository = build((_) => jsonResponse({'mfa_required': true, 'mfa_token': 'x'}, 200));

    await expectLater(repository.login(email: 'y@example.com', password: 'gizli'), throwsA(isA<ApiException>()));

    expect(await store.read(), isNull);
  });

  test('yanlış parola hatası kullanıcıya iletilir', () async {
    final repository = build((_) => jsonResponse({'message': 'E-posta veya parola hatalı.'}, 401));

    await expectLater(
      repository.login(email: 'ali@example.com', password: 'yanlis'),
      throwsA(isA<ApiException>().having((e) => e.message, 'mesaj', 'E-posta veya parola hatalı.')),
    );

    expect(await store.read(), isNull);
  });

  test('kayıtlı oturum geri yüklenir; geçersiz belirteç temizlenir', () async {
    var valid = true;

    final repository = build((_) => valid
        ? jsonResponse({'user': sessionBody('customer')['user']}, 200)
        : jsonResponse({'message': 'Unauthenticated.'}, 401));

    await store.write('kayitli-token');
    final user = await repository.restore();

    expect(user?.email, 'ali@example.com');

    valid = false;

    expect(await repository.restore(), isNull);
    expect(await store.read(), isNull);
  });

  test('belirteç yoksa sunucuya hiç sorulmaz', () async {
    final repository = build((_) => jsonResponse({}, 500));

    expect(await repository.restore(), isNull);
    expect(requests, isEmpty);
  });

  test('çıkış, sunucuya ulaşılamasa bile yerel belirteci siler', () async {
    final repository = build((_) => throw http.ClientException('bağlantı yok'));

    await store.write('belirtec');
    await repository.logout();

    expect(await store.read(), isNull);
  });
}
