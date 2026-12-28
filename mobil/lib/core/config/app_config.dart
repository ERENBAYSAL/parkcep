import 'dart:io';

/// Uygulama ayarları.
///
/// Sunucu adresi derleme sırasında değiştirilebilir (ör. gerçek telefonda bilgisayarın adresi):
///   flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000
class AppConfig {
  const AppConfig._();

  static String get apiBaseUrl {
    const fromEnvironment = String.fromEnvironment('API_BASE_URL');

    if (fromEnvironment.isNotEmpty) {
      return fromEnvironment;
    }

    // Android emülatöründe bilgisayarın localhost'u 10.0.2.2'dir; iOS simülatörü doğrudan 127.0.0.1'e erişir.
    return Platform.isAndroid ? 'http://10.0.2.2:8000' : 'http://127.0.0.1:8000';
  }

  /// Belirtecin "hangi cihazdan alındı" etiketi.
  static String get deviceName {
    if (Platform.isIOS) {
      return 'ios';
    }

    if (Platform.isAndroid) {
      return 'android';
    }

    return 'mobile';
  }
}
