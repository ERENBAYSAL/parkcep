import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/formatters.dart';
import '../../notifications/presentation/notifications_view_model.dart';
import '../../reservations/data/models/reservation.dart';
import '../../reservations/presentation/reservation_card.dart';
import '../../reservations/presentation/reservation_detail_view.dart';
import '../../reservations/presentation/reservations_view_model.dart';
import '../../subscriptions/presentation/subscriptions_view.dart';
import '../../vehicles/presentation/vehicles_view_model.dart';

class DashboardView extends StatelessWidget {
  const DashboardView({
    super.key,
    required this.vehicles,
    required this.reservations,
    required this.notifications,
    required this.onRefresh,
    required this.onOpenVehicles,
    required this.onFindLot,
    required this.onOpenNotifications,
  });

  final VehiclesViewModel vehicles;
  final ReservationsViewModel reservations;
  final NotificationsViewModel notifications;
  final Future<void> Function() onRefresh;
  final VoidCallback onOpenVehicles;
  final VoidCallback onFindLot;
  final VoidCallback onOpenNotifications;

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: onRefresh,
          child: ListenableBuilder(
            listenable: Listenable.merge([session, vehicles, reservations, notifications]),
            builder: (context, _) {
              final user = session.user;

              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                children: [
                  if (user != null && !user.emailVerified) ...[
                    _VerifyBanner(onResend: session.resendVerification),
                    const SizedBox(height: 12),
                  ],
                  _Hero(
                    name: user?.firstName ?? '',
                    unread: notifications.unread,
                    onOpenNotifications: onOpenNotifications,
                  ),
                  const SizedBox(height: 16),
                  _NextReservation(viewModel: reservations, onFindLot: onFindLot),
                  const SizedBox(height: 16),
                  AppCard(
                    onTap: onOpenVehicles,
                    child: Row(
                      children: [
                        Container(
                          width: 44,
                          height: 44,
                          decoration: BoxDecoration(
                            color: Theme.of(context).colorScheme.primaryContainer,
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Icon(Icons.directions_car, color: Theme.of(context).colorScheme.onPrimaryContainer),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text('Kayıtlı araç', style: Theme.of(context).textTheme.labelLarge),
                              Text(
                                vehicles.loaded ? '${vehicles.items.length}' : '—',
                                style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                              ),
                            ],
                          ),
                        ),
                        const Icon(Icons.chevron_right),
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),
                  AppCard(
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute<void>(builder: (_) => const SubscriptionsView()),
                    ),
                    child: const Row(
                      children: [
                        Icon(Icons.card_membership_outlined),
                        SizedBox(width: 14),
                        Expanded(child: Text('Aboneliklerim')),
                        Icon(Icons.chevron_right),
                      ],
                    ),
                  ),
                  if (vehicles.error != null && !vehicles.loaded) ...[
                    const SizedBox(height: 12),
                    InlineMessage(message: vehicles.error!),
                  ],
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}

/// Sıradaki rezervasyon; yoksa otopark aramaya yönlendirir.
class _NextReservation extends StatelessWidget {
  const _NextReservation({required this.viewModel, required this.onFindLot});

  final ReservationsViewModel viewModel;
  final VoidCallback onFindLot;

  @override
  Widget build(BuildContext context) {
    final Reservation? next = viewModel.next;

    if (!viewModel.loaded && viewModel.error != null) {
      return InlineMessage(message: viewModel.error!);
    }

    if (next == null) {
      return FilledButton.icon(
        onPressed: onFindLot,
        icon: const Icon(Icons.local_parking),
        label: const Text('Park yeri ayırt'),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          next.status == ReservationStatus.inProgress ? 'Şu an park halinde' : 'Sıradaki rezervasyon',
          style: Theme.of(context).textTheme.titleMedium,
        ),
        const SizedBox(height: 8),
        ReservationCard(reservation: next, onTap: () => openReservation(context, next.id, viewModel)),
      ],
    );
  }
}

/// Selamlama, tarih, canlı saat (Türkiye saati) ve bildirim düğmesi.
class _Hero extends StatefulWidget {
  const _Hero({required this.name, required this.unread, required this.onOpenNotifications});

  final String name;
  final int unread;
  final VoidCallback onOpenNotifications;

  @override
  State<_Hero> createState() => _HeroState();
}

class _HeroState extends State<_Hero> {
  late DateTime _now;
  Timer? _timer;

  @override
  void initState() {
    super.initState();

    _now = Formatters.nowIstanbul();
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) {
        setState(() => _now = Formatters.nowIstanbul());
      }
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final seconds = _now.second.toString().padLeft(2, '0');

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(12),
        color: AppTheme.asphalt,
        // Yazılar okunsun diye fotoğrafın üstüne koyu katman iner.
        image: DecorationImage(
          image: const AssetImage('assets/images/garage.jpg'),
          fit: BoxFit.cover,
          colorFilter: ColorFilter.mode(AppTheme.night.withValues(alpha: 0.72), BlendMode.srcOver),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  '${Formatters.greeting(_now.hour)}, ${widget.name}',
                  style: theme.textTheme.titleLarge?.copyWith(color: Colors.white, fontWeight: FontWeight.w600),
                ),
              ),
              IconButton(
                tooltip: widget.unread == 0 ? 'Bildirimler' : 'Bildirimler, ${widget.unread} okunmamış',
                color: Colors.white,
                onPressed: widget.onOpenNotifications,
                icon: Badge(
                  isLabelVisible: widget.unread > 0,
                  label: Text(widget.unread > 99 ? '99+' : '${widget.unread}'),
                  child: const Icon(Icons.notifications_outlined),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          // Büyük yazı boyutunda saat satıra sığmazsa küçülür.
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(
                  Formatters.time(_now),
                  style: theme.textTheme.displaySmall?.copyWith(
                    color: Colors.white,
                    fontWeight: FontWeight.w700,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.only(bottom: 6, left: 2),
                  child: Text(
                    ':$seconds',
                    style: theme.textTheme.titleMedium?.copyWith(color: Colors.white),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 2),
          Text(Formatters.longDate(_now), style: theme.textTheme.bodyMedium?.copyWith(color: Colors.white)),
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
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: scheme.tertiaryContainer, borderRadius: BorderRadius.circular(12)),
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
