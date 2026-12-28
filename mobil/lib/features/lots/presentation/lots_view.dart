import 'package:flutter/material.dart';

import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/paged_list_body.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/parking_lot.dart';
import 'campaign_tag.dart';
import 'lots_view_model.dart';

class LotsView extends StatelessWidget {
  const LotsView({super.key, required this.viewModel, required this.onOpen});

  final LotsViewModel viewModel;
  final void Function(ParkingLot lot) onOpen;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Otopark bul')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
            child: TextField(
              onChanged: viewModel.searchChanged,
              textInputAction: TextInputAction.search,
              autocorrect: false,
              decoration: InputDecoration(
                hintText: 'Otopark adı veya adres',
                prefixIcon: const Icon(Icons.search),
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
              ),
            ),
          ),
          Expanded(
            child: PagedListBody<ParkingLot>(
              viewModel: viewModel,
              emptyIcon: Icons.search_off,
              emptyMessage: 'Aramanıza uyan otopark bulunamadı.',
              itemBuilder: (context, lot) => _LotCard(lot: lot, onTap: () => onOpen(lot)),
            ),
          ),
        ],
      ),
    );
  }
}

/// "7/24 açık", "Şu an açık · 22:00'de kapanır" gibi kısa durum.
String openStateText(WorkingHours hours) {
  if (hours.always) {
    return '7/24 açık';
  }

  final state = hours.openNow ? 'Şu an açık' : 'Şu an kapalı';
  final changesAt = hours.changesAt;

  if (changesAt == null) {
    return state;
  }

  return '$state · ${hours.openNow ? 'kapanış' : 'açılış'}: ${Formatters.shortDateTime(changesAt)}';
}

class _LotCard extends StatelessWidget {
  const _LotCard({required this.lot, required this.onTap});

  final ParkingLot lot;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return AppCard(
      onTap: onTap,
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(lot.name, style: theme.textTheme.titleMedium),
                if (lot.address != null) IconText(icon: Icons.place_outlined, text: lot.address!),
                IconText(icon: Icons.schedule, text: openStateText(lot.hours)),
                IconText(icon: Icons.payments_outlined, text: lot.tariff?.headline ?? 'Tarife henüz belirlenmemiş'),
                for (final campaign in lot.campaigns)
                  Padding(padding: const EdgeInsets.only(top: 10), child: CampaignTag(campaign: campaign)),
              ],
            ),
          ),
          const Icon(Icons.chevron_right),
        ],
      ),
    );
  }
}
