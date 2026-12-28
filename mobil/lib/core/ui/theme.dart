import 'package:flutter/material.dart';

/// Otoparkın kendi malzemeleri: asfalt, yol çizgisi boyası ve park tabelası mavisi.
class AppTheme {
  const AppTheme._();

  static const Color brand = Color(0xFF1456D9);
  static const Color paint = Color(0xFFFFC72C);
  static const Color asphalt = Color(0xFF22272E);
  static const Color night = Color(0xFF14181D);
  static const Color ink = Color(0xFF14181D);

  /// Koyu zemindeki ikincil yazı.
  static const Color chalk = Color(0xFFB9C1CB);

  /// Başlık, sayı ve plaka yazısı (trafik tabelası harfleri).
  static const String displayFont = 'Barlow Semi Condensed';

  static const double sheetRadius = 32;
  static const double cardRadius = 24;
  static const double fieldRadius = 16;

  static const ColorScheme _light = ColorScheme(
    brightness: Brightness.light,
    primary: brand,
    onPrimary: Colors.white,
    primaryContainer: Color(0xFFDCE7FF),
    onPrimaryContainer: Color(0xFF0B3A9C),
    secondary: Color(0xFF4A535E),
    onSecondary: Colors.white,
    secondaryContainer: Color(0xFFDCE7FF),
    onSecondaryContainer: Color(0xFF0B3A9C),
    tertiary: Color(0xFF7A5600),
    onTertiary: Colors.white,
    tertiaryContainer: Color(0xFFFFEDBD),
    onTertiaryContainer: Color(0xFF513900),
    error: Color(0xFFC02A20),
    onError: Colors.white,
    errorContainer: Color(0xFFFFE0DC),
    onErrorContainer: Color(0xFF8A1A12),
    surface: Colors.white,
    onSurface: ink,
    onSurfaceVariant: Color(0xFF55606C),
    surfaceContainerLowest: Colors.white,
    surfaceContainerLow: Colors.white,
    surfaceContainer: Colors.white,
    surfaceContainerHigh: Color(0xFFF0F2F5),
    surfaceContainerHighest: Color(0xFFE3E7EC),
    outline: Color(0xFF7A8591),
    outlineVariant: Color(0xFFDDE2E8),
    inverseSurface: ink,
    onInverseSurface: Colors.white,
  );

  static const ColorScheme _dark = ColorScheme(
    brightness: Brightness.dark,
    primary: Color(0xFF8FB4FF),
    onPrimary: Color(0xFF06205C),
    primaryContainer: Color(0xFF17397F),
    onPrimaryContainer: Color(0xFFDCE7FF),
    secondary: Color(0xFFC2C9D1),
    onSecondary: ink,
    secondaryContainer: Color(0xFF17397F),
    onSecondaryContainer: Color(0xFFDCE7FF),
    tertiary: paint,
    onTertiary: Color(0xFF3A2900),
    tertiaryContainer: Color(0xFF4A3600),
    onTertiaryContainer: Color(0xFFFFE29A),
    error: Color(0xFFFF9C92),
    onError: Color(0xFF4A0B06),
    errorContainer: Color(0xFF5E1A15),
    onErrorContainer: Color(0xFFFFE0DC),
    surface: Color(0xFF1D2229),
    onSurface: Color(0xFFF0F2F4),
    onSurfaceVariant: chalk,
    surfaceContainerLowest: night,
    surfaceContainerLow: Color(0xFF1D2229),
    surfaceContainer: Color(0xFF1D2229),
    surfaceContainerHigh: Color(0xFF2A313A),
    surfaceContainerHighest: Color(0xFF38414C),
    outline: Color(0xFF7F8A96),
    outlineVariant: Color(0xFF343C46),
    inverseSurface: Color(0xFFF0F2F4),
    onInverseSurface: ink,
  );

  static ThemeData light() => _build(_light, const Color(0xFFEDF0F3));

  static ThemeData dark() => _build(_dark, const Color(0xFF101317));

