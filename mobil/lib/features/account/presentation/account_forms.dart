import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/password_field.dart';
import 'account_view_models.dart';

/// Hesap formlarının ortak iskeleti: başlık, açıklama, hata, alanlar ve gönder düğmesi.
class _FormPage extends StatelessWidget {
  const _FormPage({
    required this.title,
    required this.viewModel,
    required this.formKey,
    required this.description,
    required this.fields,
    required this.submitLabel,
    required this.onSubmit,
    this.destructive = false,
  });

  final String title;
  final AccountFormViewModel viewModel;
  final GlobalKey<FormState> formKey;
  final String description;
  final List<Widget> Function() fields;
  final String submitLabel;
  final VoidCallback onSubmit;
  final bool destructive;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: SafeArea(
        child: ListenableBuilder(
          listenable: viewModel,
          builder: (context, _) => Form(
            key: formKey,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                Text(description, style: Theme.of(context).textTheme.bodyMedium),
                const SizedBox(height: 20),
                if (viewModel.error != null) ...[InlineMessage(message: viewModel.error!), const SizedBox(height: 16)],
                for (final field in fields()) ...[field, const SizedBox(height: 16)],
                const SizedBox(height: 4),
                FilledButton(
                  style: destructive
                      ? FilledButton.styleFrom(backgroundColor: scheme.error, foregroundColor: scheme.onError)
                      : null,
                  onPressed: viewModel.busy ? null : onSubmit,
                  child: viewModel.busy
                      ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                      : Text(submitLabel),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class EditNameView extends StatefulWidget {
  const EditNameView({super.key, required this.currentName});

  final String currentName;

  @override
  State<EditNameView> createState() => _EditNameViewState();
}

class _EditNameViewState extends State<EditNameView> {
  final _formKey = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.currentName);
  late final AccountFormViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _viewModel = AccountFormViewModel(dependencies.authRepository, dependencies.session);
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _name.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    if (await _viewModel.rename(_name.text.trim()) && mounted) {
      showMessage(context, 'Adınız güncellendi.');
      Navigator.of(context).pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    return _FormPage(
      title: 'Ad soyad',
      viewModel: _viewModel,
      formKey: _formKey,
      description: 'Otopark görevlisi sizi bu adla görür.',
      fields: () => [
        TextFormField(
          controller: _name,
          autocorrect: false,
          textCapitalization: TextCapitalization.words,
          textInputAction: TextInputAction.done,
          onFieldSubmitted: (_) => _submit(),
          decoration: fieldDecoration(label: 'Ad soyad', errorText: _viewModel.fieldError('name')),
          validator: (value) => (value == null || value.trim().length < 3) ? 'Adınızı ve soyadınızı girin.' : null,
        ),
      ],
      submitLabel: 'Kaydet',
      onSubmit: _submit,
    );
  }
}

class ChangePasswordView extends StatefulWidget {
  const ChangePasswordView({super.key});

  @override
  State<ChangePasswordView> createState() => _ChangePasswordViewState();
}

class _ChangePasswordViewState extends State<ChangePasswordView> {
  final _formKey = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  late final AccountFormViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _viewModel = AccountFormViewModel(dependencies.authRepository, dependencies.session);
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _current.dispose();
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    final changed = await _viewModel.changePassword(
      current: _current.text,
      password: _password.text,
      confirmation: _confirmation.text,
    );

    if (changed && mounted) {
      showMessage(context, 'Parolanız değişti. Diğer cihazlardaki oturumlarınız kapatıldı.');
      Navigator.of(context).pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    return _FormPage(
      title: 'Parola değiştir',
      viewModel: _viewModel,
      formKey: _formKey,
      description: 'Yeni parola en az 10 karakter olmalı; büyük harf, küçük harf ve rakam içermelidir.',
      fields: () => [
        PasswordField(
          controller: _current,
          label: 'Mevcut parola',
          errorText: _viewModel.fieldError('current_password'),
          validator: (value) => (value == null || value.isEmpty) ? 'Mevcut parolanızı girin.' : null,
        ),
        PasswordField(
          controller: _password,
          label: 'Yeni parola',
          errorText: _viewModel.fieldError('password'),
          validator: (value) => (value == null || value.length < 10) ? 'Parola en az 10 karakter olmalı.' : null,
        ),
        PasswordField(
          controller: _confirmation,
          label: 'Yeni parola (tekrar)',
          textInputAction: TextInputAction.done,
          onSubmitted: _submit,
          validator: (value) => value != _password.text ? 'Parolalar eşleşmiyor.' : null,
        ),
      ],
      submitLabel: 'Parolayı değiştir',
      onSubmit: _submit,
    );
  }
}

class DeleteAccountView extends StatefulWidget {
  const DeleteAccountView({super.key});

  @override
  State<DeleteAccountView> createState() => _DeleteAccountViewState();
}

class _DeleteAccountViewState extends State<DeleteAccountView> {
  final _formKey = GlobalKey<FormState>();
  final _password = TextEditingController();
  late final AccountFormViewModel _viewModel;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _viewModel = AccountFormViewModel(dependencies.authRepository, dependencies.session);
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    final confirmed = await confirmDestructive(
      context,
      title: 'Hesap silinsin mi?',
      message: 'Hesabınız kalıcı olarak silinecek. Bu işlem geri alınamaz.',
      action: 'Kalıcı olarak sil',
    );

    // Silinince oturum kapanır ve giriş ekranı kendiliğinden açılır.
    if (confirmed) {
      await _viewModel.deleteAccount(_password.text);
    }
  }

  @override
  Widget build(BuildContext context) {
    return _FormPage(
      title: 'Hesabı sil',
      viewModel: _viewModel,
      formKey: _formKey,
      description:
          'Adınız ve e-posta adresiniz silinir, araçlarınız ve teslim yetkilileriniz hesabınızdan kaldırılır, '
          'tüm oturumlarınız kapanır. Aktif rezervasyonunuz, aboneliğiniz veya otoparkta aracınız varken hesap silinemez.',
      fields: () => [
        PasswordField(
          controller: _password,
          label: 'Parolanız',
          errorText: _viewModel.fieldError('password'),
          textInputAction: TextInputAction.done,
          onSubmitted: _submit,
          validator: (value) => (value == null || value.isEmpty) ? 'Parolanızı girin.' : null,
        ),
      ],
      submitLabel: 'Hesabımı sil',
      onSubmit: _submit,
      destructive: true,
    );
  }
}
