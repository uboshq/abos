import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../core/api_client/network_errors.dart';
import '../../core/locale/l10n.dart';
import '../../core/navigation/recent_papers.dart';
import '../../core/navigation/top_bar/abos_screen_bar.dart';
import '../../core/orders/shop_counter_api.dart';
import '../../core/records/customer_record.dart';
import '../../core/records/money.dart';
import '../../core/records/product_record.dart';
import '../../core/records/stock_record.dart';
import '../../core/theme/app_palette.dart';
import '../../core/theme/app_spacing.dart';
import '../../core/widgets/camera_code_screen.dart';

/// ⭐ কাউন্টারে বিক্রি — ফোনের নিজের পর্দা (মালিক, ২০ ডিসেম্বর ২০২৬)।
///
/// <p>বারকোড ধরুন বা নাম লিখুন → কার্টে; টাকা নিন → বিল। ⛔ সব পাহারা সার্ভারের ([ShopCounterApi] → ওয়েবের একই
/// PosService): দাম ছাড়া সারি, IMEI, ঋণসীমা, মজুদ। ফোন কেবল জিজ্ঞেস করে আর উত্তরটা সত্যি করে দেখায়।
class ShopCounterScreen extends StatefulWidget {
  const ShopCounterScreen({super.key, this.api = const ShopCounterApi()});

  final ShopCounterApi api;

  @override
  State<ShopCounterScreen> createState() => _ShopCounterScreenState();
}

