import 'package:flutter/material.dart';

import '../../core/api_client/network_errors.dart';
import '../../core/locale/l10n.dart';
import '../../core/navigation/top_bar/abos_screen_bar.dart';
import '../../core/orders/shop_counter_api.dart';
import '../../core/records/money.dart';
import '../../core/theme/app_palette.dart';
import '../../core/theme/app_spacing.dart';

/// ⭐ দিন শেষের হিসাব — নিজের কাউন্টার: কয়টা বিল, তারপর নোট গুনে বন্ধ (মালিক, ২০ ডিসেম্বর ২০২৬)।
///
/// <p>⛔ না-দেখে গোনা, ওয়েবের মতোই: ড্রয়ারে কত থাকার কথা ক্যাশিয়ার দেখেন গোনার পরে; তত্ত্বাবধায়ক আগেই দেখেন।
/// বন্ধ করে ওয়েবের একই CounterDesk — খাতা, পার্থক্য, Z সব সেখানে।
class DayCloseScreen extends StatefulWidget {
  const DayCloseScreen({super.key, this.api = const ShopDayApi()});

  final ShopDayApi api;

  @override
  State<DayCloseScreen> createState() => _DayCloseScreenState();
}

class _DayCloseScreenState extends State<DayCloseScreen> {
  ShopDay? _day;
  String? _error;
  final Map<int, TextEditingController> _boxes = {};
  final _note = TextEditingController();
  bool _busy = false;
  ShopDayClosed? _closed;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    for (final b in _boxes.values) {
      b.dispose();
    }
    _note.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final d = await widget.api.load();
      if (!mounted) return;
      for (final n in d.notes) {
        _boxes.putIfAbsent(n, TextEditingController.new);
      }
      setState(() => _day = d);
    } catch (e) {
      if (mounted) setState(() => _error = errorMessageFor(e, fallback: context.l10n.coDayLoadFailed));
    }
  }

  Map<int, int> get _counts => {
        for (final e in _boxes.entries)
          if ((int.tryParse(e.value.text.trim()) ?? 0) > 0) e.key: int.parse(e.value.text.trim()),
      };

  double get _counted => _counts.entries.fold(0, (s, e) => s + e.key * e.value);

  Future<void> _close() async {
    final l = context.l10n;
    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(l.coDayConfirmTitle),
        content: Text(l.coDayConfirm(Money.taka(_counted))),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(l.coCounterCancel)),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(l.coDayClose)),
        ],
      ),
    );
    if (sure != true || !mounted) return;
    setState(() => _busy = true);
    try {
      final closed = await widget.api.close(_counts, narration: _note.text);
      if (mounted) setState(() => _closed = closed);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorMessageFor(e, fallback: l.coDayCloseFailed))));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final day = _day;
    return Scaffold(
      appBar: AbosScreenBar(title: l.coDayTitle),
      body: day == null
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
          : _closed != null
              ? _closedView(_closed!)
              : !day.open
                  ? Center(
                      child: Padding(
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        child: Text(l.coDayNotOpen, textAlign: TextAlign.center),
                      ),
                    )
                  : _countView(day),
    );
  }

  Widget _fact(String label, String value, {Color? colour, double size = 16}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
        child: Row(children: [
          Expanded(child: Text(label, style: TextStyle(color: context.palette.onSurfaceMuted))),
          Text(value, style: TextStyle(fontWeight: FontWeight.w700, fontSize: size, color: colour)),
        ]),
      );

  Widget _countView(ShopDay day) {
    final l = context.l10n;
    return ListView(padding: const EdgeInsets.all(AppSpacing.md), children: [
      Card(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(children: [
            if (day.till.isNotEmpty) _fact(l.coDayTill, day.till),
            if (day.since != null) _fact(l.coDaySince, day.since!),
            _fact(l.coDayBills, '${day.bills}'),
            if (day.full) ...[
              _fact(l.coDayOpening, Money.taka(day.opening)),
              _fact(l.coDayIn, Money.taka(day.cashIn)),
              _fact(l.coDayOut, Money.taka(day.cashOut)),
              _fact(l.coDayExpected, Money.taka(day.expected), size: 18),
            ],
          ]),
        ),
      ),
      const SizedBox(height: AppSpacing.md),
      Text(l.coDayCountTitle, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
      Text(l.coDayCountHint, style: TextStyle(color: context.palette.onSurfaceMuted)),
      const SizedBox(height: AppSpacing.sm),
      for (final n in day.notes)
        Padding(
          padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
          child: Row(children: [
            SizedBox(width: 90, child: Text(Money.taka(n), style: const TextStyle(fontWeight: FontWeight.w700))),
            const Text('×  '),
            Expanded(
              child: TextField(
                key: Key('day-note-$n'),
                controller: _boxes[n],
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(isDense: true, hintText: '0'),
                onChanged: (_) => setState(() {}),
              ),
            ),
            SizedBox(
              width: 110,
              child: Text(Money.taka(n * (int.tryParse(_boxes[n]!.text.trim()) ?? 0)), textAlign: TextAlign.end),
            ),
          ]),
        ),
      const Divider(height: AppSpacing.xl),
      _fact(l.coDayCounted, Money.taka(_counted), size: 22),
      const SizedBox(height: AppSpacing.sm),
      TextField(controller: _note, decoration: InputDecoration(labelText: l.coDayNote, isDense: true)),
      const SizedBox(height: AppSpacing.md),
      FilledButton.icon(
        key: const Key('day-close'),
        onPressed: _busy ? null : _close,
        icon: const Icon(Icons.lock_clock),
        label: Padding(
          padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
          child: Text(l.coDayClose, style: const TextStyle(fontSize: 18)),
        ),
      ),
    ]);
  }

  Widget _closedView(ShopDayClosed c) {
    final l = context.l10n;
    final diff = Money.value(c.difference) ?? 0;
    final colour = diff == 0 ? context.palette.success : context.palette.danger;
    return ListView(padding: const EdgeInsets.all(AppSpacing.md), children: [
      Icon(Icons.check_circle, size: 56, color: context.palette.success),
      const SizedBox(height: AppSpacing.sm),
      Text(l.coDayClosed, textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
      const SizedBox(height: AppSpacing.md),
      Card(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(children: [
            _fact(l.coDayBills, '${c.bills}'),
            _fact(l.coDayCounted, Money.taka(c.counted)),
            _fact(l.coDayExpected, Money.taka(c.expected)),
            _fact(diff == 0 ? l.coDayMatch : (diff > 0 ? l.coDayOver : l.coDayShort), Money.taka(diff.abs()),
                colour: colour, size: 22),
          ]),
        ),
      ),
    ]);
  }
}
