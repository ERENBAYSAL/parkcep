import '../../../core/mvvm/safe_change_notifier.dart';
import '../../../core/network/api_exception.dart';
import '../data/models/vehicle.dart';
import '../data/vehicle_repository.dart';

class VehiclesViewModel extends SafeChangeNotifier {
  VehiclesViewModel(this._repository);

  final VehicleRepository _repository;

  List<Vehicle> _items = const [];
  bool _loading = false;
  bool _loaded = false;
  String? _error;

  List<Vehicle> get items => _items;

  bool get loading => _loading;

  bool get loaded => _loaded;

  String? get error => _error;

  Future<void> load({bool force = false}) async {
    if (_loading || (_loaded && !force)) {
      return;
    }

    _loading = true;
    _error = null;
    notifyListeners();

    try {
      _items = await _repository.list();
      _loaded = true;
    } on ApiException catch (e) {
      _error = e.displayMessage;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  /// Kaydeder. Başarılıysa null; değilse formda gösterilecek [ApiException] döner.
  Future<ApiException?> save({
    Vehicle? existing,
    required String plate,
    String? brand,
    String? model,
    String? color,
  }) async {
    try {
      if (existing == null) {
        await _repository.create(plate: plate, brand: brand, model: model, color: color);
      } else {
        await _repository.update(existing.id, brand: brand, model: model, color: color);
      }

      await load(force: true);

      return null;
    } on ApiException catch (e) {
      return e;
    }
  }

  /// Siler. Başarılıysa null; değilse hata mesajı döner.
  Future<String?> remove(Vehicle vehicle) async {
    try {
      await _repository.delete(vehicle.id);
      await load(force: true);

      return null;
    } on ApiException catch (e) {
      return e.displayMessage;
    }
  }
}
