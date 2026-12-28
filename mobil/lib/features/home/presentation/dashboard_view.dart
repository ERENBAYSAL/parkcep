import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/car.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../lots/data/models/parking_lot.dart';
import '../../lots/presentation/lots_view_model.dart';
import '../../notifications/presentation/notifications_view_model.dart';
import '../../reservations/presentation/reservation_detail_view.dart';
import '../../reservations/presentation/reservations_view_model.dart';
import '../../subscriptions/presentation/subscriptions_view.dart';
import '../../vehicles/data/models/vehicle.dart';
import '../../vehicles/presentation/vehicles_view_model.dart';
import 'parking_stage.dart';

/// Ana ekran: üstte aracın durduğu (veya sizi bekleyen) park yeri, altında kısa yollar.
class DashboardView extends StatelessWidget {
  const DashboardView({
    super.key,
    required this.vehicles,
    required this.lots,
    required this.reservations,
    required this.notifications,
    required this.onRefresh,
    required this.onOpenVehicles,
    required this.onOpenLot,
    required this.onFindLot,
    required this.onOpenNotifications,
  });

  final VehiclesViewModel vehicles;
  final LotsViewModel lots;
  final ReservationsViewModel reservations;
  final NotificationsViewModel notifications;
  final Future<void> Function() onRefresh;
  final VoidCallback onOpenVehicles;
  final void Function(ParkingLot lot) onOpenLot;
  final VoidCallback onFindLot;
  final VoidCallback onOpenNotifications;

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      // Üst bölüm iki temada da koyu asfalttır.
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        body: RefreshIndicator(
          edgeOffset: MediaQuery.paddingOf(context).top,
          onRefresh: onRefresh,
          child: ListenableBuilder(
            listenable: Listenable.merge([session, vehicles, lots, reservations, notifications]),
            builder: (context, _) {
              final user = session.user;
              final next = reservations.next;

              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: EdgeInsets.only(bottom: 24 + MediaQuery.paddingOf(context).bottom),
                children: [
                  ParkingStage(
                    name: user?.firstName ?? '',
                    unread: notifications.unread,
                    onOpenNotifications: onOpenNotifications,
                    reservation: next,
                    loading: !reservations.loaded && reservations.error == null,
                    carColor: carPaint(_vehicleOf(next?.plate)?.color),
                    onOpen: next == null ? onFindLot : () => openReservation(context, next.id, reservations),
                  ),
                  if (!reservations.loaded && reservations.error != null)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
                      child: InlineMessage(message: reservations.error!),
                    ),
                  if (user != null && !user.emailVerified)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
                      child: _VerifyBanner(onResend: session.resendVerification),
                    ),
                  if (lots.items.isNotEmpty) ...[
                    _SectionTitle('Otoparklar', action: 'Tümü', onAction: onFindLot),
                    _LotStrip(lots: lots.items.take(6).toList(), onOpen: onOpenLot),
                  ],
                  const _SectionTitle('Kısa yollar'),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: IntrinsicHeight(
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Expanded(
                            child: _GarageTile(vehicles: vehicles, onTap: onOpenVehicles),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: _ShortcutTile(
                              label: 'Aboneliklerim',
                              onTap: () => Navigator.of(
                                context,
                              ).push(MaterialPageRoute<void>(builder: (_) => const SubscriptionsView())),
                              child: Icon(
                                Icons.event_repeat_rounded,
                                size: 40,
                                color: Theme.of(context).colorScheme.primary,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  if (vehicles.error != null && !vehicles.loaded)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                      child: InlineMessage(message: vehicles.error!),
                    ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  Vehicle? _vehicleOf(String? plate) {
    for (final vehicle in vehicles.items) {
      if (vehicle.plateFormatted == plate) {
        return vehicle;
      }
    }

    return null;
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.text, {this.action, this.onAction});

  final String text;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(20, 26, 8, 8),
    child: ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 48),
      child: Row(
        children: [
          Expanded(child: Text(text, style: Theme.of(context).textTheme.titleLarge)),
          if (action != null) TextButton(onPressed: onAction, child: Text(action!)),
        ],
      ),
    ),
  );
}

/// Yana kaydırılan otoparklar.
class _LotStrip extends StatelessWidget {
  const _LotStrip({required this.lots, required this.onOpen});

  final List<ParkingLot> lots;
  final void Function(ParkingLot lot) onOpen;

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    scrollDirection: Axis.horizontal,
    padding: const EdgeInsets.symmetric(horizontal: 16),
    child: IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, lot) in lots.indexed) ...[
            if (i > 0) const SizedBox(width: 12),
            SizedBox(
              width: 218,
              child: _LotTile(lot: lot, onTap: () => onOpen(lot)),
            ),
          ],
        ],
      ),
    ),
  );
}

