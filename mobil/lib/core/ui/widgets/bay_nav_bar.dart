import 'dart:ui';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../theme.dart';

class BayNavItem {
  const BayNavItem({required this.icon, required this.selectedIcon, required this.label});

  final IconData icon;
  final IconData selectedIcon;
  final String label;
}

/// İçeriğin üstünde yüzen alt menü. Seçili sekmenin simgesi, sekmeler arasında kayan sarı hapın üstündedir.
class BayNavBar extends StatelessWidget {
  const BayNavBar({super.key, required this.items, required this.index, required this.onSelect});

  static const double height = 70;
  static const _pill = Size(54, 32);
  static const _pillTop = 9.0;

  final List<BayNavItem> items;
  final int index;
  final ValueChanged<int> onSelect;

  @override
  Widget build(BuildContext context) {
    final still = MediaQuery.disableAnimationsOf(context);

    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.15,
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.only(bottom: 14),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 10),
          child: DecoratedBox(
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(26),
              boxShadow: const [BoxShadow(color: Color(0x40101820), blurRadius: 28, offset: Offset(0, 12))],
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(26),
              child: BackdropFilter(
                filter: ImageFilter.blur(sigmaX: 18, sigmaY: 18),
                child: Container(
                  height: height,
                  padding: const EdgeInsets.symmetric(horizontal: 4),
                  decoration: BoxDecoration(
                    color: const Color(0xEB1B2026),
                    borderRadius: BorderRadius.circular(26),
                    border: Border.all(color: const Color(0x1FFFFFFF)),
                  ),
                  child: LayoutBuilder(
                    builder: (context, constraints) {
                      final slot = constraints.maxWidth / items.length;

                      return Stack(
                        children: [
                          AnimatedPositioned(
                            duration: still ? Duration.zero : const Duration(milliseconds: 420),
                            curve: Curves.easeOutCubic,
                            left: slot * index + (slot - _pill.width) / 2,
                            top: _pillTop,
                            width: _pill.width,
                            height: _pill.height,
                            child: const DecoratedBox(
                              decoration: ShapeDecoration(color: AppTheme.paint, shape: StadiumBorder()),
                            ),
                          ),
                          Row(
                            children: [
                              for (final (i, item) in items.indexed)
                                Expanded(
                                  child: _Slot(
                                    item: item,
                                    selected: i == index,
                                    onTap: () {
                                      if (i != index) {
                                        HapticFeedback.selectionClick();
                                      }

                                      onSelect(i);
                                    },
                                  ),
                                ),
                            ],
                          ),
                        ],
                      );
                    },
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Slot extends StatelessWidget {
  const _Slot({required this.item, required this.selected, required this.onTap});

  final BayNavItem item;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? Colors.white : AppTheme.chalk;

    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Column(
          children: [
            const SizedBox(height: BayNavBar._pillTop),
            SizedBox(
              height: BayNavBar._pill.height,
              child: Icon(selected ? item.selectedIcon : item.icon, size: 24, color: selected ? AppTheme.ink : color),
            ),
            const SizedBox(height: 4),
            // "Rezervasyon" dar telefonda da yerine sığar.
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4),
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  item.label,
                  style: TextStyle(
                    fontSize: 10.5,
                    height: 1.1,
                    fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                    color: color,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
