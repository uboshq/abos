import 'package:flutter/material.dart';

import '../../core/locale/l10n.dart';
import '../../core/navigation/top_bar/abos_screen_bar.dart';
import '../../core/records/money.dart';
import '../../core/records/product_record.dart';
import '../../core/records/stock_record.dart';
import '../../core/sync_engine/reference_sync.dart';
import '../../core/theme/app_palette.dart';
import '../../core/theme/app_spacing.dart';
import '../../core/widgets/camera_code_screen.dart';
import '../../core/widgets/empty_state.dart';

/// ⭐ দাম আর স্টক দেখা — ফোনের নিজের পর্দা (মালিক, ২০ ডিসেম্বর ২০২৬: "মোবাইল অ্যাপের নিজস্ব পর্দা নিজে করে ফেলো")।
///
/// <p>দোকানের লোক বারকোড ধরেন বা নাম/কোড লেখেন → বড় করে দাম, আর হাতে কত আছে। ⓘ সার্ভারে নতুন কিছু লাগে না:
/// পণ্য আর মজুদ ফোনে আগেই নামানো ([ReferenceSync]), তাই নেট না থাকলেও চলে।
/// <p>⛔ কেনা দাম কেবল যাঁর অনুমতি আছে — সার্ভার নইলে চাবিটাই পাঠায় না ([ProductRecord.hasPurchasePrice])।
class PriceCheckScreen extends StatefulWidget {
  const PriceCheckScreen({super.key});

  @override
  State<PriceCheckScreen> createState() => _PriceCheckScreenState();
}

class _PriceCheckScreenState extends State<PriceCheckScreen> {
  final _box = TextEditingController();
  String _query = '';
  ProductRecord? _picked;
  String? _notFound;
  bool _refreshing = false;

  static const int _most = 40;

  @override
  void dispose() {
    _box.dispose();
    super.dispose();
  }

  /// হুবহু বারকোড বা কোড মিললে সেই একটাই পণ্য — দোকানের স্ক্যানার বাক্সে লিখে Enter চাপে।
  ProductRecord? _exact(String text, List<ProductRecord> all) {
    final needle = text.trim();
    if (needle.isEmpty) return null;
    for (final p in all) {
      if (p.hasBarcode(needle)) return p;
    }
    final lower = needle.toLowerCase();
    for (final p in all) {
      if ((p.code ?? '').toLowerCase() == lower) return p;
    }
    return null;
  }

  void _lookUp(String text) {
    final hit = _exact(text, ProductRecord.all());
    setState(() {
      _query = text;
      _picked = hit;
      _notFound = null;
    });
  }

  Future<void> _scan() async {
    final code = await CameraCodeScreen.read(context);
    if (code == null || !mounted) return;
    _box.text = code;
    final hit = _exact(code, ProductRecord.all());
    setState(() {
      _query = code;
      _picked = hit;
      _notFound = hit == null ? code : null;
    });
  }

  Future<void> _refresh() async {
    setState(() => _refreshing = true);
    try {
      await ReferenceSync.syncAll();
    } catch (_) {
      // ⓘ পুরনো নামানো তালিকা থেকেই দেখানো চলে; কেন আসেনি তা [ReferenceSync.troubleSentence] বলে
    } finally {
      if (mounted) setState(() => _refreshing = false);
    }
  }

