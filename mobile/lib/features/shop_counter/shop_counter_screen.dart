import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../core/api_client/network_errors.dart';
import '../../core/locale/l10n.dart';
import '../../core/navigation/recent_papers.dart';
import '../../core/navigation/top_bar/abos_screen_bar.dart';
import '../../core/orders/direct_sale_api.dart' show CounterLine;
import '../../core/orders/qty_rule.dart';
import '../../core/orders/shop_counter_api.dart';
import '../../core/records/customer_record.dart';
import '../../core/records/money.dart';
import '../../core/records/product_record.dart';
import '../../core/records/stock_record.dart';
import '../../core/theme/app_palette.dart';
import '../../core/theme/app_spacing.dart';
import '../../core/widgets/camera_code_screen.dart';
import '../../core/widgets/dispose_with.dart';

/// ⭐ কাউন্টারে বিক্রি — ফোনের নিজের পর্দা (মালিক, ২০ ডিসেম্বর ২০২৬; নমুনা ২ অনুযায়ী সাজানো)।
///
/// <p>উপরে সবসময় খোঁজার ঘর (নাম/কোড/বারকোড লিখে, ডানে ক্যামেরা), নিচে বুড়ো আঙুলের বোতাম: ধরে রাখুন · স্ক্যান · টাকা নিন।
/// টাকা ভাগ করে নেওয়া যায় (নগদ টাকা + বিকাশ + কার্ড …, সর্বোচ্চ ৫), নামের গ্রাহকে বাকিতেও।
/// ⛔ সব পাহারা সার্ভারের ([ShopCounterApi] → ওয়েবের একই PosService): দাম ছাড়া সারি, IMEI, ছাড়ের সীমা/অনুমোদন, ঋণসীমা, মজুদ।
/// ফোন কেবল জিজ্ঞেস করে আর উত্তরটা সত্যি করে দেখায়।
class ShopCounterScreen extends StatefulWidget {
  const ShopCounterScreen({super.key, this.api = const ShopCounterApi()});

  final ShopCounterApi api;

  @override
  State<ShopCounterScreen> createState() => _ShopCounterScreenState();
}

/// ধরে রাখা বিল — অ্যাপ খোলা থাকা পর্যন্ত (এক গ্রাহককে দাঁড় করিয়ে আরেকজনের বিল)।
class _HeldBill {
  _HeldBill(this.customer, this.lines, this.billDiscount);

  final CustomerRecord? customer;
  final List<ShopCounterLine> lines;
  final double billDiscount;

  double get total => lines.fold<double>(0, (s, l) => s + l.amount) - billDiscount;
}

class _ShopCounterScreenState extends State<ShopCounterScreen> {
  static final List<_HeldBill> _held = [];

  final _search = TextEditingController();
  final _searchFocus = FocusNode();
  final List<ShopCounterLine> _cart = [];
  ShopCounterSetup? _setup;
  String? _setupError;
  String _query = '';
  bool _inStockOnly = false;
  CustomerRecord? _customer;
  double _billDiscount = 0;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    _searchFocus.dispose();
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

