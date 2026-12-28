import 'package:flutter/material.dart';

import '../theme.dart';

/// ParkCep simgesi: beyaz çizgili park cebinde sarı araç (web panelindeki simgeyle aynı çizim).
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 44});

  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: Size.square(size), painter: const _BrandPainter()),
  );
}

/// Koyu zeminde uygulama adı.
class BrandName extends StatelessWidget {
  const BrandName({super.key});

  @override
  Widget build(BuildContext context) => const Text(
    'ParkCep',
    style: TextStyle(
      fontFamily: AppTheme.displayFont,
      fontSize: 28,
      height: 1.1,
      fontWeight: FontWeight.w700,
      color: Colors.white,
      shadows: [Shadow(color: Color(0x99000000), blurRadius: 14)],
    ),
  );
}

class _BrandPainter extends CustomPainter {
  const _BrandPainter();

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 1024);

    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTWH(0, 0, 1024, 1024), const Radius.circular(235)),
      Paint()..color = AppTheme.brand,
    );

    final bay = Path()
      ..moveTo(236, 236)
      ..lineTo(236, 628)
      ..arcToPoint(const Offset(406, 798), radius: const Radius.circular(170), clockwise: false)
      ..lineTo(618, 798)
      ..arcToPoint(const Offset(788, 628), radius: const Radius.circular(170), clockwise: false)
      ..lineTo(788, 236);
    canvas.drawPath(
      bay,
      Paint()
        ..color = Colors.white
        ..style = PaintingStyle.stroke
        ..strokeWidth = 96
        ..strokeCap = StrokeCap.round,
    );

    canvas.drawRRect(
      RRect.fromRectAndRadius(const Rect.fromLTRB(389.5, 207.25, 634.5, 672.75), const Radius.circular(83.3)),
      Paint()..color = AppTheme.paint,
    );

    final glass = Path()
      ..moveTo(421.35, 346.9)
      ..quadraticBezierTo(512, 297.9, 602.65, 346.9)
      ..lineTo(585.5, 420.4)
      ..quadraticBezierTo(512, 400.8, 438.5, 420.4)
      ..close()
      ..moveTo(438.5, 552.7)
      ..quadraticBezierTo(512, 538, 585.5, 552.7)
      ..lineTo(600.2, 606.6)
      ..quadraticBezierTo(512, 636, 423.8, 606.6)
      ..close();
    canvas.drawPath(glass, Paint()..color = AppTheme.asphalt);
  }

  @override
  bool shouldRepaint(_BrandPainter oldDelegate) => false;
}
