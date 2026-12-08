import 'package:abos_mobile/core/auth/auth_user.dart';
import 'package:abos_mobile/core/menu/menu_repository.dart';
import 'package:abos_mobile/core/menu/module_gate.dart';
import 'package:abos_mobile/core/navigation/nav_catalog.dart';
import 'package:abos_mobile/core/sales_intel/si_api.dart';
import 'package:abos_mobile/features/sales_intel/si_entry_screens.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// ⭐ SR-এর এন্ট্রি, ফোনে — নমুনা v4-এর পর্দা ২২ (মালিক, ৫ ডিসেম্বর ২০২৬)।
///
/// <p>দাবি: টাইল আসে কেবল সার্ভারের দরজার চাবিতে (`sales_intel.entry.create`), নিজের মডিউলে বসে, মডিউল বন্ধ থাকলে লুকায়;
/// প্রাইমারি ফোনে নেই; পাঠানো তথ্যে টাকা নেই (সার্ভারের দরে হিসাব) — কেবল পরিমাণ; ডিস্ট্রিবিউটর না বাছলে কিছু যায় না।

AuthUser _user(List<String> permissions) =>
    AuthUser(id: 'u1', name: 'SR', email: 'sr@x', roles: const ['staff'], permissions: permissions);

class _FakeApi implements SiApi {
  @override
  Future<SiSetup> setup() async => SiSetup.fromJson({
        'me': {'code': 'SR-0142', 'name': 'রফিকুল'},
        'kinds': {
          'secondary': {'label': 'IMS', 'modes': ['product', 'value']},
          'delivery': {'label': 'ডেলিভারি', 'modes': ['product']},
          'return': {'label': 'ফেরত', 'modes': ['product']},
          'collection': {'label': 'আদায়', 'modes': ['value']},
        },
        'methods': {'cash': 'নগদ', 'bank': 'ব্যাংক'},
        'reasons': {'expired': 'মেয়াদ শেষ', 'damaged': 'ভাঙা'},
        'distributors': [
          {'id': 7, 'code': 'D-0217', 'name': 'রহমান ট্রেডার্স'},
        ],
        'routes': const [],
        'products': [
          {'id': 11, 'code': 'P-1001', 'name': 'চানাচুর', 'rate': '45.0000', 'carton': '24'},
        ],
      });

  @override
  Future<List<SiEntryRow>> mine({String? status}) async => const [];
}

void main() {
  test('the tile comes only with the server door\'s own key, in its own module', () {
    expect(const MenuRepository().ordered(const [], _user(const [])).where((i) => i.routeName == 'si-entries'), isEmpty);

    final items = const MenuRepository().ordered(const [], _user(const ['sales_intel.entry.create']));
    expect(items.where((i) => i.routeName == 'si-entries'), hasLength(1));
    expect(NavTree.from(items).screen('si-entries')?.module, 'sales_intel');

    expect(ModuleGate.visible(items, {'sales'}).where((i) => i.routeName == 'si-entries'), isEmpty,
        reason: 'the company switched sales_intel off on the phone');
    expect(ModuleGate.visible(items, {'sales_intel'}).where((i) => i.routeName == 'si-entries'), hasLength(1));
  });

  testWidgets('an IMS entry sends quantities, never money, and needs a distributor', (tester) async {
    Map<String, dynamic>? sent;
    await tester.pumpWidget(MaterialApp(
      home: SiNewEntryScreen(api: _FakeApi(), today: DateTime(2026, 12, 5), onSend: (p) async => sent = p),
    ));
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('si-kind-primary')), findsNothing, reason: 'primary is office work');

    await tester.tap(find.byKey(const ValueKey('si-send')));
    await tester.pump();
    expect(sent, isNull, reason: 'sent without a distributor');

    await tester.tap(find.byKey(const ValueKey('si-distributor')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('D-0217 · রহমান ট্রেডার্স').last);
    await tester.pumpAndSettle();

    await tester.enterText(find.widgetWithText(TextField, 'পণ্য যোগ করুন (নাম বা কোড)'), 'চানা');
    await tester.pumpAndSettle();
    await tester.tap(find.text('P-1001 · চানাচুর').last);
    await tester.pumpAndSettle();

    await tester.enterText(find.widgetWithText(TextField, 'বিক্রি (পিস)'), '228');
    await tester.enterText(find.widgetWithText(TextField, 'ফেরত (পিস)'), '12');
    await tester.pumpAndSettle();
    // ⓘ দেখানো মোট: (228 − 12) × 45 = 9,720
    expect(find.text('৳9,720.00'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('si-send')));
    await tester.pumpAndSettle();

    expect(sent, isNotNull);
    expect(sent!['kind'], 'secondary');
    expect(sent!['entry_date'], '2026-12-05');
    expect(sent!['distributor_id'], 7);
    expect(sent!['submit'], true);
    final line = (sent!['lines'] as List).single as Map;
    expect(line['product_id'], 11);
    expect(line['qty'], '228');
    expect(line['qty_returned'], '12');
    expect(line.containsKey('rate'), isFalse, reason: 'the server prices the line, not the phone');
    expect(sent!.containsKey('gross'), isFalse);
  });

  testWidgets('a collection is money with its method', (tester) async {
    Map<String, dynamic>? sent;
    await tester.pumpWidget(MaterialApp(
      home: SiNewEntryScreen(api: _FakeApi(), today: DateTime(2026, 12, 5), onSend: (p) async => sent = p),
    ));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const ValueKey('si-kind-collection')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('si-distributor')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('D-0217 · রহমান ট্রেডার্স').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('si-amount')), '46,500');
    await tester.tap(find.text('ব্যাংক'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('si-send')));
    await tester.pumpAndSettle();

    expect(sent!['kind'], 'collection');
    expect(sent!['mode'], 'value');
    expect(sent!['gross'], '46500');
    expect(sent!['method'], 'bank');
    expect(sent!.containsKey('lines'), isFalse);
  });
}
