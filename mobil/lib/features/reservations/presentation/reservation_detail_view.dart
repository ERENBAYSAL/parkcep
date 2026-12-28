import 'package:flutter/material.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/reservation.dart';
import 'extend_sheet.dart';
import 'reservation_card.dart';
import 'reservation_detail_view_model.dart';
import 'reservations_view_model.dart';

Future<void> openReservation(BuildContext context, int id, ReservationsViewModel list) {
  return Navigator.of(context).push(
    MaterialPageRoute<void>(builder: (_) => ReservationDetailView(id: id, list: list)),
  );
}

class ReservationDetailView extends StatefulWidget {
  const ReservationDetailView({super.key, required this.id, required this.list});

  final int id;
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
              minimumSize: const Size(0, 40),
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
                : const Center(child: CircularProgressIndicator());
          }

          return RefreshIndicator(
            onRefresh: _viewModel.load,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(16),
              children: [
                if (_viewModel.error != null) ...[
                  InlineMessage(message: _viewModel.error!),
                  const SizedBox(height: 12),
                ],
                if (reservation.isActive && _viewModel.availableExtensions.isEmpty) ...[
                  const InlineMessage(
                    message: 'Rezervasyon süreniz doldu ve artık uzatılamaz. '
                        'Aracınız içerideyse ücret, çıkışta gerçek süreye göre hesaplanır.',
                  ),
                  const SizedBox(height: 12),
                ],
                if (reservation.qrCode != null) ...[_QrCard(reservation: reservation), const SizedBox(height: 12)],
                _DetailsCard(reservation: reservation),
                const SizedBox(height: 16),
                if (_viewModel.availableExtensions.isNotEmpty)
                  FilledButton.icon(
                    onPressed: _viewModel.busy ? null : _extend,
                    icon: const Icon(Icons.more_time),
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

class _QrCard extends StatelessWidget {
  const _QrCard({required this.reservation});

  final Reservation reservation;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final from = reservation.qrValidFrom;
    final until = reservation.qrValidUntil;

    return AppCard(
      child: Column(
        children: [
          // Koyu temada da okunabilsin diye kod her zaman beyaz zemindedir.
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12)),
            child: QrImageView(
              data: reservation.qrCode!,
              size: 220,
              padding: EdgeInsets.zero,
              semanticsLabel: 'Giriş için QR kod',
            ),
          ),
          const SizedBox(height: 12),
          Text('Girişte bu kodu gösterin', style: theme.textTheme.titleMedium),
          if (from != null && until != null)
            Text(
              'Geçerli: ${Formatters.range(from, until)}',
              textAlign: TextAlign.center,
              style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
            ),
        ],
      ),
    );
  }
}

class _DetailsCard extends StatelessWidget {
  const _DetailsCard({required this.reservation});

  final Reservation reservation;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final deadline = reservation.cancelDeadline;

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
                Text(reservation.lotName, style: theme.textTheme.titleLarge),
                StatusBadge(label: reservation.status.label, tone: reservationTone(reservation.status)),
              ],
            ),
          ),
          const SizedBox(height: 6),
          IconText(icon: Icons.local_parking, text: 'Park yeri ${reservation.spotCode}'),
          IconText(icon: Icons.directions_car_outlined, text: reservation.plate),
          IconText(
            icon: Icons.schedule,
            text: '${Formatters.range(reservation.startsAt, reservation.endsAt)} '
                '(${Formatters.duration(reservation.durationMinutes)})',
          ),
          if (reservation.estimatedFee != null)
            IconText(
              icon: Icons.payments_outlined,
              text: 'Tahmini ücret ${reservation.estimatedFee}'
                  '${reservation.discount == null ? '' : ' (${reservation.discount!.name} indirimiyle)'}. Kesin ücret çıkışta gerçek süreye göre hesaplanır.',
            ),
          if (reservation.canCancel && deadline != null)
            IconText(icon: Icons.event_available, text: 'Son iptal zamanı: ${Formatters.shortDateTime(deadline)}'),
        ],
      ),
    );
  }
}
