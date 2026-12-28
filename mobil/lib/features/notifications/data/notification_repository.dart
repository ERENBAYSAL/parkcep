import '../../../core/network/api_client.dart';
import '../../../core/network/page_result.dart';
import 'models/app_notification.dart';

class NotificationRepository {
  NotificationRepository(this._api);

  final ApiClient _api;

  Future<PageResult<AppNotification>> list({int page = 1}) async {
    final json = await _api.get('/notifications', query: {'page': '$page'});

    return PageResult.fromJson(json, AppNotification.fromJson);
  }

  Future<void> markRead(int id) => _api.post('/notifications/$id/read');

  Future<void> markAllRead() => _api.post('/notifications/read-all');
}
