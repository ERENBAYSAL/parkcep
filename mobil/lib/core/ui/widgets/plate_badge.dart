import 'package:flutter/material.dart';

import '../theme.dart';

/// Türk plakası görünümü. Gerçek plaka gibi iki temada da beyaz zeminlidir.
class PlateBadge extends StatelessWidget {
  const PlateBadge(this.plate, {super.key, this.fontSize = 18});

  final String plate;
  final double fontSize;

  @override
  Widget build(BuildContext context) {
    TextStyle style(double size, Color color) => TextStyle(
      fontFamily: AppTheme.displayFont,
      fontSize: size,
      fontWeight: FontWeight.w600,
      height: 1.2,
      color: color,
    );

    return Semantics(
      label: 'Plaka $plate',
      excludeSemantics: true,
      // Büyük yazıda satıra sığmazsa plaka bölünmez, küçülür.
      child: FittedBox(
        fit: BoxFit.scaleDown,
        alignment: Alignment.centerLeft,
        child: Container(
          clipBehavior: Clip.antiAlias,
          decoration: BoxDecoration(
            color: Colors.white,
            border: Border.all(color: const Color(0xFF1B1F24), width: 1.5),
            borderRadius: BorderRadius.circular(4),
          ),
          child: IntrinsicHeight(
            child: Row(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Container(
                  color: AppTheme.brand,
                  alignment: Alignment.bottomCenter,
                  padding: const EdgeInsets.fromLTRB(4, 0, 4, 2),
                  child: Text('TR', style: style(fontSize * 0.55, Colors.white)),
                ),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  child: Text(plate, style: style(fontSize, const Color(0xFF111417))),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
