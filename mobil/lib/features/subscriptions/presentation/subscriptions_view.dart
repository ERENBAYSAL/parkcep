import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/mvvm/paged_list_view_model.dart';
import '../../../core/network/page_result.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/paged_list_body.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/subscription.dart';
import '../data/subscription_repository.dart';

class SubscriptionsViewModel extends PagedListViewModel<Subscription> {
  SubscriptionsViewModel(this._repository);

  final SubscriptionRepository _repository;

  @override
  Future<PageResult<Subscription>> fetch(int page) => _repository.list(page: page);
}

/// Müşterinin abonelikleri (salt okunur; abonelikleri işletme tanımlar).
class SubscriptionsView extends StatefulWidget {
  const SubscriptionsView({super.key});

  @override
  State<SubscriptionsView> createState() => _SubscriptionsViewState();
}

class _SubscriptionsViewState extends State<SubscriptionsView> {
  late final SubscriptionsViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    _viewModel = SubscriptionsViewModel(AppScope.read(context).subscriptionRepository)..load();
  }

  @override
  void dispose() {
    _viewModel.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Aboneliklerim')),
      body: PagedListBody<Subscription>(
        viewModel: _viewModel,
        emptyIcon: Icons.card_membership_outlined,
        emptyMessage: 'Aboneliğiniz yok.\nAbonelik başlatmak için otopark işletmesine başvurun.',
        itemBuilder: (context, subscription) => _SubscriptionCard(subscription: subscription),
      ),
    );
  }
}

class _SubscriptionCard extends StatelessWidget {
  const _SubscriptionCard({required this.subscription});

  final Subscription subscription;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tone = !subscription.isActive
        ? BadgeTone.neutral
        : subscription.expiringSoon
        ? BadgeTone.warning
        : BadgeTone.positive;

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 4,
              children: [
                Text(subscription.lotName, style: theme.textTheme.titleMedium),
                StatusBadge(label: subscription.statusLabel, tone: tone),
              ],
            ),
          ),
          IconText(
            icon: Icons.card_membership_outlined,
            text: '${subscription.periodLabel} abonelik · ${subscription.price}',
          ),
          IconText(
            icon: Icons.date_range,
            text: '${Formatters.date(subscription.startsAt)} – ${Formatters.date(subscription.endsAt)}',
          ),
          IconText(icon: Icons.directions_car_outlined, text: subscription.plate),
          IconText(
            icon: Icons.local_parking,
            text: subscription.spotCode == null
                ? 'Uygun olan herhangi bir yer'
                : 'Size ayrılan yer: ${subscription.spotCode}',
          ),
        ],
      ),
    );
  }
}
