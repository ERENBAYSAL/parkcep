import 'package:flutter/material.dart';

import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/reservation.dart';
import 'reservation_detail_view_model.dart';

Future<ExtensionResult?> showExtendSheet(BuildContext context, ReservationDetailViewModel viewModel) {
  return showModalBottomSheet<ExtensionResult>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (_) => _ExtendSheet(viewModel: viewModel),
  );
}

class _ExtendSheet extends StatefulWidget {
  const _ExtendSheet({required this.viewModel});

  final ReservationDetailViewModel viewModel;

  @override
  State<_ExtendSheet> createState() => _ExtendSheetState();
}

class _ExtendSheetState extends State<_ExtendSheet> {
  late final List<int> _options = widget.viewModel.availableExtensions;
  late int _minutes = _options.contains(60) ? 60 : _options.first;
  ExtensionFailure? _failure;

  Future<void> _submit(int minutes) async {
    setState(() {
      _minutes = minutes;
      _failure = null;
    });

    final (result, failure) = await widget.viewModel.extend(minutes);

    if (!mounted) {
      return;
    }

    if (result != null) {
      Navigator.of(context).pop(result);
    } else {
      setState(() => _failure = failure);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return ListenableBuilder(
      listenable: widget.viewModel,
      builder: (context, _) {
        final busy = widget.viewModel.busy;
        final endsAt = widget.viewModel.reservation!.endsAt;
        final failure = _failure;

        return SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text('Süreyi uzat', style: theme.textTheme.titleLarge),
                const SizedBox(height: 16),
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    for (final option in _options)
                      ChoiceChip(
                        backgroundColor: Theme.of(context).colorScheme.surfaceContainerHigh,
                        label: Text('+${Formatters.duration(option)}'),
                        selected: _minutes == option,
                        onSelected: busy ? null : (_) => setState(() => _minutes = option),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                Text('Yeni bitiş: ${Formatters.shortDateTime(endsAt.add(Duration(minutes: _minutes)))}'),
                if (failure != null) ...[
                  const SizedBox(height: 12),
                  InlineMessage(message: failure.message),
                  if (failure.maxExtraMinutes > 0)
                    TextButton(
                      onPressed: busy ? null : () => _submit(failure.maxExtraMinutes),
                      child: Text('Bunun yerine ${Formatters.duration(failure.maxExtraMinutes)} uzat'),
                    ),
                ],
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: busy ? null : () => _submit(_minutes),
                  child: Text(busy ? 'Uzatılıyor…' : 'Uzat'),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}
