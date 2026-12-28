import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import 'auth_view_models.dart';

class RegisterView extends StatefulWidget {
  const RegisterView({super.key});

  @override
  State<RegisterView> createState() => _RegisterViewState();
}

class _RegisterViewState extends State<RegisterView> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  late final RegisterViewModel _viewModel;
  bool _obscure = true;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _viewModel = RegisterViewModel(dependencies.authRepository, dependencies.session);
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _name.dispose();
    _email.dispose();
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    FocusScope.of(context).unfocus();

    await _viewModel.submit(
      name: _name.text.trim(),
      email: _email.text.trim(),
      password: _password.text,
      passwordConfirmation: _confirmation.text,
    );

    // Kayıt başarılıysa oturum açılmıştır: giriş ekranlarını kapatıp ana ekrana dönülür.
    if (mounted && _viewModel.error == null && !_viewModel.busy) {
      Navigator.of(context).popUntil((route) => route.isFirst);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: const Text('Hesap oluştur')),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: ListenableBuilder(
                listenable: _viewModel,
                builder: (context, _) {
                  return Form(
                    key: _formKey,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          'Araçlarınızı kaydedin, rezervasyon yapın ve aboneliklerinizi takip edin.',
                          style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                        ),
                        const SizedBox(height: 24),
                        if (_viewModel.error != null) ...[
                          InlineMessage(message: _viewModel.error!),
                          const SizedBox(height: 16),
                        ],
                        TextFormField(
                          controller: _name,
                          textCapitalization: TextCapitalization.words,
                          autocorrect: false,
                          textInputAction: TextInputAction.next,
                          decoration: fieldDecoration(label: 'Ad soyad', errorText: _viewModel.fieldError('name')),
                          validator: (value) =>
                              (value == null || value.trim().length < 3) ? 'Adınızı ve soyadınızı girin.' : null,
                        ),
                        const SizedBox(height: 16),
                        TextFormField(
                          controller: _email,
                          keyboardType: TextInputType.emailAddress,
                          autocorrect: false,
                          textInputAction: TextInputAction.next,
                          decoration: fieldDecoration(label: 'E-posta', errorText: _viewModel.fieldError('email')),
                          validator: (value) =>
                              (value == null || !value.contains('@')) ? 'Geçerli bir e-posta girin.' : null,
                        ),
                        const SizedBox(height: 16),
                        TextFormField(
                          controller: _password,
                          obscureText: _obscure,
                          textInputAction: TextInputAction.next,
                          decoration: fieldDecoration(
                            label: 'Parola',
                            errorText: _viewModel.fieldError('password'),
                            suffixIcon: IconButton(
                              tooltip: _obscure ? 'Parolayı göster' : 'Parolayı gizle',
                              icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                              onPressed: () => setState(() => _obscure = !_obscure),
                            ),
                          ),
                          validator: (value) =>
                              (value == null || value.length < 10) ? 'Parola en az 10 karakter olmalı.' : null,
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'En az 10 karakter; büyük harf, küçük harf ve rakam içermelidir.',
                          style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                        ),
                        const SizedBox(height: 16),
                        TextFormField(
                          controller: _confirmation,
                          obscureText: _obscure,
                          textInputAction: TextInputAction.done,
                          onFieldSubmitted: (_) => _submit(),
                          decoration: fieldDecoration(label: 'Parola (tekrar)'),
                          validator: (value) => value != _password.text ? 'Parolalar eşleşmiyor.' : null,
                        ),
                        const SizedBox(height: 24),
                        FilledButton(
                          onPressed: _viewModel.busy ? null : _submit,
                          child: _viewModel.busy
                              ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                              : const Text('Hesap oluştur'),
                        ),
                      ],
                    ),
                  );
                },
              ),
            ),
          ),
        ),
      ),
    );
  }
}
