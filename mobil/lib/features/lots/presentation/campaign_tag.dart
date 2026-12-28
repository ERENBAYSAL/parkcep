import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
import '../data/models/parking_lot.dart';

/// Otoparkın geçerli kampanyası: web panelindeki kupon gibi sarı indirim koçanı ve adı.
class CampaignTag extends StatelessWidget {
  const CampaignTag({super.key, required this.campaign});

  final LotCampaign campaign;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final condition = campaign.condition;

    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        border: Border.all(color: theme.colorScheme.outlineVariant),
        borderRadius: BorderRadius.circular(8),
      ),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(
              color: AppTheme.paint,
              alignment: Alignment.center,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              child: Text(
                campaign.label,
                style: const TextStyle(
                  fontFamily: AppTheme.displayFont,
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                  color: Color(0xFF1B1F24),
                ),
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(campaign.name, style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
                    if (condition != null) Text(condition, style: theme.textTheme.bodySmall),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
