import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../core/locale/app_locale.dart';
import '../../core/navigation/top_bar/abos_screen_bar.dart';
import '../../core/locale/l10n.dart';
import '../../core/sales_intel/si_api.dart';
import '../../core/sync_engine/sync_engine.dart';
import '../../core/theme/app_colors.dart';
import '../../core/theme/app_palette.dart';
import '../../core/theme/app_spacing.dart';
import '../../core/widgets/paged_list.dart';

/// ⭐ SR-এর এন্ট্রি — নমুনা v4-এর পর্দা ২২ (মালিক, ৫ ডিসেম্বর ২০২৬)।
///
/// <p>প্রথম পাতা "আমার এন্ট্রি": পাঠানোর অপেক্ষায় (ফোনে জমা), তারপর সার্ভারের — অবস্থা আর ফেরতের কারণসহ।
/// নতুন এন্ট্রি: ধরন → ডিস্ট্রিবিউটর → পণ্য ধরে পরিমাণ (আদায় হলে কেবল টাকা)। "জমা দিন" চাপলে ফোনের সিঙ্ক-সারিতে যায়
/// (docs/Contract §১১) — নেট থাকলে সাথে সাথে, না থাকলে পরে নিজে; দুবার পৌঁছালেও একবারই বসে।
/// ⛔ প্রাইমারি ফোনে নেই (সার্ভারও ফেরায়)। টাকা এখানে কেবল দেখানো — আসল হিসাব সার্ভারে, সার্ভারের দরে।

const String siModule = 'sales_intel';
const String siEntityType = 'SalesIntelEntry';

String? _statusWord(String s) => switch (s) {
      'draft' => AppLocale.l10n.siStatusDraft,
      'submitted' => AppLocale.l10n.siStatusSubmitted,
      'returned' => AppLocale.l10n.siStatusReturned,
      'rejected' => AppLocale.l10n.siStatusRejected,
      'approved' => AppLocale.l10n.siStatusApproved,
      _ => null,
    };

String? _kindWord(String k) => switch (k) {
      'secondary' => AppLocale.l10n.siKindSecondary,
      'delivery' => AppLocale.l10n.siKindDelivery,
      'return' => AppLocale.l10n.siKindReturn,
      'collection' => AppLocale.l10n.siKindCollection,
      _ => null,
    };

Color _statusColor(BuildContext context, String s) => switch (s) {
      'approved' => context.palette.success,
      'returned' => context.palette.warning,
      'rejected' => context.palette.danger,
      _ => context.palette.onSurfaceMuted,
    };

final NumberFormat _taka = NumberFormat('#,##0.00', 'en');

String _money(String v) => '৳${_taka.format(double.tryParse(v) ?? 0)}'; // l10n-ok: the taka sign is the same in both languages

class SiEntriesScreen extends StatefulWidget {
  const SiEntriesScreen({super.key, this.api = const ServerSiApi()});

  final SiApi api;

  @override
  State<SiEntriesScreen> createState() => _SiEntriesScreenState();
}

class _SiEntriesScreenState extends State<SiEntriesScreen> {
  int _reload = 0;

  List<Map<String, dynamic>> get _waiting {
    try {
      return SyncEngine.instance.pendingPayloadsOf(siEntityType);
    } catch (_) {
      return const [];
    }
  }

  Future<void> _new() async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => SiNewEntryScreen(api: widget.api)),
    );
    if (saved == true && mounted) setState(() => _reload++);
  }

  @override
  Widget build(BuildContext context) {
    final waiting = _waiting;
    return Scaffold(
      appBar: AbosScreenBar(title: context.l10n.siMyEntries),
      floatingActionButton: FloatingActionButton.extended(
        key: const ValueKey('si-new'),
        onPressed: _new,
        icon: const Icon(Icons.add),
        label: Text(context.l10n.siNewEntry),
      ),
      body: PagedList<SiEntryRow>(
        reloadKey: _reload,
        load: (_) async => (await widget.api.mine(), null),
        failed: context.l10n.siListFailed,
        whenAbsent: context.l10n.siNotOnServer,
        emptyIcon: Icons.insights_outlined,
        emptyTitle: context.l10n.siEmptyTitle,
        emptyMessage: context.l10n.siEmptyMessage,
        header: [
          if (waiting.isNotEmpty) ...[
            _WaitingCard(rows: waiting),
            const SizedBox(height: AppSpacing.sm),
          ],
        ],
        item: (context, row) => _EntryCard(row: row),
      ),
    );
  }
}

class _WaitingCard extends StatelessWidget {
  const _WaitingCard({required this.rows});

