import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:abos_mobile/core/auth/app_passkey.dart';
import 'package:abos_mobile/core/auth/auth_exceptions.dart';
import 'package:abos_mobile/features/auth/passkey_tile.dart';

/// ⭐ The "আঙুলের ছাপ" row on the আমি page (owner OK 9 Dec 2026, sample "ফোনে আঙুলের ছাপ চালু করা"): the password
/// again, then Android's own window, then "চালু ✓"; and turning it off again.
void main() {
  late bool here;
  late List<String> passwords;
  late Object? addAnswer;
  late int forgotten;

  Widget page({bool android = true}) => ProviderScope(
        child: MaterialApp(
          home: Scaffold(
            body: PasskeyTile(
              passkeyHere: () async => here,
              forget: () async => forgotten++,
              add: (password) async {
                passwords.add(password);
                final outcome = addAnswer;
                if (outcome != null) throw outcome;
              },
              isAndroid: android,
            ),
          ),
        ),
      );

  setUp(() {
    here = false;
    passwords = [];
    addAnswer = null;
    forgotten = 0;
  });

  testWidgets('not set up: the row says how to turn it on, no "চালু ✓"', (tester) async {
    await tester.pumpWidget(page());
    await tester.pumpAndSettle();

    expect(find.text('আঙুলের ছাপ'), findsOneWidget);
    expect(find.text('এই ফোনে আঙুল দিয়ে লগইন চালু করুন'), findsOneWidget);
    expect(find.byKey(const ValueKey('me-passkey-on')), findsNothing);
  });

  testWidgets('the password again, then the phone; done: "চালু ✓" and the sample\'s message', (tester) async {
    await tester.pumpWidget(page());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('me-passkey')));
    await tester.pumpAndSettle();

    expect(find.text('এই ফোনে আঙুলের ছাপ চালু করুন'), findsOneWidget);
    expect(find.text('নিশ্চিত করতে আপনার পাসওয়ার্ড আবার দিন। তারপর ফোন আঙুল চাইবে।'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('passkey-add')));
    await tester.pumpAndSettle();
    expect(passwords, isEmpty, reason: 'no password, nothing is sent');
    expect(find.text('পাসওয়ার্ড দিন'), findsOneWidget);

    await tester.enterText(find.byKey(const ValueKey('passkey-password')), 'Right-pass-2026');
    await tester.tap(find.byKey(const ValueKey('passkey-add')));
    await tester.pumpAndSettle();

    expect(passwords, ['Right-pass-2026']);
    expect(find.byKey(const ValueKey('passkey-password')), findsNothing, reason: 'the sheet closes');
    expect(find.byKey(const ValueKey('me-passkey-on')), findsOneWidget);
    expect(find.text('চালু ✓'), findsOneWidget);
    expect(find.text('এই ফোনে চালু · চাপলে বন্ধ করুন'), findsOneWidget);
    expect(find.text('আঙুলের ছাপ চালু হলো — পরের বার লগইনের পাতায় আঙুলের আইকন চাপুন'), findsOneWidget);
  });

  testWidgets('a wrong password: the server\'s sentence on the same sheet, still off', (tester) async {
    addAnswer = const AuthFailure('পাসওয়ার্ড মেলেনি।');
    await tester.pumpWidget(page());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('me-passkey')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('passkey-password')), 'wrong');
    await tester.tap(find.byKey(const ValueKey('passkey-add')));
    await tester.pumpAndSettle();

    expect(find.text('পাসওয়ার্ড মেলেনি।'), findsOneWidget);
    expect(find.byKey(const ValueKey('passkey-password')), findsOneWidget);
    expect(find.byKey(const ValueKey('me-passkey-on')), findsNothing);
  });

  testWidgets('cancelled at the phone\'s window: silent, the sheet stays, still off', (tester) async {
    addAnswer = const PasskeyCancelled();
    await tester.pumpWidget(page());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('me-passkey')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('passkey-password')), 'Right-pass-2026');
    await tester.tap(find.byKey(const ValueKey('passkey-add')));
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('passkey-password')), findsOneWidget);
    expect(find.byKey(const ValueKey('me-passkey-on')), findsNothing);
  });

  testWidgets('on: pressing asks first; yes forgets it on this phone only', (tester) async {
    here = true;
    await tester.pumpWidget(page());
    await tester.pumpAndSettle();
    expect(find.text('চালু ✓'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('me-passkey')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('না'));
    await tester.pumpAndSettle();
    expect(forgotten, 0);
    expect(find.text('চালু ✓'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('me-passkey')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('passkey-off-yes')));
    await tester.pumpAndSettle();
    expect(forgotten, 1);
    expect(find.byKey(const ValueKey('me-passkey-on')), findsNothing);
    expect(passwords, isEmpty);
  });

  testWidgets('not Android (iOS, no Swift yet): the row stays, pressing says it is not set up', (tester) async {
    await tester.pumpWidget(page(android: false));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('me-passkey')));
    await tester.pumpAndSettle();

    expect(find.text('এটি এখনো চালু হয়নি — এখন কাজ করে না'), findsOneWidget);
    expect(find.byKey(const ValueKey('passkey-password')), findsNothing);
  });

  testWidgets('the phone\'s keystore cannot be read: shown as off, no crash', (tester) async {
    await tester.pumpWidget(ProviderScope(
      child: MaterialApp(home: Scaffold(body: PasskeyTile(passkeyHere: () async => throw Exception('keystore')))),
    ));
    await tester.pumpAndSettle();
    expect(find.text('এই ফোনে আঙুল দিয়ে লগইন চালু করুন'), findsOneWidget);
  });
}