  void _clear() {
    _box.clear();
    setState(() {
      _query = '';
      _picked = null;
      _notFound = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final all = ProductRecord.all();
    final matches = _picked != null || _query.trim().isEmpty
        ? const <ProductRecord>[]
        : all.where((p) => p.isActive && p.matches(_query)).take(_most).toList();

    return Scaffold(
      appBar: AbosScreenBar(title: l.coPriceTitle),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.md, AppSpacing.md, AppSpacing.sm),
          child: Row(children: [
            Expanded(
              child: TextField(
                key: const Key('price-check-box'),
                controller: _box,
                autofocus: true,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  hintText: l.coPriceHint,
                  prefixIcon: const Icon(Icons.search),
                  suffixIcon: _query.isEmpty
                      ? null
                      : IconButton(tooltip: l.coPriceClear, icon: const Icon(Icons.close), onPressed: _clear),
                ),
                onChanged: (t) => setState(() {
                  _query = t;
                  _picked = null;
                  _notFound = null;
                }),
                onSubmitted: _lookUp,
              ),
            ),
            const SizedBox(width: AppSpacing.sm),
            IconButton.filled(
              key: const Key('price-check-scan'),
              tooltip: l.coScanTitle,
              iconSize: 28,
              icon: const Icon(Icons.qr_code_scanner),
              onPressed: _scan,
            ),
          ]),
        ),
        if (_refreshing) const LinearProgressIndicator(),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _refresh,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(AppSpacing.md, 0, AppSpacing.md, AppSpacing.lg),
              children: [
                if (all.isEmpty)
                  EmptyState(
                    icon: Icons.cloud_off_outlined,
                    title: l.productsListNothingSynced,
                    message: ReferenceSync.troubleSentence ?? l.productsListPullRetry,
                  )
                else if (_picked != null)
                  _PriceCard(product: _picked!)
                else if (_notFound != null)
                  EmptyState(icon: Icons.search_off, title: l.coPriceNoBarcode(_notFound!))
                else if (_query.trim().isEmpty)
                  EmptyState(icon: Icons.qr_code_scanner, title: l.coPriceStart, message: l.coPriceStartHint)
                else if (matches.isEmpty)
                  EmptyState(icon: Icons.search_off, title: l.productsListNoMatch)
                else
                  for (final p in matches) _MatchRow(product: p, onTap: () => setState(() => _picked = p)),
              ],
            ),
          ),
        ),
      ]),
    );
  }
}

class _MatchRow extends StatelessWidget {
  const _MatchRow({required this.product, required this.onTap});

  final ProductRecord product;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final stock = StockRecord.forProduct(product.id);
    return Card(
      child: ListTile(
        onTap: onTap,
        title: Text(product.name, style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Text([
          if (product.code != null) product.code!,
          if (stock != null) context.l10n.productsListAvailable(Money.plain(stock.available)),
        ].join(' · ')),
        trailing: product.salePrice == null
            ? null
            : Text(Money.taka(product.salePrice), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
      ),
    );
  }
}

/// এক পণ্যের বড় কার্ড — দামটা দূর থেকে পড়া যায়, তার নিচে হাতে কত।
class _PriceCard extends StatelessWidget {
  const _PriceCard({required this.product});

  final ProductRecord product;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final p = context.palette;
    final stock = StockRecord.forProduct(product.id);
    final unit = product.unit == null ? '' : ' ${product.unit}';
    final carton = product.carton;
    final muted = TextStyle(color: p.onSurfaceMuted);

    return Card(
      key: const Key('price-check-card'),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(product.name, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          const SizedBox(height: AppSpacing.xs),
          Text([
            if (product.code != null) product.code!,
            if (product.barcode != null) product.barcode!,
            if (product.unit != null) product.unit!,
          ].join(' · '), style: muted),
          const SizedBox(height: AppSpacing.lg),
          Text(l.coPriceSale, style: muted),
          Text(product.salePrice == null ? l.coPriceNone : Money.taka(product.salePrice),
              key: const Key('price-check-price'),
              style: TextStyle(fontSize: 40, fontWeight: FontWeight.w800, color: Theme.of(context).colorScheme.primary)),
          if (carton != null && product.salePrice != null)
            Text(l.coPricePack(carton.name, '${carton.factor}', Money.taka(product.salePrice! * carton.factor)), style: muted),
          if (product.hasPurchasePrice) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(l.productsListPurchase(Money.taka(product.purchasePrice)), style: muted),
          ],
          const Divider(height: AppSpacing.xl),
          Text(l.coPriceStock, style: muted),
          if (stock == null)
            Text(l.coPriceNoStockRow, style: muted)
          else ...[
            Text('${Money.plain(stock.available)}$unit',
                key: const Key('price-check-stock'),
                style: TextStyle(
                    fontSize: 32,
                    fontWeight: FontWeight.w800,
                    color: stock.available > 0 ? p.success : p.danger)),
            if (stock.hasCommitments)
              Text(
                  l.coPriceBreakdown(
                      Money.plain(stock.floor), Money.plain(stock.reserved), Money.plain(stock.hold)),
                  style: muted),
          ],
        ]),
      ),
    );
  }
}
