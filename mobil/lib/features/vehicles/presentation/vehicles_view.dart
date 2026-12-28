import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/asphalt.dart';
import '../../../core/ui/widgets/car.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/paged_list_body.dart';
import '../../../core/ui/widgets/plate_badge.dart';
import '../../../core/ui/widgets/pressable.dart';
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
              minimumSize: const Size(0, 48),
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
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            const ScreenTitle('Araçlarım'),
            Expanded(
              child: ListenableBuilder(
                listenable: viewModel,
                builder: (context, _) {
                  if (viewModel.loading && !viewModel.loaded) {
                    return const ListSkeleton(height: 190);
                  }

                  if (viewModel.error != null && !viewModel.loaded) {
                    return ErrorView(message: viewModel.error!, onRetry: () => viewModel.load(force: true));
                  }

                  return RefreshIndicator(
                    onRefresh: () => viewModel.load(force: true),
                    child: ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: EdgeInsets.fromLTRB(16, 4, 16, 24 + MediaQuery.paddingOf(context).bottom),
                      children: [
                        for (final vehicle in viewModel.items) ...[
                          _GarageBay(
                            vehicle: vehicle,
                            onEdit: () => _edit(context, vehicle),
                            onDelete: () => _delete(context, vehicle),
                          ),
                          const SizedBox(height: 14),
                        ],
                        _EmptyBay(first: viewModel.items.isEmpty, onTap: () => _add(context)),
                      ],
                    ),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Garajdaki yer: araç kendi rengiyle yan durur, altında plakası ve bilgileri yazar.
class _GarageBay extends StatelessWidget {
  const _GarageBay({required this.vehicle, required this.onEdit, required this.onDelete});

  final Vehicle vehicle;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) => Asphalt(
    borderRadius: BorderRadius.circular(AppTheme.cardRadius),
    child: OnAsphalt(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 20, 8, 20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: RotatedBox(
                    quarterTurns: 3,
                    child: CustomPaint(
                      painter: const BayPainter(color: Color(0x80FFFFFF), width: 3.5),
                      child: SizedBox(
                        width: 112,
                        child: Center(child: CarView(color: carPaint(vehicle.color), length: 176)),
                      ),
                    ),
                  ),
                ),
                PopupMenuButton<String>(
                  tooltip: 'Seçenekler',
                  iconColor: Colors.white,
                  color: const Color(0xFF3A424C),
                  onSelected: (value) => value == 'edit' ? onEdit() : onDelete(),
                  itemBuilder: (_) => const [
                    PopupMenuItem(value: 'edit', child: Text('Düzenle')),
                    PopupMenuItem(value: 'delete', child: Text('Sil')),
                  ],
                ),
              ],
            ),
            const SizedBox(height: 18),
            Padding(
              padding: const EdgeInsets.only(right: 12),
              child: Wrap(
                spacing: 14,
                runSpacing: 10,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  PlateBadge(vehicle.plateFormatted, fontSize: 23),
                  Text(
                    vehicle.description.isEmpty ? 'Marka / model / renk girilmemiş' : vehicle.description,
                    style: const TextStyle(color: AppTheme.chalk, fontSize: 15),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// Yeni araç için boyalı boş yer.
class _EmptyBay extends StatelessWidget {
  const _EmptyBay({required this.first, required this.onTap});

  /// Henüz hiç araç yok.
  final bool first;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;

    return Pressable(
      onTap: onTap,
      child: CustomPaint(
        painter: BayPainter(color: scheme.outline, width: 3.5),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 30),
          child: Column(
            children: [
              Icon(Icons.add_rounded, size: 40, color: scheme.primary),
              const SizedBox(height: 6),
              Text('Araç ekle', style: theme.textTheme.titleLarge?.copyWith(color: scheme.primary)),
              if (first)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(
                    'Rezervasyon için önce bir araç ekleyin.',
                    textAlign: TextAlign.center,
                    style: theme.textTheme.bodyMedium?.copyWith(color: scheme.onSurfaceVariant),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
