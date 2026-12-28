import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import 'auth_view_models.dart';

/// Parola sıfırlama bağlantısını e-postayla ister. Yeni parola, e-postadaki bağlantının açtığı sayfada belirlenir.
class ForgotPasswordView extends StatefulWidget {
  const ForgotPasswordView({super.key, this.initialEmail = ''});

  final String initialEmail;

  @override
  State<ForgotPasswordView> createState() => _ForgotPasswordViewState();
}

class _ForgotPasswordViewState extends State<ForgotPasswordView> {
  final _formKey = GlobalKey<FormState>();
  late final _email = TextEditingController(text: widget.initialEmail);
  late final ForgotPasswordViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    _viewModel = ForgotPasswordViewModel(AppScope.read(context).authRepository);
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _email.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState?.validate() ?? false) {
      FocusScope.of(context).unfocus();
      _viewModel.submit(_email.text.trim());
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Parolamı unuttum')),
      body: SafeArea(
        child: ListenableBuilder(
          listenable: _viewModel,
          builder: (context, _) {
            if (_viewModel.sent) {
              return EmptyState(
                icon: Icons.mark_email_read_outlined,
                message: 'Bu adresle kayıtlı bir hesap varsa sıfırlama bağlantısını gönderdik. '
                    'E-postanızdaki bağlantıyı açıp yeni parolanızı belirleyin, sonra buradan giriş yapın.',
                action: FilledButton(
                  onPressed: () => Navigator.of(context).pop(),
                  child: const Text('Girişe dön'),
                ),
              );
            }

            return Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(24),
                children: [
                  const Text('Hesabınızın e-posta adresini girin; parolanızı sıfırlamanız için bağlantı gönderelim.'),
                  const SizedBox(height: 24),
                  if (_viewModel.error != null) ...[
                    InlineMessage(message: _viewModel.error!),
                    const SizedBox(height: 16),
                  ],
                  TextFormField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    autocorrect: false,
                    autofillHints: const [AutofillHints.email],
                    onFieldSubmitted: (_) => _submit(),
                    decoration: fieldDecoration(label: 'E-posta', errorText: _viewModel.fieldError('email')),
                    validator: (value) => (value == null || !value.contains('@')) ? 'Geçerli bir e-posta girin.' : null,
                  ),
                  const SizedBox(height: 24),
                  FilledButton(
                    onPressed: _viewModel.busy ? null : _submit,
                    child: Text(_viewModel.busy ? 'Gönderiliyor…' : 'Bağlantı gönder'),
                  ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }
}
