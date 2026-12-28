import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/ui/theme.dart';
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

    final start = Formatters.toIstanbul(reservation.startsAt);
    final live = reservation.isActive;

    return AppCard(
      onTap: onTap,
      padding: EdgeInsets.zero,
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // Bilet koçanı: gün ve ay.
            Container(
              constraints: const BoxConstraints(minWidth: 82),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 18),
              color: live ? AppTheme.asphalt : theme.colorScheme.surfaceContainerHigh,
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text(
                    '${start.day}',
                    style: AppTheme.sign(40, color: live ? Colors.white : theme.colorScheme.onSurface),
                  ),
                  Text(
                    DateFormat('MMM', 'tr_TR').format(start),
                    style: TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w600,
                      color: live ? AppTheme.paint : theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                ],
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(18, 18, 16, 18),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(reservation.lotName, style: theme.textTheme.titleMedium),
                    const SizedBox(height: 6),
                    Text(
                      '${reservation.spotCode} · ${reservation.plate}',
                      style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      Formatters.range(reservation.startsAt, reservation.endsAt),
                      style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                    ),
                    const SizedBox(height: 12),
                    StatusBadge(label: reservation.status.label, tone: reservationTone(reservation.status)),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
