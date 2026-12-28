import 'package:flutter/material.dart';

import '../../mvvm/paged_list_view_model.dart';
import 'common_widgets.dart';

/// Sayfalı listelerin ortak gövdesi: yükleniyor, hata, boş liste, aşağı çekerek yenileme ve devamını yükleme.
class PagedListBody<T> extends StatelessWidget {
  const PagedListBody({
    super.key,
    required this.viewModel,
    required this.itemBuilder,
    required this.emptyIcon,
    required this.emptyMessage,
    this.emptyAction,
  });

  final PagedListViewModel<T> viewModel;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final IconData emptyIcon;
  final String emptyMessage;
  final Widget? emptyAction;

  bool _onScroll(ScrollNotification notification) {
    if (notification.metrics.axis == Axis.vertical && notification.metrics.extentAfter < 300) {
      viewModel.loadMore();
    }

    return false;
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: viewModel,
      builder: (context, _) {
        if (!viewModel.loaded) {
          return viewModel.error != null
              ? ErrorView(message: viewModel.error!, onRetry: viewModel.reload)
              : const Center(child: CircularProgressIndicator());
        }

        final items = viewModel.items;
        final error = viewModel.error;

        return RefreshIndicator(
          onRefresh: viewModel.reload,
          child: NotificationListener<ScrollNotification>(
            onNotification: _onScroll,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                if (error != null) ...[InlineMessage(message: error), const SizedBox(height: 12)],
                if (items.isEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 64),
                    child: EmptyState(icon: emptyIcon, message: emptyMessage, action: emptyAction),
                  ),
                for (final item in items) ...[itemBuilder(context, item), const SizedBox(height: 12)],
                if (viewModel.hasMore)
                  Center(
                    child: viewModel.loadingMore
                        ? const Padding(padding: EdgeInsets.all(12), child: CircularProgressIndicator())
                        : TextButton(onPressed: viewModel.loadMore, child: const Text('Devamını yükle')),
                  ),
              ],
            ),
          ),
        );
      },
    );
  }
}
