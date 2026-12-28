import '../../../core/mvvm/form_view_model.dart';
import '../../../core/mvvm/safe_change_notifier.dart';
import '../../../core/network/api_exception.dart';
import '../data/models/authorized_pickup.dart';
import '../data/pickup_repository.dart';

class PickupsViewModel extends SafeChangeNotifier {
  PickupsViewModel(this._repository);

  final PickupRepository _repository;

  List<AuthorizedPickup> _items = const [];
  bool _loaded = false;
  String? _error;

  List<AuthorizedPickup> get items => _items;

  bool get loaded => _loaded;

  String? get error => _error;

  Future<void> load() async {
    _error = null;

    try {
      _items = await _repository.list();
      _loaded = true;
    } on ApiException catch (e) {
      _error = e.displayMessage;
    }

    notifyListeners();
  }

  /// Başarılıysa null; değilse hata mesajı.
  Future<String?> revoke(AuthorizedPickup pickup) async {
    try {
      await _repository.revoke(pickup.id);
      await load();

      return null;
    } on ApiException catch (e) {
      return e.displayMessage;
    }
  }
}

class PickupFormViewModel extends FormViewModel {
  PickupFormViewModel(this._repository);

  final PickupRepository _repository;

  Future<bool> submit({
    required String name,
    String? phone,
    String? relation,
    int? vehicleId,
    DateTime? validUntil,
  }) async {
    var saved = false;

    await run(() async {
      await _repository.create(
        name: name,
        phone: phone,
        relation: relation,
        vehicleId: vehicleId,
        validUntil: validUntil,
      );
      saved = true;
    });

    return saved;
  }
}
