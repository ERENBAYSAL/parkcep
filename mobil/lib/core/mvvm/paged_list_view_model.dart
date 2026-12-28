import '../network/api_exception.dart';
import '../network/page_result.dart';
import 'safe_change_notifier.dart';

/// Sayfalı listelerin ortak durumu: ilk yükleme, yenileme, "devamını yükle" ve hata.
///
/// Filtre değişince [reload] çağrılır; önceki filtreye ait geç gelen yanıtlar yok sayılır.
abstract class PagedListViewModel<T> extends SafeChangeNotifier {
  List<T> _items = const [];
  bool _loading = false;
  bool _loadingMore = false;
  bool _loaded = false;
  bool _hasMore = false;
  int _page = 0;
  int _generation = 0;
  String? _error;

  List<T> get items => _items;

  bool get loading => _loading;

  bool get loadingMore => _loadingMore;

  bool get loaded => _loaded;

  bool get hasMore => _hasMore;

  String? get error => _error;

  Future<PageResult<T>> fetch(int page);

  /// Alt sınıflar yanıtın listesi dışındaki alanlarını burada okur.
  void onPage(PageResult<T> result) {}

  Future<void> load() async {
    if (!_loaded && !_loading) {
      await reload();
    }
  }

  /// İlk sayfadan yeniden yükler. [clear] ise eski liste hemen kaldırılır (filtre değişimi).
  Future<void> reload({bool clear = false}) async {
    final generation = ++_generation;

    _loading = true;
    _loadingMore = false;
    _error = null;

    if (clear) {
      _items = const [];
      _loaded = false;
      _hasMore = false;
    }

    notifyListeners();

    try {
      final result = await fetch(1);

      if (generation != _generation) {
        return;
      }

      _items = result.items;
      _page = result.page;
      _hasMore = result.hasMore;
      _loaded = true;
      onPage(result);
    } on ApiException catch (e) {
      if (generation != _generation) {
        return;
      }

      _error = e.displayMessage;
    }

    _loading = false;
    notifyListeners();
  }

  Future<void> loadMore() async {
    if (!_hasMore || _loading || _loadingMore) {
      return;
    }

    final generation = _generation;

    _loadingMore = true;
    _error = null;
    notifyListeners();

    try {
      final result = await fetch(_page + 1);

      if (generation != _generation) {
        return;
      }

      _items = [..._items, ...result.items];
      _page = result.page;
      _hasMore = result.hasMore;
    } on ApiException catch (e) {
      if (generation != _generation) {
        return;
      }

      _error = e.displayMessage;
    }

    _loadingMore = false;
    notifyListeners();
  }

  /// Listedeki kayıtları yerinde günceller (yeniden yüklemeden).
  void replaceWhere(bool Function(T item) test, T Function(T item) update) {
    _items = [for (final item in _items) test(item) ? update(item) : item];
    notifyListeners();
  }
}
