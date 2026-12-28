import 'package:flutter/material.dart';

import '../theme.dart';

/// Hafif dokulu asfalt zemin. Çocuklar üstüne çizilir.
class Asphalt extends StatelessWidget {
  const Asphalt({super.key, this.child, this.borderRadius = BorderRadius.zero});

  final Widget? child;
  final BorderRadius borderRadius;

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: borderRadius,
    child: CustomPaint(painter: const _AsphaltPainter(), child: child),
  );
}

class _AsphaltPainter extends CustomPainter {
  const _AsphaltPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final area = Offset.zero & size;

    // Lambanın altı aydınlık, köşeler karanlık.
    canvas.drawRect(
      area,
      Paint()
        ..shader = const RadialGradient(
          center: Alignment(0.25, -0.1),
          radius: 1.15,
          colors: [Color(0xFF39414B), Color(0xFF242A31), Color(0xFF171B20)],
          stops: [0, 0.55, 1],
        ).createShader(area),
    );

    // Çakıl dokusu: konumlar hep aynı hesapla bulunur, her çizimde yerinde durur.
    final light = Paint()..color = const Color(0x14FFFFFF);
    final dark = Paint()..color = const Color(0x26000000);
    var seed = 7;

    double next(double limit) {
      seed = (seed * 1103515245 + 12345) & 0x7fffffff;

      return (seed >> 8) % 10007 / 10007 * limit;
    }

    final count = (size.width * size.height / 260).clamp(0, 1400).toInt();

    for (var i = 0; i < count; i++) {
      canvas.drawCircle(Offset(next(size.width), next(size.height)), 0.5 + next(0.7), i.isEven ? light : dark);
    }
  }

  @override
  bool shouldRepaint(_AsphaltPainter oldDelegate) => false;
}

/// Zemine boyanmış park yeri: üstü ve yanları çizgili, girişi (altı) açık.
class BayPainter extends CustomPainter {
  const BayPainter({this.color = Colors.white, this.width = 5, this.progress = 1, this.fill});

  final Color color;
  final double width;

  /// Çizginin ne kadarının boyandığı (0–1).
  final double progress;
  final Color? fill;

  @override
  void paint(Canvas canvas, Size size) {
    final half = width / 2;
    final path = Path()
      ..moveTo(half, size.height)
      ..lineTo(half, half)
      ..lineTo(size.width - half, half)
      ..lineTo(size.width - half, size.height);

    if (fill != null) {
      canvas.drawRect(Offset.zero & size, Paint()..color = fill!);
    }

    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = width
      ..strokeJoin = StrokeJoin.miter;

    if (progress >= 1) {
      canvas.drawPath(path, paint);

      return;
    }

    for (final metric in path.computeMetrics()) {
      canvas.drawPath(metric.extractPath(0, metric.length * progress.clamp(0, 1)), paint);
    }
  }

  @override
  bool shouldRepaint(BayPainter oldDelegate) =>
      oldDelegate.color != color ||
      oldDelegate.width != width ||
      oldDelegate.progress != progress ||
      oldDelegate.fill != fill;
}

/// Koyu zeminde yazı ve simge renkleri için koyu tema.
class OnAsphalt extends StatelessWidget {
  const OnAsphalt({super.key, required this.child});

  static final ThemeData _theme = AppTheme.dark();

  final Widget child;

  @override
  Widget build(BuildContext context) => Theme(
    data: _theme,
    child: DefaultTextStyle.merge(
      style: const TextStyle(color: Colors.white),
      child: child,
    ),
  );
}
