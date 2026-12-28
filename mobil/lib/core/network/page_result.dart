/// Laravel'in sayfalı liste yanıtı: `data` ve `meta.current_page / last_page`.
class PageResult<T> {
  const PageResult({required this.items, this.page = 1, this.lastPage = 1, this.raw = const {}});

  factory PageResult.fromJson(Map<String, dynamic> json, T Function(Map<String, dynamic> json) parse) {
    final data = json['data'] as List<dynamic>? ?? const [];
    final meta = json['meta'] as Map<String, dynamic>? ?? const {};

    return PageResult(
      items: data.map((item) => parse(item as Map<String, dynamic>)).toList(),
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      raw: json,
    );
  }

  final List<T> items;
  final int page;
  final int lastPage;

  /// Yanıtın tamamı (ör. bildirimlerde `unread_count`).
  final Map<String, dynamic> raw;

  bool get hasMore => page < lastPage;
}
