import 'package:flutter/material.dart';

/// Yırtma çizgisi olan bilet: üst ve alt parça, iki yanında çentik.
class Ticket extends StatelessWidget {
  const Ticket({
    super.key,
    required this.top,
    required this.bottom,
    required this.topColor,
    required this.bottomColor,
    this.topBuilder,
  });

  static const double radius = 28;
  static const double notch = 13;

  final Widget top;
  final Widget bottom;
  final Color topColor;
  final Color bottomColor;

  /// Üst parçaya zemin (ör. asfalt dokusu) giydirir.
  final Widget Function(Widget child)? topBuilder;

  @override
  Widget build(BuildContext context) {
    final head = Padding(padding: const EdgeInsets.fromLTRB(22, 22, 22, 24), child: top);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ClipPath(
          clipper: const _HalfClipper(upper: true),
          child: ColoredBox(color: topColor, child: topBuilder?.call(head) ?? head),
        ),
        ClipPath(
          clipper: const _HalfClipper(upper: false),
          child: ColoredBox(
            color: bottomColor,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                CustomPaint(
                  size: const Size.fromHeight(2),
                  painter: _PerforationPainter(Theme.of(context).colorScheme.outlineVariant),
                ),
                Padding(padding: const EdgeInsets.fromLTRB(22, 22, 22, 24), child: bottom),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _HalfClipper extends CustomClipper<Path> {
  const _HalfClipper({required this.upper});

  final bool upper;

  @override
  Path getClip(Size size) {
    const corner = Radius.circular(Ticket.radius);
    final y = upper ? size.height : 0.0;
    final body = Path()
      ..addRRect(
        RRect.fromRectAndCorners(
          Offset.zero & size,
          topLeft: upper ? corner : Radius.zero,
          topRight: upper ? corner : Radius.zero,
          bottomLeft: upper ? Radius.zero : corner,
          bottomRight: upper ? Radius.zero : corner,
        ),
      );

    return Path.combine(
      PathOperation.difference,
      body,
      Path()
        ..addOval(Rect.fromCircle(center: Offset(0, y), radius: Ticket.notch))
        ..addOval(Rect.fromCircle(center: Offset(size.width, y), radius: Ticket.notch)),
    );
  }

  @override
  bool shouldReclip(_HalfClipper oldClipper) => oldClipper.upper != upper;
}

class _PerforationPainter extends CustomPainter {
  const _PerforationPainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = color
      ..strokeWidth = 2
      ..strokeCap = StrokeCap.round;

    for (var x = Ticket.notch + 10; x < size.width - Ticket.notch - 8; x += 12) {
      canvas.drawLine(Offset(x, 1), Offset(x + 5, 1), paint);
    }
  }

  @override
  bool shouldRepaint(_PerforationPainter oldDelegate) => oldDelegate.color != color;
}

/// Bilet üstündeki bilgi: küçük ad, altında değer.
class TicketFact extends StatelessWidget {
  const TicketFact({super.key, required this.label, required this.value, this.child});

  final String label;
  final String value;

  /// Değer yazı yerine bileşen olarak gösterilecekse (ör. plaka).
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(label, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
        const SizedBox(height: 4),
        child ?? Text(value, style: theme.textTheme.titleMedium),
      ],
    );
  }
}
