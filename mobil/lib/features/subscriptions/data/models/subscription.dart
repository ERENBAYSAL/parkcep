class Subscription {
  const Subscription({
    required this.id,
    required this.status,
    required this.expiringSoon,
    required this.period,
    required this.startsAt,
    required this.endsAt,
    required this.plate,
    required this.price,
    required this.lotName,
    this.spotCode,
  });

  factory Subscription.fromJson(Map<String, dynamic> json) {
    return Subscription(
      id: json['id'] as int,
      status: json['status'] as String,
      expiringSoon: json['expiring_soon'] as bool? ?? false,
      period: json['period'] as String,
      startsAt: DateTime.parse(json['starts_at'] as String),
      endsAt: DateTime.parse(json['ends_at'] as String),
      plate: (json['plate_formatted'] ?? json['plate']) as String,
      price: json['formatted'] as String,
      lotName: (json['parking_lot'] as Map<String, dynamic>?)?['name'] as String? ?? 'Otopark',
      spotCode: (json['parking_spot'] as Map<String, dynamic>?)?['code'] as String?,
    );
  }

  final int id;

  /// active, upcoming, expired, cancelled
  final String status;
  final bool expiringSoon;

  /// day, week, month
  final String period;
  final DateTime startsAt;
  final DateTime endsAt;
  final String plate;
  final String price;
  final String lotName;

  /// Sabit yer aboneliğinde yerin kodu; genel kullanımda null.
  final String? spotCode;

  bool get isActive => status == 'active';

  String get statusLabel => switch (status) {
        'active' => expiringSoon ? 'Yakında bitiyor' : 'Aktif',
        'upcoming' => 'Başlayacak',
        'cancelled' => 'İptal edildi',
        _ => 'Sona erdi',
      };

  String get periodLabel => switch (period) {
        'day' => 'Günlük',
        'week' => 'Haftalık',
        'month' => 'Aylık',
        _ => period,
      };
}
