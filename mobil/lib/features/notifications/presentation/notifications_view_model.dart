import '../../../core/mvvm/paged_list_view_model.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/page_result.dart';
import '../data/models/app_notification.dart';
import '../data/notification_repository.dart';

class NotificationsViewModel extends PagedListViewModel<AppNotification> {
  NotificationsViewModel(this._repository);

  final NotificationRepository _repository;

  int _unread = 0;

  int get unread => _unread;

  @override
  Future<PageResult<AppNotification>> fetch(int page) => _repository.list(page: page);

  @override
  void onPage(PageResult<AppNotification> result) => _unread = result.raw['unread_count'] as int? ?? 0;

  /// Ekranda hemen okundu görünür; sunucu reddederse liste gerçek duruma döner.
  Future<void> markRead(AppNotification notification) async {
    if (notification.read) {
      return;
    }

    _unread = _unread > 0 ? _unread - 1 : 0;
    replaceWhere((n) => n.id == notification.id, (n) => n.asRead());

    try {
      await _repository.markRead(notification.id);
    } on ApiException {
      await reload();
    }
  }

  /// Başarılıysa null; değilse hata mesajı.
  Future<String?> markAllRead() async {
    try {
      await _repository.markAllRead();
    } on ApiException catch (e) {
      return e.displayMessage;
    }

    _unread = 0;
    replaceWhere((_) => true, (n) => n.asRead());

    return null;
  }
}
