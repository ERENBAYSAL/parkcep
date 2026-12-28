import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../utils/plate.dart';
import '../theme.dart';
import 'pressable.dart';

/// Plaka alanı ve kendi tuş takımı.
///
/// Telefonun klavyesi kullanılmaz: harf ile rakam arasında gidip gelmek gerekmez, sırası gelmeyen tuş basılmaz.
/// Bilgisayara bağlı klavyeyle de yazılır.
class PlateField extends FormField<String> {
  PlateField({super.key, super.initialValue = '', super.enabled = true, required this.onChanged, this.serverError})
    : super(
        validator: (value) => enabled ? PlateInput.read(value ?? '').hint : null,
        builder: (state) => (state as _PlateFieldState)._build(),
      );

  final ValueChanged<String> onChanged;
  final String? serverError;

  @override
  FormFieldState<String> createState() => _PlateFieldState();
}

class _PlateFieldState extends FormFieldState<String> {
  final _focus = FocusNode();

  PlateField get _field => widget as PlateField;

  @override
  void initState() {
    super.initState();
    _focus.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  bool _allows(String key) => PlateInput.read('$value$key').accepted;

  void _add(String key) {
    if (_allows(key)) {
      _set(PlateInput.read('$value$key').text);
    }
  }

  void _erase() {
    final text = value ?? '';

    if (text.isNotEmpty) {
      _set(text.substring(0, text.length - 1).trimRight());
    }
  }

  void _set(String text) {
    didChange(text);
    _field.onChanged(text);
  }

  KeyEventResult _onKey(FocusNode node, KeyEvent event) {
    if (event is KeyUpEvent) {
      return KeyEventResult.ignored;
    }

    if (event.logicalKey == LogicalKeyboardKey.backspace) {
      _erase();

      return KeyEventResult.handled;
    }

    final character = event.character;

    if (event is! KeyDownEvent || character == null || !RegExp(r'^[0-9A-Za-zıİçğöşüÇĞÖŞÜ]$').hasMatch(character)) {
      return KeyEventResult.ignored;
    }

    _add(character);

    return KeyEventResult.handled;
  }

  Widget _build() {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final text = value ?? '';
    final open = _focus.hasFocus && widget.enabled;
    final error = _field.serverError ?? errorText;
    final hint = error ?? (open && text.isNotEmpty ? PlateInput.read(text).hint : null);
    final style = AppTheme.sign(38, color: const Color(0xFF111417), height: 1.1);

    return Focus(
      focusNode: _focus,
      canRequestFocus: widget.enabled,
      onKeyEvent: _onKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            textField: true,
            label: 'Plaka',
            value: text,
            enabled: widget.enabled,
            onTap: widget.enabled ? _focus.requestFocus : null,
            excludeSemantics: true,
            child: GestureDetector(
              onTap: widget.enabled ? _focus.requestFocus : null,
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 160),
                height: 68,
                clipBehavior: Clip.antiAlias,
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(
                    width: 3,
                    color: error != null
                        ? scheme.error
                        : open
                        ? scheme.primary
                        : const Color(0xFF1B1F24),
                  ),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Container(
                      width: 36,
                      color: AppTheme.brand,
                      alignment: Alignment.bottomCenter,
                      padding: const EdgeInsets.only(bottom: 5),
                      child: Text(
                        'TR',
                        textScaler: TextScaler.noScaling,
                        style: AppTheme.sign(17, color: Colors.white),
                      ),
                    ),
                    Expanded(
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Row(
                            children: [
                              Text(
                                text.isEmpty && !open ? '34 ABC 123' : text,
                                textScaler: TextScaler.noScaling,
                                style: text.isEmpty ? style.copyWith(color: const Color(0xFF9AA2AB)) : style,
                              ),
                              if (open)
                                Container(
                                  width: 3,
                                  height: 38,
                                  margin: const EdgeInsets.only(left: 3),
                                  color: AppTheme.brand,
                                ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
          if (hint != null)
            Padding(
              padding: const EdgeInsets.only(top: 8, left: 4),
              child: Semantics(
                liveRegion: true,
                child: Text(
                  hint,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: error != null ? scheme.error : scheme.onSurfaceVariant,
                  ),
                ),
              ),
            ),
          AnimatedSize(
            duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : const Duration(milliseconds: 220),
            curve: Curves.easeOutCubic,
            alignment: Alignment.topCenter,
            child: open
                ? Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: _Keypad(allows: _allows, onKey: _add, onErase: text.isEmpty ? null : _erase),
                  )
                : const SizedBox(width: double.infinity),
          ),
        ],
      ),
    );
  }
}

/// Rakamlar üstte, harfler Türkçe Q dizilişinde; plakada kullanılmayan harfler hiç yoktur.
class _Keypad extends StatelessWidget {
  const _Keypad({required this.allows, required this.onKey, required this.onErase});

  static const _rows = ['1234567890', 'ERTYUIOP', 'ASDFGHJKL', 'ZCVBNM'];

  final bool Function(String key) allows;
  final ValueChanged<String> onKey;
  final VoidCallback? onErase;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      for (final row in _rows)
        Padding(
          padding: const EdgeInsets.only(bottom: 6),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (final key in row.split(''))
                _Key(
                  label: key,
                  onTap: allows(key) ? () => onKey(key) : null,
                  child: Text(key, textScaler: TextScaler.noScaling, style: AppTheme.sign(23, height: 1.1)),
                ),
              if (row == _rows.last)
                _Key(label: 'Sil', flex: 2, onTap: onErase, child: const Icon(Icons.backspace_outlined, size: 22)),
            ],
          ),
        ),
    ],
  );
}

class _Key extends StatelessWidget {
  const _Key({required this.label, required this.onTap, required this.child, this.flex = 1});

  final String label;
  final VoidCallback? onTap;
  final Widget child;
  final int flex;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Expanded(
      flex: flex,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 2.5),
        child: Pressable(
          onTap: onTap,
          scale: 0.9,
          semanticsLabel: label,
          child: Opacity(
            opacity: onTap == null ? 0.28 : 1,
            child: Container(
              height: 46,
              alignment: Alignment.center,
              decoration: BoxDecoration(color: scheme.surfaceContainerHigh, borderRadius: BorderRadius.circular(10)),
              child: child,
            ),
          ),
        ),
      ),
    );
  }
}
