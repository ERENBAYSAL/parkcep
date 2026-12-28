import 'package:flutter/material.dart';

import '../../../core/ui/widgets/common_widgets.dart';
import '../../../core/utils/formatters.dart';
import '../data/models/reservation.dart';

BadgeTone reservationTone(ReservationStatus status) => switch (status) {
      ReservationStatus.confirmed || ReservationStatus.inProgress => BadgeTone.positive,
      ReservationStatus.held => BadgeTone.warning,
      ReservationStatus.noShow => BadgeTone.negative,
      _ => BadgeTone.neutral,
    };

class ReservationCard extends StatelessWidget {
  const ReservationCard({super.key, required this.reservation, required this.onTap});

  final Reservation reservation;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return AppCard(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 4,
              children: [
                Text(reservation.lotName, style: theme.textTheme.titleMedium),
                StatusBadge(label: reservation.status.label, tone: reservationTone(reservation.status)),
              ],
            ),
          ),
          IconText(icon: Icons.schedule, text: Formatters.range(reservation.startsAt, reservation.endsAt)),
          IconText(icon: Icons.local_parking, text: '${reservation.spotCode} · ${reservation.plate}'),
        ],
      ),
    );
  }
}
