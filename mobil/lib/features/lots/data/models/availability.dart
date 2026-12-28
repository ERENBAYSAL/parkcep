/// Seçilen aralıkta otoparktaki yerlerin durumu.
class Availability {
  const Availability({
    required this.lotClosed,
    required this.outsideHours,
    required this.availableSpots,
    required this.totalSpots,
    required this.spots,
  });

  factory Availability.fromJson(Map<String, dynamic> json) {
    return Availability(
      lotClosed: json['lot_closed'] as bool? ?? false,
      outsideHours: json['outside_hours'] as bool? ?? false,
      availableSpots: json['available_spots'] as int? ?? 0,
      totalSpots: json['total_spots'] as int? ?? 0,
      spots: (json['spots'] as List<dynamic>? ?? const [])
          .map((spot) => SpotAvailability.fromJson(spot as Map<String, dynamic>))
          .toList(),
    );
  }

  final bool lotClosed;
  final bool outsideHours;
  final int availableSpots;
  final int totalSpots;
  final List<SpotAvailability> spots;

  /// Hiç yer sunulamıyorsa nedeni; yer varsa null.
  String? get blockedReason {
    if (lotClosed) return 'Otopark seçtiğiniz aralıkta geçici olarak kapalı.';
    if (outsideHours) return 'Seçtiğiniz aralık otoparkın çalışma saatleri dışında.';
    if (totalSpots == 0) return 'Bu otoparkta henüz park yeri tanımlanmamış.';
    if (availableSpots == 0) return 'Seçtiğiniz aralıkta boş yer yok. Başka bir saat deneyin.';

    return null;
  }
}

class SpotAvailability {
  const SpotAvailability({required this.id, required this.code, required this.available, this.row, this.col});

  factory SpotAvailability.fromJson(Map<String, dynamic> json) {
    return SpotAvailability(
      id: json['id'] as int,
      code: json['code'] as String,
      available: json['available'] as bool? ?? false,
      row: json['grid_row'] as int?,
      col: json['grid_col'] as int?,
    );
  }

  final int id;
  final String code;

  /// Seçilen aralıkta rezerve edilebilir mi (yerin şu anki doluluğundan bağımsızdır).
  final bool available;
  final int? row;
  final int? col;
}