  /// Tabela harfleriyle büyük yazı; koyu ve açık zeminde ortak.
  static TextStyle sign(double size, {Color? color, FontWeight weight = FontWeight.w700, double height = 1}) =>
      TextStyle(
        fontFamily: displayFont,
        fontSize: size,
        fontWeight: weight,
        height: height,
        color: color,
        letterSpacing: 0,
        fontFeatures: const [FontFeature.tabularFigures()],
      );

  static ThemeData _build(ColorScheme scheme, Color page) {
    final base = ThemeData(useMaterial3: true, colorScheme: scheme, scaffoldBackgroundColor: page);
    final text = base.textTheme;

    TextStyle? display(TextStyle? style, double size, [FontWeight weight = FontWeight.w600]) =>
        style?.copyWith(fontFamily: displayFont, fontSize: size, fontWeight: weight, letterSpacing: 0, height: 1.15);

    OutlineInputBorder field(Color color) => OutlineInputBorder(
      borderRadius: BorderRadius.circular(fieldRadius),
      borderSide: BorderSide(color: color, width: 2),
    );

    final shape = RoundedRectangleBorder(borderRadius: BorderRadius.circular(18));
    final buttonText = text.labelLarge?.copyWith(fontSize: 17, fontWeight: FontWeight.w600, letterSpacing: 0);

    return base.copyWith(
      textTheme: text.copyWith(
        displaySmall: display(text.displaySmall, 44, FontWeight.w700),
        headlineMedium: display(text.headlineMedium, 36, FontWeight.w700),
        headlineSmall: display(text.headlineSmall, 30, FontWeight.w700),
        titleLarge: display(text.titleLarge, 25),
        titleMedium: display(text.titleMedium, 20),
        titleSmall: text.titleSmall?.copyWith(fontSize: 16, letterSpacing: 0),
        bodyLarge: text.bodyLarge?.copyWith(fontSize: 16.5, letterSpacing: 0),
        bodyMedium: text.bodyMedium?.copyWith(fontSize: 15, letterSpacing: 0),
        bodySmall: text.bodySmall?.copyWith(fontSize: 13.5, letterSpacing: 0),
        labelMedium: text.labelMedium?.copyWith(fontSize: 13, letterSpacing: 0),
      ),
      splashFactory: InkSparkle.splashFactory,
      appBarTheme: AppBarTheme(
        centerTitle: false,
        backgroundColor: page,
        surfaceTintColor: Colors.transparent,
        scrolledUnderElevation: 0,
        titleTextStyle: display(text.titleLarge, 25)?.copyWith(color: scheme.onSurface),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(58), shape: shape, textStyle: buttonText),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(0, 52),
          shape: shape,
          side: BorderSide(color: scheme.outlineVariant, width: 1.5),
          foregroundColor: scheme.onSurface,
          textStyle: buttonText?.copyWith(fontSize: 16),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(textStyle: buttonText?.copyWith(fontSize: 15.5), shape: shape),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: scheme.surface,
        selectedColor: scheme.primary,
        side: BorderSide.none,
        shape: const StadiumBorder(),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
        labelStyle: text.labelLarge?.copyWith(
          fontSize: 15,
          letterSpacing: 0,
          fontWeight: FontWeight.w600,
          color: WidgetStateColor.resolveWith(
            (states) => states.contains(WidgetState.selected) ? scheme.onPrimary : scheme.onSurface,
          ),
        ),
        showCheckmark: false,
      ),
      inputDecorationTheme: InputDecorationThemeData(
        filled: true,
        fillColor: scheme.surface,
        contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 18),
        border: field(scheme.outlineVariant),
        enabledBorder: field(scheme.outlineVariant),
        disabledBorder: field(scheme.outlineVariant),
        focusedBorder: field(scheme.primary),
        errorBorder: field(scheme.error),
        focusedErrorBorder: field(scheme.error),
      ),
      dividerTheme: DividerThemeData(color: scheme.outlineVariant, thickness: 1),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: scheme.surface,
        surfaceTintColor: Colors.transparent,
        shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(sheetRadius))),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: scheme.surface,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(28)),
      ),
      popupMenuTheme: PopupMenuThemeData(
        color: scheme.surface,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      ),
    );
  }
}
