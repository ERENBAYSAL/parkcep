import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:park_yonetim_mobile/core/ui/widgets/car.dart';
import 'package:park_yonetim_mobile/features/home/presentation/parking_stage.dart';
import 'package:park_yonetim_mobile/features/lots/presentation/time_ruler.dart';
import 'package:park_yonetim_mobile/features/reservations/data/models/reservation.dart';

import '../support/fake_server.dart';

void main() {
  setUpAll(() => initializeDateFormatting('tr_TR'));

  Reservation reservation(String status) =>
      Reservation.fromJson({...fixture('confirmed')['data'] as Map<String, dynamic>, 'status': status});

  test('girişe ve çıkışa kalan süre yazılır', () {
    final waiting = reservation('confirmed');
    final parked = reservation('in_progress');

    expect(timeLeftText(waiting, now: waiting.startsAt.subtract(const Duration(minutes: 45))), '45 dk sonra');
    expect(timeLeftText(waiting, now: waiting.startsAt), 'Girişiniz bekleniyor');
    expect(timeLeftText(parked, now: parked.endsAt.subtract(const Duration(minutes: 130))), '2 sa 10 dk kaldı');
    expect(timeLeftText(parked, now: parked.endsAt), 'Süre doldu');
  });

  test('araç kendi renginde çizilir; bilinmeyen renk gridir', () {
    expect(carPaint('Kırmızı'), isNot(carPaint(null)));
    expect(carPaint('Koyu Gri'), isNot(carPaint('Gri')));
    expect(carPaint('bilinmeyen'), carPaint(null));
  });

  testWidgets('saat cetveli kaydırılınca çeyrek saate oturur, geçmişe inmez', (tester) async {
    final earliest = DateTime(2026, 12, 28, 18, 30);
    var value = earliest;

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StatefulBuilder(
            builder: (_, setState) =>
                TimeRuler(value: value, earliest: earliest, onChanged: (next) => setState(() => value = next)),
          ),
        ),
      ),
    );

    await tester.drag(find.byType(Scrollable), const Offset(-110, 0));
    await tester.pumpAndSettle();

    expect(value.isAfter(earliest), isTrue);
    expect(value.minute % 15, 0);

    await tester.drag(find.byType(Scrollable), const Offset(900, 0));
    await tester.pumpAndSettle();

    expect(value, earliest);
  });
}
