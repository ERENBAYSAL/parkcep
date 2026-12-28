import '../../../core/mvvm/safe_change_notifier.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/utils/formatters.dart';
import '../../reservations/data/models/reservation.dart';
import '../../reservations/data/reservation_repository.dart';
import '../../vehicles/data/models/vehicle.dart';
import '../data/lot_repository.dart';
import '../data/models/availability.dart';
import '../data/models/parking_lot.dart';

/// Rezervasyon ekranı: zaman seçimi, boş yerler, araç ve yerin geçici olarak ayrılması.
///
/// [start] Türkiye duvar saatidir; sunucuya gönderilirken UTC'ye çevrilir.
class BookingViewModel extends SafeChangeNotifier {
  BookingViewModel({
    required this.lot,
    required this._lots,
    required this._reservations,
    DateTime Function()? now,
  })  : _now = now ?? Formatters.nowIstanbul {
    _start = nextQuarter(_now());
    _duration = lot.settings.defaultDuration;
  }

  final ParkingLot lot;
  final LotRepository _lots;
  final ReservationRepository _reservations;
  final DateTime Function() _now;

  late DateTime _start;
  int? _duration;
  Availability? _availability;
  SpotAvailability? _spot;
  Vehicle? _vehicle;
  bool _loading = false;
  bool _holding = false;
  String? _error;
  int _generation = 0;

  DateTime get start => _start;

  int? get duration => _duration;

  Availability? get availability => _availability;

  SpotAvailability? get spot => _spot;

  Vehicle? get vehicle => _vehicle;

  bool get loading => _loading;

  bool get holding => _holding;

  String? get error => _error;

  DateTime get startUtc => Formatters.istanbulToUtc(_start);

  DateTime get endUtc => startUtc.add(Duration(minutes: _duration ?? 0));

  DateTime get today {
    final now = _now();

    return DateTime(now.year, now.month, now.day);
  }

  DateTime get lastDate => today.add(Duration(days: lot.settings.maxAdvanceDays));

  bool get canHold => _spot != null && _vehicle != null && _duration != null && !_loading && !_holding;

  /// 10:07 -> 10:15; 10:15 -> 10:15.
  static DateTime nextQuarter(DateTime moment) {
    final base = DateTime(moment.year, moment.month, moment.day, moment.hour, moment.minute);
    final extra = (15 - base.minute % 15) % 15;

    return base.add(Duration(minutes: extra));
  }

  void setStart(DateTime value) {
    _start = value;
    refresh();
  }

  void setDuration(int minutes) {
    _duration = minutes;
    refresh();
  }

  void selectSpot(SpotAvailability spot) {
    if (spot.available && !_holding) {
      _spot = spot;
      _error = null;
      notifyListeners();
    }
  }

  void selectVehicle(Vehicle? vehicle) {
    _vehicle = vehicle;
    notifyListeners();
  }

  /// Seçilen aralığın boş yerlerini getirir. Seçili yer hâlâ boşsa korunur.
  Future<void> refresh({bool keepError = false}) async {
    if (_duration == null) {
      return;
    }

    final generation = ++_generation;

    _loading = true;

    if (!keepError) {
      _error = null;
    }

    notifyListeners();

    try {
      final result = await _lots.availability(lot.id, startUtc, endUtc);

      if (generation != _generation) {
        return;
      }

      final selected = result.spots.where((s) => s.id == _spot?.id && s.available);

      _availability = result;
      _spot = selected.isEmpty ? null : selected.first;
    } on ApiException catch (e) {
      if (generation != _generation) {
        return;
      }

      _availability = null;
      _spot = null;
      _error = e.displayMessage;
    }

    _loading = false;
    notifyListeners();
  }

  /// Yeri geçici olarak ayırır. Başarısızsa null döner ve [error] dolar.
  Future<Reservation?> hold() async {
    if (!canHold) {
      return null;
    }

    _holding = true;
    _error = null;
    notifyListeners();

    try {
      return await _reservations.hold(
        lotId: lot.id,
        spotId: _spot!.id,
        vehicleId: _vehicle!.id,
        start: startUtc,
        end: endUtc,
      );
    } on ApiException catch (e) {
      _error = e.displayMessage;

      // Yer bu arada doldu veya otopark kapandı: güncel planı göster.
      if (e.statusCode == 409) {
        await refresh(keepError: true);
      }

      return null;
    } finally {
      _holding = false;
      notifyListeners();
    }
  }
}
