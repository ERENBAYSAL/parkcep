import 'package:flutter/services.dart';

/// Türkiye plaka kuralı (Karayolları Trafik Yönetmeliği md. 55; web panelinde plate.js, sunucuda PlateNormalizer):
/// il kodu 01-81, sonra 1 harf + 4-5 rakam, 2 harf + 3-4 rakam veya 3 harf + 2-3 rakam.
class PlateInput {
  const PlateInput._(this.text, this._city, this._letters, this._digits, this._problem);

  /// Karakterleri sırayla yerine koyar; kurala uymayanı almaz ve nedenini saklar.
  factory PlateInput.read(String raw) {
    var city = '';
    var letters = '';
    var digits = '';
    String? problem;

    final chars = raw.replaceAll(RegExp('[ıİi]'), 'I').toUpperCase().replaceAll(RegExp(r'[\s-]+'), '').split('');

    for (final char in chars) {
      final isDigit = RegExp(r'^\d$').hasMatch(char);

      if (city.length < 2) {
        if (isDigit && _isCity(city + char)) {
          city += char;
        } else {
          problem = 'Plaka il koduyla başlar: 01 ile 81 arası.';
        }
      } else if (!isDigit) {
        if (!RegExp(r'^[A-PR-VYZ]$').hasMatch(char)) {
          problem = 'Plakada Ç, Ğ, Ö, Ş, Ü, Q, W, X harfleri kullanılmaz.';
        } else if (digits.isNotEmpty) {
          problem = 'Rakamlardan sonra harf gelmez.';
        } else if (letters.length == 3) {
          problem = 'En fazla 3 harf olabilir.';
        } else {
          letters += char;
        }
      } else if (letters.isEmpty) {
        problem = 'İl kodundan sonra harf gelir.';
      } else if (digits.length == _limits[letters.length]!.$2) {
        problem = '${letters.length} harfli plakada en fazla ${_limits[letters.length]!.$2} rakam olur.';
      } else {
        digits += char;
      }
    }

    return PlateInput._(
      [city, letters, digits].where((part) => part.isNotEmpty).join(' '),
      city,
      letters,
      digits,
      problem,
    );
  }

  static const _limits = {1: (4, 5), 2: (3, 4), 3: (2, 3)};

  static bool _isCity(String text) =>
      RegExp(text.length == 1 ? r'^[0-8]$' : r'^(0[1-9]|[1-7]\d|8[01])$').hasMatch(text);

  /// "34 ABC 123"
  final String text;
  final String _city;
  final String _letters;
  final String _digits;
  final String? _problem;

  bool get isComplete => _letters.isNotEmpty && _digits.length >= _limits[_letters.length]!.$1;

  /// Reddedilen karakterin nedeni veya sıradaki adım; plaka tamamsa null.
  String? get hint {
    if (_problem != null || isComplete) return _problem;
    if (_city.length < 2) return _city.isEmpty ? 'Plakayı girin.' : 'İl kodunun ikinci rakamını yazın.';
    if (_letters.isEmpty) return 'Şimdi 1, 2 veya 3 harf yazın.';

    final (min, max) = _limits[_letters.length]!;

    return '${_letters.length} harften sonra $min veya $max rakam gelir.';
  }
}

/// Yazılanı plaka biçimine sokar, kural dışı karakteri almaz.
class PlateTextFormatter extends TextInputFormatter {
  const PlateTextFormatter();

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final text = PlateInput.read(newValue.text).text;

    if (newValue.selection.end >= newValue.text.length) {
      return TextEditingValue(text: text, selection: TextSelection.collapsed(offset: text.length));
    }

    // Ortadan düzeltirken imleç, önündeki karakter sayısı korunarak yerinde kalır.
    final before = newValue.text.substring(0, newValue.selection.end.clamp(0, newValue.text.length));

    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: _offsetAfter(text, before.replaceAll(' ', '').length)),
    );
  }
}

int _offsetAfter(String text, int characters) {
  var left = characters;
  var offset = 0;

  while (left > 0 && offset < text.length) {
    if (text[offset] != ' ') left--;
    offset++;
  }

  return offset;
}
