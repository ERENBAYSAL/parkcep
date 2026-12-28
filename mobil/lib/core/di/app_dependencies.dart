import 'package:flutter/widgets.dart';
import 'package:http/http.dart' as http;

import '../../features/auth/data/auth_repository.dart';
import '../../features/auth/presentation/session_view_model.dart';
import '../../features/lots/data/lot_repository.dart';
import '../../features/notifications/data/notification_repository.dart';
import '../../features/pickups/data/pickup_repository.dart';
import '../../features/reservations/data/reservation_repository.dart';
import '../../features/subscriptions/data/subscription_repository.dart';
import '../../features/vehicles/data/vehicle_repository.dart';
import '../config/app_config.dart';
import '../network/api_client.dart';
import '../storage/token_store.dart';

/// Uygulamanın ortak nesneleri (tek yerde kurulur, ağaçta [AppScope] ile paylaşılır).
class AppDependencies {
  AppDependencies({
    required this.api,
    required this.tokenStore,
    required this.authRepository,
    required this.vehicleRepository,
    required this.lotRepository,
    required this.reservationRepository,
    required this.subscriptionRepository,
    required this.notificationRepository,
    required this.pickupRepository,
    required this.session,
  });

  /// [tokenStore] ve [client] yalnızca testlerde verilir.
  factory AppDependencies.create({TokenStore? tokenStore, http.Client? client}) {
    tokenStore ??= SecureTokenStore();

    final api = ApiClient(baseUrl: AppConfig.apiBaseUrl, readToken: tokenStore.read, client: client);

    final authRepository = AuthRepository(api: api, tokenStore: tokenStore, deviceName: AppConfig.deviceName);
    final session = SessionViewModel(authRepository);

    // Herhangi bir istek 401 dönerse (belirteç iptal/süresi dolmuş) oturum düşer.
    api.onUnauthorized = session.handleUnauthorized;

    return AppDependencies(
      api: api,
      tokenStore: tokenStore,
      authRepository: authRepository,
      vehicleRepository: VehicleRepository(api),
      lotRepository: LotRepository(api),
      reservationRepository: ReservationRepository(api),
      subscriptionRepository: SubscriptionRepository(api),
      notificationRepository: NotificationRepository(api),
      pickupRepository: PickupRepository(api),
      session: session,
    );
  }

  final ApiClient api;
  final TokenStore tokenStore;
  final AuthRepository authRepository;
  final VehicleRepository vehicleRepository;
  final LotRepository lotRepository;
  final ReservationRepository reservationRepository;
  final SubscriptionRepository subscriptionRepository;
  final NotificationRepository notificationRepository;
  final PickupRepository pickupRepository;
  final SessionViewModel session;
}

class AppScope extends InheritedWidget {
  const AppScope({super.key, required this.dependencies, required super.child});

  final AppDependencies dependencies;

  /// build içinde kullanılır.
  static AppDependencies of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();

    assert(scope != null, 'AppScope bulunamadı.');

    return scope!.dependencies;
  }

  /// initState içinde kullanılır (dinleme kaydı yapmaz).
  static AppDependencies read(BuildContext context) {
    final scope = context.getInheritedWidgetOfExactType<AppScope>();

    assert(scope != null, 'AppScope bulunamadı.');

    return scope!.dependencies;
  }

  @override
  bool updateShouldNotify(AppScope oldWidget) => dependencies != oldWidget.dependencies;
}
