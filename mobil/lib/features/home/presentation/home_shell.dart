import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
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
      body: IndexedStack(
        index: _index,
        children: [
          DashboardView(
            vehicles: _vehicles,
            reservations: _reservations,
            notifications: _notifications,
            onRefresh: () => Future.wait([_refresh(), _vehicles.load(force: true)]),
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
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: _select,
        destinations: const [
          NavigationDestination(icon: Icon(Icons.dashboard_outlined), selectedIcon: Icon(Icons.dashboard), label: 'Panel'),
          NavigationDestination(icon: Icon(Icons.search), label: 'Otopark'),
          NavigationDestination(
            icon: Icon(Icons.event_note_outlined),
            selectedIcon: Icon(Icons.event_note),
            label: 'Rezervasyon',
          ),
          NavigationDestination(
            icon: Icon(Icons.directions_car_outlined),
            selectedIcon: Icon(Icons.directions_car),
            label: 'Araçlarım',
          ),
          NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Hesap'),
        ],
      ),
    );
  }
}
