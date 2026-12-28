import 'package:flutter/material.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/plate.dart';
import '../data/models/vehicle.dart';
import '../data/vehicle_catalog.dart';
import 'vehicles_view_model.dart';

/// Araç ekleme / düzenleme formu (alttan açılan sayfa).
Future<bool> showVehicleForm(BuildContext context, VehiclesViewModel viewModel, {Vehicle? existing}) async {
  final saved = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _VehicleForm(viewModel: viewModel, existing: existing),
  );

  return saved ?? false;
}

class _VehicleForm extends StatefulWidget {
  const _VehicleForm({required this.viewModel, this.existing});

  final VehiclesViewModel viewModel;
  final Vehicle? existing;

  @override
  State<_VehicleForm> createState() => _VehicleFormState();
}

class _VehicleFormState extends State<_VehicleForm> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _plate;
  String? _brand;
  String? _model;
  String? _color;
  bool _busy = false;
  ApiException? _failure;

  bool get _isEdit => widget.existing != null;

  @override
  void initState() {
    super.initState();

    final vehicle = widget.existing;

    _plate = TextEditingController(text: vehicle?.plateFormatted ?? '');
    _brand = _nullIfEmpty(vehicle?.brand);
    _model = _nullIfEmpty(vehicle?.model);
    _color = _nullIfEmpty(vehicle?.color);
  }

  @override
  void dispose() {
    _plate.dispose();
    super.dispose();
  }

  String? _nullIfEmpty(String? value) => value == null || value.trim().isEmpty ? null : value.trim();

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    setState(() {
      _busy = true;
      _failure = null;
    });

    final failure = await widget.viewModel.save(
      existing: widget.existing,
      plate: _plate.text.trim(),
      brand: _brand,
      model: _model,
      color: _color,
    );

    if (!mounted) {
      return;
    }

    if (failure == null) {
      Navigator.of(context).pop(true);

      return;
    }

    setState(() {
      _busy = false;
      _failure = failure;
    });
  }

  /// Marka → model → renk sırayla seçilir; üstteki değişince alttakiler sıfırlanır.
  Widget _picker(
    String label,
    String field,
    String? value,
    List<String> options,
    void Function(String? value) apply, {
    String? disabledHint,
  }) {
    return DropdownButtonFormField<String>(
      // Üst seçim değişince alan baştan kurulur; eski değer kalmaz.
      key: ValueKey('$field-$_brand-${field == 'color' ? _model : ''}'),
      initialValue: value,
      isExpanded: true,
      menuMaxHeight: 360,
      style: Theme.of(context).textTheme.bodyLarge,
      decoration: fieldDecoration(label: label, errorText: _failure?.firstError(field)),
      disabledHint: disabledHint == null ? null : Text(disabledHint),
      items: [for (final option in options) DropdownMenuItem(value: option, child: Text(option))],
      onChanged: options.isEmpty ? null : (value) => setState(() => apply(value)),
      validator: (value) => value == null ? '$label seçin.' : null,
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final generalError = (_failure != null && _failure!.errors.isEmpty) ? _failure!.message : null;

    return Padding(
      padding: EdgeInsets.fromLTRB(24, 0, 24, MediaQuery.of(context).viewInsets.bottom + 24),
      child: SingleChildScrollView(
        child: Form(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(_isEdit ? 'Aracı düzenle' : 'Araç ekle', style: theme.textTheme.titleLarge),
              const SizedBox(height: 16),
              if (generalError != null) ...[InlineMessage(message: generalError), const SizedBox(height: 12)],
              TextFormField(
                controller: _plate,
                enabled: !_isEdit,
                textCapitalization: TextCapitalization.characters,
                autocorrect: false,
                inputFormatters: const [PlateTextFormatter()],
                autovalidateMode: AutovalidateMode.onUnfocus,
                onChanged: (_) => setState(() => _failure = null),
                decoration: fieldDecoration(
                  label: 'Plaka',
                  hintText: '34 ABC 123',
                  errorText: _failure?.firstError('plate'),
                ).copyWith(helperText: _isEdit || _plate.text.isEmpty ? null : PlateInput.read(_plate.text).hint),
                validator: (value) => _isEdit ? null : PlateInput.read(value ?? '').hint,
              ),
              if (_isEdit)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    'Plaka sonradan değiştirilemez.',
                    style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                  ),
                ),
              const SizedBox(height: 12),
              _picker('Marka', 'brand', _brand, brandOptions(_brand), (value) {
                _brand = value;
                _model = null;
                _color = null;
              }),
              const SizedBox(height: 12),
              _picker('Model', 'model', _model, modelOptions(_brand, _model), (value) {
                _model = value;
                _color = null;
              }, disabledHint: 'Önce marka seçin'),
              const SizedBox(height: 12),
              _picker('Renk', 'color', _color, colorOptions(_brand, _model, _color), (value) {
                _color = value;
              }, disabledHint: 'Önce model seçin'),
              const SizedBox(height: 20),
              FilledButton(
                onPressed: _busy ? null : _submit,
                child: _busy
                    ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                    : Text(_isEdit ? 'Kaydet' : 'Ekle'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
