import 'package:flutter/foundation.dart';

/// Ekran kapandıktan sonra gelen geç yanıtlar ("dispose edilmiş nesne") hata vermesin diye
/// bildirimi susturan ChangeNotifier. Tüm ViewModel'ler bundan türer.
class SafeChangeNotifier extends ChangeNotifier {
  bool _disposed = false;

  bool get isDisposed => _disposed;

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }

  @override
  void notifyListeners() {
    if (!_disposed) {
      super.notifyListeners();
    }
  }
}
