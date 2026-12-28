import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:park_yonetim_mobile/app.dart';
import 'package:park_yonetim_mobile/core/di/app_dependencies.dart';
import 'package:park_yonetim_mobile/core/storage/token_store.dart';

/// `test/fixtures` altındaki dosyalar çalışan arka uçtan alınmış gerçek yanıtlardır.
Map<String, dynamic> fixture(String name) =>
    jsonDecode(File('test/fixtures/$name.json').readAsStringSync()) as Map<String, dynamic>;

/// "METOT /yol" -> yanıt eşlemesiyle çalışan sahte sunucu. Bilinmeyen istek testi düşürür.
class FakeServer {
  FakeServer({this.emailVerified = true}) {
    ok('GET /auth/me', {
      'user': {
        'id': 5,
        'name': 'Can Öztürk',
        'email': 'musteri1@demo.test',
        'email_verified': emailVerified,
        'role': 'customer',
      },
    });
    ok('GET /lots', fixture('lots'));
    ok('GET /vehicles', fixture('vehicles'));
    ok('GET /reservations', fixture('reservations'));
    ok('GET /notifications', fixture('notifications'));
    ok('GET /subscriptions', fixture('subscriptions'));
    ok('GET /authorized-pickups', {'data': <Object>[]});
    ok('GET /lots/1/availability', fixture('availability'));
  }

  final bool emailVerified;
  final Map<String, (int, Object)> _responses = {};
  final List<http.Request> requests = [];

  void ok(String route, Object body) => reply(route, 200, body);

  void reply(String route, int status, Object body) => _responses[route] = (status, body);

  List<http.Request> sent(String route) => requests.where((r) => _route(r) == route).toList();

  String _route(http.Request request) => '${request.method} ${request.url.path.replaceFirst('/api/v1', '')}';

  http.Client get client => MockClient((request) async {
        requests.add(request);

        final response = _responses[_route(request)];

        if (response == null) {
          fail('Beklenmeyen istek: ${_route(request)}');
        }

        return http.Response.bytes(
          utf8.encode(jsonEncode(response.$2)),
          response.$1,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      });
}

/// Uygulamayı telefon boyutunda, oturumu açık (veya [signedIn] false ise kapalı) olarak başlatır.
Future<void> startApp(WidgetTester tester, FakeServer server, {bool signedIn = true}) async {
  tester.view.physicalSize = const Size(1170, 2532);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);

  final store = InMemoryTokenStore();

  if (signedIn) {
    await store.write('belirtec');
  }

  final dependencies = AppDependencies.create(tokenStore: store, client: server.client);

  await tester.pumpWidget(ParkApp(dependencies: dependencies));
  await dependencies.session.restore();
  await settle(tester);

  // Paneldeki canlı saat gibi süren zamanlayıcılar test bitmeden kapansın.
  addTearDown(() => tester.pumpWidget(const SizedBox()));
}

/// pumpAndSettle kullanılmaz: canlı saat ve geri sayım hiç durmaz.
Future<void> settle(WidgetTester tester) async {
  for (var i = 0; i < 8; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

/// Metni bulana kadar ekranı aşağı kaydırır (listeler görünmeyen öğeleri oluşturmaz).
Future<void> scrollTo(WidgetTester tester, String text) async {
  for (var i = 0; i < 10 && find.text(text).evaluate().isEmpty; i++) {
    await tester.dragFrom(const Offset(195, 600), const Offset(0, -300));
    await settle(tester);
  }

  await tester.ensureVisible(find.text(text).last);
  await settle(tester);
}

Future<void> tapText(WidgetTester tester, String text) async {
  await scrollTo(tester, text);
  await tester.tap(find.text(text).last);
  await settle(tester);
}
