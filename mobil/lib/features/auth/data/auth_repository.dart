import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/storage/token_store.dart';
import 'models/app_user.dart';

/// Giriş, kayıt ve oturum işlemleri. Ekranlar API'yi doğrudan bilmez; bu sınıf üzerinden konuşur.
class AuthRepository {
  AuthRepository({required this._api, required this._tokenStore, required this._deviceName});

  static const customerOnlyMessage =
      'Bu uygulama müşteri hesapları içindir. Personel ve yönetici işlemleri için web panelini kullanın.';

  final ApiClient _api;
  final TokenStore _tokenStore;
  final String _deviceName;

  Future<AppUser> login({required String email, required String password}) async {
    final json = await _api.post(
      '/auth/login',
      authenticated: false,
      body: {'email': email, 'password': password, 'device_name': _deviceName},
    );

    return _acceptSession(json);
  }

  Future<AppUser> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) async {
    final json = await _api.post(
      '/auth/register',
      authenticated: false,
      body: {
        'name': name,
        'email': email,
        'password': password,
        'password_confirmation': passwordConfirmation,
        'device_name': _deviceName,
      },
    );

    return _acceptSession(json);
  }

  /// Kayıtlı belirteç varsa kullanıcıyı sunucudan doğrular. Belirteç geçersizse temizler ve null döner.
  /// Bağlantı hatasında [ApiException] (isNetwork) fırlatır; belirteç silinmez.
  Future<AppUser?> restore() async {
    final token = await _tokenStore.read();

    if (token == null || token.isEmpty) {
      return null;
    }

    try {
      final json = await _api.get('/auth/me');
      final user = AppUser.fromJson(json['user'] as Map<String, dynamic>);

      if (!user.isCustomer) {
        await _tokenStore.clear();

        return null;
      }

      return user;
    } on ApiException catch (e) {
      if (e.isUnauthorized) {
        await _tokenStore.clear();

        return null;
      }

      rethrow;
    }
  }

  Future<AppUser> refreshUser() async {
    final json = await _api.get('/auth/me');

    return AppUser.fromJson(json['user'] as Map<String, dynamic>);
  }

  /// Sıfırlama bağlantısını e-postayla ister. Hesabın var olup olmadığı yanıttan anlaşılmaz.
  Future<void> requestPasswordReset(String email) async {
    await _api.post('/auth/password/forgot', authenticated: false, body: {'email': email});
  }

  Future<void> updateName(String name) async {
    await _api.patch('/account/profile', body: {'name': name});
  }

  /// Sunucu bu cihaz dışındaki bütün oturumları kapatır.
  Future<void> changePassword({
    required String current,
    required String password,
    required String confirmation,
  }) async {
    await _api.post(
      '/auth/password/change',
      body: {'current_password': current, 'password': password, 'password_confirmation': confirmation},
    );
  }

  /// Hesabı kalıcı olarak siler; belirteç de geçersiz olur.
  Future<void> deleteAccount(String password) async {
    await _api.post('/account/delete', body: {'password': password});
    await _tokenStore.clear();
  }

  Future<void> resendVerification() async {
    await _api.post('/auth/email/resend');
  }

  Future<void> logout() async {
    try {
      await _api.post('/auth/logout');
    } on ApiException {
      // Sunucuya ulaşılamasa da yerel oturum kapatılır; belirteç zaten süresiyle geçersiz olur.
    } finally {
      await _tokenStore.clear();
    }
  }

  /// Oturum zaten düşmüşse (401) yalnızca yerel belirteci siler.
  Future<void> clearLocalToken() => _tokenStore.clear();

  Future<AppUser> _acceptSession(Map<String, dynamic> json) async {
    // Yönetici hesapları ikinci adım ister; bu uygulama yalnızca müşteri içindir.
    if (json.containsKey('mfa_required') || json.containsKey('mfa_setup_required')) {
      throw const ApiException(statusCode: 403, message: customerOnlyMessage);
    }

    final token = json['token'];
    final userJson = json['user'];

    if (token is! String || userJson is! Map<String, dynamic>) {
      throw const ApiException(statusCode: 500, message: 'Sunucudan beklenmeyen bir yanıt alındı.');
    }

    final user = AppUser.fromJson(userJson);

    if (!user.isCustomer) {
      // Personel hesabına verilen belirteç hemen iptal edilir; cihazda kalmaz.
      try {
        await _api.post('/auth/logout', token: token);
      } on ApiException {
        // İptal edilemese de belirteç saklanmadığı için cihazda kalmaz.
      }

      throw const ApiException(statusCode: 403, message: customerOnlyMessage);
    }

    await _tokenStore.write(token);

    return user;
  }
}
