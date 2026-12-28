import 'dart:math';

import 'package:flutter/material.dart';

/// Türkçe renk adından araç boyası ("Beyaz", "Lacivert"...). Bilinmeyen renk gri çizilir.
Color carPaint(String? name) {
  final value = (name ?? '').toLowerCase();

  bool has(String part) => value.contains(part);

  if (has('siyah')) return const Color(0xFF2B3036);
  if (has('beyaz')) return const Color(0xFFF1F3F5);
  if (has('füme') || has('antrasit') || has('koyu gri')) return const Color(0xFF5A626B);
  if (has('gümüş')) return const Color(0xFFC9CED4);
  if (has('gri')) return const Color(0xFF9AA2AB);
  if (has('lacivert')) return const Color(0xFF22408F);
  if (has('turkuaz')) return const Color(0xFF1C9EA8);
  if (has('mavi')) return const Color(0xFF2F74E0);
  if (has('bordo')) return const Color(0xFF7E1C2C);
  if (has('kırmızı')) return const Color(0xFFD03128);
  if (has('turuncu')) return const Color(0xFFEE7A1E);
  if (has('sarı')) return const Color(0xFFF3BE25);
  if (has('yeşil')) return const Color(0xFF2E7D4F);
  if (has('kahve')) return const Color(0xFF6B4A35);
  if (has('bej') || has('krem')) return const Color(0xFFDCCFB4);
  if (has('mor')) return const Color(0xFF6A4BB0);

  return const Color(0xFFAEB6BF);
}

/// Kuşbakışı araba. Burnu yukarı bakar; [quarterTurns] ile döndürülür.
class CarView extends StatelessWidget {
  const CarView({super.key, required this.color, this.length = 120, this.quarterTurns = 0, this.lights = false});

  final Color color;
  final double length;
  final int quarterTurns;

  /// Farlar yanık mı (hareket hâlindeki araç).
  final bool lights;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: RotatedBox(
      quarterTurns: quarterTurns,
      child: CustomPaint(
        size: Size(length * 0.48, length),
        painter: CarPainter(color: color, lights: lights),
      ),
    ),
  );
}

class CarPainter extends CustomPainter {
  const CarPainter({required this.color, this.lights = false});

  final Color color;
  final bool lights;

  @override
  void paint(Canvas canvas, Size size) {
    // 96 x 200 birimlik çizim.
    canvas.save();
    canvas.scale(size.width / 96, size.height / 200);

    final dark = color.computeLuminance() < 0.08;
    final shade = Color.lerp(color, Colors.black, dark ? 0.45 : 0.24)!;
    final light = Color.lerp(color, Colors.white, dark ? 0.2 : 0.4)!;
    final crease = Paint()
      ..color = shade.withValues(alpha: 0.55)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.4
      ..strokeCap = StrokeCap.round;

    if (lights) {
      for (final x in const [24.0, 72.0]) {
        final beam = Path()
          ..moveTo(x - 7, 8)
          ..lineTo(x - 24, -78)
          ..lineTo(x + 24, -78)
          ..lineTo(x + 7, 8)
          ..close();

        canvas.drawPath(
          beam,
          Paint()
            ..shader = const LinearGradient(
              begin: Alignment.bottomCenter,
              end: Alignment.topCenter,
              colors: [Color(0x73FFF3CF), Color(0x00FFF3CF)],
            ).createShader(const Rect.fromLTRB(0, -78, 96, 8)),
        );
      }
    }

    final body = Path()
      ..moveTo(30, 5)
      ..cubicTo(38, 1, 58, 1, 66, 5)
      ..cubicTo(80, 9, 86, 20, 87, 38)
      ..cubicTo(88, 58, 86, 74, 86, 96)
      ..cubicTo(86, 122, 88, 146, 87, 168)
      ..cubicTo(86, 186, 80, 194, 66, 196)
      ..cubicTo(56, 198, 40, 198, 30, 196)
      ..cubicTo(16, 194, 10, 186, 9, 168)
      ..cubicTo(8, 146, 10, 122, 10, 96)
      ..cubicTo(10, 74, 8, 58, 9, 38)
      ..cubicTo(10, 20, 16, 9, 30, 5)
      ..close();

    canvas.drawPath(
      body.shift(const Offset(3, 6)),
      Paint()
        ..color = const Color(0x8C000000)
        ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 7),
    );

    final tyre = Paint()..color = const Color(0xFF0C0E11);

    for (final (x, y) in const [(5.0, 30.0), (83.0, 30.0), (5.0, 142.0), (83.0, 142.0)]) {
      canvas.drawRRect(RRect.fromRectAndRadius(Rect.fromLTWH(x, y, 8, 30), const Radius.circular(3)), tyre);
    }

