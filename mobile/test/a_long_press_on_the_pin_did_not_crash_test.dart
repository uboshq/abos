import 'package:abos_mobile/core/privacy/app_lock.dart';
import 'package:abos_mobile/core/privacy/app_pin.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// ⭐ তালার PIN-এর ঘরে লম্বা চাপ — অ্যাপ ভেঙে পড়ে না (২৫ নভেম্বরের অডিট ৫: "Null check / Overlay.of", লাইভের ভুলের খাতায় ২৯ বার;
/// বাগ-সারাংশ, ২ ডিসেম্বর ২০২৬)।
///
/// <p>⛔ তালা বসে [MaterialApp.builder]-এ — অ্যাপের Navigator আর তার Overlay-এর উপরে। লম্বা চাপে কপি-পেস্টের মেনু Overlay খুঁজত,
/// পেত না, আর ভেঙে পড়ত। ⭐ এখন PIN-এর ঘরে বাছাই বন্ধ ([TextField.enableInteractiveSelection]) — PIN-এ কপি-পেস্ট এমনিতেই নিষেধ।
void main() {
  testWidgets('a long press on the lock screen PIN field opens no menu and throws nothing', (tester) async {
    final store = <String, String>{};
    final lock = AppLock(
      startLocked: false,
      authenticate: () async => true,
      deviceSupported: () async => false,
      clock: () => DateTime(2026, 12, 2, 10),
      pin: AppPin(
          read: (k) async => store[k],
          write: (k, v) async => v == null ? store.remove(k) : store[k] = v,
          elapsed: () => const Duration(hours: 3)),
    );
    await lock.prepare();
    expect(lock.needsNewPin, isTrue, reason: 'প্রস্তুতিটাই ভুল — নতুন PIN-এর পর্দা আসেনি');

    await tester.pumpWidget(MaterialApp(
      home: const SizedBox.shrink(),
      // ⓘ অ্যাপের মতোই — তালা builder-এ, Overlay-এর উপরে
      builder: (context, child) => AppLockGate(lock: lock, child: child ?? const SizedBox.shrink()),
    ));
    await tester.pumpAndSettle();

    final field = find.byKey(const ValueKey('app-pin-new-field'));
    expect(field, findsOneWidget, reason: 'প্রস্তুতিটাই ভুল — PIN-এর ঘর নেই');

    await tester.enterText(field, '2580');
    await tester.longPress(field);
    await tester.pumpAndSettle();

    expect(tester.takeException(), isNull, reason: '⛔ লম্বা চাপে অ্যাপ ভেঙে পড়ল (Overlay নেই)');
    expect(tester.widget<TextField>(field).enableInteractiveSelection, isFalse, reason: '⛔ PIN-এর ঘরে কপি-পেস্ট খোলা');
  });
}
