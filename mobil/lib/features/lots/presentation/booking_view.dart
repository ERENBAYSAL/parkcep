import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/asphalt.dart';
import '../../../core/ui/widgets/car.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/plate_badge.dart';
import '../../../core/ui/widgets/pressable.dart';
import '../../../core/utils/formatters.dart';
import '../../reservations/data/models/reservation.dart';
import '../../reservations/presentation/confirm_reservation_view.dart';
import '../../reservations/presentation/reservation_detail_view.dart';
import '../../reservations/presentation/reservations_view_model.dart';
import '../../vehicles/data/models/vehicle.dart';
import '../../vehicles/presentation/vehicle_form_sheet.dart';
import '../../vehicles/presentation/vehicles_view_model.dart';
import '../data/models/parking_lot.dart';
import 'booking_view_model.dart';
import 'campaign_tag.dart';
import 'date_strip.dart';
import 'lots_view.dart';
import 'spot_plan.dart';
import 'time_ruler.dart';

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
      builder: (context, child) =>
          MediaQuery(data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true), child: child!),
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

    final confirmed = await Navigator.of(context).push<Reservation>(
      MaterialPageRoute(
        builder: (_) => ConfirmReservationView(reservation: reservation, reservations: widget.reservations),
      ),
    );

    if (!mounted) {
      return;
    }

    // Onaylandıysa yer dolmuş, vazgeçildiyse boşalmıştır; plan her durumda tazelenir.
    unawaited(_viewModel.refresh());

    if (confirmed != null) {
      await openReservation(context, confirmed.id, widget.reservations, fresh: true);

      // Bilet ekranında iptal edildiyse yer yeniden boştur.
      if (mounted) {
        await _viewModel.refresh();
      }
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
          bottomNavigationBar: _BottomBar(
            viewModel: _viewModel,
            onContinue: verified && _viewModel.canHold ? _continue : null,
          ),
          body: CustomScrollView(
            slivers: [
              _LotHeader(lot: widget.lot),
              SliverPadding(
                padding: const EdgeInsets.only(top: 20, bottom: 24),
                sliver: SliverList.list(
                  children: [
                    if (!verified)
                      const _Inset(
                        bottom: 16,
                        child: InlineMessage(
                          message: 'Rezervasyon yapabilmek için önce e-postanızdaki doğrulama bağlantısını açın.',
                        ),
                      ),
                    for (final campaign in widget.lot.campaigns)
                      _Inset(bottom: 16, child: CampaignTag(campaign: campaign)),
                    _heading(context, 'Ne zaman?'),
                    DateStrip(
                      today: _viewModel.today,
                      lastDate: _viewModel.lastDate,
                      selected: _viewModel.start,
                      onSelect: _setDay,
                      onOpenCalendar: _pickDate,
                    ),
                    const SizedBox(height: 12),
                    _Inset(
                      child: _TimeCard(viewModel: _viewModel, onPickTime: _pickTime),
                    ),
                    const SizedBox(height: 28),
                    _heading(context, 'Hangi araçla?'),
                    _VehiclePicker(viewModel: _viewModel, vehicles: widget.vehicles),
                    const SizedBox(height: 28),
                    _heading(context, 'Park yeri', detail: _freeText()),
                    if (_viewModel.error != null) _Inset(bottom: 12, child: InlineMessage(message: _viewModel.error!)),
                    _Inset(child: _spots()),
                    const SizedBox(height: 16),
                    _Inset(child: _LotFacts(lot: widget.lot)),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  /// Gün değişince saat korunur; bugüne dönülüp saat geçmişte kaldıysa ilk uygun çeyreğe alınır.
  void _setDay(DateTime day) {
    final start = _viewModel.start;
    final earliest = BookingViewModel.nextQuarter(Formatters.nowIstanbul());
    final wanted = DateTime(day.year, day.month, day.day, start.hour, start.minute);

    _viewModel.setStart(DateUtils.isSameDay(day, earliest) && wanted.isBefore(earliest) ? earliest : wanted);
  }

  String? _freeText() {
    final availability = _viewModel.availability;

    return availability == null || availability.totalSpots == 0
        ? null
        : '${availability.availableSpots} / ${availability.totalSpots} yer boş';
  }

  Widget _heading(BuildContext context, String text, {String? detail}) => _Inset(
    horizontal: 20,
    bottom: 12,
    child: Wrap(
      alignment: WrapAlignment.spaceBetween,
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: 12,
      children: [
        Text(text, style: Theme.of(context).textTheme.titleLarge),
        if (detail != null)
          Text(
            detail,
            style: Theme.of(
              context,
            ).textTheme.bodyMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
          ),
      ],
    ),
  );

  Widget _spots() {
    final availability = _viewModel.availability;

    if (availability == null) {
      return _viewModel.loading
          ? const Asphalt(
              borderRadius: BorderRadius.all(Radius.circular(AppTheme.cardRadius)),
              child: SizedBox(
                height: 220,
                width: double.infinity,
                child: Center(child: CircularProgressIndicator(color: AppTheme.paint)),
              ),
            )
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
      carColor: carPaint(_viewModel.vehicle?.color),
      onSelect: _viewModel.selectSpot,
    );
  }
}

class _Inset extends StatelessWidget {
  const _Inset({required this.child, this.horizontal = 16, this.bottom = 0});

  final Widget child;
  final double horizontal;
  final double bottom;

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.fromLTRB(horizontal, 0, horizontal, bottom),
    child: SizedBox(width: double.infinity, child: child),
  );
}

/// Asfalt başlık: ad, adres, fiyat. Kaydırınca küçülüp üstte kalır.
class _LotHeader extends StatelessWidget {
  const _LotHeader({required this.lot});

  final ParkingLot lot;

  @override
  Widget build(BuildContext context) {
    final scaler = MediaQuery.textScalerOf(context);
    final width = MediaQuery.sizeOf(context).width - 40;
    final nameStyle = AppTheme.sign(33, color: Colors.white, height: 1.05);

    // Uzun ad iki satıra, büyük yazıda fiyat ve saat alt alta iner; başlık buna göre uzar.
    final name = TextPainter(
      text: TextSpan(text: lot.name, style: nameStyle),
      textDirection: TextDirection.ltr,
      textScaler: scaler,
      maxLines: 2,
    )..layout(maxWidth: width);
    final scale = scaler.scale(1);
    final content = name.height + (lot.address == null ? 0 : 5 + 23 * scale) + 14 + 32 * scale * (scale > 1.2 ? 2 : 1);
    name.dispose();

    return SliverAppBar(
      pinned: true,
      expandedHeight: 52 + content + 22,
      backgroundColor: AppTheme.asphalt,
      foregroundColor: Colors.white,
      systemOverlayStyle: SystemUiOverlayStyle.light,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(bottom: Radius.circular(28))),
      clipBehavior: Clip.antiAlias,
      title: _CollapsedTitle(lot.name),
      flexibleSpace: FlexibleSpaceBar(
        collapseMode: CollapseMode.pin,
        background: Asphalt(
          borderRadius: const BorderRadius.vertical(bottom: Radius.circular(28)),
          child: Align(
            alignment: Alignment.bottomLeft,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 0, 20, 22),
              child: OnAsphalt(
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.bottomLeft,
                  child: SizedBox(
                    width: width,
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(lot.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: nameStyle),
                        if (lot.address != null)
                          Padding(
                            padding: const EdgeInsets.only(top: 5),
                            child: Text(
                              lot.address!,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(color: AppTheme.chalk, fontSize: 15),
                            ),
                          ),
                        const SizedBox(height: 14),
                        Wrap(
                          spacing: 18,
                          runSpacing: 6,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          children: [
                            PriceText(tariff: lot.tariff, size: 24),
                            OpenState(hours: lot.hours),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Otoparkın adı yalnızca başlık küçülünce üst çubukta görünür.
class _CollapsedTitle extends StatelessWidget {
  const _CollapsedTitle(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    final settings = context.dependOnInheritedWidgetOfExactType<FlexibleSpaceBarSettings>();
    final collapsed = settings != null && settings.currentExtent <= settings.minExtent + 24;

    return ExcludeSemantics(
      excluding: !collapsed,
      child: AnimatedOpacity(
        opacity: collapsed ? 1 : 0,
        duration: const Duration(milliseconds: 180),
        child: collapsed ? Text(text, style: AppTheme.sign(22, color: Colors.white)) : const SizedBox.shrink(),
      ),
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
    final scheme = Theme.of(context).colorScheme;

    return DecoratedBox(
      decoration: BoxDecoration(
        color: scheme.surface,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
        boxShadow: const [BoxShadow(color: Color(0x1F101820), blurRadius: 24, offset: Offset(0, -6))],
      ),
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.only(bottom: 14),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: FilledButton(
            onPressed: onContinue,
            child: AnimatedSwitcher(
              duration: const Duration(milliseconds: 200),
              child: Text(
                viewModel.holding
                    ? 'Yer ayrılıyor…'
                    : spot == null
                    ? 'Park yeri seçin'
                    : '${spot.code} ile devam et',
                key: ValueKey('${spot?.id}-${viewModel.holding}'),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Tarife, çalışma saatleri ve iptal kuralı; açılıp kapanır.
class _LotFacts extends StatelessWidget {
  const _LotFacts({required this.lot});

  final ParkingLot lot;

  @override
  Widget build(BuildContext context) {
    final tariff = lot.tariff;
    final cutoff = lot.settings.cancellationCutoffMinutes;

    return AppCard(
      padding: EdgeInsets.zero,
      child: Theme(
        data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
        child: ExpansionTile(
          title: Text('Tarife ve kurallar', style: Theme.of(context).textTheme.titleMedium),
          tilePadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 4),
          childrenPadding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
          children: [
            if (tariff != null && tariff.details.isNotEmpty)
              IconText(icon: Icons.payments_outlined, text: tariff.details),
            IconText(
              icon: Icons.event_available_outlined,
              text: cutoff == 0
                  ? 'Başlangıç saatine kadar iptal edilebilir'
                  : 'Başlangıçtan en geç ${Formatters.duration(cutoff)} önce iptal edilebilir',
            ),
            if (lot.businessName != null) IconText(icon: Icons.business_outlined, text: lot.businessName!),
            for (final day in lot.hours.days)
              Padding(
                padding: const EdgeInsets.only(left: 28, top: 6),
                child: Row(
                  children: [
                    Expanded(child: Text(day.name)),
                    Text(day.text),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _TimeCard extends StatelessWidget {
  const _TimeCard({required this.viewModel, required this.onPickTime});

  final BookingViewModel viewModel;
  final VoidCallback onPickTime;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final options = viewModel.lot.settings.durationOptions;

    return AppCard(
      padding: const EdgeInsets.symmetric(vertical: 16),
      child: Column(
        children: [
          TimeRuler(
            value: viewModel.start,
            earliest: BookingViewModel.nextQuarter(Formatters.nowIstanbul()),
            onChanged: viewModel.setStart,
            onTapTime: onPickTime,
          ),
          const SizedBox(height: 14),
          if (options.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: 20),
              child: Text('Bu otopark için rezervasyon süresi tanımlanmamış.'),
            )
          else ...[
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(
                children: [
                  for (final option in options)
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ChoiceChip(
                        backgroundColor: theme.colorScheme.surfaceContainerHigh,
                        label: Text(Formatters.duration(option)),
                        selected: viewModel.duration == option,
                        onSelected: (_) => viewModel.setDuration(option),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            Text(
              'Bitiş: ${Formatters.shortDateTime(viewModel.endUtc)}',
              style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
            ),
          ],
        ],
      ),
    );
  }
}

/// Araçlar kendi renkleriyle yan yana; seçili olan öne çıkar.
class _VehiclePicker extends StatelessWidget {
  const _VehiclePicker({required this.viewModel, required this.vehicles});

  final BookingViewModel viewModel;
  final VehiclesViewModel vehicles;

  @override
  Widget build(BuildContext context) {
    if (!vehicles.loaded) {
      final error = vehicles.error;

      return _Inset(
        child: error == null
            ? const LinearProgressIndicator()
            : TextButton(onPressed: () => vehicles.load(force: true), child: Text('$error Tekrar dene')),
      );
    }

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final vehicle in vehicles.items)
              _VehicleOption(
                vehicle: vehicle,
                selected: viewModel.vehicle?.id == vehicle.id,
                onTap: () => viewModel.selectVehicle(vehicle),
              ),
            _AddVehicle(onTap: () => showVehicleForm(context, vehicles)),
          ],
        ),
      ),
    );
  }
}

class _VehicleOption extends StatelessWidget {
  const _VehicleOption({required this.vehicle, required this.selected, required this.onTap});

  final Vehicle vehicle;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Padding(
      padding: const EdgeInsets.only(right: 10),
      child: Semantics(
        selected: selected,
        child: Pressable(
          onTap: onTap,
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 220),
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
            decoration: BoxDecoration(
              color: scheme.surface,
              borderRadius: BorderRadius.circular(22),
              border: Border.all(color: selected ? scheme.primary : Colors.transparent, width: 2.5),
            ),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                CarView(color: carPaint(vehicle.color), length: 92, quarterTurns: 1),
                const SizedBox(height: 10),
                PlateBadge(vehicle.plateFormatted, fontSize: 16),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _AddVehicle extends StatelessWidget {
  const _AddVehicle({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Pressable(
      onTap: onTap,
      child: Container(
        constraints: const BoxConstraints(minWidth: 116),
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(color: scheme.surface, borderRadius: BorderRadius.circular(22)),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(Icons.add_rounded, size: 32, color: scheme.primary),
            const SizedBox(height: 6),
            Text('Araç ekle', style: Theme.of(context).textTheme.titleSmall?.copyWith(color: scheme.primary)),
          ],
        ),
      ),
    );
  }
}
