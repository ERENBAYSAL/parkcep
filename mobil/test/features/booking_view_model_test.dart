import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:park_yonetim_mobile/core/network/api_client.dart';
import 'package:park_yonetim_mobile/features/lots/data/lot_repository.dart';
import 'package:park_yonetim_mobile/features/lots/data/models/parking_lot.dart';
import 'package:park_yonetim_mobile/features/lots/presentation/booking_view_model.dart';
import 'package:park_yonetim_mobile/features/reservations/data/reservation_repository.dart';
import 'package:park_yonetim_mobile/features/vehicles/data/models/vehicle.dart';

import '../support/fake_server.dart';

http.Response json(Object body, [int status = 200]) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json'});

BookingViewModel build(Future<http.Response> Function(http.Request) handler) {
  final api = ApiClient(baseUrl: 'http://sunucu', readToken: () async => 't', client: MockClient(handler));
  final lots = fixture('lots')['data'] as List<dynamic>;

  return BookingViewModel(
    lot: ParkingLot.fromJson(lots.first as Map<String, dynamic>),
    lots: LotRepository(api),
    reservations: ReservationRepository(api),
    now: () => DateTime.utc(2026, 12, 29, 10, 7),
  );
}

void main() {
  final vehicle = Vehicle.fromJson((fixture('vehicles')['data'] as List).first as Map<String, dynamic>);

  test('başlangıç sonraki çeyrek saate yuvarlanır ve sunucuya UTC gider', () async {
    late Uri seen;
    final viewModel = build((request) async {
      seen = request.url;

      return json(fixture('availability'));
    });

    await viewModel.refresh();

    expect(seen.queryParameters['starts_at'], '2026-12-29T07:15:00.000Z');
    expect(seen.queryParameters['ends_at'], '2026-12-29T09:15:00.000Z');
    expect(BookingViewModel.nextQuarter(DateTime(2026, 12, 31, 23, 50)), DateTime(2027));
  });

  test('geç gelen eski yanıt yeni seçimin üstüne yazılmaz', () async {
    final first = Completer<http.Response>();
    var calls = 0;
    final viewModel = build((_) async {
      calls++;

      return calls == 1 ? first.future : json({...fixture('availability'), 'available_spots': 3});
    });

    final old = viewModel.refresh();

    await Future<void>.delayed(Duration.zero);
    viewModel.setDuration(60);
    await Future<void>.delayed(const Duration(milliseconds: 20));
    first.complete(json({...fixture('availability'), 'available_spots': 99}));
    await old;

    expect(viewModel.availability!.availableSpots, 3);
    expect(viewModel.loading, isFalse);
  });

  test('yer başkasına giderse neden gösterilir ve plan tazelenir', () async {
    var held = false;
    final viewModel = build((request) async {
      if (request.method == 'POST') {
        held = true;

        return json({'message': 'Seçilen park yeri bu aralıkta müsait değil.', 'code': 'spot_unavailable'}, 409);
      }

      final body = fixture('availability');

      if (held) {
        ((body['spots'] as List).first as Map)['available'] = false;
      }

      return json(body);
    });

    await viewModel.refresh();
    viewModel
      ..selectVehicle(vehicle)
      ..selectSpot(viewModel.availability!.spots.first);

    expect(viewModel.canHold, isTrue);
    expect(await viewModel.hold(), isNull);
    expect(viewModel.error, contains('müsait değil'));
    expect(viewModel.spot, isNull);
    expect(viewModel.canHold, isFalse);
  });

  test('dolu yer seçilemez', () async {
    final viewModel = build((_) async => json(fixture('availability')));

    await viewModel.refresh();
    viewModel.selectSpot(viewModel.availability!.spots.firstWhere((s) => !s.available));

    expect(viewModel.spot, isNull);
  });
}
