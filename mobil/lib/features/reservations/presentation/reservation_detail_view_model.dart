import 'package:flutter/foundation.dart';

import '../../../core/mvvm/safe_change_notifier.dart';
import '../../../core/network/api_exception.dart';
import '../data/models/reservation.dart';
import '../data/reservation_repository.dart';

/// Uzatma reddedildiğinde gösterilecek neden ve hâlâ mümkün olan en uzun süre.
class ExtensionFailure {
  const ExtensionFailure({required this.message, this.maxExtraMinutes = 0});

  final String message;
  final int maxExtraMinutes;
}

class ReservationDetailViewModel extends SafeChangeNotifier {
  ReservationDetailViewModel(this._repository, this.id, {required this.onChanged});

  static const minExtension = 15;

  /// Kullanıcıya sunulan uzatma süreleri (dakika).
  static const extensionOptions = [15, 30, 60, 120, 180, 240];

  /// Testlerde sabit bir an verilebilsin diye ayrıdır.
  @visibleForTesting
  static DateTime Function() now = DateTime.now;

  final ReservationRepository _repository;
  final int id;

  /// Rezervasyon uzatılınca veya iptal edilince listelerin tazelenmesi için.
  final void Function() onChanged;

  Reservation? _reservation;
  String? _error;
  bool _busy = false;

  Reservation? get reservation => _reservation;

  String? get error => _error;

  /// Bitişi geçmişte kalmayacak süreler. Süresi çoktan dolmuş rezervasyonda boş döner.
  List<int> get availableExtensions {
    final reservation = _reservation;

    if (reservation == null || !reservation.isActive) {
      return const [];
    }

    return [
      for (final option in extensionOptions)
        if (reservation.endsAt.add(Duration(minutes: option)).isAfter(now())) option,
    ];
  }

  /// İptal veya uzatma isteği sürüyor.
  bool get busy => _busy;

  Future<void> load() async {
    _error = null;
    notifyListeners();

    try {
      _reservation = await _repository.show(id);
    } on ApiException catch (e) {
      _error = e.displayMessage;
    }

    notifyListeners();
  }

  /// Başarılıysa null; değilse hata mesajı.
  Future<String?> cancel() async {
    if (_busy) {
      return null;
    }

    _setBusy(true);

    try {
      _reservation = await _repository.cancel(id);
      onChanged();

      return null;
    } on ApiException catch (e) {
      return e.displayMessage;
    } finally {
      _setBusy(false);
    }
  }

  /// Başarılıysa (sonuç, null); değilse (null, neden).
  Future<(ExtensionResult?, ExtensionFailure?)> extend(int minutes) async {
    _setBusy(true);

    try {
      final result = await _repository.extend(id, minutes);

      _reservation = result.reservation;
      onChanged();

      return (result, null);
    } on ApiException catch (e) {
      final max = e.data['max_extra_minutes'];

      // Sunucu en az 15 dakikalık uzatma kabul eder; daha kısa boşluk önerilmez.
      return (
        null,
        ExtensionFailure(
          message: e.displayMessage,
          maxExtraMinutes: max is int && max >= minExtension && max < minutes ? max : 0,
        ),
      );
    } finally {
      _setBusy(false);
    }
  }

  void _setBusy(bool value) {
    _busy = value;
    notifyListeners();
  }
}
