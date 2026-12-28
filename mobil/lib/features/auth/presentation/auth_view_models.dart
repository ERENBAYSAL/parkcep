import '../../../core/mvvm/form_view_model.dart';
import '../data/auth_repository.dart';
import 'session_view_model.dart';

class LoginViewModel extends FormViewModel {
  LoginViewModel(this._auth, this._session);

  final AuthRepository _auth;
  final SessionViewModel _session;

  Future<void> submit({required String email, required String password}) {
    return run(() async {
      final user = await _auth.login(email: email, password: password);

      _session.signIn(user);
    });
  }
}

class ForgotPasswordViewModel extends FormViewModel {
  ForgotPasswordViewModel(this._auth);

  final AuthRepository _auth;
  bool _sent = false;

  bool get sent => _sent;

  Future<void> submit(String email) {
    return run(() async {
      await _auth.requestPasswordReset(email);

      _sent = true;
    });
  }
}

class RegisterViewModel extends FormViewModel {
  RegisterViewModel(this._auth, this._session);

  final AuthRepository _auth;
  final SessionViewModel _session;

  Future<void> submit({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) {
    return run(() async {
      final user = await _auth.register(
        name: name,
        email: email,
        password: password,
        passwordConfirmation: passwordConfirmation,
      );

      _session.signIn(user);
    });
  }
}
