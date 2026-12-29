import 'package:abos_mobile/core/orders/purchase_counter_api.dart';
import 'package:abos_mobile/core/orders/shop_counter_api.dart';
import 'package:abos_mobile/core/sync_engine/reference_cache.dart';
import 'package:abos_mobile/core/theme/app_theme.dart';
import 'package:abos_mobile/features/shop_counter/purchase_counter_screen.dart';
import 'package:abos_mobile/features/shop_counter/shop_counter_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_secure_storage.dart';
import 'support/hive_test_harness.dart';

/// ⛔ দোকান আর কেনার কাউন্টারে পরিমাণ লিখে দেওয়া যায় (পূর্ণ নিরীক্ষা §৯ ⚠️১০) — আগে কেবল +১/−১, তাই আড়াই কেজি বিক্রি হত না।
/// ⛔ কিন্তু যে একক ভগ্নাংশ নেয় না, সেখানে 1.5 ফেরে, কারণসহ।
void main() {
  late HiveTestHarness harness;

  setUpAll(() async {
    FakeSecureStorage.install();
    harness = await HiveTestHarness.setUp();
    await ReferenceCache.instance.init();
    for (final p in [
      {'id': 'rice', 'nameBn': 'মিনিকেট চাল', 'salePrice': '60', 'unitNameBn': 'কেজি', 'unitAllowsFraction': true},
      {'id': 'soap', 'nameBn': 'সাবান', 'salePrice': '40', 'unitNameBn': 'পিস', 'unitAllowsFraction': false},
    ]) {
      await ReferenceCache.instance
          .put(entityType: 'Product', entityId: p['id']! as String, payload: p, updatedAt: DateTime(2026, 12, 29));
    }
  });

  tearDownAll(() => harness.tearDown());

  Future<void> pump(WidgetTester tester, Widget screen) async {
    tester.view.physicalSize = const Size(420, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(theme: AppTheme.light(), home: screen));
    await tester.pumpAndSettle();
  }

  Future<void> find1(WidgetTester tester, String name) async {
    await tester.enterText(find.byType(TextField).first, name);
    await tester.pumpAndSettle();
    await tester.tap(find.text(name).last);
    await tester.pumpAndSettle();
  }

  testWidgets('selling: 2.5 kg of rice is taken, and the line money follows', (tester) async {
    await pump(tester, const ShopCounterScreen(api: _Sale()));
    await tester.tap(find.text('মিনিকেট চাল').first);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('shop-counter-qty-rice')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('shop-counter-qty')), '২.৫');
    await tester.tap(find.byType(FilledButton).last);
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('shop-counter-qty')), findsNothing, reason: '⛔ ঘরটা বন্ধ হয়নি — পরিমাণ নেয়নি');
    expect(find.text('2.5'), findsOneWidget);
    expect(find.textContaining('150.00'), findsWidgets, reason: '2.5 × 60 = 150');
  });

  testWidgets('selling: one and a half soaps is refused, and the cart keeps what it had', (tester) async {
    await pump(tester, const ShopCounterScreen(api: _Sale()));
    await tester.tap(find.text('সাবান').first);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('shop-counter-qty-soap')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('shop-counter-qty')), '1.5');
    await tester.tap(find.byType(FilledButton).last);
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('shop-counter-qty')), findsOneWidget, reason: '⛔ দেড়টা সাবান চলে গেল');
    expect(find.textContaining('ভগ্নাংশ'), findsOneWidget);
  });

  testWidgets('buying: 12.5 kg is taken from the line sheet', (tester) async {
    await pump(tester, const PurchaseCounterScreen(api: _Buy()));
    await find1(tester, 'মিনিকেট চাল');
    await tester.tap(find.widgetWithText(ListTile, 'মিনিকেট চাল').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('purchase-counter-qty')), '12.5');
    await tester.tap(find.byType(FilledButton).last);
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('purchase-counter-qty')), findsNothing);
    expect(find.textContaining('12.5'), findsWidgets);
  });
}

class _Sale extends ShopCounterApi {
  const _Sale();

  @override
  Future<ShopCounterSetup> setup() async =>
      const ShopCounterSetup(shiftOpen: true, methods: [], serialProducts: {}, topProducts: ['rice', 'soap']);
}

class _Buy extends PurchaseCounterApi {
  const _Buy();

  @override
  Future<PurchaseCounterSetup> setup() async =>
      const PurchaseCounterSetup(suppliers: [(id: 's1', name: 'করিম ট্রেডার্স')], accounts: [], serialKinds: {});
}
