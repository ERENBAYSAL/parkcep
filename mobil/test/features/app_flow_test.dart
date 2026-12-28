import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:park_yonetim_mobile/core/ui/widgets/plate_field.dart';
import 'package:park_yonetim_mobile/features/reservations/presentation/reservation_detail_view_model.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../support/fake_server.dart';

void main() {
  Future<void> openBooking(WidgetTester tester) async {
    await tapText(tester, 'Otopark');
    await tapText(tester, 'Merkez Katlı Otopark');
  }

  FakeServer bookingServer() => FakeServer()
    ..reply('POST /reservations/holds', 201, fixture('hold'))
    ..ok('POST /reservations/17/confirm', fixture('confirmed'))
    ..ok('POST /reservations/17/cancel', fixture('confirmed'))
    ..ok('GET /reservations/17', fixture('confirmed'));

  testWidgets('otopark bulup yer seçer, onaylar ve QR kodu görür', (tester) async {
    final server = bookingServer();

    await startApp(tester, server);
    await openBooking(tester);
    await tapText(tester, 'A01');
    await tapText(tester, 'A01 ile devam et');

    expect(jsonDecode(server.sent('POST /reservations/holds').single.body), containsPair('parking_spot_id', 1));
    expect(find.text('105,00 TL'), findsOneWidget);
    expect(find.textContaining('kalan süre'), findsOneWidget);

    await tapText(tester, 'Rezervasyonu onayla');

    expect(find.byType(QrImageView), findsOneWidget);
    expect(find.text('Girişte bu kodu gösterin'), findsOneWidget);
    expect(server.sent('GET /lots/1/availability'), hasLength(2), reason: 'dolan yer planda boş kalmamalı');
    expect(server.sent('POST /reservations/17/cancel'), isEmpty);

    // Bilet ekranından dönünce plan yeniden sorulur: orada iptal edilen yer dolu kalmaz.
    await tester.binding.handlePopRoute();
    await settle(tester);

    expect(server.sent('GET /lots/1/availability'), hasLength(3));
  });

  testWidgets('kampanya otoparkta ve tahmini ücrette görünür', (tester) async {
    final lots = fixture('lots');
    final hold = fixture('hold');

    ((lots['data'] as List<dynamic>).first as Map<String, dynamic>)['campaigns'] = [
      {'name': 'Açılış özel', 'label': '%50 indirim', 'min_minutes': 120},
    ];
    ((hold['data'] as Map<String, dynamic>)['estimated_fee'] as Map<String, dynamic>)
      ..['formatted'] = '52,50 TL'
      ..['campaign'] = {'name': 'Açılış özel', 'gross_formatted': '105,00 TL', 'discount_formatted': '52,50 TL'};

    await startApp(
      tester,
      bookingServer()
        ..ok('GET /lots', lots)
        ..reply('POST /reservations/holds', 201, hold),
    );
    await tapText(tester, 'Otopark');

    expect(find.text('%50 indirim'), findsOneWidget);
    expect(find.text('En az 2 sa kalanlara'), findsOneWidget);

    await tapText(tester, 'Merkez Katlı Otopark');
    await tapText(tester, 'A01');
    await tapText(tester, 'A01 ile devam et');

    expect(find.text('52,50 TL'), findsOneWidget);
    expect(find.text('Açılış özel: -52,50 TL'), findsOneWidget);
    expect(find.text('105,00 TL'), findsOneWidget);
  });

  testWidgets('araç eklenirken plaka biçimlenir, marka-model-renk sırayla seçilir', (tester) async {
    final server = bookingServer()
      ..reply('POST /vehicles', 201, {
        'data': {'id': 9, 'plate': '34ABC123', 'brand': 'Renault', 'model': 'Clio', 'color': 'Beyaz'},
      });

    await startApp(tester, server);
    await openBooking(tester);
    await tapText(tester, 'Araç ekle');

    // İl kodunun ilk rakamından sonra ikinci rakam da yazılabilir; sırası gelmeyen tuş basılmaz.
    await tester.tap(find.byType(PlateField));
    await settle(tester);

    for (final key in ['3', 'A', '4', '1', 'A', 'B', 'C']) {
      await tapText(tester, key);
    }

    expect(find.text('34 ABC'), findsOneWidget);
    expect(find.text('3 harften sonra 2 veya 3 rakam gelir.'), findsOneWidget);

    await tapText(tester, 'Ekle');
    expect(find.text('Marka seçin.'), findsOneWidget);
    expect(server.sent('POST /vehicles'), isEmpty);

    // Bağlı klavye: rakamlar ve silme.
    for (final (key, character) in [
      (LogicalKeyboardKey.digit1, '1'),
      (LogicalKeyboardKey.digit2, '2'),
      (LogicalKeyboardKey.digit9, '9'),
      (LogicalKeyboardKey.backspace, null),
      (LogicalKeyboardKey.digit3, '3'),
      (LogicalKeyboardKey.digit4, '4'),
    ]) {
      await tester.sendKeyEvent(key, character: character);
    }

    await settle(tester);
    expect(find.text('34 ABC 123'), findsOneWidget);

    Future<void> pick(String label, String option) async {
      await tester.tap(find.widgetWithText(DropdownButtonFormField<String>, label));
      await settle(tester);
      await tester.scrollUntilVisible(find.text(option), 200, scrollable: find.byType(Scrollable).last);
      await tester.tap(find.text(option).last);
      await settle(tester);
    }

    await pick('Marka', 'Renault');
    await pick('Model', 'Clio');
    await pick('Renk', 'Beyaz');
    await tapText(tester, 'Ekle');

    expect(jsonDecode(server.sent('POST /vehicles').single.body), {
      'plate': '34 ABC 123',
      'brand': 'Renault',
      'model': 'Clio',
      'color': 'Beyaz',
    });
  });

  testWidgets('onaylamadan geri dönülürse ayrılan yer bırakılır', (tester) async {
    final server = bookingServer();

    await startApp(tester, server);
    await openBooking(tester);
    await tapText(tester, 'A01');
    await tapText(tester, 'A01 ile devam et');
    await tester.binding.handlePopRoute();
    await settle(tester);

    expect(server.sent('POST /reservations/17/cancel'), hasLength(1));
    expect(find.text('Park yeri'), findsOneWidget);
  });

  testWidgets('onay süresi dolunca onay düğmesi kapanır', (tester) async {
    final server = bookingServer()
      ..reply('POST /reservations/17/confirm', 422, {
        'message': 'Rezervasyon için ayrılan süre doldu.',
        'code': 'hold_expired',
      });

    await startApp(tester, server);
    await openBooking(tester);
    await tapText(tester, 'A01');
    await tapText(tester, 'A01 ile devam et');
    await tapText(tester, 'Rezervasyonu onayla');

    expect(find.text('Rezervasyon için ayrılan süre doldu.'), findsOneWidget);
    expect(find.text('Yeniden yer seç'), findsOneWidget);
    expect(find.byType(QrImageView), findsNothing);
  });

  testWidgets('e-postası doğrulanmamış müşteri rezervasyon yapamaz', (tester) async {
    final server = FakeServer(emailVerified: false);

    await startApp(tester, server);
    await openBooking(tester);

    expect(find.textContaining('doğrulama bağlantısını açın'), findsOneWidget);

    await tapText(tester, 'A01');
    await tester.tap(find.text('A01 ile devam et'));
    await settle(tester);

    expect(server.sent('POST /reservations/holds'), isEmpty);
  });

  testWidgets('uzatma çakışırsa mümkün olan süre önerilir', (tester) async {
    final server = bookingServer()
      ..reply('POST /reservations/17/extend', 409, {
        'message': 'Park yeri başka bir rezervasyon için ayrılmış.',
        'code': 'extension_conflict',
        'max_extra_minutes': 30,
      });

    await startApp(tester, server);
    await tapText(tester, 'Rezervasyon');
    await tapText(tester, 'A01 · 41 DGJ 27');
    await tapText(tester, 'Süreyi uzat');
    await tapText(tester, 'Uzat');

    expect(find.text('Bunun yerine 30 dk uzat'), findsOneWidget);

    server.ok('POST /reservations/17/extend', {
      ...fixture('confirmed'),
      'extension': {
        'additional_estimated_fee': {'formatted': '30,00 TL'},
      },
    });
    await tapText(tester, 'Bunun yerine 30 dk uzat');

    expect(jsonDecode(server.sent('POST /reservations/17/extend').last.body), {'extra_minutes': 30});
    expect(find.textContaining('tahmini ek ücret 30,00 TL'), findsOneWidget);
  });

  testWidgets('süresi çoktan dolmuş rezervasyonda uzatma önerilmez', (tester) async {
    final previous = ReservationDetailViewModel.now;
    ReservationDetailViewModel.now = () => DateTime.utc(2027, 1, 15);
    addTearDown(() => ReservationDetailViewModel.now = previous);

    await startApp(tester, bookingServer());
    await tapText(tester, 'Rezervasyon');
    await tapText(tester, 'A01 · 41 DGJ 27');

    expect(find.text('Süreyi uzat'), findsNothing);
    expect(find.textContaining('süreniz doldu'), findsOneWidget);
  });

  testWidgets('iptal onay ister', (tester) async {
    final server = bookingServer();

    await startApp(tester, server);
    await tapText(tester, 'Rezervasyon');
    await tapText(tester, 'A01 · 41 DGJ 27');
    await tapText(tester, 'Rezervasyonu iptal et');

    expect(server.sent('POST /reservations/17/cancel'), isEmpty);

    await tapText(tester, 'İptal et');

    expect(server.sent('POST /reservations/17/cancel'), hasLength(1));
  });

  testWidgets('bildirime dokununca okundu olur ve rezervasyon açılır', (tester) async {
    final server = bookingServer()..ok('POST /notifications/6/read', fixture('notification_read'));

    await startApp(tester, server);

    final unread = fixture('notifications')['unread_count'] as int;

    expect(find.text('$unread'), findsOneWidget);

    await tester.tap(find.byIcon(Icons.notifications_outlined));
    await settle(tester);
    await tapText(tester, 'Rezervasyon süreniz uzatıldı');

    expect(server.sent('POST /notifications/6/read'), hasLength(1));
    expect(find.byType(QrImageView), findsOneWidget);
  });

  testWidgets('abonelikler panelden açılır', (tester) async {
    await startApp(tester, FakeServer());
    await tapText(tester, 'Aboneliklerim');

    expect(find.text('Aylık abonelik · 1.200,00 TL'), findsOneWidget);
    expect(find.text('Size ayrılan yer: S02'), findsOneWidget);
  });

  testWidgets('oturum düşünce üstteki ekranlar kapanır ve giriş ekranı görünür', (tester) async {
    final server = FakeServer();

    await startApp(tester, server);
    server.reply('GET /subscriptions', 401, {'message': 'Unauthenticated.'});
    await tapText(tester, 'Aboneliklerim');
    await settle(tester);

    expect(find.text('Parolamı unuttum'), findsOneWidget);
    expect(find.textContaining('Oturumunuz sona erdi'), findsOneWidget);
  });

  testWidgets('parola değiştirilir; yanlış mevcut parola alanda gösterilir', (tester) async {
    final server = FakeServer()
      ..reply('POST /auth/password/change', 422, {
        'message': 'x',
        'errors': {
          'current_password': ['Mevcut parola hatalı.'],
        },
      });

    await startApp(tester, server);
    await tapText(tester, 'Hesap');
    await tapText(tester, 'Parola değiştir');
    await tester.enterText(find.byType(TextFormField).at(0), 'Eski-Parola-1');
    await tester.enterText(find.byType(TextFormField).at(1), 'Yeni-Parola-22');
    await tester.enterText(find.byType(TextFormField).at(2), 'baska');
    await tapText(tester, 'Parolayı değiştir');

    expect(find.text('Parolalar eşleşmiyor.'), findsOneWidget);
    expect(server.sent('POST /auth/password/change'), isEmpty);

    await tester.enterText(find.byType(TextFormField).at(2), 'Yeni-Parola-22');
    await tapText(tester, 'Parolayı değiştir');

    expect(find.text('Mevcut parola hatalı.'), findsOneWidget);

    server.ok('POST /auth/password/change', {'message': 'x'});
    await tapText(tester, 'Parolayı değiştir');

    expect(jsonDecode(server.sent('POST /auth/password/change').last.body), {
      'current_password': 'Eski-Parola-1',
      'password': 'Yeni-Parola-22',
      'password_confirmation': 'Yeni-Parola-22',
    });
    expect(find.textContaining('Parolanız değişti'), findsOneWidget);
  });

  testWidgets('teslim yetkilisi eklenir ve kaldırılır', (tester) async {
    final server = FakeServer()..reply('POST /authorized-pickups', 201, {'data': <String, Object>{}});

    await startApp(tester, server);
    await tapText(tester, 'Hesap');
    await tapText(tester, 'Teslim yetkililerim');

    expect(find.text('Henüz kimseyi yetkilendirmediniz.'), findsOneWidget);

    await tapText(tester, 'Kişi ekle');
    await tester.enterText(find.byType(TextFormField).at(0), 'Ayşe Kaya');
    server.ok('GET /authorized-pickups', {
      'data': [
        {'id': 3, 'name': 'Ayşe Kaya', 'phone': null, 'relation': 'Eşim', 'vehicle': null, 'valid_until': null},
      ],
    });
    await tapText(tester, 'Ekle');

    expect(jsonDecode(server.sent('POST /authorized-pickups').single.body)['name'], 'Ayşe Kaya');
    expect(find.text('Bütün araçlarım'), findsOneWidget);
    expect(find.text('Süresiz'), findsOneWidget);

    server.ok('DELETE /authorized-pickups/3', {'data': <String, Object>{}});
    await tester.tap(find.byIcon(Icons.delete_outline));
    await settle(tester);

    expect(server.sent('DELETE /authorized-pickups/3'), isEmpty);

    await tapText(tester, 'Yetkiyi kaldır');

    expect(server.sent('DELETE /authorized-pickups/3'), hasLength(1));
  });

  testWidgets('hesap parola ve onayla silinir, giriş ekranına dönülür', (tester) async {
    final server = FakeServer()
      ..reply('POST /account/delete', 409, {'message': 'Aktif rezervasyonunuz varken hesap silinemez.'});

    await startApp(tester, server);
    await tapText(tester, 'Hesap');
    await tapText(tester, 'Hesabımı sil');
    await tester.enterText(find.byType(TextFormField), 'Demo-Parola-1');
    await tapText(tester, 'Hesabımı sil');

    expect(server.sent('POST /account/delete'), isEmpty);

    await tapText(tester, 'Kalıcı olarak sil');

    expect(find.text('Aktif rezervasyonunuz varken hesap silinemez.'), findsOneWidget);

    server.ok('POST /account/delete', {'message': 'x'});
    await tapText(tester, 'Hesabımı sil');
    await tapText(tester, 'Kalıcı olarak sil');
    await settle(tester);

    expect(find.text('Hesabınız silindi.'), findsOneWidget);
    expect(find.text('Parolamı unuttum'), findsOneWidget);
  });

  testWidgets('parola sıfırlama bağlantısı istenir', (tester) async {
    final server = FakeServer()..ok('POST /auth/password/forgot', {'message': 'x'});

    await startApp(tester, server, signedIn: false);
    await tapText(tester, 'Parolamı unuttum');
    await tester.enterText(find.byType(TextFormField), 'ali@example.com');
    await tapText(tester, 'Bağlantı gönder');

    expect(jsonDecode(server.sent('POST /auth/password/forgot').single.body), {'email': 'ali@example.com'});
    expect(find.textContaining('sıfırlama bağlantısını gönderdik'), findsOneWidget);
  });

  for (final (brightness, icons) in [(Brightness.light, Brightness.dark), (Brightness.dark, Brightness.light)]) {
    testWidgets('saat ve pil simgeleri zeminde okunur: ${brightness.name}', (tester) async {
      tester.platformDispatcher.platformBrightnessTestValue = brightness;
      addTearDown(tester.platformDispatcher.clearAllTestValues);

      await startApp(tester, bookingServer());

      // Panelin üstü iki temada da koyu asfalttır; diğer sekmeler temanın zeminindedir.
      expect(SystemChrome.latestStyle?.statusBarIconBrightness, Brightness.light);

      await tapText(tester, 'Hesap');

      expect(SystemChrome.latestStyle?.statusBarIconBrightness, icons);
    });
  }

  for (final (name, scale, brightness) in [
    ('büyük yazı', 2.0, Brightness.light),
    ('koyu tema', 1.0, Brightness.dark),
  ]) {
    testWidgets('ekranlar taşmadan çizilir: $name', (tester) async {
      tester.platformDispatcher
        ..textScaleFactorTestValue = scale
        ..platformBrightnessTestValue = brightness;
      addTearDown(tester.platformDispatcher.clearAllTestValues);

      await startApp(tester, bookingServer());
      await tapText(tester, 'Rezervasyon');
      await tapText(tester, 'Otopark');
      await tester.tap(find.text('Merkez Katlı Otopark').last);
      await settle(tester);
      await tapText(tester, 'A01');
      await tester.binding.handlePopRoute();
      await settle(tester);
      await tapText(tester, 'Hesap');
      await tapText(tester, 'Teslim yetkililerim');
      await tapText(tester, 'Kişi ekle');

      expect(tester.takeException(), isNull);
    });
  }
}
