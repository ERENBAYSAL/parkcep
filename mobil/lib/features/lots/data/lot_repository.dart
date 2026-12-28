import '../../../core/network/api_client.dart';
import '../../../core/network/page_result.dart';
import 'models/availability.dart';
import 'models/parking_lot.dart';

class LotRepository {
  LotRepository(this._api);

  final ApiClient _api;

  Future<PageResult<ParkingLot>> list({int page = 1, String search = ''}) async {
    final json = await _api.get('/lots', query: {'page': '$page', if (search.isNotEmpty) 'search': search});

    return PageResult.fromJson(json, ParkingLot.fromJson);
  }

  /// [start] ve [end] UTC olmalıdır.
  Future<Availability> availability(int lotId, DateTime start, DateTime end) async {
    final json = await _api.get('/lots/$lotId/availability', query: {
      'starts_at': start.toUtc().toIso8601String(),
      'ends_at': end.toUtc().toIso8601String(),
    });

    return Availability.fromJson(json);
  }
}
