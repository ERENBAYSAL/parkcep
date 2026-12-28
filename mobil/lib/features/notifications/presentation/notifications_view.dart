import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/paged_list_body.dart';
import '../../../core/utils/formatters.dart';
import '../../reservations/presentation/reservation_detail_view.dart';
import '../../reservations/presentation/reservations_view_model.dart';
import '../../subscriptions/presentation/subscriptions_view.dart';
import '../data/models/app_notification.dart';
import 'notifications_view_model.dart';

class NotificationsView extends StatelessWidget {
  const NotificationsView({super.key, required this.viewModel, required this.reservations});

  final NotificationsViewModel viewModel;
  final ReservationsViewModel reservations;

  void _open(BuildContext context, AppNotification notification) {
    viewModel.markRead(notification);

    final reservationId = notification.reservationId;

    if (reservationId != null) {
      openReservation(context, reservationId, reservations);
    } else if (notification.isSubscription) {
      Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const SubscriptionsView()));
    }
  }

  Future<void> _markAll(BuildContext context) async {
    final error = await viewModel.markAllRead();

    if (error != null && context.mounted) {
      showMessage(context, error);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Bildirimler'),
        actions: [
          ListenableBuilder(
            listenable: viewModel,
            builder: (context, _) => TextButton(
              onPressed: viewModel.unread == 0 ? null : () => _markAll(context),
              child: const Text('Tümünü oku'),
            ),
          ),
        ],
      ),
      body: PagedListBody<AppNotification>(
        viewModel: viewModel,
        emptyIcon: Icons.notifications_none_rounded,
        emptyMessage: 'Henüz bildiriminiz yok.',
        itemBuilder: (context, notification) =>
            _NotificationCard(notification: notification, onTap: () => _open(context, notification)),
      ),
    );
  }
}

class _NotificationCard extends StatelessWidget {
  const _NotificationCard({required this.notification, required this.onTap});

  final AppNotification notification;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final muted = theme.colorScheme.onSurfaceVariant;
    final createdAt = notification.createdAt;

    return AppCard(
      onTap: onTap,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Okunmamış bildirimin başında sarı işaret durur.
          Semantics(
            label: notification.read ? 'Okundu' : 'Okunmadı',
            child: Container(
              width: 11,
              height: 11,
              margin: const EdgeInsets.only(top: 6),
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: notification.read ? theme.colorScheme.outlineVariant : AppTheme.paint,
              ),
            ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  notification.title,
                  style: theme.textTheme.titleSmall?.copyWith(
                    fontWeight: notification.read ? FontWeight.w500 : FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 4),
                Text(notification.body, style: theme.textTheme.bodyMedium),
                if (createdAt != null) ...[
                  const SizedBox(height: 6),
                  Text(Formatters.shortDateTime(createdAt), style: theme.textTheme.bodySmall?.copyWith(color: muted)),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
