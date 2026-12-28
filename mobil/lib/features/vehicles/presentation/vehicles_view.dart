import 'package:flutter/material.dart';

import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/plate_badge.dart';
import '../data/models/vehicle.dart';
import 'vehicle_form_sheet.dart';
import 'vehicles_view_model.dart';

class VehiclesView extends StatelessWidget {
  const VehiclesView({super.key, required this.viewModel});

  final VehiclesViewModel viewModel;

  void _message(BuildContext context, String text) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(text)));
  }

  Future<void> _add(BuildContext context) async {
    final saved = await showVehicleForm(context, viewModel);

    if (saved && context.mounted) {
      _message(context, 'Araç eklendi.');
    }
  }

  Future<void> _edit(BuildContext context, Vehicle vehicle) async {
    final saved = await showVehicleForm(context, viewModel, existing: vehicle);

    if (saved && context.mounted) {
      _message(context, 'Araç bilgileri güncellendi.');
    }
  }

  Future<void> _delete(BuildContext context, Vehicle vehicle) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Aracı sil'),
        content: Text(
          '${vehicle.plateFormatted} aracı hesabınızdan silinecek. '
          'Aktif veya gelecekteki rezervasyonu ya da aboneliği olan araç silinemez.',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(dialogContext).pop(false), child: const Text('Vazgeç')),
          FilledButton(
            style: FilledButton.styleFrom(
              minimumSize: const Size(0, 40),
              backgroundColor: Theme.of(dialogContext).colorScheme.error,
              foregroundColor: Theme.of(dialogContext).colorScheme.onError,
            ),
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Sil'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) {
      return;
    }

    final error = await viewModel.remove(vehicle);

    if (context.mounted) {
      _message(context, error ?? 'Araç silindi.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Araçlarım')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _add(context),
        icon: const Icon(Icons.add),
        label: const Text('Araç ekle'),
      ),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          if (viewModel.loading && !viewModel.loaded) {
            return const Center(child: CircularProgressIndicator());
          }

          if (viewModel.error != null && !viewModel.loaded) {
            return ErrorView(message: viewModel.error!, onRetry: () => viewModel.load(force: true));
          }

          return RefreshIndicator(
            onRefresh: () => viewModel.load(force: true),
            child: viewModel.items.isEmpty
                ? ListView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    children: [
                      SizedBox(
                        height: MediaQuery.of(context).size.height * 0.5,
                        child: const EmptyState(
                          icon: Icons.directions_car_outlined,
                          message: 'Henüz araç eklemediniz.\nRezervasyon için önce bir araç ekleyin.',
                        ),
                      ),
                    ],
                  )
                : ListView.separated(
                    physics: const AlwaysScrollableScrollPhysics(),
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
                    itemCount: viewModel.items.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 12),
                    itemBuilder: (context, index) => _VehicleCard(
                      vehicle: viewModel.items[index],
                      onEdit: () => _edit(context, viewModel.items[index]),
                      onDelete: () => _delete(context, viewModel.items[index]),
                    ),
                  ),
          );
        },
      ),
    );
  }
}

class _VehicleCard extends StatelessWidget {
  const _VehicleCard({required this.vehicle, required this.onEdit, required this.onDelete});

  final Vehicle vehicle;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;

    return AppCard(
      padding: const EdgeInsets.fromLTRB(16, 12, 4, 12),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                PlateBadge(vehicle.plateFormatted, fontSize: 21),
                const SizedBox(height: 8),
                Text(
                  vehicle.description.isEmpty ? 'Marka / model / renk girilmemiş' : vehicle.description,
                  style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
                ),
              ],
            ),
          ),
          PopupMenuButton<String>(
            tooltip: 'Seçenekler',
            onSelected: (value) => value == 'edit' ? onEdit() : onDelete(),
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'edit', child: Text('Düzenle')),
              PopupMenuItem(value: 'delete', child: Text('Sil')),
            ],
          ),
        ],
      ),
    );
  }
}
