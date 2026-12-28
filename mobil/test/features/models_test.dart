import 'package:flutter_test/flutter_test.dart';
import 'package:park_yonetim_mobile/core/network/page_result.dart';
import 'package:park_yonetim_mobile/core/utils/formatters.dart';
import 'package:park_yonetim_mobile/features/lots/data/models/availability.dart';
import 'package:park_yonetim_mobile/features/lots/data/models/parking_lot.dart';
import 'package:park_yonetim_mobile/features/notifications/data/models/app_notification.dart';
import 'package:park_yonetim_mobile/features/reservations/data/models/reservation.dart';
import 'package:park_yonetim_mobile/features/subscriptions/data/models/subscription.dart';

import '../support/fake_server.dart';

ReservationSettings settings({bool isFixed = false, int min = 30, int max = 1440, List<int> fixed = const []}) =>
    ReservationSettings(
      isFixed: isFixed,
      minMinutes: min,
      maxMinutes: max,
      fixedDurations: fixed,
      graceMinutes: 15,
      cancellationCutoffMinutes: 60,
      maxAdvanceDays: 30,
    );

void main() {
  test('otoparklar sunucu yanıtından okunur', () {
    final lots = PageResult.fromJson(fixture('lots'), ParkingLot.fromJson);
    final lot = lots.items.first;

    expect(lots.items, hasLength(2));
    expect(lots.hasMore, isFalse);
    expect(lot.name, 'Merkez Katlı Otopark');
    expect(lot.hours.always, isTrue);
    expect(lot.tariff!.headline, '60,00 TL / saat');
    expect(lot.tariff!.details, 'İlk 15 dakika ücretsiz · 24 saatte en fazla 400,00 TL');
  });

  test('yer durumu ve gösterilemeyen aralığın nedeni', () {
    final availability = Availability.fromJson(fixture('availability'));

    expect(availability.availableSpots, availability.spots.where((s) => s.available).length);
    expect(availability.blockedReason, isNull);

    final closed = Availability.fromJson({...fixture('availability'), 'lot_closed': true});

    expect(closed.blockedReason, contains('geçici olarak kapalı'));
  });

  test('süre seçenekleri otoparkın kurallarına uyar', () {
    expect(settings(min: 45, max: 200).durationOptions, [45, 60, 90, 120, 180, 200]);
    expect(settings(isFixed: true, fixed: [240, 60]).durationOptions, [60, 240]);
    expect(settings(isFixed: true, fixed: [240, 60]).defaultDuration, 60);
    expect(settings(isFixed: true).defaultDuration, isNull);
  });

  test('onaylı rezervasyon QR kodunu taşır', () {
    final r = Reservation.fromJson(fixture('confirmed')['data'] as Map<String, dynamic>);

    expect(r.status, ReservationStatus.confirmed);
    expect(r.qrCode, startsWith('PKY1.'));
    expect(r.canCancel, isTrue);
    expect(r.durationMinutes, 120);
    expect(ReservationStatus.parse('no_show'), ReservationStatus.noShow);
    expect(ReservationStatus.parse('in_progress'), ReservationStatus.inProgress);
  });

  test('abonelik ve bildirimler okunur; boş içerik dizi gelse de bozulmaz', () {
    final subscription = PageResult.fromJson(fixture('subscriptions'), Subscription.fromJson).items.first;

    expect(subscription.periodLabel, 'Aylık');
    expect(subscription.spotCode, 'S02');

    final notification = AppNotification.fromJson({
      'id': 1, 'type': 'x', 'title': 'Başlık', 'body': '', 'data': <dynamic>[], 'read': false, 'created_at': null, //
    });

    expect(notification.reservationId, isNull);
  });

  test('aralık ve süre metinleri Türkiye saatiyle yazılır', () {
    final start = DateTime.utc(2026, 12, 29, 8);

    expect(Formatters.range(start, DateTime.utc(2026, 12, 29, 10)), '29 Aralık, 11:00 – 13:00');
    expect(Formatters.range(start, DateTime.utc(2026, 12, 29, 22)), '29 Aralık, 11:00 – 30 Aralık, 01:00');
    expect(Formatters.duration(90), '1 sa 30 dk');
    expect(Formatters.duration(1440), '1 gün');
  });
}