class _LotTile extends StatelessWidget {
  const _LotTile({required this.lot, required this.onTap});

  final ParkingLot lot;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final muted = theme.colorScheme.onSurfaceVariant;
    final campaign = lot.campaigns.firstOrNull;

    return AppCard(
      onTap: onTap,
      padding: const EdgeInsets.all(18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(lot.name, style: theme.textTheme.titleMedium, maxLines: 2, overflow: TextOverflow.ellipsis),
          const SizedBox(height: 4),
          Text(
            lot.address ?? '',
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.bodySmall?.copyWith(color: muted),
          ),
          const Spacer(),
          const SizedBox(height: 22),
          Text(lot.tariff?.headline ?? 'Tarife yok', style: theme.textTheme.titleMedium),
          if (campaign != null)
            Container(
              margin: const EdgeInsets.only(top: 8),
              padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
              decoration: BoxDecoration(color: AppTheme.paint, borderRadius: BorderRadius.circular(6)),
              child: Text(campaign.label, style: AppTheme.sign(15, color: AppTheme.ink, height: 1.2)),
            ),
        ],
      ),
    );
  }
}

class _ShortcutTile extends StatelessWidget {
  const _ShortcutTile({required this.label, required this.child, required this.onTap});

  final String label;
  final Widget child;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => AppCard(
    onTap: onTap,
    padding: const EdgeInsets.all(18),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        SizedBox(
          height: 62,
          child: Align(alignment: Alignment.topLeft, child: child),
        ),
        const SizedBox(height: 14),
        Text(label, style: Theme.of(context).textTheme.titleMedium),
      ],
    ),
  );
}

/// Kayıtlı araçlar, kendi renkleriyle yan yana.
class _GarageTile extends StatelessWidget {
  const _GarageTile({required this.vehicles, required this.onTap});

  final VehiclesViewModel vehicles;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final count = vehicles.items.length;

    return _ShortcutTile(
      label: !vehicles.loaded
          ? 'Araçlarım'
          : count == 0
          ? 'Araç ekleyin'
          : '$count kayıtlı araç',
      onTap: onTap,
      child: count == 0
          ? Icon(Icons.add_circle_outline_rounded, size: 40, color: Theme.of(context).colorScheme.primary)
          : Row(
              children: [
                for (final vehicle in vehicles.items.take(4))
                  Padding(
                    padding: const EdgeInsets.only(right: 7),
                    child: CarView(color: carPaint(vehicle.color), length: 60),
                  ),
              ],
            ),
    );
  }
}

class _VerifyBanner extends StatefulWidget {
  const _VerifyBanner({required this.onResend});

  final Future<String?> Function() onResend;

  @override
  State<_VerifyBanner> createState() => _VerifyBannerState();
}

class _VerifyBannerState extends State<_VerifyBanner> {
  bool _busy = false;
  bool _sent = false;
  String? _error;

  Future<void> _resend() async {
    setState(() {
      _busy = true;
      _error = null;
    });

    final error = await widget.onResend();

    if (!mounted) {
      return;
    }

    setState(() {
      _busy = false;
      _sent = error == null;
      _error = error;
    });
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(18, 16, 18, 10),
      decoration: BoxDecoration(
        color: scheme.tertiaryContainer,
        borderRadius: BorderRadius.circular(AppTheme.cardRadius),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            _sent
                ? 'Doğrulama bağlantısı yeniden gönderildi. E-postanızı kontrol edin.'
                : 'E-posta adresiniz henüz doğrulanmamış. Rezervasyon yapabilmek için e-postanızdaki bağlantıyı açın.',
            style: TextStyle(color: scheme.onTertiaryContainer),
          ),
          if (_error != null) Text(_error!, style: TextStyle(color: scheme.error)),
          if (!_sent)
            TextButton(
              onPressed: _busy ? null : _resend,
              child: Text(_busy ? 'Gönderiliyor…' : 'Bağlantıyı yeniden gönder'),
            ),
        ],
      ),
    );
  }
}
