import '../../../core/network/api_client.dart';
import '../../../core/network/page_result.dart';
import 'models/subscription.dart';

class SubscriptionRepository {
  SubscriptionRepository(this._api);

  final ApiClient _api;

  Future<PageResult<Subscription>> list({int page = 1}) async {
    final json = await _api.get('/subscriptions', query: {'page': '$page'});

    return PageResult.fromJson(json, Subscription.fromJson);
  }
}
