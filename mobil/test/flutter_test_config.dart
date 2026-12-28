import 'dart:async';

import 'package:intl/date_symbol_data_local.dart';
import 'package:park_yonetim_mobile/features/reservations/presentation/reservation_detail_view_model.dart';

Future<void> testExecutable(FutureOr<void> Function() testMain) async {
  await initializeDateFormatting('tr_TR');

  // Örnek veriler (test/fixtures) bu güne göre hazırlandı; testler takvimden bağımsız çalışır.
  ReservationDetailViewModel.now = () => DateTime.utc(2026, 12, 27, 9);

  await testMain();
}
