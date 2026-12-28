import '../../../../core/utils/formatters.dart';

/// Müşteriye gösterilen otopark: rezervasyon kuralları, çalışma saatleri ve güncel tarife.
class ParkingLot {
  const ParkingLot({
    required this.id,
    required this.name,
    required this.settings,
    required this.hours,
    this.address,
    this.businessName,
    this.tariff,
    this.campaigns = const [],
  });

  factory ParkingLot.fromJson(Map<String, dynamic> json) {
    final tariff = json['tariff'] as Map<String, dynamic>?;

    return ParkingLot(
      id: json['id'] as int,
      name: json['name'] as String,
      address: json['address'] as String?,
      businessName: (json['business'] as Map<String, dynamic>?)?['name'] as String?,
      settings: ReservationSettings.fromJson(json['reservation_settings'] as Map<String, dynamic>),
      hours: WorkingHours.fromJson(json['working_hours'] as Map<String, dynamic>),
      tariff: tariff == null ? null : Tariff.fromJson(tariff),
      campaigns: (json['campaigns'] as List<dynamic>? ?? const [])
          .map((campaign) => LotCampaign.fromJson(campaign as Map<String, dynamic>))
          .toList(),
    );
  }

  final int id;
  final String name;
  final String? address;
  final String? businessName;
  final ReservationSettings settings;
  final WorkingHours hours;
  final Tariff? tariff;

  /// Şu an rezervasyonla yararlanılabilecek kampanyalar.
  final List<LotCampaign> campaigns;
}

class LotCampaign {
  const LotCampaign({required this.name, required this.label, this.minMinutes = 0});

  factory LotCampaign.fromJson(Map<String, dynamic> json) => LotCampaign(
    name: json['name'] as String,
    label: json['label'] as String,
    minMinutes: json['min_minutes'] as int? ?? 0,
  );

  final String name;

  /// "%20 indirim"
  final String label;
  final int minMinutes;

  String? get condition => minMinutes > 0 ? 'En az ${Formatters.duration(minMinutes)} kalanlara' : null;
}

class ReservationSettings {
  const ReservationSettings({
    required this.isFixed,
    required this.minMinutes,
    required this.maxMinutes,
    required this.fixedDurations,
    required this.graceMinutes,
    required this.cancellationCutoffMinutes,
    required this.maxAdvanceDays,
  });

  factory ReservationSettings.fromJson(Map<String, dynamic> json) {
    return ReservationSettings(
      isFixed: json['mode'] == 'fixed',
      minMinutes: json['min_duration_minutes'] as int? ?? 15,
      maxMinutes: json['max_duration_minutes'] as int? ?? 1440,
      fixedDurations: (json['fixed_durations'] as List<dynamic>? ?? const []).cast<int>(),
      graceMinutes: json['grace_minutes'] as int? ?? 0,
      cancellationCutoffMinutes: json['cancellation_cutoff_minutes'] as int? ?? 0,
      maxAdvanceDays: json['max_advance_days'] as int? ?? 30,
    );
  }

  static const _suggestions = [30, 60, 90, 120, 180, 240, 360, 480, 720, 1440, 2880, 4320, 10080];

  final bool isFixed;
  final int minMinutes;
  final int maxMinutes;
  final List<int> fixedDurations;
  final int graceMinutes;
  final int cancellationCutoffMinutes;
  final int maxAdvanceDays;

  /// Ekranda sunulan süreler: sabit sürelerde işletmenin listesi, esnekte sınırlar içindeki öneriler.
  List<int> get durationOptions {
    if (isFixed) {
      return [...fixedDurations]..sort();
    }

    final options = {
      minMinutes,
      ..._suggestions.where((minutes) => minutes >= minMinutes && minutes <= maxMinutes),
      maxMinutes,
    };

    return options.toList()..sort();
  }

  /// İlk seçili süre: varsa 2 saat, yoksa listenin ilki.
  int? get defaultDuration {
    final options = durationOptions;

    if (options.isEmpty) {
      return null;
    }

    return options.contains(120) ? 120 : options.first;
  }
}

class WorkingHours {
  const WorkingHours({required this.always, required this.openNow, this.changesAt, this.days = const []});

  factory WorkingHours.fromJson(Map<String, dynamic> json) {
    final changesAt = json['changes_at'] as String?;

    return WorkingHours(
      always: json['mode'] == 'always',
      openNow: json['open_now'] as bool? ?? true,
      changesAt: changesAt == null ? null : DateTime.parse(changesAt),
      days: (json['days'] as List<dynamic>? ?? const [])
          .map((day) => WorkingDay.fromJson(day as Map<String, dynamic>))
          .toList(),
    );
  }

  final bool always;
  final bool openNow;

  /// Açık/kapalı durumunun bir sonraki değişim anı.
  final DateTime? changesAt;
  final List<WorkingDay> days;
}

class WorkingDay {
  const WorkingDay({required this.weekday, required this.status, this.opensAt, this.closesAt});

  factory WorkingDay.fromJson(Map<String, dynamic> json) {
    return WorkingDay(
      weekday: json['weekday'] as int,
      status: json['status'] as String,
      opensAt: json['opens_at'] as String?,
      closesAt: json['closes_at'] as String?,
    );
  }

  static const _names = ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];

  /// 1 = Pazartesi ... 7 = Pazar.
  final int weekday;
  final String status;
  final String? opensAt;
  final String? closesAt;

  String get name => _names[(weekday - 1) % 7];

  String get text => switch (status) {
        'open_24h' => '24 saat açık',
        'hours' => '$opensAt – $closesAt',
        _ => 'Kapalı',
      };
}

class Tariff {
  const Tariff({
    required this.isDaily,
    required this.freeMinutes,
    this.hourlyRate,
    this.dailyRate,
    this.dailyCap,
  });

  factory Tariff.fromJson(Map<String, dynamic> json) {
    final display = json['display'] as Map<String, dynamic>? ?? const {};

    return Tariff(
      isDaily: json['pricing_model'] == 'daily',
      freeMinutes: json['free_minutes'] as int? ?? 0,
      hourlyRate: display['hourly_rate'] as String?,
      dailyRate: display['daily_rate'] as String?,
      dailyCap: display['daily_cap'] as String?,
    );
  }

  final bool isDaily;
  final int freeMinutes;
  final String? hourlyRate;
  final String? dailyRate;
  final String? dailyCap;

  /// "60,00 TL / saat"
  String get headline => isDaily ? '${dailyRate ?? '—'} / gün' : '${hourlyRate ?? '—'} / saat';

  /// "İlk 15 dakika ücretsiz · 24 saatte en fazla 400,00 TL"
  String get details => [
        if (freeMinutes > 0) 'İlk $freeMinutes dakika ücretsiz',
        if (!isDaily && dailyCap != null) '24 saatte en fazla $dailyCap',
      ].join(' · ');
}
