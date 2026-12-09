import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:abos_mobile/core/auth/app_passkey.dart';
import 'package:abos_mobile/core/auth/app_sso.dart';
import 'package:abos_mobile/core/auth/auth_controller.dart';
import 'package:abos_mobile/core/auth/auth_exceptions.dart';
import 'package:abos_mobile/core/auth/auth_state.dart';
import 'package:abos_mobile/features/auth/login_screen.dart';

/// ⭐ Google / Microsoft on the phone's login page: the owner's sample of 9 Dec 2026 (the "অথবা" line and one
/// row of icons only, as in the approved login sample of 7 Dec, screen 1; owner, 9 Dec: no text at all), and the trip
/// behind it (RFC 8252).
class _FakeAuth extends AuthController {
  _FakeAuth(this.answer);

  /// What the next SSO exchange does: null succeeds, otherwise thrown.
  Object? Function(String? code) answer;
  final ssoCalls = <({String ticket, String verifier, String? code})>[];
  final passwordCalls = <String>[];
  final passwordLogins = <(String, String, String?)>[];
  Object? passwordAnswer;
  final passkeyAsks = <PasskeyAsk?>[];
  Object? passkeyAnswer;

  @override
  Future<void> loginWithPasskey({PasskeyAsk? ask}) async {
    passkeyAsks.add(ask);
    final outcome = passkeyAnswer;
    if (outcome != null) throw outcome;
  }

  @override
  Future<void> login({required String identifier, required String password, String? code}) async {
    passwordCalls.add(identifier);
    passwordLogins.add((identifier, password, code));
    final outcome = passwordAnswer;
    if (outcome != null) throw outcome;
  }

  @override
  Future<void> loginWithSso({required String ticket, required String verifier, String? code}) async {
    ssoCalls.add((ticket: ticket, verifier: verifier, code: code));
    final outcome = answer(code);
    if (outcome != null) throw outcome;
  }
}

