import '../network/api_exception.dart';
import 'safe_change_notifier.dart';

/// Formların ortak durumu: gönderiliyor, genel hata ve alan hataları.
abstract class FormViewModel extends SafeChangeNotifier {
  bool _busy = false;
  String? _error;
  Map<String, List<String>> _fieldErrors = const {};

  bool get busy => _busy;

  /// Alanlara bağlanmayan genel hata.
  String? get error => _error;

  String? fieldError(String field) {
    final list = _fieldErrors[field];

    return list == null || list.isEmpty ? null : list.first;
  }

  Future<void> run(Future<void> Function() action) async {
    if (_busy) {
      return;
    }

    _busy = true;
    _error = null;
    _fieldErrors = const {};
    notifyListeners();

    try {
      await action();
    } on ApiException catch (e) {
      _fieldErrors = e.errors;
      _error = e.errors.isEmpty ? e.message : null;
    } finally {
      _busy = false;
      notifyListeners();
    }
  }
}
