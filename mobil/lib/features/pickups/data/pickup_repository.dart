import '../../../core/network/api_client.dart';
import 'models/authorized_pickup.dart';

class PickupRepository {
  PickupRepository(this._api);

  final ApiClient _api;

  Future<List<AuthorizedPickup>> list() async {
    final json = await _api.get('/authorized-pickups');
    final data = json['data'] as List<dynamic>? ?? const [];

    return data.map((item) => AuthorizedPickup.fromJson(item as Map<String, dynamic>)).toList();
  }

  Future<void> create({
    required String name,
    String? phone,
    String? relation,
    int? vehicleId,
    DateTime? validUntil,
  }) async {
    await _api.post(
      '/authorized-pickups',
      body: {
        'name': name,
        'phone': phone,
        'relation': relation,
        'vehicle_id': vehicleId,
        'valid_until': validUntil?.toUtc().toIso8601String(),
      },
    );
  }

  Future<void> revoke(int id) async {
    await _api.delete('/authorized-pickups/$id');
  }
}
