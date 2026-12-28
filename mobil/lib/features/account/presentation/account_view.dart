import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/asphalt.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../pickups/presentation/pickups_view.dart';
import 'account_forms.dart';

class AccountView extends StatelessWidget {
  const AccountView({super.key});

  void _open(BuildContext context, Widget page) {
    Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page));
  }

  Future<void> _confirmSignOut(BuildContext context) async {
    final session = AppScope.read(context).session;

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Çıkış yap'),
        content: const Text('Hesabınızdan çıkış yapılacak.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(dialogContext).pop(false), child: const Text('Vazgeç')),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Çıkış yap'),
          ),
        ],
      ),
    );

    if (confirmed == true) {
      await session.signOut();
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: ListenableBuilder(
          listenable: session,
          builder: (context, _) {
            final user = session.user;

            if (user == null) {
              return const SizedBox.shrink();
            }

            return ListView(
              padding: EdgeInsets.fromLTRB(0, 0, 0, 24 + MediaQuery.paddingOf(context).bottom),
              children: [
                const ScreenTitle('Hesap'),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: Asphalt(
                    borderRadius: BorderRadius.circular(AppTheme.cardRadius),
                    child: OnAsphalt(
                      child: Padding(
                        padding: const EdgeInsets.all(22),
                        child: Row(
                          children: [
                            CustomPaint(
                              painter: const BayPainter(color: AppTheme.paint, width: 4, fill: Color(0x1FFFC72C)),
                              child: SizedBox(
                                width: 62,
                                height: 74,
                                child: Center(
                                  child: Text(
                                    user.name.isEmpty ? '?' : user.name.characters.first.toUpperCase(),
                                    textScaler: TextScaler.noScaling,
                                    style: AppTheme.sign(42, color: Colors.white),
                                  ),
                                ),
                              ),
                            ),
                            const SizedBox(width: 18),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(user.name, style: AppTheme.sign(27, height: 1.15)),
                                  const SizedBox(height: 4),
                                  Text(user.email, style: const TextStyle(color: AppTheme.chalk, fontSize: 15)),
                                  if (!user.emailVerified)
                                    const Text(
                                      'E-posta doğrulanmadı',
                                      style: TextStyle(color: AppTheme.paint, fontSize: 14, height: 1.6),
                                    ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: Material(
                    color: scheme.surface,
                    borderRadius: BorderRadius.circular(AppTheme.cardRadius),
                    clipBehavior: Clip.antiAlias,
                    child: Column(
                      children: [
                        _MenuRow(
                          icon: Icons.badge_outlined,
                          label: 'Ad soyad',
                          onTap: () => _open(context, EditNameView(currentName: user.name)),
                        ),
                        _MenuRow(
                          icon: Icons.group_outlined,
                          label: 'Teslim yetkililerim',
                          onTap: () => _open(context, const PickupsView()),
                        ),
                        _MenuRow(
                          icon: Icons.lock_outline_rounded,
                          label: 'Parola değiştir',
                          onTap: () => _open(context, const ChangePasswordView()),
                        ),
                        _MenuRow(icon: Icons.logout_rounded, label: 'Çıkış yap', onTap: () => _confirmSignOut(context)),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                TextButton(
                  style: TextButton.styleFrom(minimumSize: const Size.fromHeight(52), foregroundColor: scheme.error),
                  onPressed: () => _open(context, const DeleteAccountView()),
                  child: const Text('Hesabımı sil'),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return ListTile(
      contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 6),
      leading: Icon(icon, color: theme.colorScheme.primary, size: 26),
      title: Text(label, style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500)),
      trailing: Icon(Icons.chevron_right_rounded, color: theme.colorScheme.onSurfaceVariant),
      onTap: onTap,
    );
  }
}
