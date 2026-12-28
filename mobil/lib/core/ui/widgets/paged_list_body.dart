import 'package:flutter/material.dart';

import '../../mvvm/paged_list_view_model.dart';
import '../theme.dart';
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
              : const ListSkeleton();
        }

        final items = viewModel.items;
        final error = viewModel.error;

        return RefreshIndicator(
          onRefresh: viewModel.reload,
          child: NotificationListener<ScrollNotification>(
            onNotification: _onScroll,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: EdgeInsets.fromLTRB(16, 8, 16, 24 + MediaQuery.paddingOf(context).bottom),
              children: [
                if (error != null) ...[InlineMessage(message: error), const SizedBox(height: 12)],
                if (items.isEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 40),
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

/// Liste gelene kadar yerini tutan, yavaşça nefes alan gri kartlar.
class ListSkeleton extends StatefulWidget {
  const ListSkeleton({super.key, this.height = 128});

  final double height;

  @override
  State<ListSkeleton> createState() => _ListSkeletonState();
}

class _ListSkeletonState extends State<ListSkeleton> with SingleTickerProviderStateMixin {
  late final _pulse = AnimationController(vsync: this, duration: const Duration(milliseconds: 900), value: 1);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (MediaQuery.disableAnimationsOf(context)) {
      _pulse.stop();
    } else if (!_pulse.isAnimating) {
      _pulse.repeat(reverse: true, min: 0.45, max: 1);
    }
  }

  @override
  void dispose() {
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Semantics(
    label: 'Yükleniyor',
    child: FadeTransition(
      opacity: _pulse,
      child: ListView.separated(
        physics: const NeverScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
        itemCount: 5,
        separatorBuilder: (_, _) => const SizedBox(height: 12),
        itemBuilder: (context, _) => Container(
          height: widget.height,
          decoration: BoxDecoration(
            color: Theme.of(context).colorScheme.surface,
            borderRadius: BorderRadius.circular(AppTheme.cardRadius),
          ),
        ),
      ),
    ),
  );
}
