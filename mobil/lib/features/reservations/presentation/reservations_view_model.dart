import '../../../core/mvvm/paged_list_view_model.dart';
import '../../../core/network/page_result.dart';
import '../data/models/reservation.dart';
import '../data/reservation_repository.dart';

class ReservationsViewModel extends PagedListViewModel<Reservation> {
  ReservationsViewModel(this._repository);

  static const filters = <ReservationStatus?>[
    null,
    ReservationStatus.confirmed,
    ReservationStatus.inProgress,
    ReservationStatus.completed,
    ReservationStatus.cancelled,
    ReservationStatus.noShow,
  ];

  final ReservationRepository _repository;

  ReservationStatus? _filter;
  Reservation? _next;

  ReservationStatus? get filter => _filter;

  /// Paneldeki "sıradaki rezervasyon": içerideki araç, yoksa en yakın onaylı rezervasyon.
  Reservation? get next => _next;

  @override
  Future<PageResult<Reservation>> fetch(int page) => _repository.list(page: page, status: _filter);

  @override
  void onPage(PageResult<Reservation> result) {
    if (_filter != null) {
      return;
    }

    final active = result.items.where((r) => r.isActive).toList()..sort((a, b) => a.startsAt.compareTo(b.startsAt));

    _next = active.isEmpty ? null : active.first;
  }

  Future<void> setFilter(ReservationStatus? filter) async {
    if (filter == _filter) {
      return;
    }

    _filter = filter;
    await reload(clear: true);
  }

  /// Yeni, uzatılan veya iptal edilen rezervasyondan sonra: filtre kaldırılır, liste ve panel tazelenir.
  Future<void> refreshAll() {
    _filter = null;

    return reload();
  }
}