    for (final flip in const [false, true]) {
      canvas.save();

      if (flip) {
        canvas
          ..translate(96, 0)
          ..scale(-1, 1);
      }

      canvas.drawPath(
        Path()
          ..moveTo(11, 70)
          ..lineTo(1, 74)
          ..quadraticBezierTo(-1, 80, 3, 82)
          ..lineTo(11, 80)
          ..close(),
        Paint()..color = shade,
      );
      canvas.restore();
    }

    canvas.drawPath(
      body,
      Paint()
        ..shader = LinearGradient(
          colors: [shade, color, light, color, shade],
          stops: const [0, 0.16, 0.5, 0.84, 1],
        ).createShader(const Rect.fromLTWH(9, 0, 78, 200)),
    );

    // Kaput ve bagaj çizgileri.
    canvas
      ..drawPath(
        Path()
          ..moveTo(28, 14)
          ..quadraticBezierTo(25, 36, 22, 56),
        crease,
      )
      ..drawPath(
        Path()
          ..moveTo(68, 14)
          ..quadraticBezierTo(71, 36, 74, 56),
        crease,
      )
      ..drawPath(
        Path()
          ..moveTo(20, 176)
          ..quadraticBezierTo(48, 184, 76, 176),
        crease,
      );

    final glass = Paint()
      ..shader = const LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Color(0xFF39444F), Color(0xFF11161B)],
      ).createShader(const Rect.fromLTWH(16, 58, 64, 110));

    // Ön cam, arka cam, yan camlar.
    final windshield = Path()
      ..moveTo(18, 70)
      ..quadraticBezierTo(48, 50, 78, 70)
      ..lineTo(70, 92)
      ..quadraticBezierTo(48, 84, 26, 92)
      ..close();

    canvas
      ..drawPath(windshield, glass)
      ..drawPath(
        Path()
          ..moveTo(26, 146)
          ..quadraticBezierTo(48, 152, 70, 146)
          ..lineTo(76, 164)
          ..quadraticBezierTo(48, 174, 20, 164)
          ..close(),
        glass,
      );

    for (final flip in const [false, true]) {
      canvas.save();

      if (flip) {
        canvas
          ..translate(96, 0)
          ..scale(-1, 1);
      }

      canvas
        ..drawPath(
          Path()
            ..moveTo(15, 78)
            ..lineTo(22, 96)
            ..lineTo(22, 118)
            ..lineTo(14, 118)
            ..close(),
          glass,
        )
        ..drawPath(
          Path()
            ..moveTo(14, 122)
            ..lineTo(22, 122)
            ..lineTo(22, 142)
            ..lineTo(16, 156)
            ..close(),
          glass,
        );
      canvas.restore();
    }

    // Ön camdaki ışık.
    canvas
      ..save()
      ..clipPath(windshield)
      ..drawPath(
        Path()
          ..moveTo(34, 50)
          ..lineTo(48, 50)
          ..lineTo(36, 96)
          ..lineTo(22, 96)
          ..close(),
        Paint()..color = const Color(0x33FFFFFF),
      )
      ..restore();

    final front = Paint()..color = lights ? const Color(0xFFFFF6DC) : const Color(0xFFDDE6EE);
    final rear = Paint()..color = const Color(0xFFD8281F);

    for (final flip in const [false, true]) {
      canvas.save();

      if (flip) {
        canvas
          ..translate(96, 0)
          ..scale(-1, 1);
      }

      canvas
        ..drawPath(
          Path()
            ..moveTo(14, 22)
            ..quadraticBezierTo(17, 11, 28, 8)
            ..quadraticBezierTo(26, 17, 15, 28)
            ..close(),
          front,
        )
        ..drawPath(
          Path()
            ..moveTo(12, 180)
            ..quadraticBezierTo(16, 191, 28, 194)
            ..lineTo(28, 189)
            ..quadraticBezierTo(18, 186, 14, 176)
            ..close(),
          rear,
        );
      canvas.restore();
    }

    canvas.restore();
  }

  @override
  bool shouldRepaint(CarPainter oldDelegate) => oldDelegate.color != color || oldDelegate.lights != lights;
}

/// Planda dolu görünen yerler için sakin renkli araçlar; aynı yer hep aynı rengi alır.
Color parkedPaint(int seed) => const [
  Color(0xFF6B747E),
  Color(0xFF7F8994),
  Color(0xFF59626C),
  Color(0xFF8C96A0),
  Color(0xFF666E77),
][Random(seed).nextInt(5)];