  double get _gross => _cart.fold(0, (sum, l) => sum + l.gross);
  double get _lineDiscounts => _cart.fold(0, (sum, l) => sum + l.discount);
  double get _discount => _lineDiscounts + _billDiscount;
  double get _total => _gross - _discount;
  double get _pieces => _cart.fold(0, (sum, l) => sum + l.qty);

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
    _searchFocus.unfocus();
  }

  void _say(String text, {SnackBarAction? action}) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(text), action: action));
  }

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

  void _remove(ShopCounterLine line) {
    final at = _cart.indexOf(line);
    if (at < 0) return;
    setState(() {
      _cart.removeAt(at);
      if (_billDiscount > _gross - _lineDiscounts) _billDiscount = 0;
    });
    final l = context.l10n;
    _say(l.coCounterRemoved(line.name),
        action: SnackBarAction(
          label: l.coCounterUndo,
          onPressed: () {
            if (mounted) setState(() => _cart.insert(at.clamp(0, _cart.length), line));
          },
        ));
  }

  Future<void> _editSerials(ShopCounterLine line) async {
    final box = TextEditingController(text: line.serials.join('\n'));
    final l = context.l10n;
    final saved = await showDialog<List<String>>(
      context: context,
      builder: (ctx) => DisposeWith(controllers: [box], child: AlertDialog(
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
      )),
    );
    if (saved != null && mounted) {
      setState(() => line.serials
        ..clear()
        ..addAll(saved));
    }
  }

  /// পরিমাণ, দর আর সারির ছাড় — একসাথে এক জায়গায়। ⛔ পরিমাণ একক মেনে ([[fractionRefused]])। ⛔ ছাড়ের সীমা/অনুমোদন সার্ভারে (ওয়েবের একই)।
  Future<void> _editLine(ShopCounterLine line) async {
    final qtyBox = TextEditingController(text: CounterLine.wire(line.qty));
    final rateBox = TextEditingController(text: line.rate.toStringAsFixed(2));
    final discBox = TextEditingController(text: line.discount > 0 ? line.discount.toStringAsFixed(2) : '');
    final l = context.l10n;
    String? error;
    String? qtyError;
    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setInner) => DisposeWith(controllers: [qtyBox, rateBox, discBox], child: AlertDialog(
          title: Text(line.name),
          content: Column(mainAxisSize: MainAxisSize.min, children: [
            TextField(
              key: const Key('shop-counter-qty'),
              controller: qtyBox,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: l.counterQty, errorText: qtyError),
            ),
            const SizedBox(height: AppSpacing.sm),
            TextField(
              controller: rateBox,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: l.coCounterRateTitle(line.name)),
            ),
            const SizedBox(height: AppSpacing.sm),
            TextField(
              controller: discBox,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: l.coCounterLineDiscount, errorText: error),
            ),
          ]),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: Text(l.coCounterCancel)),
            FilledButton(
              onPressed: () {
                final qty = Money.typed(qtyBox.text) ?? 0;
                final rate = Money.typed(rateBox.text) ?? 0;
                final disc = Money.typed(discBox.text) ?? -1;
                final refused = qty <= 0 ? l.counterNeedQty : fractionRefused(ctx, ProductRecord.byId(line.productId), qty);
                if (refused != null) {
                  setInner(() => qtyError = refused);
                  return;
                }
                if (rate <= 0) return;
                if (disc < 0 || disc > rate * qty) {
                  setInner(() {
                    qtyError = null;
                    error = l.coCounterDiscountTooBig;
                  });
                  return;
                }
                line
                  ..qty = qty
                  ..rate = rate
                  ..discount = disc;
                Navigator.pop(ctx, true);
              },
              child: Text(l.coCounterSave),
            ),
          ],
        )),
      ),
    );
    if (saved == true && mounted) {
      setState(() {
        if (_billDiscount > _gross - _lineDiscounts) _billDiscount = 0;
      });
    }
  }

  /// পুরো বিলে ছাড় — পাঠানোর সময় সারিগুলোতে ভাগ হয়ে সারির ছাড়ে যায় (সার্ভারের একই পাহারা খাটে)।
  Future<void> _editBillDiscount() async {
    final box = TextEditingController(text: _billDiscount > 0 ? _billDiscount.toStringAsFixed(2) : '');
    final l = context.l10n;
    final room = _gross - _lineDiscounts;
    String? error;
    final value = await showDialog<double>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setInner) => DisposeWith(controllers: [box], child: AlertDialog(
          title: Text(l.coCounterBillDiscount),
          content: TextField(
            controller: box,
            autofocus: true,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: InputDecoration(labelText: l.coCounterAmount, errorText: error),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: Text(l.coCounterCancel)),
            FilledButton(
              onPressed: () {
                final v = double.tryParse(box.text.trim()) ?? 0;
                if (v < 0 || v > room) {
                  setInner(() => error = l.coCounterDiscountTooBig);
                  return;
                }
                Navigator.pop(ctx, v);
              },
              child: Text(l.coCounterSave),
            ),
          ],
        )),
      ),
    );
    if (value != null && mounted) setState(() => _billDiscount = value);
  }

  /// পাঠানোর সারি — পুরো বিলের ছাড় সারির টাকার অনুপাতে ভাগ, শেষ সারিতে পয়সার গরমিল।
  List<ShopCounterLine> _linesToSend() {
    if (_billDiscount <= 0) return _cart;
    final base = _gross - _lineDiscounts;
    var left = _billDiscount;
    final out = <ShopCounterLine>[];
    for (var i = 0; i < _cart.length; i++) {
      final c = _cart[i];
      final share = i == _cart.length - 1 ? left : double.parse((_billDiscount * c.amount / base).toStringAsFixed(2));
      left -= share;
      out.add(ShopCounterLine(productId: c.productId, name: c.name, rate: c.rate, qty: c.qty, serials: List.of(c.serials))
        ..discount = c.discount + share);
    }
    return out;
  }

  Future<void> _pickCustomer() async {
    final picked = await showModalBottomSheet<CustomerRecord?>(
      context: context,
      isScrollControlled: true,
      builder: (_) => const _CustomerSheet(),
    );
    if (mounted && picked != null) setState(() => _customer = picked);
  }

  void _hold() {
    if (_cart.isEmpty) return;
    setState(() {
      _held.add(_HeldBill(_customer, List.of(_cart), _billDiscount));
      _cart.clear();
      _customer = null;
      _billDiscount = 0;
    });
    _say(context.l10n.coCounterHeldDone);
  }

  Future<void> _openHeld() async {
    final l = context.l10n;
    final pick = await showModalBottomSheet<_HeldBill>(
      context: context,
      builder: (ctx) => SafeArea(
        child: ListView(shrinkWrap: true, children: [
          ListTile(title: Text(l.coCounterHeldTitle, style: const TextStyle(fontWeight: FontWeight.w700))),
          for (final h in _held)
            ListTile(
              leading: const Icon(Icons.pause_circle_outline),
              title: Text(h.customer?.label ?? l.coCounterWalkIn),
              subtitle: Text(l.coCounterHeldRow(Money.plain(h.lines.fold<double>(0, (s, x) => s + x.qty)), Money.taka(h.total))),
              onTap: () => Navigator.pop(ctx, h),
            ),
        ]),
      ),
    );
    if (pick == null || !mounted) return;
    if (_cart.isNotEmpty) {
      _say(l.coCounterResumeBusy);
      return;
    }
    setState(() {
      _held.remove(pick);
      _cart.addAll(pick.lines);
      _customer = pick.customer;
      _billDiscount = pick.billDiscount;
    });
  }

  Future<void> _pay() async {
    final l = context.l10n;
    final setup = _setup;
    if (setup == null) return;
    for (final line in _cart) {
      if (_needsSerial(line) && line.serials.length != line.qty.round()) {
        _say(l.coCounterSerialsMissing(line.name));
        return;
      }
    }
    final payments = await showModalBottomSheet<List<ShopPayment>>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _PaySheet(
        total: _total,
        methods: setup.methods.where((m) => m.kind != 'cash').toList(),
        named: _customer != null,
      ),
    );
    if (payments == null || !mounted) return;

    setState(() => _busy = true);
    try {
      final bill = await widget.api.sell(lines: _linesToSend(), customerId: _customer?.id, payments: payments);
      if (!mounted) return;
      setState(() {
        _busy = false;
        _cart.clear();
        _customer = null;
        _billDiscount = 0;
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
      builder: (ctx) {
        final p = ctx.palette;
        return Dialog.fullscreen(
          child: SafeArea(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: Column(children: [
                const Spacer(),
                CircleAvatar(
                  radius: 44,
                  backgroundColor: p.success,
                  child: const Icon(Icons.check, size: 52, color: Colors.white), // dark-ok: রঙিন বোতামের উপর সাদা — দুই মোডেই
                ),
                const SizedBox(height: AppSpacing.md),
                Text(l.coCounterReceivedAmount(Money.taka(bill.total)),
                    textAlign: TextAlign.center, style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800)),
                const SizedBox(height: AppSpacing.xs),
                Text(l.coCounterDone(bill.no), style: TextStyle(color: p.onSurfaceMuted)),
                const SizedBox(height: AppSpacing.lg),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(AppSpacing.md),
                  decoration: BoxDecoration(
                    color: p.warningSurface,
                    border: Border.all(color: p.warning, width: 1.5),
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: Column(children: [
                    Text(l.coCounterChangeTitle, style: TextStyle(fontSize: 16, color: p.onSurface)),
                    Text(Money.taka(change),
                        key: const Key('shop-counter-change'),
                        style: const TextStyle(fontSize: 46, fontWeight: FontWeight.w800)),
                  ]),
                ),
                const Spacer(),
                SizedBox(
                  width: double.infinity,
                  height: 52,
                  child: OutlinedButton.icon(
                    onPressed: () => Navigator.pop(ctx, true),
                    icon: const Icon(Icons.receipt_long),
                    label: Text(l.coCounterSeeBill, style: const TextStyle(fontSize: 16)),
                  ),
                ),
                const SizedBox(height: AppSpacing.sm),
                SizedBox(
                  width: double.infinity,
                  height: 58,
                  child: FilledButton(
                    key: const Key('shop-counter-next'),
                    onPressed: () => Navigator.pop(ctx, false),
                    child: Text(l.coCounterNextCustomer, style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w700)),
                  ),
                ),
              ]),
            ),
          ),
        );
      },
    );
    if (open == true && mounted && bill.id.isNotEmpty) {
      await context.push('/home/${RecentPapers.path('invoice', bill.id)}');
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final setup = _setup;
    final searching = _query.trim().isNotEmpty;

    return Scaffold(
      appBar: AbosScreenBar(
        title: l.coCounterTitle,
        actions: [
          if (_held.isNotEmpty)
            TextButton.icon(
              key: const Key('shop-counter-held'),
              onPressed: _openHeld,
              icon: const Icon(Icons.pause_circle_outline),
              label: Text(l.coCounterHeld(Money.plain(_held.length))),
            ),
        ],
      ),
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
              _searchBox(),
              if (searching)
                Expanded(child: _results())
              else ...[
                _customerCard(),
                _quickRow(setup),
                Expanded(
                  child: _cart.isEmpty
                      ? Center(
                          child: Padding(
                          padding: const EdgeInsets.all(AppSpacing.lg),
                          child: Text(l.coCounterEmpty,
                              textAlign: TextAlign.center, style: TextStyle(color: context.palette.onSurfaceMuted)),
                        ))
                      : ListView.separated(
                          padding: const EdgeInsets.fromLTRB(AppSpacing.sm + 4, AppSpacing.xs, AppSpacing.sm + 4, AppSpacing.sm),
                          itemCount: _cart.length,
                          separatorBuilder: (_, __) => const SizedBox(height: AppSpacing.sm),
                          itemBuilder: (context, i) => _lineCard(_cart[i]),
                        ),
                ),
                _payBar(setup),
              ],
            ]),
    );
  }

  Widget _searchBox() {
    final l = context.l10n;
    final edge = Theme.of(context).colorScheme.primary;
    return Padding(
      padding: const EdgeInsets.fromLTRB(AppSpacing.sm + 4, AppSpacing.sm + 2, AppSpacing.sm + 4, AppSpacing.xs),
      child: TextField(
        key: const Key('shop-counter-search'),
        controller: _search,
        focusNode: _searchFocus,
        textInputAction: TextInputAction.search,
        style: const TextStyle(fontSize: 16),
        decoration: InputDecoration(
          hintText: l.coCounterSearchHint,
          prefixIcon: const Icon(Icons.search),
          filled: true,
          contentPadding: const EdgeInsets.symmetric(vertical: 14),
          enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide(color: edge, width: 2)),
          focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide(color: edge, width: 2.5)),
          suffixIcon: Row(mainAxisSize: MainAxisSize.min, children: [
            if (_query.isNotEmpty)
              IconButton(
                tooltip: l.coPriceClear,
                icon: const Icon(Icons.close),
                onPressed: () => setState(() {
                  _search.clear();
                  _query = '';
                }),
              ),
            IconButton(
              key: const Key('shop-counter-search-scan'),
              tooltip: l.coScanTitle,
              icon: const Icon(Icons.qr_code_scanner),
              onPressed: _scan,
            ),
            const SizedBox(width: AppSpacing.xs),
          ]),
        ),
        onChanged: (t) => setState(() => _query = t),
        onSubmitted: (t) {
          final p = _exact(t);
          if (p != null) _add(p);
        },
      ),
    );
  }

  Widget _results() {
    final l = context.l10n;
    final p = context.palette;
    final rows = ProductRecord.all().where((x) => x.isActive && x.matches(_query)).where((x) {
      if (!_inStockOnly) return true;
      final s = StockRecord.forProduct(x.id);
      return s != null && s.available > 0;
    }).take(40).toList();

    return ListView(
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm + 4),
      children: [
        Row(children: [
          FilterChip(
            label: Text(l.coCounterInStockOnly),
            selected: _inStockOnly,
            onSelected: (v) => setState(() => _inStockOnly = v),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Text(rows.isEmpty ? l.coCounterNotFound : l.coCounterFound(Money.plain(rows.length)),
                style: TextStyle(fontSize: 12, color: p.onSurfaceMuted)),
          ),
        ]),
        for (final x in rows) _resultRow(x),
      ],
    );
  }

  Widget _resultRow(ProductRecord x) {
    final l = context.l10n;
    final p = context.palette;
    final stock = StockRecord.forProduct(x.id);
    final out = stock != null && stock.available <= 0;
    return Opacity(
      opacity: out ? 0.5 : 1,
      child: Card(
        margin: const EdgeInsets.only(bottom: AppSpacing.sm),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () => _add(x),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.sm, AppSpacing.sm, AppSpacing.sm),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(x.name, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                  if ((x.code ?? '').isNotEmpty) Text(x.code!, style: TextStyle(fontSize: 12, color: p.onSurfaceMuted)),
                ]),
              ),
              Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Text(x.salePrice == null ? '—' : Money.taka(x.salePrice), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                if (stock != null)
                  Text(out ? l.coCounterNoStock : l.coCounterStockLeft(Money.plain(stock.available)),
                      style: TextStyle(fontSize: 12, color: out ? p.danger : p.success)),
              ]),
              const SizedBox(width: AppSpacing.sm),
              IconButton.filled(
                tooltip: l.coCounterAdd,
                style: IconButton.styleFrom(backgroundColor: p.success, foregroundColor: Colors.white), // dark-ok: রঙিন বোতামের উপর সাদা — দুই মোডেই
                icon: const Icon(Icons.add),
                onPressed: () => _add(x),
              ),
            ]),
          ),
        ),
      ),
    );
  }

  Widget _customerCard() {
    final l = context.l10n;
    final p = context.palette;
    final c = _customer;
    final due = c == null ? null : CustomerDueRecord.forCustomer(c.id);
    return Padding(
      padding: const EdgeInsets.fromLTRB(AppSpacing.sm + 4, AppSpacing.xs, AppSpacing.sm + 4, 0),
      child: Card(
        margin: EdgeInsets.zero,
        child: InkWell(
          key: const Key('shop-counter-customer'),
          borderRadius: BorderRadius.circular(12),
          onTap: _pickCustomer,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
            child: Row(children: [
              const Icon(Icons.person_outline),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(
                    c == null ? l.coCounterWalkIn : [c.label, if ((c.phone ?? '').isNotEmpty) c.phone!].join(' · '),
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                  if (due != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Wrap(spacing: 6, runSpacing: 4, children: [
                        _tag(due.outstandingLabel, due.outstanding > 0 ? p.danger : p.success,
                            due.outstanding > 0 ? p.dangerSurface : p.successSurface),
                        if (due.hasCreditLimit) _tag(l.coCounterLimit(Money.taka(due.creditLimit)), p.onSurface, p.surfaceMuted),
                      ]),
                    ),
                ]),
              ),
              Icon(Icons.chevron_right, color: p.onSurfaceMuted),
            ]),
          ),
        ),
      ),
    );
  }

  Widget _tag(String text, Color fg, Color bg) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
        decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(8)),
        child: Text(text, style: TextStyle(fontSize: 12, color: fg)),
      );

  Widget _quickRow(ShopCounterSetup setup) {
    final top = setup.topProducts.map(ProductRecord.byId).whereType<ProductRecord>().where((x) => (x.salePrice ?? 0) > 0).toList();
    if (top.isEmpty) return const SizedBox(height: AppSpacing.xs);
    final p = context.palette;
    return SizedBox(
      height: 62,
      child: ListView.separated(
        key: const Key('shop-counter-top'),
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.fromLTRB(AppSpacing.sm + 4, AppSpacing.sm, AppSpacing.sm + 4, 0),
        itemCount: top.length,
        separatorBuilder: (_, __) => const SizedBox(width: AppSpacing.sm),
        itemBuilder: (context, i) => OutlinedButton(
          style: OutlinedButton.styleFrom(
            padding: const EdgeInsets.symmetric(horizontal: 12),
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
          ),
          onPressed: () => _add(top[i]),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 120),
              child: Text(top[i].name, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12, color: p.onSurface)),
            ),
            Text(Money.taka(top[i].salePrice), style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: p.success)),
          ]),
        ),
      ),
    );
  }

  Widget _stepButton(IconData icon, String tip, VoidCallback? onTap) => SizedBox(
        width: 46,
        height: 44,
        child: IconButton.filledTonal(
          tooltip: tip,
          style: IconButton.styleFrom(shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10))),
          icon: Icon(icon),
          onPressed: onTap,
        ),
      );

  Widget _lineCard(ShopCounterLine line) {
    final l = context.l10n;
    final p = context.palette;
    final serial = _needsSerial(line);
    final short = serial && line.serials.length != line.qty.round();
    final stock = StockRecord.forProduct(line.productId);
    return Dismissible(
      key: ObjectKey(line),
      direction: DismissDirection.endToStart,
      background: Container(
        alignment: Alignment.centerRight,
        padding: const EdgeInsets.only(right: AppSpacing.lg),
        decoration: BoxDecoration(color: p.dangerSurface, borderRadius: BorderRadius.circular(12)),
        child: Icon(Icons.delete_outline, color: p.danger),
      ),
      onDismissed: (_) => _remove(line),
      child: Card(
        margin: EdgeInsets.zero,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.sm, AppSpacing.sm, AppSpacing.sm),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: Text(line.name, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700))),
              Padding(
                padding: const EdgeInsets.only(right: AppSpacing.sm),
                child: Text(Money.taka(line.amount), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
              ),
            ]),
            Text(
              [
                '× ${Money.taka(line.rate)}',
                if (stock != null) l.coCounterStockLeft(Money.plain(stock.available)),
              ].join(' · '),
              style: TextStyle(fontSize: 12, color: p.onSurfaceMuted),
            ),
            const SizedBox(height: AppSpacing.xs),
            Row(children: [
              _stepButton(Icons.remove, l.coCounterLess, line.qty <= 1 ? null : () => setState(() => line.qty -= 1)),
              // ⓘ সংখ্যায় চাপলে লিখে দেওয়া যায় — আড়াই কেজি (2.5) বা ১২০টা একবারে
              InkWell(
                key: ValueKey('shop-counter-qty-${line.productId}'),
                onTap: () => _editLine(line),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minWidth: 44, minHeight: 44),
                  child: Center(
                    widthFactor: 1,
                    child: Text(CounterLine.wire(line.qty),
                        textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                  ),
                ),
              ),
              _stepButton(Icons.add, l.coCounterMore, () => setState(() => line.qty += 1)),
              const Spacer(),
              TextButton(
                onPressed: () => _editLine(line),
                child: Text(
                  line.discount > 0 ? '${l.coCounterDiscount} −${Money.taka(line.discount)} ✎' : '${l.coCounterLineEdit} ✎',
                  style: TextStyle(color: line.discount > 0 ? p.warning : null),
                ),
              ),
            ]),
            if (serial)
              TextButton.icon(
                onPressed: () => _editSerials(line),
                icon: Icon(Icons.qr_code_2, color: short ? p.danger : p.success),
                label: Text(l.coCounterSerialsCount('${line.serials.length}', Money.plain(line.qty)),
                    style: TextStyle(color: short ? p.danger : p.success)),
              ),
          ]),
        ),
      ),
    );
  }

  Widget _sumRow(String k, String v, {Color? color}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 1),
        child: Row(children: [
          Text(k, style: TextStyle(fontSize: 13, color: color ?? context.palette.onSurfaceMuted)),
          const Spacer(),
          Text(v, style: TextStyle(fontSize: 13, color: color ?? context.palette.onSurfaceMuted)),
        ]),
      );

  Widget _payBar(ShopCounterSetup setup) {
    final l = context.l10n;
    final p = context.palette;
    final canSell = setup.shiftOpen && _cart.isNotEmpty && !_busy;

    return Material(
      elevation: 8,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.sm + 4, AppSpacing.sm, AppSpacing.sm + 4, AppSpacing.sm + 4),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            if (_cart.isNotEmpty) ...[
              _sumRow(l.coCounterSubtotal(Money.plain(_pieces)), Money.taka(_gross)),
              if (_discount > 0) _sumRow(l.coCounterDiscount, '−${Money.taka(_discount)}', color: p.warning),
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton(
                  key: const Key('shop-counter-bill-discount'),
                  style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(0, 32)),
                  onPressed: _editBillDiscount,
                  child: Text('+ ${l.coCounterBillDiscount}'),
                ),
              ),
            ],
            Row(crossAxisAlignment: CrossAxisAlignment.baseline, textBaseline: TextBaseline.alphabetic, children: [
              Text(l.coCounterTotal, style: TextStyle(color: p.onSurfaceMuted)),
              const Spacer(),
              Text(Money.taka(_total),
                  key: const Key('shop-counter-total'), style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w800)),
            ]),
            const SizedBox(height: AppSpacing.sm),
            Row(children: [
              _squareButton(
                key: const Key('shop-counter-hold'),
                icon: Icons.pause,
                label: l.coCounterHold,
                onTap: _cart.isEmpty ? null : _hold,
                outlined: true,
              ),
              const SizedBox(width: AppSpacing.sm),
              _squareButton(key: const Key('shop-counter-scan'), icon: Icons.qr_code_scanner, label: l.coCounterScan, onTap: _scan),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: SizedBox(
                  height: 58,
                  child: FilledButton(
                    key: const Key('shop-counter-sell'),
                    style: FilledButton.styleFrom(
                      backgroundColor: p.success,
                      foregroundColor: Colors.white, // dark-ok: রঙিন বোতামের উপর সাদা — দুই মোডেই
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                    ),
                    onPressed: canSell ? _pay : null,
                    child: _busy
                        ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white)) // dark-ok: রঙিন বোতামের উপর সাদা — দুই মোডেই
                        : Text('${l.coCounterPay} ›', style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w700)),
                  ),
                ),
              ),
            ]),
          ]),
        ),
      ),
    );
  }

  Widget _squareButton({required Key key, required IconData icon, required String label, VoidCallback? onTap, bool outlined = false}) {
    final child = Column(mainAxisSize: MainAxisSize.min, children: [
      Icon(icon, size: 22),
      Text(label, style: const TextStyle(fontSize: 11)),
    ]);
    final shape = RoundedRectangleBorder(borderRadius: BorderRadius.circular(14));
    return SizedBox(
      width: 66,
      height: 58,
      child: outlined
          ? OutlinedButton(key: key, style: OutlinedButton.styleFrom(padding: EdgeInsets.zero, shape: shape), onPressed: onTap, child: child)
          : FilledButton(key: key, style: FilledButton.styleFrom(padding: EdgeInsets.zero, shape: shape), onPressed: onTap, child: child),
    );
  }
}

