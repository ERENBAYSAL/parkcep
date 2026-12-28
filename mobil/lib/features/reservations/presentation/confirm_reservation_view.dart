import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/ui/widgets/common_widgets.dart';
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

      final navigator = Navigator.of(context);

      navigator.pop(true);
      openReservation(navigator.context, confirmed.id, widget.reservations);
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
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              InlineMessage(
                isError: _expired,
                message: _expired
                    ? 'Süre doldu ve yer serbest bırakıldı. Geri dönüp yeniden seçin.'
                    : 'Yer sizin için ayrıldı. Onaylamak için kalan süre: $clock',
              ),
              const SizedBox(height: 12),
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(reservation.lotName, style: theme.textTheme.titleLarge),
                    const SizedBox(height: 6),
                    IconText(icon: Icons.local_parking, text: 'Park yeri ${reservation.spotCode}'),
                    IconText(icon: Icons.directions_car_outlined, text: reservation.plate),
                    IconText(
                      icon: Icons.schedule,
                      text: '${Formatters.range(reservation.startsAt, reservation.endsAt)} '
                          '(${Formatters.duration(reservation.durationMinutes)})',
                    ),
                    const Divider(height: 28),
                    Row(
                      children: [
                        const Expanded(child: Text('Tahmini ücret')),
                        Text(
                          reservation.estimatedFee ?? 'Belirlenmemiş',
                          style: theme.textTheme.titleLarge,
                        ),
                      ],
                    ),
                    if (reservation.discount case final discount?) ...[
                      const SizedBox(height: 4),
                      Row(
                        children: [
                          Expanded(child: Text('${discount.name}: -${discount.amount}')),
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
                    const SizedBox(height: 4),
                    Text(
                      'Şimdi ödeme alınmaz. Kesin ücret çıkışta gerçek süreye göre hesaplanır.',
                      style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                    ),
                  ],
                ),
              ),
              if (_error != null) ...[const SizedBox(height: 12), InlineMessage(message: _error!)],
              const SizedBox(height: 20),
              FilledButton(
                onPressed: _busy || _expired || _failed ? null : _confirm,
                child: Text(_busy ? 'Bekleyin…' : 'Rezervasyonu onayla'),
              ),
              const SizedBox(height: 8),
              TextButton(
                onPressed: _busy ? null : _release,
                child: Text(_expired || _failed ? 'Yeniden yer seç' : 'Vazgeç'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