void main() {
  late _FakeAuth auth;
  late StreamController<SsoReturn> back;
  late List<Uri> opened;
  late bool browserOpens;

  Widget screen({List<String> ways = const ['google', 'microsoft'], bool passkey = true}) {
    return ProviderScope(
      overrides: [authStateProvider.overrideWith((ref) => auth)],
      child: MediaQuery(
        data: const MediaQueryData(size: Size(360, 800)),
        child: MaterialApp(
          home: LoginScreen(
            now: () => DateTime.utc(2026, 12, 9, 4),
            readRemembered: () async => null,
            saveRemembered: (_) async {},
            ssoWays: () async => ways,
            ssoReturns: back.stream,
            openSso: (start) async {
              opened.add(start);
              return browserOpens;
            },
            deviceId: () async => 'Hd8_x-2kQ9aZ3fV1mN0pLw',
            passkeyHere: () async => passkey,
            askPasskey: (_, __) async => '{}',
          ),
        ),
      ),
    );
  }

  setUp(() {
    auth = _FakeAuth((_) => null);
    back = StreamController<SsoReturn>.broadcast();
    opened = [];
    browserOpens = true;
  });

  tearDown(() => back.close());

  const all = ['passkey', 'authenticator', 'google', 'microsoft'];

  bool dimmed(WidgetTester tester, String way) => find
      .descendant(of: find.byKey(ValueKey('login-way-$way')), matching: find.byType(Opacity))
      .evaluate()
      .isNotEmpty;

  testWidgets('⭐ the four icons never leave the screen: keys empty and no fingerprint here — all four, those two dimmed', (tester) async {
    await tester.pumpWidget(screen(ways: const [], passkey: false));
    await tester.pumpAndSettle();

    expect(find.text('অথবা'), findsOneWidget);
    for (final way in all) {
      expect(find.byKey(ValueKey('login-way-$way')), findsOneWidget, reason: '⛔ the owner, 9 Dec 2026: "the icons never leave the screen"');
    }
    expect([for (final way in all) dimmed(tester, way)], [true, false, true, true],
        reason: 'fingerprint, Google and Microsoft dimmed; the Authenticator page opens for everyone');
    expect(find.bySemanticsLabel('Google দিয়ে লগইন — এটি এখনো চালু হয়নি — এখন কাজ করে না'), findsOneWidget,
        reason: 'a screen reader hears that it is off, not just the name');
  });

  testWidgets('an off icon, pressed: the short message for 4 seconds, nothing opens, nothing is sent', (tester) async {
    await tester.pumpWidget(screen(ways: const [], passkey: false));
    await tester.pumpAndSettle();

    for (final way in ['google', 'microsoft', 'passkey']) {
      await tester.tap(find.byKey(ValueKey('login-way-$way')));
      await tester.pump();
      expect(find.byKey(const ValueKey('login-way-off')), findsOneWidget);
      expect(find.text('এটি এখনো চালু হয়নি — এখন কাজ করে না'), findsOneWidget);
    }
    expect(opened, isEmpty);
    expect(auth.passkeyAsks, isEmpty);
    expect(auth.passwordCalls, isEmpty);

    await tester.pump(const Duration(seconds: 4));
    expect(find.byKey(const ValueKey('login-way-off')), findsNothing);
  });

  testWidgets('keys present: ONE row of four icons only, in the owner\'s order, named for screen readers, no text at all', (tester) async {
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();

    expect(find.text('অথবা'), findsOneWidget);
    final rects = [for (final way in all) tester.getRect(find.byKey(ValueKey('login-way-$way')))];
    expect(rects.map((r) => r.top).toSet(), hasLength(1), reason: '⛔ the sample: one row');
    for (var i = 1; i < rects.length; i++) {
      expect(rects[i].left - rects[i - 1].right, 8, reason: 'gap 8, and the order fingerprint · authenticator · Google · Microsoft');
    }
    expect(rects.first.width, 52, reason: 'the phone sample: 52 × 44');
    expect(rects.first.height, 44);
    expect([for (final way in all) dimmed(tester, way)], [false, false, false, false]);
    for (final text in ['আঙুলের ছাপ দিয়ে লগইন', 'Google দিয়ে লগইন', 'Microsoft দিয়ে লগইন', 'Google Authenticator-এর কোড দিয়ে লগইন']) {
      expect(find.text(text), findsNothing, reason: '⛔ the owner: icons only, no text');
      expect(find.bySemanticsLabel(text), findsOneWidget, reason: 'a screen reader still names it');
    }
    expect(find.descendant(of: find.byKey(const ValueKey('login-ways-row')), matching: find.byType(Tooltip)), findsNothing,
        reason: '⛔ the owner: no label above the icons either');
    expect(tester.takeException(), isNull, reason: 'no overflow at 360');

    final go = tester.getRect(find.byKey(const ValueKey('login-submit')));
    expect(rects.first.top, greaterThan(go.bottom), reason: 'after the login button, as in the sample');
  });

  group('fingerprint (Android passkey)', () {
    testWidgets('set up here: the icon asks the phone, no password, no browser', (tester) async {
      await tester.pumpWidget(screen());
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('login-way-passkey')));
      await tester.pumpAndSettle();

      expect(auth.passkeyAsks, hasLength(1));
      expect(auth.passkeyAsks.single, isNotNull, reason: 'the screen hands its phone seam to the controller');
      expect(auth.passwordCalls, isEmpty);
      expect(opened, isEmpty);
    });

    testWidgets('cancelled at the phone\'s window: nothing to say', (tester) async {
      auth.passkeyAnswer = const PasskeyCancelled();
      await tester.pumpWidget(screen());
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('login-way-passkey')));
      await tester.pumpAndSettle();

      expect(find.textContaining('আঙুলের ছাপ দিয়ে ঢোকা গেল না'), findsNothing);
      expect(find.byKey(const ValueKey('login-submit')), findsOneWidget);
    });

    testWidgets('refused by the server: its sentence, as after a wrong password', (tester) async {
      auth.passkeyAnswer = const AuthFailure(passkeyFailed);
      await tester.pumpWidget(screen());
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('login-way-passkey')));
      await tester.pumpAndSettle();

      expect(find.text(passkeyFailed), findsOneWidget);
    });
  });

  testWidgets('a tap opens the browser at /login/app-sso with this phone and a fresh S256 challenge', (tester) async {
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('login-identifier')), 'rahim@univer.com.bd');

    await tester.tap(find.byKey(const ValueKey('login-way-microsoft')));
    await tester.pumpAndSettle();

    expect(opened, hasLength(1));
    final start = opened.single;
    expect(start.path, endsWith('/login/app-sso'));
    expect(start.queryParameters['provider'], 'microsoft');
    expect(start.queryParameters['device'], 'Hd8_x-2kQ9aZ3fV1mN0pLw');
    expect(start.queryParameters['identifier'], 'rahim@univer.com.bd');
    expect(start.queryParameters['challenge'], matches(RegExp(r'^[A-Za-z0-9_-]{43}$')));
    expect(auth.passwordCalls, isEmpty, reason: '⛔ the password is never part of this trip');
  });

  testWidgets('the ticket that comes back is exchanged with the verifier behind THAT challenge', (tester) async {
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('login-way-google')));
    await tester.pumpAndSettle();

    back.add(const SsoReturn(code: 'ticket-1', provider: 'google'));
    await tester.pumpAndSettle();

    expect(auth.ssoCalls, hasLength(1));
    final call = auth.ssoCalls.single;
    expect(call.ticket, 'ticket-1');
    expect(SsoTrip.challengeOf(call.verifier), opened.single.queryParameters['challenge'],
        reason: '⛔ the server only opens the ticket with the verifier whose sha256 went out');
    expect(call.code, isNull);
  });

  testWidgets('⛔ an address nobody here asked for does nothing', (tester) async {
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();

    back.add(const SsoReturn(code: 'planted', provider: 'google'));
    await tester.pumpAndSettle();
    expect(auth.ssoCalls, isEmpty);

    // and a trip is used once: a second return for the same trip is ignored
    await tester.tap(find.byKey(const ValueKey('login-way-google')));
    await tester.pumpAndSettle();
    back.add(const SsoReturn(code: 'ticket-1', provider: 'google'));
    await tester.pumpAndSettle();
    back.add(const SsoReturn(code: 'ticket-2', provider: 'google'));
    await tester.pumpAndSettle();
    expect(auth.ssoCalls.map((c) => c.ticket), ['ticket-1']);
  });

  testWidgets('a reason comes back: the web card\'s sentence is shown, nothing is exchanged', (tester) async {
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('login-way-google')));
    await tester.pumpAndSettle();

    back.add(const SsoReturn(error: 'not_linked', provider: 'google'));
    await tester.pumpAndSettle();

    expect(find.textContaining('এই Google অ্যাকাউন্ট এই কোম্পানির কোনো ব্যবহারকারীর সাথে যুক্ত নয়'), findsOneWidget);
    expect(auth.ssoCalls, isEmpty);
  });

  testWidgets('two-step code: the code screen opens, and the SAME ticket goes again with the code', (tester) async {
    auth.answer = (code) => code == null ? const MfaRequiredException(codeWasWrong: false) : null;
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('login-way-google')));
    await tester.pumpAndSettle();
    back.add(const SsoReturn(code: 'ticket-1', provider: 'google'));
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('login-code')), findsOneWidget);
    expect(find.byKey(const ValueKey('login-ways-row')), findsNothing, reason: 'the code screen shows no icons');

    await tester.enterText(find.byKey(const ValueKey('login-code')), '123456');
    await tester.tap(find.byKey(const ValueKey('login-submit')));
    await tester.pumpAndSettle();

    expect(auth.ssoCalls.map((c) => (c.ticket, c.code)), [('ticket-1', null), ('ticket-1', '123456')]);
    expect(auth.ssoCalls[0].verifier, auth.ssoCalls[1].verifier);
    expect(auth.passwordCalls, isEmpty, reason: '⛔ the code goes with the ticket, never with a password');
  });

  testWidgets('a refusal from the server shows its own sentence and leaves the code screen', (tester) async {
    auth.answer = (_) => const AuthFailure('এই কোম্পানিতে Google দিয়ে ঢোকা এখন বন্ধ।');
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('login-way-google')));
    await tester.pumpAndSettle();
    back.add(const SsoReturn(code: 'ticket-1', provider: 'google'));
    await tester.pumpAndSettle();

    expect(find.text('এই কোম্পানিতে Google দিয়ে ঢোকা এখন বন্ধ।'), findsOneWidget);
    expect(find.byKey(const ValueKey('login-code')), findsNothing);
  });

  testWidgets('the browser does not open: say so, and a late return is ignored', (tester) async {
    browserOpens = false;
    await tester.pumpWidget(screen());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('login-way-google')));
    await tester.pumpAndSettle();

    expect(find.textContaining('ব্রাউজার খোলা গেল না'), findsOneWidget);
    back.add(const SsoReturn(code: 'ticket-1', provider: 'google'));
    await tester.pumpAndSettle();
    expect(auth.ssoCalls, isEmpty);
  });

  group('Authenticator: name + password + the 6 digits on one page (web screen 11)', () {
    testWidgets('the icon opens the code field under the password; the three go together, once', (tester) async {
      await tester.pumpWidget(screen(ways: const []));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('login-way-authenticator')));
      await tester.pumpAndSettle();

      expect(find.byKey(const ValueKey('login-identifier')), findsOneWidget);
      expect(find.byKey(const ValueKey('login-password')), findsOneWidget, reason: '⛔ never email + code alone');
      expect(find.byKey(const ValueKey('login-auth-code')), findsOneWidget);
      expect(find.byKey(const ValueKey('login-ways-row')), findsNothing);

      await tester.enterText(find.byKey(const ValueKey('login-identifier')), 'rahim');
      await tester.enterText(find.byKey(const ValueKey('login-password')), 'Right-pass-2026');
      await tester.enterText(find.byKey(const ValueKey('login-auth-code')), '123456');
      await tester.tap(find.byKey(const ValueKey('login-submit')));
      await tester.pumpAndSettle();

      expect(auth.passwordLogins, [('rahim', 'Right-pass-2026', '123456')]);
    });

    testWidgets('no code, or not six digits: nothing is sent', (tester) async {
      await tester.pumpWidget(screen(ways: const []));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('login-way-authenticator')));
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const ValueKey('login-identifier')), 'rahim');
      await tester.enterText(find.byKey(const ValueKey('login-password')), 'Right-pass-2026');
      await tester.enterText(find.byKey(const ValueKey('login-auth-code')), '12345');
      await tester.tap(find.byKey(const ValueKey('login-submit')));
      await tester.pumpAndSettle();

      expect(auth.passwordLogins, isEmpty);
      expect(find.text('৬-সংখ্যার কোডটি দিন'), findsOneWidget);
    });

    testWidgets('a wrong code stays on the same page and says so; "← অন্য উপায়" brings the row back', (tester) async {
      auth.passwordAnswer = const MfaRequiredException(codeWasWrong: true);
      await tester.pumpWidget(screen(ways: const []));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('login-way-authenticator')));
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const ValueKey('login-identifier')), 'rahim');
      await tester.enterText(find.byKey(const ValueKey('login-password')), 'Right-pass-2026');
      await tester.enterText(find.byKey(const ValueKey('login-auth-code')), '000000');
      await tester.tap(find.byKey(const ValueKey('login-submit')));
      await tester.pumpAndSettle();

      expect(find.text('কোডটি ভুল ছিল — আবার চেষ্টা করুন।'), findsOneWidget);
      expect(find.byKey(const ValueKey('login-password')), findsOneWidget, reason: 'the same page, not the code screen');

      await tester.tap(find.byKey(const ValueKey('login-other-ways')));
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('login-auth-code')), findsNothing);
      expect(find.byKey(const ValueKey('login-ways-row')), findsOneWidget);
    });
  });
}
