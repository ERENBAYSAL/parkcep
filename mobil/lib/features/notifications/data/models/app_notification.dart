class AppNotification {
  const AppNotification({
    required this.id,
    required this.type,
    required this.title,
    required this.body,
    required this.read,
    this.createdAt,
    this.reservationId,
  });

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    // Sunucu boş içerikte `data` alanını nesne yerine boş dizi olarak gönderir.
    final data = json['data'] is Map<String, dynamic> ? json['data'] as Map<String, dynamic> : const {};
    final createdAt = json['created_at'] as String?;

    return AppNotification(
      id: json['id'] as int,
      type: json['type'] as String,
      title: json['title'] as String,
      body: json['body'] as String? ?? '',
      read: json['read'] as bool? ?? false,
      createdAt: createdAt == null ? null : DateTime.parse(createdAt),
      reservationId: data['reservation_id'] as int?,
    );
  }

  final int id;
  final String type;
  final String title;
  final String body;
  final bool read;
  final DateTime? createdAt;
  final int? reservationId;

  bool get isSubscription => type.startsWith('subscription.');

  AppNotification asRead() => AppNotification(
        id: id,
        type: type,
        title: title,
        body: body,
        read: true,
        createdAt: createdAt,
        reservationId: reservationId,
      );
}
