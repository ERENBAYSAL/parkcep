import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/asphalt.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/plate_badge.dart';
import '../../../core/ui/widgets/ticket.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/reservation.dart';
import '../data/reservation_repository.dart';
import 'reservation_detail_view.dart';
import 'reservations_view_model.dart';

/// Geçici olarak ayrılan yerin onay ekranı. Süre dolmadan onaylanmazsa yer bırakılır;
/// geri dönülürse yer hemen serbest kalır. Onaylanınca true ile kapanıp ayrıntı ekranını açar.
class ConfirmReservationView extends StatefulWidget {
  const ConfirmReservationView({super.key, required this.reservation, required this.reservations});

  final Reservation reservation;
  final ReservationsViewModel reservations;

  @override
  State<ConfirmReservationView> createState() => _ConfirmReservationViewState();
}

class _ConfirmReservationViewState extends State<ConfirmReservationView> {
  static const _maxHold = Duration(minutes: 5);

  late final ReservationRepository _repository;
  late final Timer _timer;
  late Duration _left;
  final _watch = Stopwatch()..start();
  bool _busy = false;
  bool _failed = false;
  String? _error;

  bool get _expired => _left <= Duration.zero;

  @override
  void initState() {
    super.initState();

    _repository = AppScope.read(context).reservationRepository;

    final total = _initialTime();

    _left = total;
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      setState(() => _left = total - _watch.elapsed);

      if (_expired) {
        _timer.cancel();
      }
    });
  }

  @override
  void dispose() {
    _timer.cancel();
    super.dispose();
  }

  /// Telefonun saati yanlışsa kalan süre anlamsız çıkar; o durumda sunucunun tanıdığı süre esas alınır.
  Duration _initialTime() {
    final left = widget.reservation.holdExpiresAt?.difference(DateTime.now());

    return left == null || left <= Duration.zero || left > _maxHold ? _maxHold : left;
  }

  Future<void> _confirm() async {
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      final confirmed = await _repository.confirm(widget.reservation.id);

      widget.reservations.refreshAll();

      if (!mounted) {
        return;
      }

      HapticFeedback.heavyImpact();

      final navigator = Navigator.of(context);

      navigator.pop(true);
      openReservation(navigator.context, confirmed.id, widget.reservations, fresh: true);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = e.displayMessage;
          // Bağlantı hatasında yeniden denenebilir; sunucu reddettiyse yeni yer seçilmelidir.
          _failed = !e.isNetwork && e.statusCode < 500 && e.statusCode != 429;
        });
      }
    }
  }

  Future<void> _release() async {
    if (_busy) {
      return;
    }

    setState(() => _busy = true);

    if (!_expired) {
      try {
        await _repository.cancel(widget.reservation.id);
      } on ApiException {
        // Bırakılamasa da ayrılan yer süresi dolunca kendiliğinden serbest kalır.
      }
    }

    if (mounted) {
      Navigator.of(context).pop(false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final reservation = widget.reservation;
    final seconds = _expired ? 0 : _left.inSeconds;
    final clock = '${seconds ~/ 60}:${(seconds % 60).toString().padLeft(2, '0')}';

    return PopScope<bool>(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          _release();
        }
      },
      child: Scaffold(
        appBar: AppBar(title: const Text('Son adım')),
        bottomNavigationBar: SafeArea(
          minimum: const EdgeInsets.fromLTRB(16, 8, 16, 14),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (_error != null) ...[InlineMessage(message: _error!), const SizedBox(height: 12)],
              FilledButton(
                onPressed: _busy || _expired || _failed ? null : _confirm,
                child: Text(_busy ? 'Bekleyin…' : 'Rezervasyonu onayla'),
              ),
              const SizedBox(height: 4),
              TextButton(
                style: TextButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                onPressed: _busy ? null : _release,
                child: Text(_expired || _failed ? 'Yeniden yer seç' : 'Vazgeç'),
              ),
            ],
          ),
        ),
        body: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
          children: [
            Ticket(
              topColor: AppTheme.asphalt,
              bottomColor: theme.colorScheme.surface,
              topBuilder: (child) => Asphalt(child: OnAsphalt(child: child)),
              top: Column(
                children: [
                  _HoldRing(
                    code: reservation.spotCode,
                    left: _expired ? 0 : _left.inMilliseconds / _maxHold.inMilliseconds,
                    clock: clock,
                  ),
                  const SizedBox(height: 18),
                  Text(
                    _expired
                        ? 'Süre doldu ve yer serbest bırakıldı. Geri dönüp yeniden seçin.'
                        : 'Yer sizin için ayrıldı. Halkadaki kalan süre bitmeden onaylayın.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: AppTheme.chalk, fontSize: 15, height: 1.4),
                  ),
                ],
              ),
              bottom: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(reservation.lotName, style: theme.textTheme.titleLarge),
                  const SizedBox(height: 6),
                  Text(
                    '${Formatters.range(reservation.startsAt, reservation.endsAt)} '
                    '(${Formatters.duration(reservation.durationMinutes)})',
                    style: theme.textTheme.bodyMedium,
                  ),
                  const SizedBox(height: 14),
                  PlateBadge(reservation.plate),
                  const Divider(height: 36),
                  SizedBox(
                    width: double.infinity,
                    child: Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: 12,
                      children: [
                        Text('Tahmini ücret', style: theme.textTheme.bodyLarge),
                        Text(reservation.estimatedFee ?? 'Belirlenmemiş', style: AppTheme.sign(34, height: 1.15)),
                      ],
                    ),
                  ),
                  if (reservation.discount case final discount?) ...[
                    const SizedBox(height: 6),
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            '${discount.name}: -${discount.amount}',
                            style: TextStyle(color: theme.colorScheme.tertiary, fontWeight: FontWeight.w600),
                          ),
                        ),
                        Text(
                          discount.gross,
                          style: TextStyle(
                            color: theme.colorScheme.onSurfaceVariant,
                            decoration: TextDecoration.lineThrough,
                          ),
                        ),
                      ],
                    ),
                  ],
                  const SizedBox(height: 10),
                  Text(
                    'Şimdi ödeme alınmaz. Kesin ücret çıkışta gerçek süreye göre hesaplanır.',
                    style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Ayrılan yerin kodu ve çevresinde azalan süre halkası. Son 30 saniyede halka kızarır.
class _HoldRing extends StatelessWidget {
  const _HoldRing({required this.code, required this.left, required this.clock});

  final String code;
  final double left;
  final String clock;

  @override
  Widget build(BuildContext context) {
    final color = left < 0.1 ? const Color(0xFFFF7A6E) : AppTheme.paint;

    return Semantics(
      label: 'Park yeri $code, kalan süre $clock',
      excludeSemantics: true,
      child: SizedBox.square(
        dimension: 178,
        child: Stack(
          alignment: Alignment.center,
          children: [
            SizedBox.expand(
              child: TweenAnimationBuilder<double>(
                tween: Tween(end: left.clamp(0, 1)),
                duration: const Duration(seconds: 1),
                builder: (_, value, _) => CircularProgressIndicator(
                  value: value,
                  strokeWidth: 9,
                  strokeCap: StrokeCap.round,
                  color: color,
                  backgroundColor: const Color(0x24FFFFFF),
                ),
              ),
            ),
            Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  code,
                  textScaler: TextScaler.noScaling,
                  style: AppTheme.sign(62, color: Colors.white),
                ),
                Text(
                  clock,
                  textScaler: TextScaler.noScaling,
                  style: AppTheme.sign(24, color: color, height: 1.2),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
