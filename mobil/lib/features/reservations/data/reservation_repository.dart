import '../../../core/network/api_client.dart';
import '../../../core/network/page_result.dart';
import 'models/reservation.dart';

class ReservationRepository {
  ReservationRepository(this._api);

  final ApiClient _api;

  Future<PageResult<Reservation>> list({int page = 1, ReservationStatus? status}) async {
    final json = await _api.get('/reservations', query: {
      'page': '$page',
      if (status != null) 'status': status.apiValue,
    });

    return PageResult.fromJson(json, Reservation.fromJson);
  }

  Future<Reservation> show(int id) async => _single(await _api.get('/reservations/$id'));

  /// Yeri kısa süreliğine (5 dakika) ayırır; [confirm] ile kesinleşir.
  Future<Reservation> hold({
    required int lotId,
    required int spotId,
    required int vehicleId,
    required DateTime start,
    required DateTime end,
  }) async {
    return _single(await _api.post('/reservations/holds', body: {
      'parking_lot_id': lotId,
      'parking_spot_id': spotId,
      'vehicle_id': vehicleId,
      'starts_at': start.toUtc().toIso8601String(),
      'ends_at': end.toUtc().toIso8601String(),
    }));
  }

  Future<Reservation> confirm(int id) async => _single(await _api.post('/reservations/$id/confirm'));

  Future<Reservation> cancel(int id) async => _single(await _api.post('/reservations/$id/cancel'));

  Future<ExtensionResult> extend(int id, int extraMinutes) async {
    final json = await _api.post('/reservations/$id/extend', body: {'extra_minutes': extraMinutes});
    final extension = json['extension'] as Map<String, dynamic>?;
    final fee = extension?['additional_estimated_fee'] as Map<String, dynamic>?;

    return ExtensionResult(reservation: _single(json), additionalFee: fee?['formatted'] as String?);
  }

  Reservation _single(Map<String, dynamic> json) => Reservation.fromJson(json['data'] as Map<String, dynamic>);
}
