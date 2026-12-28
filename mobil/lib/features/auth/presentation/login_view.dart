import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/theme.dart';
import '../../../core/ui/widgets/brand_mark.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import 'auth_view_models.dart';
import 'forgot_password_view.dart';
import 'register_view.dart';

class LoginView extends StatefulWidget {
  const LoginView({super.key});

  @override
  State<LoginView> createState() => _LoginViewState();
}

class _LoginViewState extends State<LoginView> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  late final LoginViewModel _viewModel;
  bool _obscure = true;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _viewModel = LoginViewModel(dependencies.authRepository, dependencies.session);
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    FocusScope.of(context).unfocus();

    await _viewModel.submit(email: _email.text.trim(), password: _password.text);
  }

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;
    final theme = Theme.of(context);

    return Scaffold(
      body: SingleChildScrollView(
        child: Column(
          children: [
            const _PhotoHeader(),
            Container(
              width: double.infinity,
              transform: Matrix4.translationValues(0, -AppTheme.sheetRadius, 0),
              alignment: Alignment.topCenter,
              decoration: BoxDecoration(
                color: theme.scaffoldBackgroundColor,
                borderRadius: const BorderRadius.vertical(top: Radius.circular(AppTheme.sheetRadius)),
              ),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 468),
                child: Padding(
                  padding: EdgeInsets.fromLTRB(24, 30, 24, 0 + MediaQuery.of(context).padding.bottom),
                  child: ListenableBuilder(
                    listenable: Listenable.merge([_viewModel, session]),
                    builder: (context, _) {
                      return Form(
                        key: _formKey,
                        child: AutofillGroup(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              Text('Giriş yap', style: theme.textTheme.headlineSmall),
                              const SizedBox(height: 4),
                              Text(
                                'Rezervasyonlarınızı ve araçlarınızı yönetin.',
                                style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                              ),
                              const SizedBox(height: 24),
                              if (session.message != null) ...[
                                InlineMessage(message: session.message!, isError: false),
                                const SizedBox(height: 16),
                              ],
                              if (_viewModel.error != null) ...[
                                InlineMessage(message: _viewModel.error!),
                                const SizedBox(height: 16),
                              ],
                              TextFormField(
                                controller: _email,
                                keyboardType: TextInputType.emailAddress,
                                autocorrect: false,
                                textInputAction: TextInputAction.next,
                                autofillHints: const [AutofillHints.username, AutofillHints.email],
                                decoration: fieldDecoration(
                                  label: 'E-posta',
                                  errorText: _viewModel.fieldError('email'),
                                ),
                                validator: (value) =>
                                    (value == null || !value.contains('@')) ? 'Geçerli bir e-posta girin.' : null,
                              ),
                              const SizedBox(height: 16),
                              TextFormField(
                                controller: _password,
                                obscureText: _obscure,
                                textInputAction: TextInputAction.done,
                                autofillHints: const [AutofillHints.password],
                                onFieldSubmitted: (_) => _submit(),
                                decoration: fieldDecoration(
                                  label: 'Parola',
                                  errorText: _viewModel.fieldError('password'),
                                  suffixIcon: IconButton(
                                    tooltip: _obscure ? 'Parolayı göster' : 'Parolayı gizle',
                                    icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                                    onPressed: () => setState(() => _obscure = !_obscure),
                                  ),
                                ),
                                validator: (value) => (value == null || value.isEmpty) ? 'Parolanızı girin.' : null,
                              ),
                              Align(
                                alignment: Alignment.centerRight,
                                child: TextButton(
                                  onPressed: () => Navigator.of(context).push(
                                    MaterialPageRoute<void>(
                                      builder: (_) => ForgotPasswordView(initialEmail: _email.text.trim()),
                                    ),
                                  ),
                                  child: const Text('Parolamı unuttum'),
                                ),
                              ),
                              const SizedBox(height: 12),
                              FilledButton(
                                onPressed: _viewModel.busy ? null : _submit,
                                child: _viewModel.busy
                                    ? const SizedBox(
                                        width: 20,
                                        height: 20,
                                        child: CircularProgressIndicator(strokeWidth: 2),
                                      )
                                    : const Text('Giriş yap'),
                              ),
                              const SizedBox(height: 16),
                              Wrap(
                                alignment: WrapAlignment.center,
                                crossAxisAlignment: WrapCrossAlignment.center,
                                children: [
                                  const Text('Hesabınız yok mu?'),
                                  TextButton(
                                    onPressed: () => Navigator.of(
                                      context,
                                    ).push(MaterialPageRoute<void>(builder: (_) => const RegisterView())),
                                    child: const Text('Hesap oluşturun'),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Tam genişlikte otopark fotoğrafı; form, üstüne binen yuvarlak köşeli bir sayfadadır.
class _PhotoHeader extends StatelessWidget {
  const _PhotoHeader();

  @override
  Widget build(BuildContext context) {
    final media = MediaQuery.of(context);

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Container(
        width: double.infinity,
        height: media.size.height * 0.44,
        padding: EdgeInsets.fromLTRB(24, media.padding.top + 12, 24, AppTheme.sheetRadius + 26),
        decoration: const BoxDecoration(
          color: AppTheme.asphalt,
          image: DecorationImage(
            image: AssetImage('assets/images/login-photo.jpg'),
            fit: BoxFit.cover,
            alignment: Alignment(0, 0.35),
          ),
        ),
        child: const Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                BrandMark(size: 52),
                SizedBox(width: 12),
                BrandName(),
              ],
            ),
            Spacer(),
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: Alignment.bottomLeft,
              child: Text(
                'Yeriniz\nhazır.',
                style: TextStyle(
                  fontFamily: AppTheme.displayFont,
                  fontSize: 58,
                  height: 0.98,
                  fontWeight: FontWeight.w700,
                  color: Colors.white,
                  shadows: [Shadow(color: Color(0xB3000000), blurRadius: 22)],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
