import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/asphalt.dart';
import '../../../core/ui/widgets/car.dart';
import '../../../core/ui/widgets/plate_badge.dart';
import '../../../core/ui/widgets/pressable.dart';
import '../../../core/utils/formatters.dart';
import '../../reservations/data/models/reservation.dart';

/// Ana ekranın üstündeki kuşbakışı otopark. Rezervasyon varsa araç yerine girer; yoksa boş yer sizi bekler.
class ParkingStage extends StatefulWidget {
  const ParkingStage({
    super.key,
    required this.name,
    required this.unread,
    required this.onOpenNotifications,
    required this.reservation,
    required this.loading,
    required this.carColor,
    required this.onOpen,
  });

  final String name;
  final int unread;
  final VoidCallback onOpenNotifications;
  final Reservation? reservation;
  final bool loading;
  final Color carColor;
  final VoidCallback onOpen;

  @override
  State<ParkingStage> createState() => _ParkingStageState();
}

class _ParkingStageState extends State<ParkingStage> with SingleTickerProviderStateMixin {
  late final _drive = AnimationController(vsync: this, duration: const Duration(milliseconds: 1900));
  Timer? _clock;

  @override
  void initState() {
    super.initState();

    // Kalan süre dakikada bir yenilenir.
    _clock = Timer.periodic(const Duration(seconds: 20), (_) => setState(() {}));
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _start();
  }

  @override
  void didUpdateWidget(ParkingStage oldWidget) {
    super.didUpdateWidget(oldWidget);

    if (oldWidget.loading != widget.loading || oldWidget.reservation?.id != widget.reservation?.id) {
      _drive.reset();
      _start();
    }
  }

  void _start() {
    if (widget.loading || _drive.isCompleted) {
      return;
    }

    if (MediaQuery.disableAnimationsOf(context)) {
      _drive.value = 1;
    } else {
      _drive.forward();
    }
  }

  @override
  void dispose() {
    _clock?.cancel();
    _drive.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final reservation = widget.reservation;
    final hour = Formatters.nowIstanbul().hour;

    return OnAsphalt(
      child: Asphalt(
        borderRadius: const BorderRadius.vertical(bottom: Radius.circular(AppTheme.sheetRadius)),
        child: Stack(
          children: [
            Positioned.fill(child: _floor(reservation != null)),
            Padding(
              padding: EdgeInsets.fromLTRB(20, MediaQuery.paddingOf(context).top + 8, 12, 20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${Formatters.greeting(hour)}, ${widget.name}',
                          style: AppTheme.sign(22, weight: FontWeight.w600, height: 1.2),
                        ),
                      ),
                      _Bell(unread: widget.unread, onPressed: widget.onOpenNotifications),
                    ],
                  ),
                  ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 236),
                    child: FractionallySizedBox(
                      alignment: Alignment.topLeft,
                      widthFactor: 0.56,
                      child: widget.loading
                          ? const SizedBox(height: 236)
                          : reservation == null
                          ? const _Invitation()
                          : _Status(reservation: reservation),
                    ),
                  ),
                  if (!widget.loading)
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: reservation == null
                          ? _PaintButton(icon: Icons.add_rounded, label: 'Park yeri ayırt', onTap: widget.onOpen)
                          : _Summary(reservation: reservation, onTap: widget.onOpen),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Boyalı yerler ve araç: önce çizgiler boyanır, sonra araç farları açık içeri girer.
  Widget _floor(bool occupied) => LayoutBuilder(
    builder: (context, constraints) => AnimatedBuilder(
      animation: _drive,
      builder: (context, _) {
        const bayWidth = 124.0;
        const bayHeight = 214.0;
        final top = MediaQuery.paddingOf(context).top + 66;
        final left = constraints.maxWidth - bayWidth - 34;
        final paint = const Interval(0, 0.35, curve: Curves.easeInOut).transform(_drive.value);
        final roll = const Interval(0.18, 1, curve: Curves.easeOutQuart).transform(_drive.value);

        return Stack(
          clipBehavior: Clip.hardEdge,
          children: [
            // Yandaki yerlerin çizgisi ekranın dışına taşar.
            Positioned(
              left: left + bayWidth - 4,
              top: top,
              width: bayWidth,
              height: bayHeight,
              child: const CustomPaint(painter: BayPainter(color: Color(0x59FFFFFF), width: 4)),
            ),
            Positioned(
              left: left,
              top: top,
              width: bayWidth,
              height: bayHeight,
              child: CustomPaint(
                painter: BayPainter(color: AppTheme.paint, width: 5, progress: paint, fill: const Color(0x14FFC72C)),
                child: occupied
                    ? null
                    : Opacity(
                        opacity: paint,
                        child: Center(
                          child: Text('P', style: AppTheme.sign(120, color: const Color(0x47FFC72C))),
                        ),
                      ),
              ),
            ),
            if (occupied)
              Positioned(
                left: left + (bayWidth - 86) / 2,
                top: top + 22 + (1 - roll) * 420,
                child: CarView(color: widget.carColor, length: 180, lights: roll < 0.995),
              ),
          ],
        );
      },
    ),
  );
}

class _Bell extends StatelessWidget {
  const _Bell({required this.unread, required this.onPressed});

