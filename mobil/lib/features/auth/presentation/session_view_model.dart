import '../../../core/mvvm/safe_change_notifier.dart';
import '../../../core/network/api_exception.dart';
import '../data/auth_repository.dart';
import '../data/models/app_user.dart';

enum SessionStatus { checking, signedOut, signedIn, offline }

/// Uygulamanın oturum durumu: kim giriş yapmış, oturum düştü mü.
class SessionViewModel extends SafeChangeNotifier {
  SessionViewModel(this._auth);

  final AuthRepository _auth;

  SessionStatus _status = SessionStatus.checking;
  AppUser? _user;
  String? _message;

  SessionStatus get status => _status;

  AppUser? get user => _user;

  /// Oturum ekranlarında gösterilen bilgi ("Oturumunuz sona erdi", bağlantı hatası...).
  String? get message => _message;

  Future<void> restore() async {
    _status = SessionStatus.checking;
    _message = null;
    notifyListeners();

    try {
      final user = await _auth.restore();

      if (user == null) {
        _status = SessionStatus.signedOut;
      } else {
        _user = user;
        _status = SessionStatus.signedIn;
      }
    } on ApiException catch (e) {
      if (e.isNetwork) {
        _status = SessionStatus.offline;
        _message = e.message;
      } else {
        _status = SessionStatus.signedOut;
      }
    }

    notifyListeners();
  }

  void signIn(AppUser user) {
    _user = user;
    _status = SessionStatus.signedIn;
    _message = null;
    notifyListeners();
  }

  Future<void> signOut() async {
    await _auth.logout();

    _user = null;
    _message = null;
    _status = SessionStatus.signedOut;
    notifyListeners();
  }

  /// Hesap silindikten sonra: belirteç zaten temizlenmiştir.
  void accountDeleted() {
    _user = null;
    _message = 'Hesabınız silindi.';
    _status = SessionStatus.signedOut;
    notifyListeners();
  }

  /// Herhangi bir istek 401 dönünce çağrılır.
  void handleUnauthorized() {
    if (_status != SessionStatus.signedIn) {
      return;
    }

    _auth.clearLocalToken();
    _user = null;
    _message = 'Oturumunuz sona erdi. Lütfen yeniden giriş yapın.';
    _status = SessionStatus.signedOut;
    notifyListeners();
  }

  /// E-posta doğrulandı mı gibi bilgileri tazeler.
  Future<void> refreshUser() async {
    try {
      _user = await _auth.refreshUser();
      notifyListeners();
    } on ApiException {
      // Sessizce geçilir; ekran mevcut bilgiyle çalışmaya devam eder.
    }
  }

  Future<String?> resendVerification() async {
    try {
      await _auth.resendVerification();

      return null;
    } on ApiException catch (e) {
      return e.displayMessage;
    }
  }
}
