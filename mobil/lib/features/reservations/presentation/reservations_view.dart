import 'package:flutter/material.dart';

import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/ui/widgets/paged_list_body.dart';
import '../data/models/reservation.dart';
import 'reservation_card.dart';
import 'reservation_detail_view.dart';
import 'reservations_view_model.dart';

class ReservationsView extends StatelessWidget {
  const ReservationsView({super.key, required this.viewModel, required this.onFindLot});

  final ReservationsViewModel viewModel;
  final VoidCallback onFindLot;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            const ScreenTitle('Rezervasyonlarım'),
            SizedBox(
              height: 48 * MediaQuery.textScalerOf(context).scale(1).clamp(1, 1.5),
              child: ListenableBuilder(
                listenable: viewModel,
                builder: (context, _) => ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  children: [
                    for (final filter in ReservationsViewModel.filters)
                      Padding(
                        padding: const EdgeInsets.only(right: 8),
                        child: ChoiceChip(
                          label: Text(filter?.label ?? 'Tümü'),
                          selected: viewModel.filter == filter,
                          onSelected: (_) => viewModel.setFilter(filter),
                        ),
                      ),
                  ],
                ),
              ),
            ),
            Expanded(
              child: PagedListBody<Reservation>(
                viewModel: viewModel,
                emptyIcon: Icons.confirmation_number_outlined,
                emptyMessage: 'Burada gösterilecek rezervasyon yok.',
                emptyAction: OutlinedButton(onPressed: onFindLot, child: const Text('Otopark bul')),
                itemBuilder: (context, reservation) => ReservationCard(
                  reservation: reservation,
                  onTap: () => openReservation(context, reservation.id, viewModel),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
