import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/authorized_pickup.dart';
import 'pickup_form_sheet.dart';
import 'pickups_view_model.dart';

/// Müşterinin aracını teslim alabilecek kişiler.
class PickupsView extends StatefulWidget {
  const PickupsView({super.key});

  @override
  State<PickupsView> createState() => _PickupsViewState();
}

class _PickupsViewState extends State<PickupsView> {
  late final PickupsViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    _viewModel = PickupsViewModel(AppScope.read(context).pickupRepository)..load();
  }

  @override
  void dispose() {
    _viewModel.dispose();
    super.dispose();
  }

  Future<void> _add() async {
    if (await showPickupForm(context)) {
      await _viewModel.load();

      if (mounted) {
        showMessage(context, 'Teslim yetkilisi eklendi.');
      }
    }
  }

  Future<void> _revoke(AuthorizedPickup pickup) async {
    final confirmed = await confirmDestructive(
      context,
      title: 'Yetkiyi kaldır',
      message: '${pickup.name} artık aracınızı teslim alamayacak.',
      action: 'Yetkiyi kaldır',
    );

    if (!confirmed) {
      return;
    }

    final error = await _viewModel.revoke(pickup);

    if (mounted) {
      showMessage(context, error ?? 'Yetki kaldırıldı.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Teslim yetkililerim')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _add,
        icon: const Icon(Icons.person_add_alt),
        label: const Text('Kişi ekle'),
      ),
      body: ListenableBuilder(
        listenable: _viewModel,
        builder: (context, _) {
          final error = _viewModel.error;

          if (!_viewModel.loaded) {
            return error != null
                ? ErrorView(message: error, onRetry: _viewModel.load)
                : const Center(child: CircularProgressIndicator());
          }

          return RefreshIndicator(
            onRefresh: _viewModel.load,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
              children: [
                Text(
                  'Aracınızı sizin yerinize alabilecek kişiler. Rezervasyonla veya abonelikle giren aracınız için geçerlidir; '
                  'görevli, teslim ederken kimlik kontrolü yapar.',
                  style: Theme.of(context).textTheme.bodyMedium,
                ),
                const SizedBox(height: 16),
                if (error != null) ...[InlineMessage(message: error), const SizedBox(height: 12)],
                if (_viewModel.items.isEmpty)
                  const Padding(
                    padding: EdgeInsets.only(top: 48),
                    child: EmptyState(icon: Icons.group_outlined, message: 'Henüz kimseyi yetkilendirmediniz.'),
                  ),
                for (final pickup in _viewModel.items) ...[
                  _PickupCard(pickup: pickup, onRevoke: () => _revoke(pickup)),
                  const SizedBox(height: 12),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

class _PickupCard extends StatelessWidget {
  const _PickupCard({required this.pickup, required this.onRevoke});

  final AuthorizedPickup pickup;
  final VoidCallback onRevoke;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final validUntil = pickup.validUntil;
    final relation = pickup.relation;
    final phone = pickup.phone;

    return AppCard(
      padding: const EdgeInsets.fromLTRB(16, 12, 4, 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(pickup.name, style: theme.textTheme.titleMedium),
                if (relation != null && relation.isNotEmpty) IconText(icon: Icons.group_outlined, text: relation),
                if (phone != null && phone.isNotEmpty) IconText(icon: Icons.phone_outlined, text: phone),
                IconText(icon: Icons.directions_car_outlined, text: pickup.plate ?? 'Bütün araçlarım'),
                IconText(
                  icon: Icons.event_outlined,
                  text: validUntil == null ? 'Süresiz' : '${Formatters.date(validUntil)} gününe kadar',
                ),
              ],
            ),
          ),
          IconButton(
            tooltip: '${pickup.name} için yetkiyi kaldır',
            icon: Icon(Icons.delete_outline, color: theme.colorScheme.error),
            onPressed: onRevoke,
          ),
        ],
      ),
    );
  }
}
