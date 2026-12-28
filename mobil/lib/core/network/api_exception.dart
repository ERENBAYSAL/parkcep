/// API'den (veya bağlantıdan) gelen hata. Mesajlar sunucuda Türkçe yazılır.
class ApiException implements Exception {
  const ApiException({
    required this.statusCode,
    required this.message,
    this.code,
    this.errors = const {},
    this.data = const {},
  });

  /// Bağlantı kurulamadığında (internet yok, sunucu kapalı, zaman aşımı).
  factory ApiException.network() => const ApiException(
        statusCode: 0,
        message: 'Sunucuya ulaşılamıyor. İnternet bağlantınızı ve sunucunun çalıştığını kontrol edin.',
      );

  factory ApiException.fromResponse(int statusCode, Object? body) {
    final map = body is Map<String, dynamic> ? body : const <String, dynamic>{};
    final errors = <String, List<String>>{};
    final rawErrors = map['errors'];

    if (rawErrors is Map) {
      rawErrors.forEach((key, value) {
        if (value is List) {
          errors['$key'] = value.map((item) => '$item').toList();
        }
      });
    }

    return ApiException(
      statusCode: statusCode,
      message: (map['message'] as String?) ?? _fallback(statusCode),
      code: map['code'] as String?,
      errors: errors,
      data: map,
    );
  }

  final int statusCode;
  final String message;
  final String? code;

  /// Alan adı -> doğrulama mesajları (422).
  final Map<String, List<String>> errors;

  /// Yanıtın tamamı (ör. uzatma çakışmasında `max_extra_minutes`).
  final Map<String, dynamic> data;

  bool get isNetwork => statusCode == 0;

  bool get isUnauthorized => statusCode == 401;

  String? firstError(String field) {
    final list = errors[field];

    return list == null || list.isEmpty ? null : list.first;
  }

  /// Kullanıcıya gösterilecek metin: varsa ilk doğrulama hatası, yoksa genel mesaj.
  String get displayMessage {
    for (final list in errors.values) {
      if (list.isNotEmpty) {
        return list.first;
      }
    }

    return message;
  }

  static String _fallback(int status) {
    if (status == 401) return 'Oturumunuz sona erdi. Lütfen yeniden giriş yapın.';
    if (status == 403) return 'Bu işlem için yetkiniz yok.';
    if (status == 404) return 'Kayıt bulunamadı.';
    if (status == 422) return 'Girilen bilgiler geçersiz.';
    if (status == 429) return 'Kısa sürede çok fazla istek gönderildi. Biraz bekleyip tekrar deneyin.';
    if (status >= 500) return 'Sunucuda bir hata oluştu. Lütfen daha sonra tekrar deneyin.';

    return 'İşlem tamamlanamadı.';
  }

  @override
  String toString() => 'ApiException($statusCode): $message';
}
