import 'dart:math';

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';

import '../../../core/ui/theme.dart';
import '../../../core/utils/formatters.dart';

/// Günün saatlerini yana kaydırılan bir cetvelde seçtirir; her çizgi 15 dakikadır.
/// Sarı ibrenin altındaki saat seçilir. Bırakılınca en yakın çizgiye oturur.
class TimeRuler extends StatefulWidget {
  const TimeRuler({super.key, required this.value, required this.earliest, required this.onChanged, this.onTapTime});

  /// Seçili an (Türkiye duvar saati).
  final DateTime value;

  /// Bundan öncesi seçilemez (bugün için şu anki çeyrek).
  final DateTime earliest;
  final ValueChanged<DateTime> onChanged;

  /// Saate dokunulunca (tam saat girmek için).
  final VoidCallback? onTapTime;

  @override
  State<TimeRuler> createState() => _TimeRulerState();
}

class _TimeRulerState extends State<TimeRuler> {
  static const _step = 15;
  static const _gap = 13.0;

  late ScrollController _scroll;
  late int _minutes = _of(widget.value);
  bool _settling = false;

  static int _of(DateTime moment) => moment.hour * 60 + moment.minute;

  int get _first {
    final earliest = widget.earliest;
    final value = widget.value;
    final today = earliest.year == value.year && earliest.month == value.month && earliest.day == value.day;

    // Elle girilen daha erken bir saat varsa cetvel ondan başlar; uygunluğunu sunucu söyler.
    return today ? min(_of(earliest), _of(value)) ~/ _step * _step : 0;
  }

  int get _count => (1440 - _first) ~/ _step;

  double _offsetOf(int minutes) => (minutes - _first) / _step * _gap;

  @override
  void initState() {
    super.initState();
    _scroll = ScrollController(initialScrollOffset: _offsetOf(_minutes));
  }

  @override
  void didUpdateWidget(TimeRuler oldWidget) {
    super.didUpdateWidget(oldWidget);

    final next = _of(widget.value);

    if (next != _minutes || !DateUtils.isSameDay(oldWidget.value, widget.value)) {
      _minutes = next;

      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted && _scroll.hasClients) {
          _scroll.jumpTo(_offsetOf(_minutes).clamp(0, _scroll.position.maxScrollExtent));
        }
      });
    }
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  int _under(double offset) => _first + (offset / _gap).round().clamp(0, _count - 1) * _step;

  bool _onScroll(ScrollNotification notification) {
    if (notification is ScrollUpdateNotification) {
      final minutes = _under(notification.metrics.pixels);

      // Elle girilen saat (ör. 18:07) kaydırma başlamadan çizgiye yuvarlanmasın.
      if (minutes != _minutes && (notification.dragDetails != null || _settling || _userScroll)) {
        HapticFeedback.selectionClick();
        setState(() => _minutes = minutes);
      }
    } else if (notification is UserScrollNotification && notification.direction != ScrollDirection.idle) {
      _userScroll = true;
    } else if (notification is ScrollEndNotification && _userScroll) {
      _settle();
    }

    return true;
  }

  bool _userScroll = false;

  void _settle() {
    final target = _offsetOf(_minutes);

    if (!_settling && (_scroll.offset - target).abs() > 0.5) {
      _settling = true;

      WidgetsBinding.instance.addPostFrameCallback((_) async {
        if (mounted) {
          await _scroll.animateTo(target, duration: const Duration(milliseconds: 160), curve: Curves.easeOut);
        }

        _settling = false;
        _commit();
      });

      return;
    }

    if (!_settling) {
      _commit();
    }
  }

  void _commit() {
    _userScroll = false;

    if (mounted && _minutes != _of(widget.value)) {
      widget.onChanged(_at(_minutes));
    }
  }

  DateTime _at(int minutes) {
    final day = widget.value;

    return DateTime(day.year, day.month, day.day, minutes ~/ 60, minutes % 60);
  }

  void _nudge(int direction) {
    final next = _minutes + direction * _step;

    if (next >= _first && next < 1440) {
      widget.onChanged(_at(next));
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final clock = Formatters.time(_at(_minutes));

    return Semantics(
      label: 'Başlangıç saati',
      value: clock,
      increasedValue: Formatters.time(_at(min(_minutes + _step, 1439))),
      decreasedValue: Formatters.time(_at(max(_minutes - _step, 0))),
      onIncrease: () => _nudge(1),
      onDecrease: () => _nudge(-1),
      onTap: widget.onTapTime,
      excludeSemantics: true,
      child: Column(
        children: [
          GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: widget.onTapTime,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 4),
              child: Text(clock, style: AppTheme.sign(58, color: scheme.onSurface)),
            ),
          ),
          SizedBox(
            height: 66,
            child: LayoutBuilder(
              builder: (context, constraints) => Stack(
                alignment: Alignment.topCenter,
                children: [
                  ShaderMask(
                    shaderCallback: (rect) => const LinearGradient(
                      colors: [Color(0x00000000), Colors.black, Colors.black, Color(0x00000000)],
                      stops: [0, 0.22, 0.78, 1],
                    ).createShader(rect),
                    blendMode: BlendMode.dstIn,
                    child: NotificationListener<ScrollNotification>(
                      onNotification: _onScroll,
                      child: SingleChildScrollView(
                        controller: _scroll,
                        scrollDirection: Axis.horizontal,
                        physics: const BouncingScrollPhysics(),
                        padding: EdgeInsets.symmetric(horizontal: constraints.maxWidth / 2),
                        child: CustomPaint(
                          size: Size((_count - 1) * _gap, 66),
                          painter: _RulerPainter(first: _first, count: _count, color: scheme.onSurface),
                        ),
                      ),
                    ),
                  ),
                  IgnorePointer(
                    child: Container(
                      width: 5,
                      height: 38,
                      decoration: BoxDecoration(color: AppTheme.paint, borderRadius: BorderRadius.circular(3)),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _RulerPainter extends CustomPainter {
  const _RulerPainter({required this.first, required this.count, required this.color});

  final int first;
  final int count;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    for (var i = 0; i < count; i++) {
      final minutes = first + i * _TimeRulerState._step;
      final x = i * _TimeRulerState._gap;
      final hour = minutes % 60 == 0;
      final half = minutes % 30 == 0;

      canvas.drawLine(
        Offset(x, 4),
        Offset(x, hour ? 32 : (half ? 24 : 17)),
        Paint()
          ..color = color.withValues(alpha: hour ? 0.75 : 0.3)
          ..strokeWidth = hour ? 2.4 : 1.8
          ..strokeCap = StrokeCap.round,
      );

      if (hour) {
        final label = TextPainter(
          text: TextSpan(
            text: '${minutes ~/ 60}'.padLeft(2, '0'),
            style: AppTheme.sign(17, color: color.withValues(alpha: 0.75), weight: FontWeight.w600),
          ),
          textDirection: TextDirection.ltr,
        )..layout();

        label.paint(canvas, Offset(x - label.width / 2, 43));
        label.dispose();
      }
    }
  }

  @override
  bool shouldRepaint(_RulerPainter oldDelegate) =>
      oldDelegate.first != first || oldDelegate.count != count || oldDelegate.color != color;
}
