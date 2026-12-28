import 'package:flutter/material.dart';

import '../../../core/di/app_dependencies.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/formatters.dart';
import '../../../core/utils/phone.dart';
import '../../vehicles/data/models/vehicle.dart';
import '../../vehicles/data/vehicle_repository.dart';
import 'pickups_view_model.dart';

/// Teslim yetkilisi ekleme formu. Kaydedildiyse true döner.
Future<bool> showPickupForm(BuildContext context) async {
  final saved = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    useSafeArea: true,
    builder: (_) => const _PickupForm(),
  );

  return saved ?? false;
}

class _PickupForm extends StatefulWidget {
  const _PickupForm();

  @override
  State<_PickupForm> createState() => _PickupFormState();
}

class _PickupFormState extends State<_PickupForm> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _relation = TextEditingController();
  late final PickupFormViewModel _viewModel;
  List<Vehicle> _vehicles = const [];
  int? _vehicleId;

  /// Türkiye saatiyle seçilen son gün; null ise süresiz.
  DateTime? _lastDay;

  @override
  void initState() {
    super.initState();

    final dependencies = AppScope.read(context);

    _viewModel = PickupFormViewModel(dependencies.pickupRepository);
    _loadVehicles(dependencies.vehicleRepository);
  }

  Future<void> _loadVehicles(VehicleRepository repository) async {
    try {
      final vehicles = await repository.list();

      if (mounted) {
        setState(() => _vehicles = vehicles);
      }
    } on ApiException {
      // Araçlar gelmezse kişi "bütün araçlarım" için eklenebilir.
    }
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _name.dispose();
    _phone.dispose();
    _relation.dispose();
    super.dispose();
  }

  String? _nullIfEmpty(String value) => value.trim().isEmpty ? null : value.trim();

  Future<void> _pickDay() async {
    final now = Formatters.nowIstanbul();
    final today = DateTime(now.year, now.month, now.day);
    final day = await showDatePicker(
      context: context,
      initialDate: _lastDay ?? today,
      firstDate: today,
      lastDate: DateTime(today.year + 2, today.month, today.day),
    );

    if (day != null) {
      setState(() => _lastDay = day);
    }
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    final day = _lastDay;
    final saved = await _viewModel.submit(
      name: _name.text.trim(),
      phone: _nullIfEmpty(_phone.text),
      relation: _nullIfEmpty(_relation.text),
      vehicleId: _vehicleId,
      // Seçilen günün sonuna kadar geçerlidir.
      validUntil: day == null ? null : Formatters.istanbulToUtc(DateTime(day.year, day.month, day.day, 23, 59)),
    );

    if (saved && mounted) {
      Navigator.of(context).pop(true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final day = _lastDay;

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
        child: ListenableBuilder(
          listenable: _viewModel,
          builder: (context, _) => Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text('Teslim yetkilisi ekle', style: theme.textTheme.titleLarge),
                const SizedBox(height: 4),
                Text(
                  'Bilgilerini girmeden önce bu kişiyi haberdar edin.',
                  style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                ),
                const SizedBox(height: 16),
                if (_viewModel.error != null) ...[
                  InlineMessage(message: _viewModel.error!),
                  const SizedBox(height: 12),
                ],
                TextFormField(
                  controller: _name,
                  autocorrect: false,
                  textCapitalization: TextCapitalization.words,
                  textInputAction: TextInputAction.next,
                  decoration: fieldDecoration(label: 'Ad soyad', errorText: _viewModel.fieldError('name')),
                  validator: (value) =>
                      (value == null || value.trim().length < 3) ? 'Kişinin adını ve soyadını girin.' : null,
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _phone,
                  keyboardType: TextInputType.phone,
                  inputFormatters: const [PhoneTextFormatter()],
                  validator: (value) => (value == null || value.isEmpty || isCompletePhone(value))
                      ? null
                      : 'Telefon numarasını eksiksiz girin.',
                  decoration: fieldDecoration(
                    label: 'Telefon (isteğe bağlı)',
                    hintText: '0532 000 00 00',
                    errorText: _viewModel.fieldError('phone'),
                  ),
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _relation,
                  autocorrect: false,
                  textCapitalization: TextCapitalization.sentences,
                  decoration: fieldDecoration(
                    label: 'Yakınlığı (isteğe bağlı)',
                    hintText: 'Eşim, kardeşim…',
                    errorText: _viewModel.fieldError('relation'),
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<int?>(
                  initialValue: _vehicleId,
                  isExpanded: true,
                  style: theme.textTheme.bodyLarge,
                  decoration: fieldDecoration(label: 'Araç', errorText: _viewModel.fieldError('vehicle_id')),
                  items: [
                    const DropdownMenuItem(value: null, child: Text('Bütün araçlarım')),
                    for (final vehicle in _vehicles)
                      DropdownMenuItem(value: vehicle.id, child: Text(vehicle.plateFormatted)),
                  ],
                  onChanged: (value) => _vehicleId = value,
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(50)),
                        onPressed: _pickDay,
                        icon: const Icon(Icons.event_outlined, size: 20),
                        label: Text(
                          day == null
                              ? 'Süresiz (gün seçin)'
                              : '${Formatters.date(Formatters.istanbulToUtc(day))} gününe kadar',
                        ),
                      ),
                    ),
                    if (day != null)
                      IconButton(
                        tooltip: 'Süresiz yap',
                        icon: const Icon(Icons.close),
                        onPressed: () => setState(() => _lastDay = null),
                      ),
                  ],
                ),
                if (_viewModel.fieldError('valid_until') != null) ...[
                  const SizedBox(height: 8),
                  InlineMessage(message: _viewModel.fieldError('valid_until')!),
                ],
                const SizedBox(height: 20),
                FilledButton(
                  onPressed: _viewModel.busy ? null : _submit,
                  child: Text(_viewModel.busy ? 'Ekleniyor…' : 'Ekle'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
