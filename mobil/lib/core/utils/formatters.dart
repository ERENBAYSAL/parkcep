import 'package:intl/intl.dart';

/// Tarih, saat ve plaka biçimleri. Sunucu zamanları UTC gelir; ekranda Türkiye saati gösterilir
/// (Türkiye'de yaz saati uygulaması yok: sabit UTC+3).
class Formatters {
  const Formatters._();

  static const Duration istanbulOffset = Duration(hours: 3);

  /// UTC'ye göre verilen anı, Türkiye duvar saati olarak (UTC işaretli) döndürür.
  static DateTime toIstanbul(DateTime moment) => moment.toUtc().add(istanbulOffset);

  /// Kullanıcının seçtiği Türkiye saati (yerel/duvar saati) -> UTC.
  static DateTime istanbulToUtc(DateTime wallClock) =>
      DateTime.utc(wallClock.year, wallClock.month, wallClock.day, wallClock.hour, wallClock.minute)
          .subtract(istanbulOffset);

  static DateTime nowIstanbul() => toIstanbul(DateTime.now());

  static DateTime parse(String iso) => DateTime.parse(iso);

  /// "4 Kasım 2026, 19:00"
  static String dateTime(String iso) => DateFormat('d MMMM y, HH:mm', 'tr_TR').format(toIstanbul(parse(iso)));

  /// "19:00"
  static String clock(String iso) => DateFormat('HH:mm', 'tr_TR').format(toIstanbul(parse(iso)));

  /// "4 Kasım 2026, Çarşamba"
  static String longDate(DateTime istanbulWallClock) =>
      DateFormat('d MMMM y, EEEE', 'tr_TR').format(istanbulWallClock);

  static String time(DateTime istanbulWallClock) => DateFormat('HH:mm', 'tr_TR').format(istanbulWallClock);

  /// "29 Aralık, 11:00"
  static String shortDateTime(DateTime moment) =>
      DateFormat('d MMMM, HH:mm', 'tr_TR').format(toIstanbul(moment));

  /// "29 Aralık 2026"
  static String date(DateTime moment) => DateFormat('d MMMM y', 'tr_TR').format(toIstanbul(moment));

  /// Aynı gün: "29 Aralık, 11:00 – 14:00"; farklı günler: "29 Aralık, 11:00 – 30 Aralık, 09:00".
  static String range(DateTime start, DateTime end) {
    final from = toIstanbul(start);
    final to = toIstanbul(end);
    final sameDay = from.year == to.year && from.month == to.month && from.day == to.day;

    return '${shortDateTime(start)} – ${sameDay ? time(to) : shortDateTime(end)}';
  }

  /// "45 dk", "2 sa", "1 sa 30 dk", "3 gün", "1 gün 2 sa"
  static String duration(int minutes) {
    final days = minutes ~/ 1440;
    final hours = (minutes % 1440) ~/ 60;
    final rest = minutes % 60;
    final parts = [if (days > 0) '$days gün', if (hours > 0) '$hours sa', if (rest > 0) '$rest dk'];

    return parts.isEmpty ? '0 dk' : parts.join(' ');
  }

  /// Günün saatine göre selamlama (web paneliyle aynı kurallar).
  static String greeting(int hour) {
    if (hour >= 5 && hour < 12) return 'Günaydın';
    if (hour >= 12 && hour < 18) return 'İyi günler';
    if (hour >= 18 && hour < 22) return 'İyi akşamlar';

    return 'İyi geceler';
  }

  /// "34ABC123" -> "34 ABC 123" (sunucu zaten biçimli plaka gönderir; bu yalnızca yedek).
  static String plate(String raw) {
    final normalized = raw.replaceAll(RegExp(r'\s+'), '').toUpperCase();
    final match = RegExp(r'^(\d{2})([A-Z]{1,3})(\d{2,5})$').firstMatch(normalized);

    return match == null ? raw : '${match.group(1)} ${match.group(2)} ${match.group(3)}';
  }
}
