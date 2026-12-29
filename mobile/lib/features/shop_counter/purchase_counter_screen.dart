import 'package:flutter/material.dart';

import '../../core/api_client/network_errors.dart';
import '../../core/locale/l10n.dart';
import '../../core/navigation/top_bar/abos_screen_bar.dart';
import '../../core/orders/direct_sale_api.dart' show CounterLine;
import '../../core/orders/purchase_counter_api.dart';
import '../../core/orders/qty_rule.dart';
import '../../core/records/money.dart';
import '../../core/records/product_record.dart';
import '../../core/theme/app_palette.dart';
import '../../core/theme/app_spacing.dart';
import '../../core/widgets/camera_code_screen.dart';
import '../../core/widgets/dispose_with.dart';

/// ⭐ কেনার কাউন্টার — দোকানে মাল এলে ফোনে বিল (মালিক, ২০ ডিসেম্বর ২০২৬)।
///
/// <p>সরবরাহকারী বাছুন → বারকোড ধরুন বা নাম লিখুন → কেনা দর আর বিক্রির দাম → মোবাইলে প্রতিটার IMEI → এখনই কত দিলেন।
/// ⛔ নিয়ম সব সার্ভারের — ওয়েবের দোকান-কাউন্টারের একই যাচাই আর সেবা; অনুমোদনে আটকালে খসড়া নম্বর দেখায়।
class PurchaseCounterScreen extends StatefulWidget {
  const PurchaseCounterScreen({super.key, this.api = const PurchaseCounterApi()});

  final PurchaseCounterApi api;

  @override
  State<PurchaseCounterScreen> createState() => _PurchaseCounterScreenState();
}

