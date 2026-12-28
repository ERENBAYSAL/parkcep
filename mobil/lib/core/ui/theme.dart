import 'package:flutter/material.dart';

/// Web paneliyle aynı görünüm: park tabelası mavisi, asfalt grileri ve yol çizgisi sarısı.
class AppTheme {
  const AppTheme._();

  static const Color brand = Color(0xFF0F56B3);
  static const Color paint = Color(0xFFFFC72C);
  static const Color asphalt = Color(0xFF262B31);
  static const Color night = Color(0xFF111417);
  static const Color bay = Color(0xFF356A45);

  /// Başlık, sayı ve plaka yazısı.
  static const String displayFont = 'Barlow Semi Condensed';

  static const ColorScheme _light = ColorScheme(
    brightness: Brightness.light,
    primary: brand,
    onPrimary: Colors.white,
    primaryContainer: Color(0xFFD7E6FA),
    onPrimaryContainer: Color(0xFF0D3B78),
    secondary: Color(0xFF4A515A),
    onSecondary: Colors.white,
    secondaryContainer: Color(0xFFD7E6FA),
    onSecondaryContainer: Color(0xFF0D3B78),
    tertiary: Color(0xFF7A5600),
    onTertiary: Colors.white,
    tertiaryContainer: Color(0xFFFFEDBD),
    onTertiaryContainer: Color(0xFF513900),
    error: Color(0xFFB3261E),
    onError: Colors.white,
    errorContainer: Color(0xFFFBDEDB),
    onErrorContainer: Color(0xFF7D1710),
    surface: Colors.white,
    onSurface: Color(0xFF1B1F24),
    onSurfaceVariant: Color(0xFF4A515A),
    surfaceContainerLowest: Colors.white,
    surfaceContainerLow: Colors.white,
    surfaceContainer: Colors.white,
    surfaceContainerHigh: Colors.white,
    surfaceContainerHighest: Color(0xFFE4E7EA),
    outline: Color(0xFF79828C),
    outlineVariant: Color(0xFFD9DDE1),
    inverseSurface: Color(0xFF1B1F24),
    onInverseSurface: Colors.white,
  );

  static const ColorScheme _dark = ColorScheme(
    brightness: Brightness.dark,
    primary: Color(0xFF86B3EC),
    onPrimary: Color(0xFF0A2040),
    primaryContainer: Color(0xFF0D3B78),
    onPrimaryContainer: Color(0xFFD7E6FA),
    secondary: Color(0xFFC2C7CD),
    onSecondary: Color(0xFF1B1F24),
    secondaryContainer: Color(0xFF0D3B78),
    onSecondaryContainer: Color(0xFFD7E6FA),
    tertiary: paint,
    onTertiary: Color(0xFF3A2900),
    tertiaryContainer: Color(0xFF4A3600),
    onTertiaryContainer: Color(0xFFFFE29A),
    error: Color(0xFFF2958D),
    onError: Color(0xFF4A0B06),
    errorContainer: Color(0xFF5E1A15),
    onErrorContainer: Color(0xFFFBDEDB),
    surface: Color(0xFF1B1F24),
    onSurface: Color(0xFFEBEDEF),
    onSurfaceVariant: Color(0xFFB4BAC2),
    surfaceContainerLowest: night,
    surfaceContainerLow: Color(0xFF1B1F24),
    surfaceContainer: Color(0xFF1B1F24),
    surfaceContainerHigh: Color(0xFF22272D),
    surfaceContainerHighest: Color(0xFF383E46),
    outline: Color(0xFF7C858F),
    outlineVariant: Color(0xFF383E46),
    inverseSurface: Color(0xFFEBEDEF),
    onInverseSurface: Color(0xFF1B1F24),
  );

  static ThemeData light() => _build(_light, const Color(0xFFEEF0F2));

  static ThemeData dark() => _build(_dark, night);

  static ThemeData _build(ColorScheme scheme, Color page) {
    final base = ThemeData(useMaterial3: true, colorScheme: scheme, scaffoldBackgroundColor: page);
    final text = base.textTheme;

    TextStyle? display(TextStyle? style, double size) =>
        style?.copyWith(fontFamily: displayFont, fontSize: size, fontWeight: FontWeight.w600, letterSpacing: 0);

    final shape = RoundedRectangleBorder(borderRadius: BorderRadius.circular(8));
    final buttonText = text.labelLarge?.copyWith(fontSize: 16, fontWeight: FontWeight.w600, letterSpacing: 0);

    return base.copyWith(
      textTheme: text.copyWith(
        displaySmall: display(text.displaySmall, 40),
        headlineSmall: display(text.headlineSmall, 30),
        titleLarge: display(text.titleLarge, 24),
        titleMedium: display(text.titleMedium, 19),
        bodyLarge: text.bodyLarge?.copyWith(fontSize: 16),
        bodyMedium: text.bodyMedium?.copyWith(fontSize: 15),
        bodySmall: text.bodySmall?.copyWith(fontSize: 13.5),
        labelMedium: text.labelMedium?.copyWith(fontSize: 13),
      ),
      appBarTheme: AppBarTheme(
        centerTitle: false,
        backgroundColor: page,
        surfaceTintColor: Colors.transparent,
        scrolledUnderElevation: 0,
        titleTextStyle: display(text.titleLarge, 24)?.copyWith(color: scheme.onSurface),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(50), shape: shape, textStyle: buttonText),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(shape: shape, side: BorderSide(color: scheme.outline)),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: scheme.surface,
        selectedColor: scheme.primaryContainer,
        side: BorderSide(color: scheme.outlineVariant),
        labelStyle: text.labelLarge?.copyWith(fontSize: 15, letterSpacing: 0, color: scheme.onSurface),
      ),
      inputDecorationTheme: InputDecorationThemeData(filled: true, fillColor: scheme.surface),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: scheme.surface,
        indicatorColor: scheme.primaryContainer,
        surfaceTintColor: Colors.transparent,
        // "Rezervasyon" dar telefonlarda da tek satıra sığsın.
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => text.labelMedium?.copyWith(
            fontSize: 11.5,
            letterSpacing: 0,
            fontWeight: states.contains(WidgetState.selected) ? FontWeight.w700 : FontWeight.w500,
            color: scheme.onSurface,
          ),
        ),
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: scheme.primary,
        foregroundColor: scheme.onPrimary,
      ),
      snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
    );
  }
}
