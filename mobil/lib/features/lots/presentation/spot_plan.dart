import 'dart:math';

import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/asphalt.dart';
import '../../../core/ui/widgets/car.dart';
import '../../../core/ui/widgets/pressable.dart';
import '../data/models/availability.dart';

/// Otoparkın kuşbakışı planı. Dolu yerlerde araç durur; seçilen yere kullanıcının aracı girer.
/// Konumu tanımlı yerler plandaki satır/sütununda, diğerleri altında listelenir.
class SpotPlan extends StatelessWidget {
  const SpotPlan({
    super.key,
    required this.availability,
    required this.selectedId,
    required this.loading,
    required this.carColor,
    required this.onSelect,
  });

  final Availability availability;
  final int? selectedId;
  final bool loading;
  final Color carColor;
  final void Function(SpotAvailability spot) onSelect;

  static const double _width = 66;
  static const double _height = 108;
  static const double _aisle = 46;

  @override
  Widget build(BuildContext context) {
    final placed = availability.spots.where((s) => s.row != null && s.col != null).toList();
    final loose = availability.spots.where((s) => s.row == null || s.col == null).toList();

    return AnimatedOpacity(
      opacity: loading ? 0.55 : 1,
      duration: const Duration(milliseconds: 200),
      child: Asphalt(
        borderRadius: BorderRadius.circular(AppTheme.cardRadius),
        child: SizedBox(
          width: double.infinity,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (placed.isNotEmpty)
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.fromLTRB(20, 26, 20, 22),
                  child: _grid(placed),
                ),
              if (loose.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.fromLTRB(20, 22, 20, 22),
                  child: Wrap(runSpacing: 24, children: loose.map(_tile).toList()),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _grid(List<SpotAvailability> spots) {
    final firstRow = spots.map((s) => s.row!).reduce(min);
    final firstCol = spots.map((s) => s.col!).reduce(min);
    final rows = spots.map((s) => s.row!).reduce(max) - firstRow + 1;
    final cols = spots.map((s) => s.col!).reduce(max) - firstCol + 1;

    return SizedBox(
      width: cols * _width,
      height: rows * (_height + _aisle),
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          for (var row = 0; row < rows; row++)
            Positioned(
              left: 0,
              right: 0,
              top: row * (_height + _aisle) + _height,
              height: _aisle,
              child: const CustomPaint(painter: _AislePainter()),
            ),
          for (final spot in spots)
            Positioned(
              left: (spot.col! - firstCol) * _width,
              top: (spot.row! - firstRow) * (_height + _aisle),
              child: _tile(spot),
            ),
        ],
      ),
    );
  }

  Widget _tile(SpotAvailability spot) => _SpotTile(
    spot: spot,
    size: const Size(_width, _height),
    selected: spot.id == selectedId,
    carColor: carColor,
    onTap: spot.available ? () => onSelect(spot) : null,
  );
}

/// Yol: kesik orta çizgi ve gidiş oku.
class _AislePainter extends CustomPainter {
  const _AislePainter();

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = const Color(0x3DFFFFFF)
      ..strokeWidth = 2.5
      ..style = PaintingStyle.stroke;
    final y = size.height / 2;

    for (var x = 4.0; x < size.width - 10; x += 26) {
      canvas.drawLine(Offset(x, y), Offset(x + 13, y), paint);
    }
  }

  @override
  bool shouldRepaint(_AislePainter oldDelegate) => false;
}

class _SpotTile extends StatelessWidget {
  const _SpotTile({
    required this.spot,
    required this.size,
    required this.selected,
    required this.carColor,
    required this.onTap,
  });

  final SpotAvailability spot;
  final Size size;
  final bool selected;
  final Color carColor;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final still = MediaQuery.disableAnimationsOf(context);

    return Semantics(
      button: true,
      enabled: spot.available,
      selected: selected,
      label: 'Park yeri ${spot.code}, ${spot.available ? 'boş' : 'dolu'}',
      onTap: onTap,
      excludeSemantics: true,
      child: Pressable(
        onTap: onTap,
        scale: 0.94,
        child: SizedBox.fromSize(
          size: size,
          child: CustomPaint(
            painter: BayPainter(
              color: selected ? AppTheme.paint : (spot.available ? Colors.white : const Color(0x66FFFFFF)),
              width: selected ? 4 : 2.5,
              fill: selected ? const Color(0x29FFC72C) : null,
            ),
            child: Stack(
              alignment: Alignment.center,
              clipBehavior: Clip.none,
              children: [
                if (!spot.available)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Opacity(opacity: 0.8, child: CarView(color: parkedPaint(spot.id), length: 90)),
                  ),
                if (selected)
                  TweenAnimationBuilder<double>(
                    tween: Tween(begin: still ? 0 : 1, end: 0),
                    duration: const Duration(milliseconds: 700),
                    curve: Curves.easeOutQuart,
                    builder: (context, value, child) => Transform.translate(
                      offset: Offset(0, 4 + value * 74),
                      child: Opacity(opacity: (1 - value).clamp(0, 1), child: child),
                    ),
                    child: CarView(color: carColor, length: 90),
                  ),
                // Boş yerde kod zemine boyalıdır; dolu ve seçili yerde aracın üstünde küçük etikettir.
                Positioned(
                  bottom: selected || !spot.available ? -8 : null,
                  child: Container(
                    padding: selected ? const EdgeInsets.symmetric(horizontal: 7, vertical: 2) : EdgeInsets.zero,
                    decoration: selected
                        ? BoxDecoration(color: AppTheme.paint, borderRadius: BorderRadius.circular(6))
                        : null,
                    child: Text(
                      spot.code,
                      textScaler: TextScaler.noScaling,
                      style: AppTheme.sign(
                        spot.available && !selected ? 25 : 16,
                        height: 1.15,
                        color: selected ? AppTheme.ink : (spot.available ? Colors.white : AppTheme.chalk),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