/// ⭐ টাকা নেওয়া — নিচ থেকে ওঠা পাতা (নমুনা ২, পর্দা ৩)। ভাগ করে নেওয়া যায়; নগদে নোটের বোতাম, ফেরত বড় করে।
/// ফেরত কেবল নগদ টাকা থেকে — অন্য পদ্ধতিতে মোটের বেশি নেওয়া যায় না।
class _PaySheet extends StatefulWidget {
  const _PaySheet({required this.total, required this.methods, required this.named});

  final double total;
  final List<ShopPayMethod> methods;
  final bool named;

  @override
  State<_PaySheet> createState() => _PaySheetState();
}

class _PaySheetState extends State<_PaySheet> {
  final List<ShopPayment> _parts = [];
  final _amount = TextEditingController();
  final _reference = TextEditingController();
  ShopPayMethod? _method;
  bool _cashOpen = true;
  String? _error;

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    super.dispose();
  }

  double get _paid => _parts.fold(0, (s, x) => s + x.amount);
  double get _cashPaid => _parts.where((x) => x.isCash).fold(0, (s, x) => s + x.amount);
  double get _left => (widget.total - _paid) > 0.004 ? widget.total - _paid : 0;
  double get _change => (_paid - widget.total) > 0.004 ? _paid - widget.total : 0;

  List<double> _notes(double due) {
    final out = <double>{};
    for (final step in [100, 500, 1000]) {
      final up = (due / step).ceil() * step.toDouble();
      if (up > due + 0.004) out.add(up);
    }
    return out.toList()..sort();
  }

  Color _colourOf(ShopPayMethod m) {
    final n = m.name.toLowerCase();
    if (n.contains('bkash') || n.contains('বিকাশ')) return const Color(0xFFD6246E); // l10n-ok: সার্ভারের টাকার পথের নাম মেলানো, পর্দার লেখা নয়
    if (n.contains('nagad') || n.contains('নগদ')) return const Color(0xFFF26722); // l10n-ok: সার্ভারের টাকার পথের নাম মেলানো, পর্দার লেখা নয়
    if (n.contains('rocket') || n.contains('রকেট')) return const Color(0xFF7B3FA0); // l10n-ok: সার্ভারের টাকার পথের নাম মেলানো, পর্দার লেখা নয়
    if (m.kind == 'card' || n.contains('card') || n.contains('কার্ড')) return const Color(0xFF3557C8); // l10n-ok: সার্ভারের টাকার পথের নাম মেলানো, পর্দার লেখা নয়
    return const Color(0xFF0F766E);
  }

  void _pickCash() => setState(() {
        _method = null;
        _cashOpen = true;
        _error = null;
        _amount.clear();
      });

  void _pickMethod(ShopPayMethod m) => setState(() {
        _method = m;
        _cashOpen = false;
        _error = null;
        _amount.text = _left > 0 ? _left.toStringAsFixed(2) : '';
        _reference.clear();
      });

  void _addPart(double amount, {ShopPayMethod? method, String reference = ''}) {
    final l = context.l10n;
    if (amount <= 0) return;
    if (method == null) {
      // ⓘ নগদ টাকা একটাই ভাগ — নতুন সংখ্যা আগেরটার জায়গায় বসে
      final cash = _parts.where((x) => x.isCash).firstOrNull;
      if (cash != null) {
        setState(() {
          cash.amount = amount;
          _error = null;
        });
        return;
      }
    } else {
      if (amount > _left + 0.004) {
        setState(() => _error = l.coCounterShort(Money.taka(_left)));
        return;
      }
      if (method.needsReference && reference.trim().isEmpty) {
        setState(() => _error = l.coCounterReference);
        return;
      }
    }
    if (_parts.length >= 5) {
      setState(() => _error = l.coCounterMaxParts);
      return;
    }
    setState(() {
      _parts.add(ShopPayment(method: method, amount: amount, reference: reference));
      _error = null;
      _amount.clear();
      _reference.clear();
    });
  }

  void _finish({bool onCredit = false}) {
    final l = context.l10n;
    if (!onCredit && _left > 0) {
      setState(() => _error = l.coCounterShort(Money.taka(_left)));
      return;
    }
    if (onCredit && !widget.named) {
      setState(() => _error = l.coCounterCreditNeedsName);
      return;
    }
    // ⓘ ফেরত কেবল নগদ থেকেই আসে — অন্য পদ্ধতির ভাগ বাকি টাকার বেশি বসতেই পারে না ([_addPart])
    Navigator.pop(context, _parts);
  }

  Widget _methodButton(String label, Color bg, VoidCallback onTap, {Key? key, bool selected = false, bool outlined = false, Color? fg}) {
    final shape = RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(12),
      side: selected ? const BorderSide(color: Colors.black87, width: 2.5) : BorderSide.none,
    );
    return SizedBox(
      height: 46,
      child: outlined
          ? OutlinedButton(
              key: key,
              style: OutlinedButton.styleFrom(
                foregroundColor: fg,
                side: BorderSide(color: fg ?? bg, width: 1.5),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                padding: const EdgeInsets.symmetric(horizontal: 6),
              ),
              onPressed: onTap,
              child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700)),
            )
          : FilledButton(
              key: key,
              style: FilledButton.styleFrom(
                backgroundColor: bg,
                foregroundColor: Colors.white, // dark-ok: রঙিন বোতামের উপর সাদা — দুই মোডেই
                shape: shape,
                padding: const EdgeInsets.symmetric(horizontal: 6),
              ),
              onPressed: onTap,
              child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700)),
            ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final p = context.palette;
    final navy = Theme.of(context).colorScheme.primary;
    final method = _method;

    final buttons = <Widget>[
      _methodButton(l.coCounterCash, navy, _pickCash, key: const Key('pay-cash'), selected: _cashOpen),
      for (final m in widget.methods) _methodButton(m.name, _colourOf(m), () => _pickMethod(m), selected: method?.id == m.id),
      if (widget.named)
        _methodButton(l.coCounterOnCredit, p.danger, () => _finish(onCredit: true),
            key: const Key('pay-credit'), outlined: true, fg: p.danger),
    ];

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(AppSpacing.md, 0, AppSpacing.md, AppSpacing.md),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(l.coCounterToPay, style: TextStyle(fontSize: 13, color: p.onSurfaceMuted)),
                  Text(Money.taka(widget.total), style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800)),
                ]),
              ),
              Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Text(l.coCounterStillDue, style: TextStyle(fontSize: 13, color: _left > 0 ? p.danger : p.success)),
                Text(Money.taka(_left),
                    key: const Key('pay-left'),
                    style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: _left > 0 ? p.danger : p.success)),
              ]),
            ]),
            const SizedBox(height: AppSpacing.sm),
            Text(l.coCounterHowPaid, style: TextStyle(fontSize: 13, color: p.onSurfaceMuted)),
            const SizedBox(height: AppSpacing.xs),
            GridView.count(
              crossAxisCount: 3,
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              mainAxisSpacing: 8,
              crossAxisSpacing: 8,
              childAspectRatio: 2.6,
              children: buttons,
            ),
            if (_parts.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.sm),
              Card(
                margin: EdgeInsets.zero,
                child: Column(children: [
                  for (final x in _parts)
                    ListTile(
                      dense: true,
                      title: Text(x.method?.name ?? l.coCounterCash, style: const TextStyle(fontWeight: FontWeight.w700)),
                      subtitle: x.reference.isEmpty ? null : Text(x.reference),
                      trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                        Text(Money.taka(x.amount), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                        IconButton(
                          tooltip: l.coCounterRemove,
                          icon: const Icon(Icons.close),
                          onPressed: () => setState(() => _parts.remove(x)),
                        ),
                      ]),
                    ),
                ]),
              ),
            ],
            const SizedBox(height: AppSpacing.sm),
            if (_cashOpen) ...[
              Text(l.coCounterCashNotes, style: TextStyle(fontSize: 13, color: p.onSurfaceMuted)),
              const SizedBox(height: AppSpacing.xs),
              Builder(builder: (context) {
                // ⓘ নগদের বোতাম — বাকি টাকার (নগদ ভাগ বাদে) হিসাবে
                final due = widget.total - (_paid - _cashPaid);
                final chips = <Widget>[
                  if (due > 0)
                    _noteChip(l.coCounterExact, due, key: const Key('pay-exact')),
                  for (final n in due > 0 ? _notes(due) : const <double>[]) _noteChip(Money.taka(n), n),
                ];
                return Wrap(spacing: 8, runSpacing: 8, children: chips);
              }),
              const SizedBox(height: AppSpacing.sm),
              Row(children: [
                Expanded(
                  child: TextField(
                    key: const Key('pay-cash-amount'),
                    controller: _amount,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(labelText: l.coCounterTypeAmount, isDense: true),
                    onSubmitted: (t) => _addPart(double.tryParse(t.trim()) ?? 0),
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                OutlinedButton(onPressed: () => _addPart(double.tryParse(_amount.text.trim()) ?? 0), child: Text(l.coCounterAdd)),
              ]),
            ] else if (method != null) ...[
              Row(children: [
                Expanded(
                  child: TextField(
                    controller: _amount,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(labelText: '${method.name} — ${l.coCounterAmount}', isDense: true),
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                Expanded(
                  child: TextField(
                    controller: _reference,
                    decoration: InputDecoration(labelText: l.coCounterReference, isDense: true),
                  ),
                ),
              ]),
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(
                onPressed: () => _addPart(double.tryParse(_amount.text.trim()) ?? 0, method: method, reference: _reference.text),
                child: Text(l.coCounterAdd),
              ),
            ],
            if (_change > 0) ...[
              const SizedBox(height: AppSpacing.sm),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
                decoration: BoxDecoration(
                  color: p.warningSurface,
                  border: Border.all(color: p.warning, width: 1.5),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(children: [
                  Text(l.coCounterChangeTitle, style: TextStyle(fontSize: 14, color: p.onSurface)),
                  const Spacer(),
                  Text(Money.taka(_change),
                      key: const Key('pay-change'), style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800)),
                ]),
              ),
            ],
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.sm),
                child: Text(_error!, style: TextStyle(color: p.danger, fontWeight: FontWeight.w600)),
              ),
            const SizedBox(height: AppSpacing.md),
            SizedBox(
              height: 56,
              child: FilledButton(
                key: const Key('pay-finish'),
                style: FilledButton.styleFrom(
                  backgroundColor: p.success,
                  foregroundColor: Colors.white, // dark-ok: রঙিন বোতামের উপর সাদা — দুই মোডেই
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                ),
                onPressed: _left > 0 ? null : _finish,
                child: Text('${l.coCounterFinish} ✓', style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w700)),
              ),
            ),
          ]),
        ),
      ),
    );
  }

  Widget _noteChip(String label, double amount, {Key? key}) {
    final p = context.palette;
    final on = _parts.any((x) => x.isCash && (x.amount - amount).abs() < 0.004);
    return SizedBox(
      height: 44,
      child: OutlinedButton(
        key: key,
        style: OutlinedButton.styleFrom(
          backgroundColor: on ? p.successSurface : null,
          foregroundColor: on ? p.success : p.onSurface,
          side: BorderSide(color: on ? p.success : p.border, width: 1.5),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        ),
        onPressed: () => _addPart(amount),
        child: Text(label, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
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
                ListTile(
                  title: Text(c.label),
                  subtitle: Text([
                    if (c.phone != null) c.phone!,
                    if (CustomerDueRecord.forCustomer(c.id) != null) CustomerDueRecord.forCustomer(c.id)!.outstandingLabel,
                  ].join(' · ')),
                  onTap: () => Navigator.pop(context, c),
                ),
            ]),
          ),
        ]),
      ),
    );
  }
}
