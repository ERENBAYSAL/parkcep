import 'package:flutter/material.dart';

import '../theme.dart';

/// Park tabelası: mavi zeminde beyaz çerçeveli "P" (web panelindeki simgeyle aynı çizim).
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 44});

  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: Size.square(size), painter: const _BrandPainter()),
  );
}

class _BrandPainter extends CustomPainter {
  const _BrandPainter();

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 48);

    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(0, 0, 48, 48), const Radius.circular(8)),
      Paint()..color = AppTheme.brand,
    );
    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(2.25, 2.25, 43.5, 43.5), const Radius.circular(6)),
      Paint()
        ..color = Colors.white
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.5,
    );

    final letter = Path()
      ..fillType = PathFillType.evenOdd
      ..moveTo(14, 10)
      ..lineTo(27.5, 10)
      ..arcToPoint(const Offset(27.5, 29), radius: const Radius.circular(9.5))
      ..lineTo(22, 29)
      ..lineTo(22, 38)
      ..lineTo(14, 38)
      ..close()
      ..moveTo(22, 16.5)
      ..lineTo(22, 22.5)
      ..lineTo(27, 22.5)
      ..arcToPoint(const Offset(27, 16.5), radius: const Radius.circular(3), clockwise: false)
      ..close();

    canvas.drawPath(letter, Paint()..color = Colors.white);
  }

  @override
  bool shouldRepaint(_BrandPainter oldDelegate) => false;
}
