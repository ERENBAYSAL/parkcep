import 'package:flutter/services.dart';

/// "5321112233", "+90 532…" -> "0532 111 22 33". 11 haneden fazlası alınmaz (web panelinde phone.js).
String formatPhone(String value) {
  final text = value.trim();
  var digits = text.replaceAll(RegExp(r'\D'), '');

  if (digits.startsWith('90') && (text.startsWith('+') || digits.length > 11)) {
    digits = digits.substring(2);
  }

  if (digits.isNotEmpty && !digits.startsWith('0')) {
    digits = '0$digits';
  }

  if (digits.length > 11) {
    digits = digits.substring(0, 11);
  }

  return [
    for (final (start, end) in const [(0, 4), (4, 7), (7, 9), (9, 11)])
      if (digits.length > start) digits.substring(start, digits.length < end ? digits.length : end),
  ].join(' ');
}

bool isCompletePhone(String value) =>
    RegExp(r'^0[2-58]\d{9}$').hasMatch(formatPhone(value).replaceAll(' ', ''));

class PhoneTextFormatter extends TextInputFormatter {
  const PhoneTextFormatter();

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final text = formatPhone(newValue.text);

    if (newValue.selection.end >= newValue.text.length) {
      return TextEditingValue(text: text, selection: TextSelection.collapsed(offset: text.length));
    }

    final cursor = newValue.selection.end.clamp(0, text.length);

    return TextEditingValue(text: text, selection: TextSelection.collapsed(offset: cursor));
  }
}