  final List<Map<String, dynamic>> rows;

  @override
  Widget build(BuildContext context) => Card(
        color: context.palette.primarySoft,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Row(children: [
            const Icon(Icons.cloud_upload_outlined, color: AppColors.primary),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: Text(context.l10n.siWaitingOnPhone(rows.length),
                  style: Theme.of(context).textTheme.bodyMedium),
            ),
          ]),
        ),
      );
}

class _EntryCard extends StatelessWidget {
  const _EntryCard({required this.row});

  final SiEntryRow row;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(_kindWord(row.kind) ?? row.kind, style: text.titleSmall)),
            Text(_money(row.netAmount), style: text.titleSmall?.copyWith(fontFeatures: const [FontFeature.tabularFigures()])),
          ]),
          const SizedBox(height: AppSpacing.xs),
          Text('${row.entryDate} · ${row.distributor ?? '—'}', style: text.bodySmall?.copyWith(color: context.palette.onSurfaceMuted)),
          const SizedBox(height: AppSpacing.xs),
          Text(_statusWord(row.status) ?? row.status,
              style: text.labelMedium?.copyWith(color: _statusColor(context, row.status), fontWeight: FontWeight.w600)),
          if (row.decisionNote != null && (row.status == 'returned' || row.status == 'rejected')) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(context.l10n.siReason(row.decisionNote!), style: text.bodySmall),
          ],
        ]),
      ),
    );
  }
}

/// এক সারি — কোন পণ্য, কত (কার্টন আর পিস আলাদা ঘরে নয়: পিসেই, পাশে কার্টনের হিসাব দেখানো)
class _Line {
  _Line(this.product);

  final SiProduct product;
  final TextEditingController qty = TextEditingController();
  final TextEditingController second = TextEditingController();
  String? reason;

  void dispose() {
    qty.dispose();
    second.dispose();
  }
}

class SiNewEntryScreen extends StatefulWidget {
  const SiNewEntryScreen({super.key, this.api = const ServerSiApi(), this.onSend, this.today});

  final SiApi api;

  /// পরীক্ষার জন্য — না দিলে ফোনের সিঙ্ক-সারি
  final Future<void> Function(Map<String, dynamic> payload)? onSend;

  final DateTime? today;

  @override
  State<SiNewEntryScreen> createState() => _SiNewEntryScreenState();
}

class _SiNewEntryScreenState extends State<SiNewEntryScreen> {
  SiSetup? _setup;
  Object? _error;
  bool _busy = false;

  String _kind = 'secondary';
  SiPick? _distributor;
  SiPick? _route;
  final List<_Line> _lines = [];
  final TextEditingController _amount = TextEditingController();
  final TextEditingController _reference = TextEditingController();
  String _method = 'cash';
  late DateTime _date = widget.today ?? DateTime.now();

  @override
  void initState() {
    super.initState();
    widget.api.setup().then((s) {
      if (mounted) setState(() => _setup = s);
    }, onError: (Object e) {
      if (mounted) setState(() => _error = e);
    });
  }

  @override
  void dispose() {
    for (final l in _lines) {
      l.dispose();
    }
    _amount.dispose();
    _reference.dispose();
    super.dispose();
  }

  bool get _byValue => _kind == 'collection';

  /// দেখানোর মোট — সার্ভারের সূত্রেই: (পরিমাণ − ফেরত) × দর; ডেলিভারিতে পৌঁছানো × দর
  double get _shownTotal {
    if (_byValue) return double.tryParse(_amount.text.replaceAll(',', '')) ?? 0;
    var sum = 0.0;
    for (final l in _lines) {
      final q = double.tryParse(l.qty.text) ?? 0;
      final b = double.tryParse(l.second.text) ?? 0;
      final rate = double.tryParse(l.product.rate) ?? 0;
      sum += switch (_kind) {
        'delivery' => (l.second.text.isEmpty ? q : b) * rate,
        'return' => q * rate,
        _ => (q - b) * rate,
      };
    }
    return sum;
  }

  String? get _problem {
    if (_distributor == null) return context.l10n.siPickDistributor;
    if (_byValue) {
      return (double.tryParse(_amount.text.replaceAll(',', '')) ?? 0) > 0 ? null : context.l10n.siWriteAmount;
    }
    final filled = _lines.where((l) => (double.tryParse(l.qty.text) ?? 0) > 0).toList();
    if (filled.isEmpty) return context.l10n.siWriteOneQty;
    if (_kind == 'return' && filled.any((l) => l.reason == null)) return context.l10n.siPickEveryReason;
    for (final l in filled) {
      final q = double.tryParse(l.qty.text) ?? 0;
      final b = double.tryParse(l.second.text) ?? 0;
      if (_kind == 'secondary' && b > q) return context.l10n.siReturnOverSold(l.product.name);
      if (_kind == 'delivery' && b > q) return context.l10n.siReachedOverSent(l.product.name);
    }
    return null;
  }

