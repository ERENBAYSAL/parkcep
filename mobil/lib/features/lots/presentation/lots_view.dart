import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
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
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            const ScreenTitle('Otopark bul'),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
              child: TextField(
                onChanged: viewModel.searchChanged,
                textInputAction: TextInputAction.search,
                autocorrect: false,
                decoration: InputDecoration(
                  hintText: 'Otopark adı veya adres',
                  prefixIcon: const Icon(Icons.search_rounded),
                ),
              ),
            ),
            Expanded(
              child: PagedListBody<ParkingLot>(
                viewModel: viewModel,
                emptyIcon: Icons.search_off_rounded,
                emptyMessage: 'Aramanıza uyan otopark bulunamadı.',
                itemBuilder: (context, lot) => _LotCard(lot: lot, onTap: () => onOpen(lot)),
              ),
            ),
          ],
        ),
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
    final muted = theme.colorScheme.onSurfaceVariant;

    return AppCard(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(lot.name, style: theme.textTheme.titleLarge),
          if (lot.address != null) ...[
            const SizedBox(height: 4),
            Text(lot.address!, style: theme.textTheme.bodyMedium?.copyWith(color: muted)),
          ],
          const SizedBox(height: 18),
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.end,
              spacing: 12,
              runSpacing: 8,
              children: [
                PriceText(tariff: lot.tariff),
                OpenState(hours: lot.hours),
              ],
            ),
          ),
          for (final campaign in lot.campaigns)
            Padding(
              padding: const EdgeInsets.only(top: 14),
              child: CampaignTag(campaign: campaign),
            ),
        ],
      ),
    );
  }
}

/// Büyük tutar, küçük birim: "60,00 TL / saat".
class PriceText extends StatelessWidget {
  const PriceText({super.key, required this.tariff, this.size = 27});

  final Tariff? tariff;
  final double size;

  @override
  Widget build(BuildContext context) {
    final headline = tariff?.headline;

    if (headline == null) {
      return Text('Tarife henüz belirlenmemiş', style: Theme.of(context).textTheme.bodyMedium);
    }

    final cut = headline.indexOf(' / ');
    final color = DefaultTextStyle.of(context).style.color;

    return Text.rich(
      TextSpan(
        text: cut < 0 ? headline : headline.substring(0, cut),
        style: AppTheme.sign(size, color: color),
        children: [
          if (cut >= 0)
            TextSpan(
              text: headline.substring(cut),
              style: AppTheme.sign(size * 0.62, weight: FontWeight.w500, color: color),
            ),
        ],
      ),
    );
  }
}

/// Renkli nokta ve çalışma durumu.
class OpenState extends StatelessWidget {
  const OpenState({super.key, required this.hours});

  final WorkingHours hours;

  @override
  Widget build(BuildContext context) {
    final open = hours.always || hours.openNow;

    return Text.rich(
      TextSpan(
        children: [
          WidgetSpan(
            alignment: PlaceholderAlignment.middle,
            child: Container(
              width: 9,
              height: 9,
              margin: const EdgeInsets.only(right: 7),
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: open ? const Color(0xFF1FA463) : const Color(0xFFD0453A),
              ),
            ),
          ),
          TextSpan(text: openStateText(hours)),
        ],
      ),
      style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
    );
  }
}
