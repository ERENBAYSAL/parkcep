import '../../../core/mvvm/form_view_model.dart';
import '../../auth/data/auth_repository.dart';
import '../../auth/presentation/session_view_model.dart';

/// Hesap formları. Her işlem başarılıysa true döner; değilse hata alanlarda gösterilir.
class AccountFormViewModel extends FormViewModel {
  AccountFormViewModel(this._auth, this._session);

  final AuthRepository _auth;
  final SessionViewModel _session;

  Future<bool> rename(String name) => _run(() async {
    await _auth.updateName(name);
    await _session.refreshUser();
  });

  Future<bool> changePassword({required String current, required String password, required String confirmation}) =>
      _run(() => _auth.changePassword(current: current, password: password, confirmation: confirmation));

  Future<bool> deleteAccount(String password) => _run(() async {
    await _auth.deleteAccount(password);
    _session.accountDeleted();
  });

  Future<bool> _run(Future<void> Function() action) async {
    var done = false;

    await run(() async {
      await action();
      done = true;
    });

    return done;
  }
}
