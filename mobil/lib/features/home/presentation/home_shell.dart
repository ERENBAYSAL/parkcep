import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/widgets/bay_nav_bar.dart';
import '../../account/presentation/account_view.dart';
import '../../auth/presentation/session_view_model.dart';
import '../../lots/data/models/parking_lot.dart';
import '../../lots/presentation/booking_view.dart';
import '../../lots/presentation/lots_view.dart';
import '../../lots/presentation/lots_view_model.dart';
import '../../notifications/presentation/notifications_view.dart';
import '../../notifications/presentation/notifications_view_model.dart';
import '../../reservations/presentation/reservations_view.dart';
import '../../reservations/presentation/reservations_view_model.dart';
import '../../vehicles/presentation/vehicles_view.dart';
import '../../vehicles/presentation/vehicles_view_model.dart';
import 'dashboard_view.dart';

/// Giriş yapmış müşterinin ana ekranı: alt gezinme çubuğu ve sekmeler.
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> with WidgetsBindingObserver {
  static const _lotsTab = 1;
  static const _vehiclesTab = 3;

  int _index = 0;

  // Birden fazla ekranın paylaştığı listeler burada tutulur.
  late final SessionViewModel _session;
  late final VehiclesViewModel _vehicles;
  late final LotsViewModel _lots;
  late final ReservationsViewModel _reservations;
  late final NotificationsViewModel _notifications;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _session = dependencies.session..addListener(_onSession);
    _vehicles = VehiclesViewModel(dependencies.vehicleRepository)..load();
    _lots = LotsViewModel(dependencies.lotRepository)..load();
    _reservations = ReservationsViewModel(dependencies.reservationRepository)..load();
    _notifications = NotificationsViewModel(dependencies.notificationRepository)..load();

    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _session.removeListener(_onSession);
    _vehicles.dispose();
    _lots.dispose();
    _reservations.dispose();
    _notifications.dispose();
    super.dispose();
  }

  /// Uygulamaya dönülünce tazelenir: e-posta doğrulanmış, araç girişi yapılmış veya bildirim gelmiş olabilir.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _session.status == SessionStatus.signedIn) {
      _refresh();
    }
  }

  /// Oturum kapanınca üstte açık kalan ekranlar da kapanır; yoksa giriş ekranı arkada kalırdı.
  void _onSession() {
    if (_session.status != SessionStatus.signedIn && mounted) {
      Navigator.of(context).popUntil((route) => route.isFirst);
    }
  }

  Future<void> _refresh() async {
    await Future.wait([_session.refreshUser(), _reservations.reload(), _notifications.reload()]);
  }

  void _openLot(ParkingLot lot) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => BookingView(lot: lot, vehicles: _vehicles, reservations: _reservations),
      ),
    );
  }

  void _openNotifications() {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => NotificationsView(viewModel: _notifications, reservations: _reservations),
      ),
    );
  }

  void _select(int index) => setState(() => _index = index);

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      extendBody: true,
      body: IndexedStack(
        index: _index,
        children: [
          DashboardView(
            vehicles: _vehicles,
            lots: _lots,
            reservations: _reservations,
            notifications: _notifications,
            onRefresh: () => Future.wait([_refresh(), _vehicles.load(force: true), _lots.reload()]),
            onOpenLot: _openLot,
            onOpenVehicles: () => _select(_vehiclesTab),
            onFindLot: () => _select(_lotsTab),
            onOpenNotifications: _openNotifications,
          ),
          LotsView(viewModel: _lots, onOpen: _openLot),
          ReservationsView(viewModel: _reservations, onFindLot: () => _select(_lotsTab)),
          VehiclesView(viewModel: _vehicles),
          const AccountView(),
        ],
      ),
      bottomNavigationBar: BayNavBar(
        index: _index,
        onSelect: _select,
        items: const [
          BayNavItem(icon: Icons.home_outlined, selectedIcon: Icons.home_rounded, label: 'Panel'),
          BayNavItem(icon: Icons.local_parking_rounded, selectedIcon: Icons.local_parking_rounded, label: 'Otopark'),
          BayNavItem(
            icon: Icons.confirmation_number_outlined,
            selectedIcon: Icons.confirmation_number_rounded,
            label: 'Rezervasyon',
          ),
          BayNavItem(
            icon: Icons.directions_car_outlined,
            selectedIcon: Icons.directions_car_rounded,
            label: 'Araçlarım',
          ),
          BayNavItem(icon: Icons.person_outline_rounded, selectedIcon: Icons.person_rounded, label: 'Hesap'),
        ],
      ),
    );
  }
}