  Map<String, dynamic> _payload() => {
        'kind': _kind,
        'mode': _byValue ? 'value' : 'product',
        'entry_date': DateFormat('yyyy-MM-dd').format(_date),
        'distributor_id': _distributor!.id,
        if (_route != null) 'route_id': _route!.id,
        if (_reference.text.trim().isNotEmpty) 'reference': _reference.text.trim(),
        if (_byValue) ...{'gross': _amount.text.replaceAll(',', '').trim(), 'method': _method},
        if (!_byValue)
          'lines': [
            for (final l in _lines)
              if ((double.tryParse(l.qty.text) ?? 0) > 0)
                {
                  'product_id': l.product.id,
                  'qty': l.qty.text.trim(),
                  if (_kind == 'secondary' && l.second.text.trim().isNotEmpty) 'qty_returned': l.second.text.trim(),
                  if (_kind == 'delivery') 'qty_reached': l.second.text.trim().isEmpty ? l.qty.text.trim() : l.second.text.trim(),
                  if (_kind == 'return') 'reason': l.reason,
                },
          ],
        'submit': true,
      };

  Future<void> _send() async {
    final problem = _problem;
    if (problem != null) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(problem)));
      return;
    }
    setState(() => _busy = true);
    try {
      final payload = _payload();
      await (widget.onSend ??
          (Map<String, dynamic> p) async {
            await SyncEngine.instance.enqueue(module: siModule, entityType: siEntityType, operation: 'CREATE', payload: p);
            unawaited(SyncEngine.instance.flush(siModule));
          })(payload);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(context.l10n.siSaved),
      ));
      Navigator.of(context).pop(true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _pickDate() async {
    final today = widget.today ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: today.subtract(const Duration(days: 31)),
      lastDate: today,
    );
    if (picked != null) setState(() => _date = picked);
  }

  void _addProduct(SiProduct p) {
    if (_lines.any((l) => l.product.id == p.id)) return;
    setState(() => _lines.add(_Line(p)));
  }

  @override
  Widget build(BuildContext context) {
    final setup = _setup;
    if (setup == null) {
      return Scaffold(
        appBar: AbosScreenBar(title: context.l10n.siNewEntry),
        body: Center(
          child: _error == null
              ? const CircularProgressIndicator()
              : Padding(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  child: Text(context.l10n.siSetupMissing, textAlign: TextAlign.center),
                ),
        ),
      );
    }

    final routes = setup.routes.where((r) => r.distributorId == _distributor?.id).toList();
    final secondLabel = switch (_kind) { 'secondary' => context.l10n.siSecondReturned, 'delivery' => context.l10n.siSecondReached, _ => null };

    return Scaffold(
      appBar: AbosScreenBar(title: context.l10n.siNewEntry),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.md, AppSpacing.md, 120),
        children: [
          if (setup.fromCache)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: Text(context.l10n.siFromCache),
            ),
          if (setup.meName != null) Text('SR: ${setup.meCode} · ${setup.meName}', style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: AppSpacing.sm),
          Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.xs, children: [
            for (final k in setup.kinds)
              ChoiceChip(
                key: ValueKey('si-kind-${k.key}'),
                label: Text(_kindWord(k.key) ?? k.label),
                selected: _kind == k.key,
                onSelected: (_) => setState(() {
                  _kind = k.key;
                  for (final l in _lines) {
                    l.second.clear();
                    l.reason = null;
                  }
                }),
              ),
          ]),
          const SizedBox(height: AppSpacing.md),
          OutlinedButton.icon(
            onPressed: _pickDate,
            icon: const Icon(Icons.event_outlined),
            label: Text(context.l10n.siDate(DateFormat('dd-MM-yyyy').format(_date))),
          ),
          const SizedBox(height: AppSpacing.sm),
          DropdownButtonFormField<SiPick>(
            key: const ValueKey('si-distributor'),
            initialValue: _distributor,
            isExpanded: true,
            decoration: InputDecoration(labelText: context.l10n.siDistributor),
            items: [for (final d in setup.distributors) DropdownMenuItem(value: d, child: Text(d.label, overflow: TextOverflow.ellipsis))],
            onChanged: (d) => setState(() {
              _distributor = d;
              _route = null;
            }),
          ),
          if (routes.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            DropdownButtonFormField<SiPick?>(
              key: ValueKey('si-route-${_distributor?.id}'),
              initialValue: _route,
              isExpanded: true,
              decoration: InputDecoration(labelText: context.l10n.siRouteOptional),
              items: [
                const DropdownMenuItem<SiPick?>(value: null, child: Text('—')),
                for (final r in routes) DropdownMenuItem<SiPick?>(value: r, child: Text(r.label, overflow: TextOverflow.ellipsis)),
              ],
              onChanged: (r) => setState(() => _route = r),
            ),
          ],
          const SizedBox(height: AppSpacing.md),
          if (_byValue) ...[
            TextField(
              key: const ValueKey('si-amount'),
              controller: _amount,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: context.l10n.siCollectedAmount, prefixText: '৳'),  // l10n-ok: the taka sign
              onChanged: (_) => setState(() {}),
            ),
            const SizedBox(height: AppSpacing.sm),
            Wrap(spacing: AppSpacing.sm, children: [
              for (final m in setup.methods.entries)
                ChoiceChip(label: Text(m.value), selected: _method == m.key, onSelected: (_) => setState(() => _method = m.key)),
            ]),
            const SizedBox(height: AppSpacing.sm),
            TextField(controller: _reference, decoration: InputDecoration(labelText: context.l10n.siReferenceOptional)),
          ] else ...[
            for (final l in _lines)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.sm),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Row(children: [
                      Expanded(child: Text('${l.product.code} · ${l.product.name}', style: Theme.of(context).textTheme.titleSmall)),
                      IconButton(
                        tooltip: context.l10n.siRemoveLine,
                        icon: const Icon(Icons.close),
                        onPressed: () => setState(() {
                          _lines.remove(l);
                          l.dispose();
                        }),
                      ),
                    ]),
                    Text(context.l10n.siRateCarton(_money(l.product.rate), l.product.carton),
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: context.palette.onSurfaceMuted)),
                    const SizedBox(height: AppSpacing.xs),
                    Row(children: [
                      Expanded(
                        child: TextField(
                          controller: l.qty,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: InputDecoration(labelText: switch (_kind) { 'delivery' => context.l10n.siQtySent, 'return' => context.l10n.siQtyReturned, _ => context.l10n.siQtySold }),
                          onChanged: (_) => setState(() {}),
                        ),
                      ),
                      if (secondLabel != null) ...[
                        const SizedBox(width: AppSpacing.sm),
                        Expanded(
                          child: TextField(
                            controller: l.second,
                            keyboardType: const TextInputType.numberWithOptions(decimal: true),
                            decoration: InputDecoration(labelText: context.l10n.siQtyPieces(secondLabel)),
                            onChanged: (_) => setState(() {}),
                          ),
                        ),
                      ],
                    ]),
                    if (_kind == 'return') ...[
                      const SizedBox(height: AppSpacing.xs),
                      Wrap(spacing: AppSpacing.xs, children: [
                        for (final r in setup.reasons.entries)
                          ChoiceChip(label: Text(r.value), selected: l.reason == r.key, onSelected: (_) => setState(() => l.reason = r.key)),
                      ]),
                    ],
                  ]),
                ),
              ),
            const SizedBox(height: AppSpacing.sm),
            Autocomplete<SiProduct>(
              key: ValueKey('si-product-${_lines.length}'),
              optionsBuilder: (v) {
                final q = v.text.trim().toLowerCase();
                if (q.isEmpty) return const Iterable<SiProduct>.empty();
                return setup.products.where((p) => '${p.code} ${p.name}'.toLowerCase().contains(q)).take(20);
              },
              displayStringForOption: (p) => '${p.code} · ${p.name}',
              onSelected: _addProduct,
              fieldViewBuilder: (context, controller, focus, submit) => TextField(
                controller: controller,
                focusNode: focus,
                decoration: InputDecoration(prefixIcon: const Icon(Icons.add), labelText: context.l10n.siAddProduct),
              ),
            ),
          ],
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Row(children: [
            Expanded(
              child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(context.l10n.siShownTotal, style: Theme.of(context).textTheme.bodySmall),
                Text(_money(_shownTotal.toStringAsFixed(2)),
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(fontFeatures: const [FontFeature.tabularFigures()])),
              ]),
            ),
            FilledButton.icon(
              key: const ValueKey('si-send'),
              onPressed: _busy ? null : _send,
              icon: const Icon(Icons.send),
              label: Text(context.l10n.siSend),
            ),
          ]),
        ),
      ),
    );
  }
}
