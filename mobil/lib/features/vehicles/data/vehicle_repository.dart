import '../../../core/network/api_client.dart';
import 'models/vehicle.dart';

class VehicleRepository {
  VehicleRepository(this._api);

  final ApiClient _api;

  Future<List<Vehicle>> list() async {
    final json = await _api.get('/vehicles');
    final data = json['data'] as List<dynamic>? ?? const [];

    return data.map((item) => Vehicle.fromJson(item as Map<String, dynamic>)).toList();
  }

  Future<Vehicle> create({required String plate, String? brand, String? model, String? color}) async {
    final json = await _api.post('/vehicles', body: {'plate': plate, 'brand': brand, 'model': model, 'color': color});

    return Vehicle.fromJson(json['data'] as Map<String, dynamic>);
  }

  /// Plaka sonradan değiştirilemez; yalnızca marka, model ve renk güncellenir.
  Future<Vehicle> update(int id, {String? brand, String? model, String? color}) async {
    final json = await _api.patch('/vehicles/$id', body: {'brand': brand, 'model': model, 'color': color});

    return Vehicle.fromJson(json['data'] as Map<String, dynamic>);
  }

  Future<void> delete(int id) async {
    await _api.delete('/vehicles/$id');
  }
}
