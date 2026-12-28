import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
import '../data/models/parking_lot.dart';

/// Otoparkın geçerli kampanyası: kenarı çentikli sarı kupon.
class CampaignTag extends StatelessWidget {
  const CampaignTag({super.key, required this.campaign});

  final LotCampaign campaign;

  @override
  Widget build(BuildContext context) {
    final condition = campaign.condition;

    return ClipPath(
      clipper: const _CouponClipper(),
      child: Container(
        width: double.infinity,
        color: AppTheme.paint,
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 11),
        child: Wrap(
          spacing: 14,
          runSpacing: 2,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(campaign.label, style: AppTheme.sign(21, color: AppTheme.ink, height: 1.2)),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  campaign.name,
                  style: const TextStyle(color: AppTheme.ink, fontSize: 14.5, fontWeight: FontWeight.w600),
                ),
                if (condition != null) Text(condition, style: const TextStyle(color: Color(0xFF4A3700), fontSize: 13)),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _CouponClipper extends CustomClipper<Path> {
  const _CouponClipper();

  @override
  Path getClip(Size size) {
    Path notch(double x) => Path()..addOval(Rect.fromCircle(center: Offset(x, size.height / 2), radius: 8));

    return Path.combine(
      PathOperation.difference,
      Path()..addRRect(RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(12))),
      Path()
        ..addPath(notch(0), Offset.zero)
        ..addPath(notch(size.width), Offset.zero),
    );
  }

  @override
  bool shouldReclip(_CouponClipper oldClipper) => false;
}
