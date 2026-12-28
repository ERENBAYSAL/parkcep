import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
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
            style: FilledButton.styleFrom(minimumSize: const Size(0, 40)),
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
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;

    return Scaffold(
      appBar: AppBar(title: const Text('Hesap')),
      body: ListenableBuilder(
        listenable: session,
        builder: (context, _) {
          final user = session.user;

          if (user == null) {
            return const SizedBox.shrink();
          }

          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              AppCard(
                child: Row(
                  children: [
                    CircleAvatar(
                      radius: 26,
                      backgroundColor: scheme.primary,
                      child: Text(
                        user.name.isEmpty ? '?' : user.name.characters.first.toUpperCase(),
                        style: TextStyle(color: scheme.onPrimary, fontSize: 20, fontWeight: FontWeight.w700),
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(user.name, style: theme.textTheme.titleMedium),
                          Text(user.email, style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant)),
                          Text(
                            user.emailVerified ? 'E-posta doğrulandı' : 'E-posta doğrulanmadı',
                            style: theme.textTheme.bodySmall?.copyWith(
                              color: user.emailVerified ? scheme.onSurfaceVariant : scheme.error,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              AppCard(
                padding: EdgeInsets.zero,
                child: Column(
                  children: [
                    _MenuRow(
                      icon: Icons.badge_outlined,
                      label: 'Ad soyad',
                      onTap: () => _open(context, EditNameView(currentName: user.name)),
                    ),
                    const Divider(height: 1),
                    _MenuRow(
                      icon: Icons.group_outlined,
                      label: 'Teslim yetkililerim',
                      onTap: () => _open(context, const PickupsView()),
                    ),
                    const Divider(height: 1),
                    _MenuRow(
                      icon: Icons.lock_outline,
                      label: 'Parola değiştir',
                      onTap: () => _open(context, const ChangePasswordView()),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 24),
              OutlinedButton.icon(
                style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                onPressed: () => _confirmSignOut(context),
                icon: const Icon(Icons.logout),
                label: const Text('Çıkış yap'),
              ),
              const SizedBox(height: 8),
              TextButton(
                style: TextButton.styleFrom(minimumSize: const Size.fromHeight(48), foregroundColor: scheme.error),
                onPressed: () => _open(context, const DeleteAccountView()),
                child: const Text('Hesabımı sil'),
              ),
            ],
          );
        },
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
    return ListTile(leading: Icon(icon), title: Text(label), trailing: const Icon(Icons.chevron_right), onTap: onTap);
  }
}
