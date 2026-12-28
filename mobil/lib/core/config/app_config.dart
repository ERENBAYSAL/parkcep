import 'dart:io';

import 'package:flutter/foundation.dart';

/// Uygulama ayarları.
///
/// Sunucu adresi derleme sırasında değiştirilebilir (ör. gerçek telefonda bilgisayarın adresi):
///   flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000
///
/// Yayın sürümünde adres zorunludur ve `https` olmalıdır; parola ve oturum bilgisi şifresiz gönderilmez.
class AppConfig {
  const AppConfig._();

  static const _fromEnvironment = String.fromEnvironment('API_BASE_URL');

  static String get apiBaseUrl {
    if (_fromEnvironment.isNotEmpty) {
      return _fromEnvironment;
    }

    // Android emülatöründe bilgisayarın localhost'u 10.0.2.2'dir; iOS simülatörü doğrudan 127.0.0.1'e erişir.
    return Platform.isAndroid ? 'http://10.0.2.2:8000' : 'http://127.0.0.1:8000';
  }

  /// Yayın sürümü yanlış derlendiyse açıklaması; sorun yoksa null.
  static String? get problem => problemFor(apiBaseUrl, isRelease: kReleaseMode);

  @visibleForTesting
  static String? problemFor(String url, {required bool isRelease}) {
    if (!isRelease || Uri.tryParse(url)?.scheme == 'https') {
      return null;
    }

    return 'Bu sürüm güvenli bir sunucu adresi olmadan derlenmiş. '
        'API_BASE_URL değerini https ile başlayan adresle verip yeniden derleyin.';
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
