import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// Basılınca hafifçe içeri çöken yüzey. Dalga efekti yerine kullanılır; dokunuş titreşimle onaylanır.
class Pressable extends StatefulWidget {
  const Pressable({super.key, required this.onTap, required this.child, this.scale = 0.97, this.semanticsLabel});

  final VoidCallback? onTap;
  final Widget child;
  final double scale;
  final String? semanticsLabel;

  @override
  State<Pressable> createState() => _PressableState();
}

class _PressableState extends State<Pressable> {
  bool _down = false;

  void _set(bool value) {
    if (_down != value && mounted) {
      setState(() => _down = value);
    }
  }

  @override
  Widget build(BuildContext context) {
    final onTap = widget.onTap;

    if (onTap == null) {
      return widget.child;
    }

    return Semantics(
      button: true,
      label: widget.semanticsLabel,
      excludeSemantics: widget.semanticsLabel != null,
      onTap: widget.semanticsLabel == null ? null : onTap,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: (_) => _set(true),
        onTapCancel: () => _set(false),
        onTapUp: (_) => _set(false),
        onTap: () {
          HapticFeedback.selectionClick();
          onTap();
        },
        child: AnimatedScale(
          scale: _down && !MediaQuery.disableAnimationsOf(context) ? widget.scale : 1,
          duration: Duration(milliseconds: _down ? 90 : 260),
          curve: _down ? Curves.easeOut : Curves.easeOutBack,
          child: widget.child,
        ),
      ),
    );
  }
}
