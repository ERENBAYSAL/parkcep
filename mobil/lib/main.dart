import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'core/di/app_dependencies.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('tr_TR');

  final dependencies = AppDependencies.create();

  // Kayıtlı oturum varsa arka planda doğrulanır; o sürece "kontrol ediliyor" ekranı görünür.
  dependencies.session.restore();

  runApp(ParkApp(dependencies: dependencies));
}