  final int unread;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => IconButton(
    tooltip: unread == 0 ? 'Bildirimler' : 'Bildirimler, $unread okunmamış',
    style: IconButton.styleFrom(
      backgroundColor: const Color(0x24FFFFFF),
      foregroundColor: Colors.white,
      fixedSize: const Size.square(48),
    ),
    onPressed: onPressed,
    icon: Badge(
      isLabelVisible: unread > 0,
      backgroundColor: AppTheme.paint,
      textColor: AppTheme.ink,
      label: Text(unread > 99 ? '99+' : '$unread', textScaler: TextScaler.noScaling),
      child: const Icon(Icons.notifications_outlined),
    ),
  );
}

class _Invitation extends StatelessWidget {
  const _Invitation();

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 24, bottom: 16),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Yeriniz sizi beklesin.', style: AppTheme.sign(40, height: 1.05)),
        const SizedBox(height: 12),
        const Text(
          'Yola çıkmadan yerinizi ayırın, girişte QR kodunuzu gösterin.',
          style: TextStyle(color: AppTheme.chalk, fontSize: 15, height: 1.4),
        ),
      ],
    ),
  );
}

/// Yer kodu (zemine boyanmış gibi) ve kalan süre.
class _Status extends StatelessWidget {
  const _Status({required this.reservation});

  final Reservation reservation;

  @override
  Widget build(BuildContext context) {
    final inside = reservation.status == ReservationStatus.inProgress;

    return Padding(
      padding: const EdgeInsets.only(top: 18, bottom: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            inside ? 'Şu an park halinde' : 'Sıradaki rezervasyon',
            style: const TextStyle(color: AppTheme.chalk, fontSize: 15),
          ),
          Semantics(
            label: 'Park yeri ${reservation.spotCode}',
            excludeSemantics: true,
            child: FittedBox(
              fit: BoxFit.scaleDown,
              alignment: Alignment.centerLeft,
              child: Text(
                reservation.spotCode,
                style: AppTheme.sign(104, height: 1.1),
                textScaler: TextScaler.noScaling,
              ),
            ),
          ),
          Text(timeLeftText(reservation), style: AppTheme.sign(24, color: AppTheme.paint, height: 1.15)),
        ],
      ),
    );
  }
}

/// "2 sa 10 dk kaldı", "45 dk sonra", "Süre doldu"...
String timeLeftText(Reservation reservation, {DateTime? now}) {
  final moment = now ?? DateTime.now();

  if (reservation.status == ReservationStatus.inProgress) {
    final left = reservation.endsAt.difference(moment).inMinutes;

    return left > 0 ? '${Formatters.duration(left)} kaldı' : 'Süre doldu';
  }

  final wait = reservation.startsAt.difference(moment).inMinutes;

  if (wait <= 0) return 'Girişiniz bekleniyor';
  if (wait < 1440) return '${Formatters.duration(wait)} sonra';

  return Formatters.shortDateTime(reservation.startsAt);
}

class _Summary extends StatelessWidget {
  const _Summary({required this.reservation, required this.onTap});

  final Reservation reservation;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final ticket = reservation.status == ReservationStatus.confirmed;

    return Pressable(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.fromLTRB(18, 16, 14, 16),
        decoration: BoxDecoration(
          color: const Color(0xF01B2026),
          borderRadius: BorderRadius.circular(22),
          border: Border.all(color: const Color(0x1FFFFFFF)),
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(reservation.lotName, style: theme.textTheme.titleMedium?.copyWith(color: Colors.white)),
                  const SizedBox(height: 3),
                  Text(
                    Formatters.range(reservation.startsAt, reservation.endsAt),
                    style: const TextStyle(color: AppTheme.chalk, fontSize: 14.5),
                  ),
                  const SizedBox(height: 10),
                  PlateBadge(reservation.plate, fontSize: 16),
                ],
              ),
            ),
            const SizedBox(width: 12),
            Container(
              width: 56,
              height: 56,
              decoration: BoxDecoration(color: AppTheme.paint, borderRadius: BorderRadius.circular(18)),
              child: Icon(
                ticket ? Icons.qr_code_2_rounded : Icons.arrow_forward_rounded,
                size: ticket ? 34 : 28,
                color: AppTheme.ink,
                semanticLabel: ticket ? 'QR biletini aç' : 'Ayrıntıları aç',
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Asfalt üstündeki sarı düğme.
class _PaintButton extends StatelessWidget {
  const _PaintButton({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => FilledButton.icon(
    style: FilledButton.styleFrom(backgroundColor: AppTheme.paint, foregroundColor: AppTheme.ink),
    onPressed: onTap,
    icon: Icon(icon),
    label: Text(label),
  );
}
