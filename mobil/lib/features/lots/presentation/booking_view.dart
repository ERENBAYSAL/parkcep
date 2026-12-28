import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/formatters.dart';
import '../../reservations/presentation/confirm_reservation_view.dart';
import '../../reservations/presentation/reservations_view_model.dart';
import '../../vehicles/data/models/vehicle.dart';
import '../../vehicles/presentation/vehicle_form_sheet.dart';
import '../../vehicles/presentation/vehicles_view_model.dart';
import '../data/models/parking_lot.dart';
import 'booking_view_model.dart';
import 'campaign_tag.dart';
import 'lots_view.dart';
import 'spot_plan.dart';

/// Otopark ayrıntısı ve rezervasyon: zaman, araç ve park yeri seçimi.
class BookingView extends StatefulWidget {
  const BookingView({super.key, required this.lot, required this.vehicles, required this.reservations});

  final ParkingLot lot;
  final VehiclesViewModel vehicles;
  final ReservationsViewModel reservations;

  @override
  State<BookingView> createState() => _BookingViewState();
}

class _BookingViewState extends State<BookingView> {
  late final BookingViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _viewModel = BookingViewModel(
      lot: widget.lot,
      lots: dependencies.lotRepository,
      reservations: dependencies.reservationRepository,
    )..refresh();

    widget.vehicles
      ..addListener(_syncVehicle)
      ..load();
    _syncVehicle();
  }

  @override
  void dispose() {
    widget.vehicles.removeListener(_syncVehicle);
    _viewModel.dispose();
    super.dispose();
  }

  /// Araç listesi gelince ilk araç seçilir; seçili araç listeden çıkmışsa seçim yenilenir.
  void _syncVehicle() {
    final items = widget.vehicles.items;

    if (!items.any((v) => v.id == _viewModel.vehicle?.id)) {
      _viewModel.selectVehicle(items.isEmpty ? null : items.first);
    }
  }

  Future<void> _pickDate() async {
    final start = _viewModel.start;
    final today = _viewModel.today;

    final date = await showDatePicker(
      context: context,
      initialDate: start.isBefore(today) ? today : start,
      firstDate: today,
      lastDate: _viewModel.lastDate.isBefore(start) ? start : _viewModel.lastDate,
    );

    if (date != null) {
      _viewModel.setStart(DateTime(date.year, date.month, date.day, start.hour, start.minute));
    }
  }

  Future<void> _pickTime() async {
    final start = _viewModel.start;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(start),
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
        child: child!,
      ),
    );

    if (time != null) {
      _viewModel.setStart(DateTime(start.year, start.month, start.day, time.hour, time.minute));
    }
  }

  Future<void> _continue() async {
    final reservation = await _viewModel.hold();

    if (reservation == null || !mounted) {
      return;
    }

    await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => ConfirmReservationView(reservation: reservation, reservations: widget.reservations),
      ),
    );

    // Onaylandıysa yer dolmuş, vazgeçildiyse boşalmıştır; plan her durumda tazelenir.
    if (mounted) {
      await _viewModel.refresh();
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    return ListenableBuilder(
      listenable: Listenable.merge([_viewModel, widget.vehicles, session]),
      builder: (context, _) {
        final verified = session.user?.emailVerified ?? false;

        return Scaffold(
          appBar: AppBar(title: Text(widget.lot.name)),
          bottomNavigationBar: _BottomBar(
            viewModel: _viewModel,
            onContinue: verified && _viewModel.canHold ? _continue : null,
          ),
          body: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (!verified) ...[
                const InlineMessage(
                  message: 'Rezervasyon yapabilmek için önce e-postanızdaki doğrulama bağlantısını açın.',
                ),
                const SizedBox(height: 12),
              ],
              _LotInfoCard(lot: widget.lot),
              for (final campaign in widget.lot.campaigns)
                Padding(padding: const EdgeInsets.only(top: 12), child: CampaignTag(campaign: campaign)),
              const SizedBox(height: 20),
              _heading(context, 'Zaman'),
              _TimeCard(viewModel: _viewModel, onPickDate: _pickDate, onPickTime: _pickTime),
              const SizedBox(height: 20),
              _heading(context, 'Araç'),
              _VehiclePicker(viewModel: _viewModel, vehicles: widget.vehicles),
              const SizedBox(height: 20),
              _heading(context, 'Park yeri'),
              if (_viewModel.error != null) ...[
                InlineMessage(message: _viewModel.error!),
                const SizedBox(height: 12),
              ],
              _spots(),
            ],
          ),
        );
      },
    );
  }

  Widget _heading(BuildContext context, String text) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Text(text, style: Theme.of(context).textTheme.titleMedium),
      );

  Widget _spots() {
    final availability = _viewModel.availability;

    if (availability == null) {
      return _viewModel.loading
          ? const Padding(padding: EdgeInsets.all(24), child: Center(child: CircularProgressIndicator()))
          : const SizedBox.shrink();
    }

    final reason = availability.blockedReason;

    if (reason != null) {
      return InlineMessage(message: reason, isError: false);
    }

    return SpotPlan(
      availability: availability,
      selectedId: _viewModel.spot?.id,
      loading: _viewModel.loading,
      onSelect: _viewModel.selectSpot,
    );
  }
}

