import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/brand_mark.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../home/presentation/home_shell.dart';
import 'login_view.dart';
import 'session_view_model.dart';

/// Oturum durumuna göre doğru ekranı gösterir.
class AuthGate extends StatelessWidget {
  const AuthGate({super.key});

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    return ListenableBuilder(
      listenable: session,
      builder: (context, _) {
        switch (session.status) {
          case SessionStatus.checking:
            return const _SplashView();
          case SessionStatus.offline:
            return Scaffold(
              body: SafeArea(
                child: ErrorView(message: session.message ?? 'Bağlantı kurulamadı.', onRetry: session.restore),
              ),
            );
          case SessionStatus.signedOut:
            return const LoginView();
          case SessionStatus.signedIn:
            return const HomeShell();
        }
      },
    );
  }
}

class _SplashView extends StatelessWidget {
  const _SplashView();

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.asphalt,
      body: Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const BrandMark(size: 72),
            const SizedBox(height: 24),
            const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)),
          ],
        ),
      ),
    );
  }
}