class _PurchaseCounterScreenState extends State<PurchaseCounterScreen> {
  PurchaseCounterSetup? _setup;
  String? _error;
  String? _supplierId;
  String? _accountId;
  final List<PurchaseCounterLine> _cart = [];
  final _search = TextEditingController();
  final _paid = TextEditingController();
  final _billNo = TextEditingController();
  String _query = '';
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    _paid.dispose();
    _billNo.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final s = await widget.api.setup();
      if (!mounted) return;
      setState(() {
        _setup = s;
        _accountId = s.accounts.where((a) => a.cash).map((a) => a.id).firstOrNull ?? s.accounts.map((a) => a.id).firstOrNull;
      });
    } catch (e) {
      if (mounted) setState(() => _error = errorMessageFor(e, fallback: context.l10n.coBuyLoadFailed));
    }
  }

  double get _total => _cart.fold(0, (s, l) => s + l.amount);

  bool _tracked(PurchaseCounterLine l) => _setup?.serialKinds.containsKey(l.productId) ?? false;

  ProductRecord? _exact(String text) {
    final needle = text.trim();
    if (needle.isEmpty) return null;
    for (final p in ProductRecord.all()) {
      if (p.hasBarcode(needle) || (p.code ?? '').toLowerCase() == needle.toLowerCase()) return p;
    }
    return null;
  }

  void _say(String t) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t)));

  void _add(ProductRecord p) {
    setState(() {
      final at = _cart.indexWhere((c) => c.productId == p.id);
      if (at >= 0) {
        _cart[at].qty += 1;
      } else {
        _cart.insert(
            0,
            PurchaseCounterLine(
              productId: p.id,
              name: p.name,
              rate: p.purchasePrice ?? 0,
              salesPrice: p.salePrice ?? 0,
            ));
      }
      _search.clear();
      _query = '';
    });
  }

  Future<void> _scan() async {
    final code = await CameraCodeScreen.read(context);
    if (code == null || !mounted) return;
    final p = _exact(code);
    if (p != null) {
      _add(p);
      return;
    }
    final waiting = _cart.where((c) => _tracked(c) && c.serials.length < c.qty.round()).firstOrNull;
    if (waiting != null && !waiting.serials.contains(code)) {
      setState(() => waiting.serials.add(code));
      return;
    }
    _say(context.l10n.coPriceNoBarcode(code));
  }

  Future<void> _editLine(PurchaseCounterLine line) async {
    final l = context.l10n;
    final qty = TextEditingController(text: CounterLine.wire(line.qty));
    String? qtyError;
    final rate = TextEditingController(text: line.rate == 0 ? '' : line.rate.toStringAsFixed(2));
    final sell = TextEditingController(text: line.salesPrice == 0 ? '' : line.salesPrice.toStringAsFixed(2));
    final serials = TextEditingController(text: line.serials.join('\n'));
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(builder: (ctx, setInner) => DisposeWith(controllers: [qty, rate, sell, serials], child: AlertDialog(
        title: Text(line.name),
        content: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            TextField(
                key: const Key('purchase-counter-qty'),
                controller: qty,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: l.counterQty, errorText: qtyError)),
            TextField(
                controller: rate,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: l.coBuyRate)),
            TextField(
                controller: sell,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: l.coBuySellPrice)),
            if (_tracked(line))
              TextField(
                  controller: serials,
                  maxLines: 5,
                  decoration: InputDecoration(labelText: l.coCounterSerialsHint(Money.plain(line.qty)))),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(l.coCounterCancel)),
          FilledButton(
              onPressed: () {
                final typed = Money.typed(qty.text) ?? 0;
                final refused = typed <= 0 ? l.counterNeedQty : fractionRefused(ctx, ProductRecord.byId(line.productId), typed);
                if (refused != null) {
                  setInner(() => qtyError = refused);
                  return;
                }
                Navigator.pop(ctx, true);
              },
              child: Text(l.coCounterSave)),
        ],
      ))),
    );
    if (ok == true && mounted) {
      setState(() {
        line.qty = Money.typed(qty.text) ?? line.qty;
        line.rate = double.tryParse(rate.text.trim()) ?? line.rate;
        line.salesPrice = double.tryParse(sell.text.trim()) ?? line.salesPrice;
        if (_tracked(line)) {
          line.serials
            ..clear()
            ..addAll(serials.text.split(RegExp(r'[\s,]+')).map((s) => s.trim()).where((s) => s.isNotEmpty).toSet());
        }
      });
    }
  }

  Future<void> _save() async {
    final l = context.l10n;
    if (_supplierId == null) {
      _say(l.coBuyPickSupplier);
      return;
    }
    for (final line in _cart) {
      if (line.rate <= 0 || line.salesPrice <= 0) {
        _say(l.coBuyNeedPrices(line.name));
        return;
      }
      if (_tracked(line) && line.serials.length != line.qty.round()) {
        _say(l.coCounterSerialsMissing(line.name));
        return;
      }
    }
    final paid = double.tryParse(_paid.text.trim()) ?? 0;
    setState(() => _busy = true);
    try {
      final r = await widget.api.save(
        supplierId: _supplierId!,
        lines: _cart,
        billNo: _billNo.text,
        paidNow: paid,
        paidFrom: _accountId,
      );
      if (!mounted) return;
      setState(() {
        _cart.clear();
        _paid.clear();
        _billNo.clear();
      });
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(r.held ? l.coBuyHeld(r.no) : l.coBuyDone(r.no)),
          content: Text(r.held ? (r.message ?? '') : l.coBuyTotal(Money.taka(r.total))),
          actions: [FilledButton(onPressed: () => Navigator.pop(ctx), child: Text(l.coCounterOk))],
        ),
      );
    } catch (e) {
      if (mounted) _say(errorMessageFor(e, fallback: l.coBuyFailed));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final setup = _setup;
    final matches = _query.trim().length < 2
        ? const <ProductRecord>[]
        : ProductRecord.all().where((p) => p.isActive && p.matches(_query)).take(8).toList();

    return Scaffold(
      appBar: AbosScreenBar(title: l.coBuyTitle),
      body: setup == null
          ? Center(
              child: _error == null
                  ? const CircularProgressIndicator()
                  : Padding(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                        Text(_error!, textAlign: TextAlign.center),
                        const SizedBox(height: AppSpacing.md),
                        FilledButton(onPressed: _load, child: Text(l.coCounterRetry)),
                      ]),
                    ))
          : Column(children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.sm, AppSpacing.md, 0),
                child: DropdownButtonFormField<String>(
                  key: const Key('buy-supplier'),
                  initialValue: _supplierId,
                  isExpanded: true,
                  decoration: InputDecoration(labelText: l.coBuySupplier, isDense: true),
                  items: [for (final s in setup.suppliers) DropdownMenuItem(value: s.id, child: Text(s.name, overflow: TextOverflow.ellipsis))],
                  onChanged: (v) => setState(() => _supplierId = v),
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.sm, AppSpacing.md, 0),
                child: Row(children: [
                  Expanded(
                    child: TextField(
                      controller: _search,
                      decoration: InputDecoration(hintText: l.coPriceHint, prefixIcon: const Icon(Icons.search), isDense: true),
                      onChanged: (t) => setState(() => _query = t),
                      onSubmitted: (t) {
                        final p = _exact(t);
                        if (p != null) _add(p);
                      },
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  IconButton.filled(tooltip: l.coScanTitle, icon: const Icon(Icons.qr_code_scanner), onPressed: _scan),
                ]),
              ),
              if (matches.isNotEmpty)
                Card(
                  margin: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.xs),
                  child: Column(children: [
                    for (final p in matches)
                      ListTile(dense: true, title: Text(p.name), subtitle: p.code == null ? null : Text(p.code!), onTap: () => _add(p)),
                  ]),
                ),
              Expanded(
                child: _cart.isEmpty
                    ? Center(child: Text(l.coCounterEmpty, style: TextStyle(color: context.palette.onSurfaceMuted)))
                    : ListView(
                        padding: const EdgeInsets.all(AppSpacing.md),
                        children: [for (final line in _cart) _row(line)],
                      ),
              ),
              _bottom(setup),
            ]),
    );
  }

  Widget _row(PurchaseCounterLine line) {
    final l = context.l10n;
    final short = _tracked(line) && line.serials.length != line.qty.round();
    final noPrice = line.rate <= 0 || line.salesPrice <= 0;
    return Card(
      child: ListTile(
        onTap: () => _editLine(line),
        title: Text(line.name, style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Text(
          [
            l.coBuyLine(Money.plain(line.qty), Money.taka(line.rate), Money.taka(line.salesPrice)),
            if (_tracked(line)) l.coCounterSerialsCount('${line.serials.length}', Money.plain(line.qty)),
          ].join(' · '),
          style: TextStyle(color: short || noPrice ? context.palette.danger : null),
        ),
        trailing: Row(mainAxisSize: MainAxisSize.min, children: [
          IconButton(
              tooltip: l.coCounterLess,
              icon: const Icon(Icons.remove),
              onPressed: line.qty <= 1 ? null : () => setState(() => line.qty -= 1)),
          IconButton(tooltip: l.coCounterMore, icon: const Icon(Icons.add), onPressed: () => setState(() => line.qty += 1)),
          IconButton(
              tooltip: l.coCounterRemove,
              icon: const Icon(Icons.delete_outline),
              onPressed: () => setState(() => _cart.remove(line))),
        ]),
      ),
    );
  }

  Widget _bottom(PurchaseCounterSetup setup) {
    final l = context.l10n;
    return Material(
      elevation: 8,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Row(children: [
              Expanded(
                  child: TextField(
                      controller: _billNo, decoration: InputDecoration(labelText: l.coBuyBillNo, isDense: true))),
              const SizedBox(width: AppSpacing.md),
              Text(l.coCounterTotal, style: TextStyle(color: context.palette.onSurfaceMuted)),
              const SizedBox(width: AppSpacing.sm),
              Text(Money.taka(_total), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
            ]),
            const SizedBox(height: AppSpacing.sm),
            Row(children: [
              Expanded(
                child: TextField(
                  controller: _paid,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: l.coBuyPaidNow, hintText: '0', isDense: true),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: DropdownButtonFormField<String>(
                  initialValue: _accountId,
                  isExpanded: true,
                  decoration: InputDecoration(labelText: l.coBuyPaidFrom, isDense: true),
                  items: [
                    for (final a in setup.accounts) DropdownMenuItem(value: a.id, child: Text(a.name, overflow: TextOverflow.ellipsis)),
                  ],
                  onChanged: (v) => setState(() => _accountId = v),
                ),
              ),
            ]),
            const SizedBox(height: AppSpacing.sm),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                key: const Key('buy-save'),
                onPressed: _busy || _cart.isEmpty ? null : _save,
                icon: _busy
                    ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.inventory),
                label: Padding(
                  padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
                  child: Text(l.coBuySave, style: const TextStyle(fontSize: 18)),
                ),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}