class _ShopCounterScreenState extends State<ShopCounterScreen> {
  final _search = TextEditingController();
  final _received = TextEditingController();
  final _reference = TextEditingController();
  final List<ShopCounterLine> _cart = [];
  ShopCounterSetup? _setup;
  String? _setupError;
  String _query = '';
  CustomerRecord? _customer;
  ShopPayMethod? _method; // null = নগদ
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    _received.dispose();
    _reference.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _setupError = null);
    try {
      final s = await widget.api.setup();
      if (mounted) setState(() => _setup = s);
    } catch (e) {
      if (mounted) setState(() => _setupError = errorMessageFor(e, fallback: context.l10n.coCounterLoadFailed));
    }
  }

  double get _total => _cart.fold(0, (sum, l) => sum + l.amount);

  bool _needsSerial(ShopCounterLine l) => _setup?.serialProducts.contains(l.productId) ?? false;

  ProductRecord? _exact(String text) {
    final needle = text.trim();
    if (needle.isEmpty) return null;
    final all = ProductRecord.all();
    for (final p in all) {
      if (p.hasBarcode(needle)) return p;
    }
    for (final p in all) {
      if ((p.code ?? '').toLowerCase() == needle.toLowerCase()) return p;
    }
    return null;
  }

  void _add(ProductRecord p, {String? serial}) {
    final l = context.l10n;
    if (p.salePrice == null || p.salePrice! <= 0) {
      _say(l.coCounterNoPrice(p.name));
      return;
    }
    setState(() {
      final at = _cart.indexWhere((c) => c.productId == p.id);
      if (at >= 0) {
        _cart[at].qty += 1;
        if (serial != null) _cart[at].serials.add(serial);
      } else {
        _cart.insert(0, ShopCounterLine(productId: p.id, name: p.name, rate: p.salePrice!, serials: serial == null ? null : [serial]));
      }
      _search.clear();
      _query = '';
    });
  }

  void _say(String text) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));

  Future<void> _scan() async {
    final code = await CameraCodeScreen.read(context);
    if (code == null || !mounted) return;
    final p = _exact(code);
    if (p != null) {
      _add(p);
      return;
    }
    // ⓘ পণ্যের বারকোড নয় — হয়তো কোনো ফোনের IMEI; যে সারিতে নম্বর বাকি, সেখানে বসে
    final waiting = _cart.where((c) => _needsSerial(c) && c.serials.length < c.qty).firstOrNull;
    if (waiting != null && !waiting.serials.contains(code)) {
      setState(() => waiting.serials.add(code));
      return;
    }
    _say(context.l10n.coPriceNoBarcode(code));
  }

  Future<void> _editSerials(ShopCounterLine line) async {
    final box = TextEditingController(text: line.serials.join('\n'));
    final l = context.l10n;
    final saved = await showDialog<List<String>>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(l.coCounterSerialsTitle(line.name)),
        content: TextField(
          controller: box,
          maxLines: 6,
          decoration: InputDecoration(hintText: l.coCounterSerialsHint(Money.plain(line.qty))),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(l.coCounterCancel)),
          FilledButton(
            onPressed: () => Navigator.pop(
                ctx, box.text.split(RegExp(r'[\s,]+')).map((s) => s.trim()).where((s) => s.isNotEmpty).toSet().toList()),
            child: Text(l.coCounterSave),
          ),
        ],
      ),
    );
    box.dispose();
    if (saved != null && mounted) {
      setState(() => line.serials
        ..clear()
        ..addAll(saved));
    }
  }

  Future<void> _editRate(ShopCounterLine line) async {
    final box = TextEditingController(text: line.rate.toStringAsFixed(2));
    final l = context.l10n;
    final rate = await showDialog<double>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(l.coCounterRateTitle(line.name)),
        content: TextField(controller: box, keyboardType: const TextInputType.numberWithOptions(decimal: true), autofocus: true),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(l.coCounterCancel)),
          FilledButton(onPressed: () => Navigator.pop(ctx, double.tryParse(box.text.trim())), child: Text(l.coCounterSave)),
        ],
      ),
    );
    box.dispose();
    if (rate != null && rate > 0 && mounted) setState(() => line.rate = rate);
  }

  Future<void> _pickCustomer() async {
    final picked = await showModalBottomSheet<CustomerRecord?>(
      context: context,
      isScrollControlled: true,
      builder: (_) => const _CustomerSheet(),
    );
    if (mounted && picked != null) setState(() => _customer = picked);
  }

  Future<void> _sell() async {
    final l = context.l10n;
    final total = _total;
    final typed = double.tryParse(_received.text.trim());
    // ⓘ নগদে হাতে পাওয়া টাকা (বেশি হলে ফেরত); অন্য পদ্ধতিতে মোটটাই
    final received = _method == null ? (typed ?? total) : total;
    for (final line in _cart) {
      if (_needsSerial(line) && line.serials.length != line.qty.round()) {
        _say(l.coCounterSerialsMissing(line.name));
        return;
      }
    }
    if (_method == null && received < total) {
      _say(l.coCounterShort(Money.taka(total - received)));
      return;
    }
    setState(() => _busy = true);
    try {
      final bill = await widget.api.sell(
        lines: _cart,
        customerId: _customer?.id,
        methodId: _method?.id,
        received: received,
        reference: _reference.text,
      );
      if (!mounted) return;
      setState(() {
        _busy = false;
        _cart.clear();
        _received.clear();
        _reference.clear();
        _customer = null;
      });
      await _done(bill);
    } catch (e) {
      if (!mounted) return;
      setState(() => _busy = false);
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(l.coCounterFailed),
          content: Text(errorMessageFor(e, fallback: l.coCounterFailed)),
          actions: [FilledButton(onPressed: () => Navigator.pop(ctx), child: Text(l.coCounterOk))],
        ),
      );
    }
  }

  Future<void> _done(ShopCounterBill bill) async {
    final l = context.l10n;
    final change = Money.value(bill.change) ?? 0;
    final open = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => AlertDialog(
        title: Text(l.coCounterDone(bill.no)),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(l.coCounterTotal, style: TextStyle(color: ctx.palette.onSurfaceMuted)),
          Text(Money.taka(bill.total), style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w700)),
          const SizedBox(height: AppSpacing.md),
          Text(l.coCounterChange, style: TextStyle(color: ctx.palette.onSurfaceMuted)),
          Text(Money.taka(change),
              key: const Key('shop-counter-change'),
              style: TextStyle(fontSize: 40, fontWeight: FontWeight.w800, color: ctx.palette.success)),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, true), child: Text(l.coCounterSeeBill)),
          FilledButton(onPressed: () => Navigator.pop(ctx, false), child: Text(l.coCounterNext)),
        ],
      ),
    );
    if (open == true && mounted && bill.id.isNotEmpty) {
      await context.push('/home/${RecentPapers.path('invoice', bill.id)}');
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
      appBar: AbosScreenBar(title: l.coCounterTitle),
      body: setup == null
          ? Center(
              child: _setupError == null
                  ? const CircularProgressIndicator()
                  : Padding(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                        Text(_setupError!, textAlign: TextAlign.center),
                        const SizedBox(height: AppSpacing.md),
                        FilledButton(onPressed: _load, child: Text(l.coCounterRetry)),
                      ]),
                    ))
          : Column(children: [
              if (!setup.shiftOpen)
                MaterialBanner(
                  key: const Key('shop-counter-closed'),
                  content: Text(l.coCounterShiftClosed),
                  actions: [TextButton(onPressed: _load, child: Text(l.coCounterRetry))],
                ),
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.sm, AppSpacing.md, 0),
                child: Row(children: [
                  Expanded(
                    child: TextField(
                      key: const Key('shop-counter-search'),
                      controller: _search,
                      textInputAction: TextInputAction.search,
                      decoration: InputDecoration(hintText: l.coPriceHint, prefixIcon: const Icon(Icons.search)),
                      onChanged: (t) => setState(() => _query = t),
                      onSubmitted: (t) {
                        final p = _exact(t);
                        if (p != null) _add(p);
                      },
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  IconButton.filled(
                      key: const Key('shop-counter-scan'),
                      tooltip: l.coScanTitle,
                      iconSize: 28,
                      icon: const Icon(Icons.qr_code_scanner),
                      onPressed: _scan),
                ]),
              ),
              if (matches.isNotEmpty)
                Card(
                  margin: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.xs),
                  child: Column(children: [
                    for (final p in matches)
                      ListTile(
                        dense: true,
                        title: Text(p.name),
                        subtitle: Text([
                          if (p.code != null) p.code!,
                          if (StockRecord.forProduct(p.id) != null)
                            l.productsListAvailable(Money.plain(StockRecord.forProduct(p.id)!.available)),
                        ].join(' · ')),
                        trailing: Text(p.salePrice == null ? '—' : Money.taka(p.salePrice)),
                        onTap: () => _add(p),
                      ),
                  ]),
                ),
              Expanded(
                child: _cart.isEmpty
                    ? Center(child: Text(l.coCounterEmpty, style: TextStyle(color: context.palette.onSurfaceMuted)))
                    : ListView.separated(
                        padding: const EdgeInsets.all(AppSpacing.md),
                        itemCount: _cart.length,
                        separatorBuilder: (_, __) => const SizedBox(height: AppSpacing.xs),
                        itemBuilder: (context, i) => _lineCard(_cart[i]),
                      ),
              ),
              _payBar(setup),
            ]),
    );
  }

  Widget _lineCard(ShopCounterLine line) {
    final l = context.l10n;
    final serial = _needsSerial(line);
    final short = serial && line.serials.length != line.qty.round();
    return Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(line.name, style: const TextStyle(fontWeight: FontWeight.w600))),
            IconButton(
              tooltip: l.coCounterRemove,
              icon: const Icon(Icons.delete_outline),
              onPressed: () => setState(() => _cart.remove(line)),
            ),
          ]),
          Row(children: [
            IconButton.outlined(
              tooltip: l.coCounterLess,
              icon: const Icon(Icons.remove),
              onPressed: line.qty <= 1 ? null : () => setState(() => line.qty -= 1),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm),
              child: Text(Money.plain(line.qty), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            ),
            IconButton.outlined(
              tooltip: l.coCounterMore,
              icon: const Icon(Icons.add),
              onPressed: () => setState(() => line.qty += 1),
            ),
            const Spacer(),
            TextButton(onPressed: () => _editRate(line), child: Text('× ${Money.taka(line.rate)}')),
            Text(Money.taka(line.amount), style: const TextStyle(fontWeight: FontWeight.w700)),
          ]),
          if (serial)
            TextButton.icon(
              onPressed: () => _editSerials(line),
              icon: Icon(Icons.qr_code_2, color: short ? context.palette.danger : context.palette.success),
              label: Text(l.coCounterSerialsCount('${line.serials.length}', Money.plain(line.qty)),
                  style: TextStyle(color: short ? context.palette.danger : context.palette.success)),
            ),
        ]),
      ),
    );
  }

  Widget _payBar(ShopCounterSetup setup) {
    final l = context.l10n;
    final total = _total;
    final typed = double.tryParse(_received.text.trim());
    final change = _method == null && typed != null && typed > total ? typed - total : 0.0;
    final canSell = setup.shiftOpen && _cart.isNotEmpty && !_busy;

    return Material(
      elevation: 8,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Row(children: [
              ActionChip(
                avatar: const Icon(Icons.person_outline, size: 18),
                label: Text(_customer?.label ?? l.coCounterWalkIn),
                onPressed: _pickCustomer,
              ),
              const Spacer(),
              Text(l.coCounterTotal, style: TextStyle(color: context.palette.onSurfaceMuted)),
              const SizedBox(width: AppSpacing.sm),
              Text(Money.taka(total), key: const Key('shop-counter-total'), style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800)),
            ]),
            const SizedBox(height: AppSpacing.sm),
            Row(children: [
              Expanded(
                child: DropdownButtonFormField<String>(
                  initialValue: _method?.id ?? '',
                  decoration: InputDecoration(labelText: l.coCounterHow, isDense: true),
                  items: [
                    DropdownMenuItem(value: '', child: Text(l.coCounterCash)),
                    for (final m in setup.methods.where((m) => m.kind != 'cash')) DropdownMenuItem(value: m.id, child: Text(m.name)),
                  ],
                  onChanged: (v) => setState(() => _method = v == null || v.isEmpty ? null : setup.methods.firstWhere((m) => m.id == v)),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: _method == null
                    ? TextField(
                        key: const Key('shop-counter-received'),
                        controller: _received,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: InputDecoration(labelText: l.coCounterReceived, hintText: Money.amount(total), isDense: true),
                        onChanged: (_) => setState(() {}),
                      )
                    : TextField(
                        controller: _reference,
                        decoration: InputDecoration(labelText: l.coCounterReference, isDense: true),
                      ),
              ),
            ]),
            if (change > 0)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.sm),
                child: Text(l.coCounterGiveBack(Money.taka(change)),
                    style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: context.palette.success)),
              ),
            const SizedBox(height: AppSpacing.sm),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                key: const Key('shop-counter-sell'),
                onPressed: canSell ? _sell : null,
                icon: _busy
                    ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.receipt_long),
                label: Padding(
                  padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
                  child: Text(l.coCounterSell, style: const TextStyle(fontSize: 18)),
                ),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}

class _CustomerSheet extends StatefulWidget {
  const _CustomerSheet();

  @override
  State<_CustomerSheet> createState() => _CustomerSheetState();
}

class _CustomerSheetState extends State<_CustomerSheet> {
  String _q = '';

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final needle = _q.trim().toLowerCase();
    final rows = CustomerRecord.all()
        .where((c) => c.isActive)
        .where((c) => needle.isEmpty || c.name.toLowerCase().contains(needle) || (c.phone ?? '').contains(needle))
        .take(50)
        .toList();
    return SafeArea(
      child: SizedBox(
        height: MediaQuery.of(context).size.height * 0.75,
        child: Column(children: [
          Padding(
            padding: const EdgeInsets.all(AppSpacing.md),
            child: TextField(
              autofocus: true,
              decoration: InputDecoration(hintText: l.coCounterCustomerHint, prefixIcon: const Icon(Icons.search)),
              onChanged: (t) => setState(() => _q = t),
            ),
          ),
          Expanded(
            child: ListView(children: [
              for (final c in rows)
                ListTile(title: Text(c.label), subtitle: c.phone == null ? null : Text(c.phone!), onTap: () => Navigator.pop(context, c)),
            ]),
          ),
        ]),
      ),
    );
  }
}