class _BottomBar extends StatelessWidget {
  const _BottomBar({required this.viewModel, required this.onContinue});

  final BookingViewModel viewModel;
  final VoidCallback? onContinue;

  @override
  Widget build(BuildContext context) {
    final spot = viewModel.spot;

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
        child: FilledButton(
          onPressed: onContinue,
          child: Text(
            viewModel.holding
                ? 'Yer ayrılıyor…'
                : spot == null
                    ? 'Park yeri seçin'
                    : '${spot.code} ile devam et',
          ),
        ),
      ),
    );
  }
}

class _LotInfoCard extends StatelessWidget {
  const _LotInfoCard({required this.lot});

  final ParkingLot lot;

  @override
  Widget build(BuildContext context) {
    final tariff = lot.tariff;
    final cutoff = lot.settings.cancellationCutoffMinutes;

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (lot.businessName != null) IconText(icon: Icons.business_outlined, text: lot.businessName!),
          if (lot.address != null) IconText(icon: Icons.place_outlined, text: lot.address!),
          IconText(icon: Icons.schedule, text: openStateText(lot.hours)),
          for (final day in lot.hours.days)
            Padding(
              padding: const EdgeInsets.only(left: 26, top: 4),
              child: Row(
                children: [Expanded(child: Text(day.name)), Text(day.text)],
              ),
            ),
          IconText(icon: Icons.payments_outlined, text: tariff?.headline ?? 'Tarife henüz belirlenmemiş'),
          if (tariff != null && tariff.details.isNotEmpty) IconText(icon: Icons.info_outline, text: tariff.details),
          IconText(
            icon: Icons.event_available,
            text: cutoff == 0
                ? 'Başlangıç saatine kadar iptal edilebilir'
                : 'Başlangıçtan en geç ${Formatters.duration(cutoff)} önce iptal edilebilir',
          ),
        ],
      ),
    );
  }
}

class _TimeCard extends StatelessWidget {
  const _TimeCard({required this.viewModel, required this.onPickDate, required this.onPickTime});

  final BookingViewModel viewModel;
  final VoidCallback onPickDate;
  final VoidCallback onPickTime;

  @override
  Widget build(BuildContext context) {
    final options = viewModel.lot.settings.durationOptions;

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton.icon(
                onPressed: onPickDate,
                icon: const Icon(Icons.calendar_today, size: 18),
                label: Text(Formatters.date(viewModel.startUtc)),
              ),
              OutlinedButton.icon(
                onPressed: onPickTime,
                icon: const Icon(Icons.access_time, size: 18),
                label: Text(Formatters.time(viewModel.start)),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (options.isEmpty)
            const Text('Bu otopark için rezervasyon süresi tanımlanmamış.')
          else ...[
            Wrap(
              spacing: 8,
              runSpacing: 4,
              children: [
                for (final option in options)
                  ChoiceChip(
                    label: Text(Formatters.duration(option)),
                    selected: viewModel.duration == option,
                    onSelected: (_) => viewModel.setDuration(option),
                  ),
              ],
            ),
            const SizedBox(height: 8),
            Text('Bitiş: ${Formatters.shortDateTime(viewModel.endUtc)}'),
          ],
        ],
      ),
    );
  }
}

class _VehiclePicker extends StatelessWidget {
  const _VehiclePicker({required this.viewModel, required this.vehicles});

  final BookingViewModel viewModel;
  final VehiclesViewModel vehicles;

  @override
  Widget build(BuildContext context) {
    if (!vehicles.loaded) {
      final error = vehicles.error;

      return error == null
          ? const LinearProgressIndicator()
          : TextButton(onPressed: () => vehicles.load(force: true), child: Text('$error Tekrar dene'));
    }

    return Wrap(
      spacing: 8,
      runSpacing: 4,
      children: [
        for (final Vehicle vehicle in vehicles.items)
          ChoiceChip(
            label: Text(vehicle.plateFormatted),
            selected: viewModel.vehicle?.id == vehicle.id,
            onSelected: (_) => viewModel.selectVehicle(vehicle),
          ),
        ActionChip(
          avatar: const Icon(Icons.add, size: 18),
          label: const Text('Araç ekle'),
          onPressed: () => showVehicleForm(context, vehicles),
        ),
      ],
    );
  }
}
