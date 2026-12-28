import 'package:flutter/material.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/asphalt.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/paged_list_body.dart';
import '../../../core/ui/widgets/plate_badge.dart';
import '../../../core/ui/widgets/ticket.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/reservation.dart';
import 'extend_sheet.dart';
import 'reservation_card.dart';
import 'reservation_detail_view_model.dart';
import 'reservations_view_model.dart';

/// [fresh]: az önce onaylandı; bilet yazıcıdan çıkar gibi açılır.
Future<void> openReservation(BuildContext context, int id, ReservationsViewModel list, {bool fresh = false}) {
  return Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => ReservationDetailView(id: id, list: list, fresh: fresh),
    ),
  );
}

class ReservationDetailView extends StatefulWidget {
  const ReservationDetailView({super.key, required this.id, required this.list, this.fresh = false});

  final int id;
  final bool fresh;
  final ReservationsViewModel list;

  @override
  State<ReservationDetailView> createState() => _ReservationDetailViewState();
}

class _ReservationDetailViewState extends State<ReservationDetailView> {
  late final ReservationDetailViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    _viewModel = ReservationDetailViewModel(
      AppScope.read(context).reservationRepository,
      widget.id,
      onChanged: widget.list.refreshAll,
    )..load();
  }

  @override
  void dispose() {
    _viewModel.dispose();
    super.dispose();
  }

  Future<void> _cancel(Reservation reservation) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Rezervasyonu iptal et'),
        content: Text(
          '${reservation.lotName}, ${reservation.spotCode} için rezervasyonunuz iptal edilecek. Bu işlem geri alınamaz.',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(dialogContext).pop(false), child: const Text('Vazgeç')),
          FilledButton(
            style: FilledButton.styleFrom(
              minimumSize: const Size(0, 48),
              backgroundColor: Theme.of(dialogContext).colorScheme.error,
              foregroundColor: Theme.of(dialogContext).colorScheme.onError,
            ),
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('İptal et'),
          ),
        ],
      ),
    );

    if (confirmed != true) {
      return;
    }

    final error = await _viewModel.cancel();

    if (mounted) {
      showMessage(context, error ?? 'Rezervasyon iptal edildi.');
    }
  }

  Future<void> _extend() async {
    final result = await showExtendSheet(context, _viewModel);

    if (result != null && mounted) {
      final fee = result.additionalFee;

      showMessage(
        context,
        'Yeni bitiş: ${Formatters.shortDateTime(result.reservation.endsAt)}'
        '${fee == null ? '' : ' · tahmini ek ücret $fee'}',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Rezervasyon')),
      body: ListenableBuilder(
        listenable: _viewModel,
        builder: (context, _) {
          final reservation = _viewModel.reservation;

          if (reservation == null) {
            return _viewModel.error != null
                ? ErrorView(message: _viewModel.error!, onRetry: _viewModel.load)
                : const ListSkeleton(height: 240);
          }

          return RefreshIndicator(
            onRefresh: _viewModel.load,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: EdgeInsets.fromLTRB(16, 8, 16, 24 + MediaQuery.paddingOf(context).bottom),
              children: [
                if (_viewModel.error != null) ...[
                  InlineMessage(message: _viewModel.error!),
                  const SizedBox(height: 12),
                ],
                if (reservation.isActive && _viewModel.availableExtensions.isEmpty) ...[
                  const InlineMessage(
                    message:
                        'Rezervasyon süreniz doldu ve artık uzatılamaz. '
                        'Aracınız içerideyse ücret, çıkışta gerçek süreye göre hesaplanır.',
                  ),
                  const SizedBox(height: 12),
                ],
                _Printed(
                  enabled: widget.fresh,
                  child: _ReservationTicket(reservation: reservation),
                ),
                const SizedBox(height: 16),
                if (_viewModel.availableExtensions.isNotEmpty)
                  FilledButton.icon(
                    onPressed: _viewModel.busy ? null : _extend,
                    icon: const Icon(Icons.more_time_rounded),
                    label: const Text('Süreyi uzat'),
                  ),
                if (reservation.canCancel) ...[
                  const SizedBox(height: 8),
                  TextButton(
                    style: TextButton.styleFrom(
                      minimumSize: const Size.fromHeight(48),
                      foregroundColor: Theme.of(context).colorScheme.error,
                    ),
                    onPressed: _viewModel.busy ? null : () => _cancel(reservation),
                    child: const Text('Rezervasyonu iptal et'),
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

/// Yeni bilet yukarıdan aşağı doğru yazdırılmış gibi görünür.
class _Printed extends StatefulWidget {
  const _Printed({required this.enabled, required this.child});

  final bool enabled;
  final Widget child;

  @override
  State<_Printed> createState() => _PrintedState();
}

class _PrintedState extends State<_Printed> with SingleTickerProviderStateMixin {
  late final _print = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1100),
    value: widget.enabled ? 0 : 1,
  );
  late final _curve = CurvedAnimation(
    parent: _print,
    curve: const Interval(0.2, 1, curve: Curves.easeInOutCubic),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (MediaQuery.disableAnimationsOf(context)) {
      _print.value = 1;
    } else if (!_print.isCompleted) {
      _print.forward();
    }
  }

  @override
  void dispose() {
    _curve.dispose();
    _print.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ClipRect(clipper: _Reveal(_curve), child: widget.child);
}

/// Yukarıdan aşağı açar; bilet baştan yerini kaplar, alttaki düğmeler kaymaz.
class _Reveal extends CustomClipper<Rect> {
  const _Reveal(this.progress) : super(reclip: progress);

  final Animation<double> progress;

  @override
  Rect getClip(Size size) => Rect.fromLTWH(0, 0, size.width, size.height * progress.value);

  @override
  bool shouldReclip(_Reveal oldClipper) => oldClipper.progress != progress;
}

/// Rezervasyon bileti: üstte yer kodu ve durum, altta giriş QR'ı ve ayrıntılar.
class _ReservationTicket extends StatelessWidget {
  const _ReservationTicket({required this.reservation});

  final Reservation reservation;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final muted = theme.colorScheme.onSurfaceVariant;
    final deadline = reservation.cancelDeadline;
    final from = reservation.qrValidFrom;
    final until = reservation.qrValidUntil;
    final discount = reservation.discount;
    final sameDay = DateUtils.isSameDay(
      Formatters.toIstanbul(reservation.startsAt),
      Formatters.toIstanbul(reservation.endsAt),
    );

    return Ticket(
      topColor: AppTheme.asphalt,
      bottomColor: theme.colorScheme.surface,
      topBuilder: (child) => Asphalt(child: OnAsphalt(child: child)),
      top: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 6,
              children: [
                Text(reservation.lotName, style: AppTheme.sign(23, weight: FontWeight.w600, height: 1.2)),
                StatusBadge(label: reservation.status.label, tone: reservationTone(reservation.status)),
              ],
            ),
          ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Expanded(
                child: Semantics(
                  label: 'Park yeri ${reservation.spotCode}',
                  excludeSemantics: true,
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerLeft,
                    child: Text(
                      reservation.spotCode,
                      textScaler: TextScaler.noScaling,
                      style: AppTheme.sign(92, height: 1.15),
                    ),
                  ),
                ),
              ),
              Padding(padding: const EdgeInsets.only(bottom: 16), child: PlateBadge(reservation.plate, fontSize: 19)),
            ],
          ),
        ],
      ),
      bottom: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (reservation.qrCode != null) ...[
            // Koyu temada da okunabilsin diye kod her zaman beyaz zemindedir.
            Center(
              child: Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(20)),
                child: QrImageView(
                  data: reservation.qrCode!,
                  size: 216,
                  padding: EdgeInsets.zero,
                  eyeStyle: const QrEyeStyle(eyeShape: QrEyeShape.square, color: AppTheme.ink),
                  dataModuleStyle: const QrDataModuleStyle(
                    dataModuleShape: QrDataModuleShape.square,
                    color: AppTheme.ink,
                  ),
                  semanticsLabel: 'Giriş için QR kod',
                ),
              ),
            ),
            const SizedBox(height: 10),
            Text('Girişte bu kodu gösterin', textAlign: TextAlign.center, style: theme.textTheme.titleMedium),
            if (from != null && until != null)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  'Geçerli: ${Formatters.range(from, until)}',
                  textAlign: TextAlign.center,
                  style: theme.textTheme.bodyMedium?.copyWith(color: muted),
                ),
              ),
            const Divider(height: 40),
          ],
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: TicketFact(
                  label: 'Giriş',
                  value: sameDay
                      ? Formatters.time(Formatters.toIstanbul(reservation.startsAt))
                      : _moment(reservation.startsAt),
                ),
              ),
              Expanded(
                child: TicketFact(
                  label: 'Çıkış',
                  value: sameDay
                      ? Formatters.time(Formatters.toIstanbul(reservation.endsAt))
                      : _moment(reservation.endsAt),
                ),
              ),
              Expanded(
                child: TicketFact(label: 'Süre', value: Formatters.duration(reservation.durationMinutes)),
              ),
            ],
          ),
          if (sameDay) ...[
            const SizedBox(height: 18),
            TicketFact(label: 'Gün', value: Formatters.date(reservation.startsAt)),
          ],
          if (reservation.estimatedFee != null) ...[
            const SizedBox(height: 18),
            TicketFact(label: 'Tahmini ücret', value: reservation.estimatedFee!),
            const SizedBox(height: 4),
            Text(
              '${discount == null ? '' : '${discount.name} indirimi uygulandı. '}Kesin ücret çıkışta gerçek süreye göre hesaplanır.',
              style: theme.textTheme.bodySmall?.copyWith(color: muted),
            ),
          ],
          if (reservation.canCancel && deadline != null) ...[
            const SizedBox(height: 18),
            TicketFact(label: 'Son iptal zamanı', value: Formatters.shortDateTime(deadline)),
          ],
        ],
      ),
    );
  }

  String _moment(DateTime value) => Formatters.shortDateTime(value);
}
