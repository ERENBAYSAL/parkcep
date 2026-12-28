import 'dart:math';

import 'package:flutter/material.dart';

import '../../../core/ui/theme.dart';
import '../data/models/availability.dart';

/// Otoparkın yerleşim planı. Konumu tanımlı yerler plandaki satır/sütununda, diğerleri altında listelenir.
class SpotPlan extends StatelessWidget {
  const SpotPlan({
    super.key,
    required this.availability,
    required this.selectedId,
    required this.loading,
    required this.onSelect,
  });

  final Availability availability;
  final int? selectedId;
  final bool loading;
  final void Function(SpotAvailability spot) onSelect;

  static const double _width = 52;
  static const double _height = 68;
  static const double _aisle = 20;

  @override
  Widget build(BuildContext context) {
    final placed = availability.spots.where((s) => s.row != null && s.col != null).toList();
    final loose = availability.spots.where((s) => s.row == null || s.col == null).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('${availability.availableSpots} / ${availability.totalSpots} yer boş'),
        SizedBox(height: 8, child: loading ? const LinearProgressIndicator() : null),
        const SizedBox(height: 4),
        const _Legend(),
        const SizedBox(height: 12),
        if (placed.isNotEmpty)
          _Floor(child: SingleChildScrollView(scrollDirection: Axis.horizontal, child: _grid(placed))),
        if (loose.isNotEmpty) ...[
          const SizedBox(height: 12),
          _Floor(child: Wrap(spacing: 8, runSpacing: _aisle, children: loose.map(_tile).toList())),
        ],
      ],
    );
  }

  Widget _grid(List<SpotAvailability> spots) {
    final firstRow = spots.map((s) => s.row!).reduce(min);
    final firstCol = spots.map((s) => s.col!).reduce(min);
    final rows = spots.map((s) => s.row!).reduce(max) - firstRow + 1;
    final cols = spots.map((s) => s.col!).reduce(max) - firstCol + 1;

    return SizedBox(
      width: cols * _width,
      height: rows * (_height + _aisle) - _aisle,
      child: Stack(
        children: [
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
        onTap: spot.available ? () => onSelect(spot) : null,
      );
}

/// Asfalt zemin.
class _Floor extends StatelessWidget {
  const _Floor({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
        width: double.infinity,
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 18),
        decoration: BoxDecoration(color: AppTheme.asphalt, borderRadius: BorderRadius.circular(8)),
        child: child,
      );
}

class _Legend extends StatelessWidget {
  const _Legend();

  @override
  Widget build(BuildContext context) {
    Widget item(Color color, String label) => Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 14,
              height: 14,
              decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(3)),
            ),
            const SizedBox(width: 6),
            Text(label, style: Theme.of(context).textTheme.bodySmall),
          ],
        );

    return Wrap(
      spacing: 16,
      runSpacing: 6,
      children: [
        item(AppTheme.bay, 'Boş'),
        item(_SpotTile.taken, 'Dolu'),
        item(AppTheme.brand, 'Seçtiğiniz'),
      ],
    );
  }
}

/// Zemine boyanmış park yeri: üstü ve yanları beyaz çizgili, girişi açık.
class _SpotTile extends StatelessWidget {
  const _SpotTile({required this.spot, required this.size, required this.selected, required this.onTap});

  static const Color taken = Color(0xFF454C55);

  final SpotAvailability spot;
  final Size size;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final background = selected
        ? AppTheme.brand
        : spot.available
            ? AppTheme.bay
            : taken;
    const line = BorderSide(color: Colors.white, width: 1.5);

    return Semantics(
      button: true,
      enabled: spot.available,
      selected: selected,
      label: 'Park yeri ${spot.code}, ${spot.available ? 'boş' : 'dolu'}',
      excludeSemantics: true,
      child: Material(
        color: background,
        child: InkWell(
          onTap: onTap,
          child: Container(
            width: size.width,
            height: size.height,
            decoration: const BoxDecoration(border: Border(top: line, left: line, right: line)),
            padding: const EdgeInsets.all(5),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Icon(
                  selected ? Icons.check_circle : (spot.available ? null : Icons.block),
                  size: 20,
                  color: selected ? AppTheme.paint : const Color(0xFFC2C7CD),
                ),
                SizedBox(
                  height: 24,
                  child: FittedBox(
                    child: Text(
                      spot.code,
                      style: TextStyle(
                        fontFamily: AppTheme.displayFont,
                        fontSize: 19,
                        fontWeight: FontWeight.w600,
                        color: spot.available ? Colors.white : const Color(0xFFDCDFE3),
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
