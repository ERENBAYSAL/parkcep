enum ReservationStatus {
  held('Onay bekliyor'),
  confirmed('Onaylı'),
  inProgress('Devam ediyor'),
  completed('Tamamlandı'),
  cancelled('İptal edildi'),
  noShow('Gelinmedi'),
  expired('Süresi doldu');

  const ReservationStatus(this.label);

  final String label;

  /// Sunucudaki karşılığı ("in_progress", "no_show").
  String get apiValue => switch (this) {
        ReservationStatus.inProgress => 'in_progress',
        ReservationStatus.noShow => 'no_show',
        _ => name,
      };

  static ReservationStatus parse(String value) =>
      ReservationStatus.values.firstWhere((s) => s.apiValue == value, orElse: () => ReservationStatus.expired);
}

class Reservation {
  const Reservation({
    required this.id,
    required this.status,
    required this.startsAt,
    required this.endsAt,
    required this.lotName,
    required this.spotCode,
    required this.plate,
    this.holdExpiresAt,
    this.estimatedFee,
    this.discount,
    this.qrCode,
    this.qrValidFrom,
    this.qrValidUntil,
    this.canCancel = false,
    this.cancelDeadline,
  });

  factory Reservation.fromJson(Map<String, dynamic> json) {
    final vehicle = json['vehicle'] as Map<String, dynamic>? ?? const {};
    final fee = json['estimated_fee'] as Map<String, dynamic>?;
    final campaign = fee?['campaign'] as Map<String, dynamic>?;

    return Reservation(
      id: json['id'] as int,
      status: ReservationStatus.parse(json['status'] as String),
      startsAt: DateTime.parse(json['starts_at'] as String),
      endsAt: DateTime.parse(json['ends_at'] as String),
      lotName: (json['parking_lot'] as Map<String, dynamic>?)?['name'] as String? ?? 'Otopark',
      spotCode: (json['parking_spot'] as Map<String, dynamic>?)?['code'] as String? ?? '—',
      plate: (vehicle['plate_formatted'] ?? vehicle['plate'] ?? '') as String,
      holdExpiresAt: _date(json['hold_expires_at']),
      estimatedFee: fee?['formatted'] as String?,
      discount: campaign == null ? null : FeeDiscount.fromJson(campaign),
      qrCode: json['qr_code'] as String?,
      qrValidFrom: _date(json['qr_valid_from']),
      qrValidUntil: _date(json['qr_valid_until']),
      canCancel: json['can_cancel'] as bool? ?? false,
      cancelDeadline: _date(json['cancel_deadline']),
    );
  }

  final int id;
  final ReservationStatus status;
  final DateTime startsAt;
  final DateTime endsAt;
  final String lotName;
  final String spotCode;
  final String plate;
  final DateTime? holdExpiresAt;

  /// Tahmini ücret (bağlayıcı değildir); tarife yoksa null.
  final String? estimatedFee;

  /// Tahmini ücrete yansıyan kampanya; yoksa null.
  final FeeDiscount? discount;

  /// Yalnızca onaylı rezervasyonda gelir.
  final String? qrCode;
  final DateTime? qrValidFrom;
  final DateTime? qrValidUntil;
  final bool canCancel;
  final DateTime? cancelDeadline;

  bool get isActive => status == ReservationStatus.confirmed || status == ReservationStatus.inProgress;

  int get durationMinutes => endsAt.difference(startsAt).inMinutes;

  static DateTime? _date(Object? value) => value is String ? DateTime.parse(value) : null;
}

class FeeDiscount {
  const FeeDiscount({required this.name, required this.gross, required this.amount});

  factory FeeDiscount.fromJson(Map<String, dynamic> json) => FeeDiscount(
    name: json['name'] as String,
    gross: json['gross_formatted'] as String,
    amount: json['discount_formatted'] as String,
  );

  final String name;

  /// İndirimden önceki tutar.
  final String gross;
  final String amount;
}

/// Uzatma sonucu: güncel rezervasyon ve varsa tahmini ek ücret.
class ExtensionResult {
  const ExtensionResult({required this.reservation, this.additionalFee});

  final Reservation reservation;
  final String? additionalFee;
}
