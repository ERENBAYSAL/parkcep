import 'dart:async';

import '../../../core/mvvm/paged_list_view_model.dart';
import '../../../core/network/page_result.dart';
import '../data/lot_repository.dart';
import '../data/models/parking_lot.dart';

class LotsViewModel extends PagedListViewModel<ParkingLot> {
  LotsViewModel(this._repository);

  static const _searchDelay = Duration(milliseconds: 400);

  final LotRepository _repository;

  String _search = '';
  Timer? _timer;

  String get search => _search;

  @override
  Future<PageResult<ParkingLot>> fetch(int page) => _repository.list(page: page, search: _search);

  /// Yazarken her harfte değil, kısa bir duraklamadan sonra arar.
  void searchChanged(String value) {
    final text = value.trim();

    _timer?.cancel();

    if (text == _search) {
      return;
    }

    _timer = Timer(_searchDelay, () {
      _search = text;
      reload(clear: true);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }
}
