import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/pressable.dart';

/// Yana kaydırılan günler; sondaki takvim düğmesi daha ileri bir gün seçtirir.
class DateStrip extends StatelessWidget {
  const DateStrip({
    super.key,
    required this.today,
    required this.lastDate,
    required this.selected,
    required this.onSelect,
    required this.onOpenCalendar,
  });

  static const _days = 14;

  final DateTime today;
  final DateTime lastDate;
  final DateTime selected;
  final ValueChanged<DateTime> onSelect;
  final VoidCallback onOpenCalendar;

  @override
  Widget build(BuildContext context) {
    final days = [
      for (var i = 0; i < _days; i++) DateTime(today.year, today.month, today.day + i),
    ].where((day) => !day.isAfter(lastDate)).toList();
    final beyond = !days.any((day) => DateUtils.isSameDay(day, selected));

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: Row(
        children: [
          // Takvimden seçilen uzak gün başta görünür.
          if (beyond) _Day(day: selected, today: today, selected: true, onTap: onOpenCalendar),
          for (final day in days)
            _Day(day: day, today: today, selected: DateUtils.isSameDay(day, selected), onTap: () => onSelect(day)),
          IconButton(
            tooltip: 'Takvimden seç',
            style: IconButton.styleFrom(
              fixedSize: const Size.square(56),
              backgroundColor: Theme.of(context).colorScheme.surface,
            ),
            onPressed: onOpenCalendar,
            icon: const Icon(Icons.calendar_month_rounded),
          ),
        ],
      ),
    );
  }
}

class _Day extends StatelessWidget {
  const _Day({required this.day, required this.today, required this.selected, required this.onTap});

  final DateTime day;
  final DateTime today;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final isToday = DateUtils.isSameDay(day, today);
    final foreground = selected ? scheme.onPrimary : scheme.onSurface;

    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: Semantics(
        selected: selected,
        child: Pressable(
          onTap: onTap,
          scale: 0.94,
          semanticsLabel: DateFormat('d MMMM EEEE', 'tr_TR').format(day),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 220),
            curve: Curves.easeOut,
            constraints: const BoxConstraints(minWidth: 62),
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
            decoration: BoxDecoration(
              color: selected ? scheme.primary : scheme.surface,
              borderRadius: BorderRadius.circular(18),
            ),
            child: Column(
              children: [
                Text(
                  isToday ? 'Bugün' : DateFormat('EEE', 'tr_TR').format(day),
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w500,
                    color: selected ? foreground : scheme.onSurfaceVariant,
                  ),
                ),
                const SizedBox(height: 3),
                Text('${day.day}', style: AppTheme.sign(25, color: foreground)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
