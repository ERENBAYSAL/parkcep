import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'core/config/app_config.dart';
import 'core/di/app_dependencies.dart';
import 'core/ui/theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('tr_TR');

  final problem = AppConfig.problem;

  if (problem != null) {
    runApp(_ProblemApp(message: problem));

    return;
  }

  final dependencies = AppDependencies.create();

  // Kayıtlı oturum varsa arka planda doğrulanır; o sürece "kontrol ediliyor" ekranı görünür.
  dependencies.session.restore();

  runApp(ParkApp(dependencies: dependencies));
}

/// Yanlış derlenmiş yayın sürümünde uygulamanın yerine görünür; hiçbir istek gönderilmez.
class _ProblemApp extends StatelessWidget {
  const _ProblemApp({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(),
      darkTheme: AppTheme.dark(),
      home: Scaffold(
        body: SafeArea(
          child: Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Text(message, textAlign: TextAlign.center),
            ),
          ),
        ),
      ),
    );
  }
}
