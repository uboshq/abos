import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:abos_mobile/core/auth/app_pin.dart';
import 'package:abos_mobile/core/auth/auth_controller.dart';
import 'package:abos_mobile/core/auth/auth_state.dart';
import 'package:abos_mobile/features/auth/app_pin_screens.dart';
import 'package:abos_mobile/features/auth/login_screen.dart';

/// ⭐ অ্যাপ PIN — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৩; মালিকের আদেশ ৮ ডিসেম্বর ২০২৬।
/// সার্ভারের দিক `tests/Feature/Api/AnAppPinOpensThePhoneTest.php`-এ; এখানে ফোনের দিক: সার্ভারের উত্তর পড়া, ভুলের গোনা
/// দেখানো, ৫ বারে সেশন মোছা, PIN ভুলে গেলে পাসওয়ার্ড, সংযোগ না থাকলে ফোনের তালা, বসানোর পর্দা।

class _FakeApi implements PinApi {
  final checks = <String>[];
  final sets = <(String, String)>[];
  int removes = 0;
  PinAnswer Function(String pin) onCheck = (_) => const PinAnswer(PinOutcome.ok);
  PinAnswer Function(String pin, String password) onSet = (_, __) => const PinAnswer(PinOutcome.ok);

  @override
  Future<PinAnswer> check(String pin) async {
    checks.add(pin);
    return onCheck(pin);
  }

  @override
  Future<PinAnswer> set(String pin, String password) async {
    sets.add((pin, password));
    return onSet(pin, password);
  }

  @override
  Future<PinAnswer> remove() async {
    removes++;
    return const PinAnswer(PinOutcome.ok);
  }
}

PinStore _memoryStore(Map<String, String> box) => PinStore(
      read: (k) async => box[k],
      write: (k, v) async => v == null ? box.remove(k) : box[k] = v,
    );

DioException _answer(int status, Map<String, Object?> body) {
  final request = RequestOptions(path: '/auth/pin/check');
  return DioException(
    requestOptions: request,
    type: DioExceptionType.badResponse,
    response: Response<Object?>(requestOptions: request, statusCode: status, data: body),
  );
}

class _Gate {
  _Gate({bool asking = true}) {
    gate = PinGate(
      asking: asking,
      api: api,
      store: store,
      onLocked: (m) async => locked.add(m),
      onOpened: () => opened++,
      onStepAside: () => stepped++,
    );
  }

  final api = _FakeApi();
  final box = <String, String>{'abos_app_pin_on': '1'};
  late final store = _memoryStore(box);
  late final PinGate gate;
  final locked = <String?>[];
  int opened = 0;
  int stepped = 0;
}

void main() {
  test('the strength rule is the server\'s own (AppPin::strong)', () {
    const table = {'2580': true, '1397': true, '1111': false, '0123': false, '3210': false, '12a4': false, '12345': false, '25': false};
    table.forEach((pin, ok) => expect(AppPinRules.strong(pin), ok, reason: pin));
  });

  test('the server\'s answers are read by their reason', () {
    expect(ServerPinApi.answerFor(_answer(423, {'reason': 'locked', 'message': 'বন্ধ'})).outcome, PinOutcome.locked);
    final wrong = ServerPinApi.answerFor(_answer(422, {'reason': 'wrong', 'triesLeft': 3}));
    expect((wrong.outcome, wrong.triesLeft), (PinOutcome.wrong, 3));
    expect(ServerPinApi.answerFor(_answer(422, {'reason': 'weak'})).outcome, PinOutcome.weak);
    expect(ServerPinApi.answerFor(_answer(422, {'reason': 'password'})).outcome, PinOutcome.wrongPassword);
    expect(ServerPinApi.answerFor(_answer(404, {'reason': 'not_set'})).outcome, PinOutcome.notSet);
    expect(ServerPinApi.answerFor(_answer(403, {'reason': 'unverified'})).outcome, PinOutcome.unverified);
    expect(ServerPinApi.answerFor(_answer(403, {'reason': 'off'})).outcome, PinOutcome.off);
    expect(ServerPinApi.answerFor(_answer(500, {})).outcome, PinOutcome.failed);
    final offline = DioException(requestOptions: RequestOptions(path: '/'), type: DioExceptionType.connectionError);
    expect(ServerPinApi.answerFor(offline).outcome, PinOutcome.offline);
  });

  group('PinGate', () {
    test('a wrong PIN shows what the server says is left; the right one opens', () async {
      final g = _Gate();
      g.api.onCheck = (pin) => pin == '2580'
          ? const PinAnswer(PinOutcome.ok)
          : const PinAnswer(PinOutcome.wrong, triesLeft: 4);

      await g.gate.submit('1397');
      expect(g.gate.asking, isTrue);
      expect(g.gate.triesLeft, 4);
      expect(g.gate.error, contains('4'));
      expect(g.opened, 0);

      await g.gate.submit('2580');
      expect(g.gate.asking, isFalse);
      expect(g.opened, 1, reason: '⛔ PIN মিলল, তবু অ্যাপ খুলল না');
      expect(g.gate.error, isNull);
    });

    test('a PIN that is not four digits never reaches the server and costs no try', () async {
      final g = _Gate();
      await g.gate.submit('12');
      expect(g.api.checks, isEmpty);
      expect(g.gate.error, isNotNull);
      expect(g.gate.asking, isTrue);
    });

    test('the fifth wrong PIN (423) ends the session here and says why', () async {
      final g = _Gate();
      g.api.onCheck = (_) => const PinAnswer(PinOutcome.locked, message: '৫ বার ভুল PIN');
      await g.gate.submit('1397');
      expect(g.locked, ['৫ বার ভুল PIN'], reason: '⛔ ৫ বার ভুলে ফোনের সেশন মোছা হলো না');
      expect(g.gate.asking, isFalse);
      expect(g.opened, 0, reason: '⛔ তালার পরে অ্যাপ খুলে গেল');
    });

    test('no PIN on the server, or the company turned it off: the flag goes and the app opens', () async {
      for (final outcome in [PinOutcome.notSet, PinOutcome.off]) {
        final g = _Gate();
        g.api.onCheck = (_) => PinAnswer(outcome);
        await g.gate.submit('2580');
        expect(g.opened, 1, reason: '$outcome');
        expect(await g.store.isOn(), isFalse, reason: '$outcome');
      }
    });

    test('offline: the PIN is not checked, the phone\'s own lock may stand in — only then', () async {
      final g = _Gate();
      g.gate.stepAside();
      expect(g.stepped, 0, reason: '⛔ সংযোগ থাকতেও PIN এড়ানো গেল');

      g.api.onCheck = (_) => const PinAnswer(PinOutcome.offline);
      await g.gate.submit('2580');
      expect(g.gate.offline, isTrue);
      expect(g.opened, 0);
      g.gate.stepAside();
      expect(g.stepped, 1);
      expect(g.gate.asking, isFalse);
    });

    test('signing out drops the gate', () {
      final g = _Gate();
      g.gate.signedOut();
      expect(g.gate.asking, isFalse);
    });
  });

  group('PinGateView', () {
    Widget view(_Gate g, {ValueNotifier<bool>? offer, List<String>? calls}) => MaterialApp(
          home: MediaQuery(
            data: const MediaQueryData(size: Size(390, 844)),
            child: PinGateView(
              gate: g.gate,
              offer: offer ?? ValueNotifier(false),
              onForgot: () => calls?.add('forgot'),
              onSetNow: () => calls?.add('now'),
              onLater: () => calls?.add('later'),
              child: const Scaffold(body: Text('the app under')),
            ),
          ),
        );

    testWidgets('four digits check themselves; a wrong one says how many tries are left', (tester) async {
      final g = _Gate();
      g.api.onCheck = (_) => const PinAnswer(PinOutcome.wrong, triesLeft: 2, message: 'PIN মেলেনি। আর ২ বার।');
      await tester.pumpWidget(view(g));
      await tester.pump();

      expect(find.byKey(const ValueKey('pin-gold-rim')), findsOneWidget, reason: '⛔ লগইনের বাক্সের সোনালি পাড় নেই');
      await tester.enterText(find.byKey(const ValueKey('pin-entry')), '1397');
      await tester.pump();

      expect(g.api.checks, ['1397']);
      expect(find.text('PIN মেলেনি। আর ২ বার।'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('PIN forgotten: one question, then the password screen', (tester) async {
      final g = _Gate();
      final calls = <String>[];
      await tester.pumpWidget(view(g, calls: calls));
      await tester.pump();

      await tester.tap(find.byKey(const ValueKey('pin-forgot')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('pin-forgot-yes')));
      await tester.pumpAndSettle();
      expect(calls, ['forgot']);
    });

    testWidgets('the phone\'s-lock button shows only when offline', (tester) async {
      final g = _Gate();
      await tester.pumpWidget(view(g));
      await tester.pump();
      expect(find.byKey(const ValueKey('pin-step-aside')), findsNothing);

      g.api.onCheck = (_) => const PinAnswer(PinOutcome.offline);
      await tester.enterText(find.byKey(const ValueKey('pin-entry')), '2580');
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('pin-step-aside')), findsOneWidget);
    });

    testWidgets('after a password login, once: set a PIN now or later', (tester) async {
      final g = _Gate(asking: false);
      final offer = ValueNotifier(true);
      final calls = <String>[];
      await tester.pumpWidget(view(g, offer: offer, calls: calls));
      await tester.pump();

      expect(find.text('এই ফোনে PIN বসাবেন?'), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('pin-offer-later')));
      await tester.tap(find.byKey(const ValueKey('pin-offer-yes')));
      expect(calls, ['later', 'now']);

      offer.value = false;
      await tester.pump();
      expect(find.text('এই ফোনে PIN বসাবেন?'), findsNothing);
      expect(find.text('the app under'), findsOneWidget);
    });
  });

  group('AppPinSettingsScreen', () {
    Future<(_FakeApi, Map<String, String>)> open(WidgetTester tester, {bool on = false}) async {
      final api = _FakeApi();
      final box = <String, String>{if (on) 'abos_app_pin_on': '1'};
      await tester.pumpWidget(MaterialApp(home: AppPinSettingsScreen(api: api, store: _memoryStore(box))));
      await tester.pumpAndSettle();
      return (api, box);
    }

    Future<void> fill(WidgetTester tester, String pin, String again, String password) async {
      await tester.enterText(find.byKey(const ValueKey('pin-new')), pin);
      await tester.enterText(find.byKey(const ValueKey('pin-again')), again);
      await tester.enterText(find.byKey(const ValueKey('pin-password')), password);
      await tester.tap(find.byKey(const ValueKey('pin-save')));
      await tester.pumpAndSettle();
    }

    testWidgets('a weak or mismatched PIN is refused before the server', (tester) async {
      final (api, _) = await open(tester);
      await fill(tester, '1234', '1234', 'pass');
      expect(find.byKey(const ValueKey('pin-settings-error')), findsOneWidget);
      await fill(tester, '2580', '2581', 'pass');
      expect(api.sets, isEmpty, reason: '⛔ সহজ বা না-মেলা PIN সার্ভারে গেল');
    });

    testWidgets('with the password again it sets, the phone remembers "on", and it can be removed', (tester) async {
      final (api, box) = await open(tester);
      await fill(tester, '2580', '2580', 'Right-pass');
      expect(api.sets, [('2580', 'Right-pass')]);
      expect(box['abos_app_pin_on'], '1');
      expect(find.byKey(const ValueKey('pin-settings-done')), findsOneWidget);
      expect(box.values.any((v) => v.contains('2580')), isFalse, reason: '⛔ PIN ফোনে জমা হলো');

      await tester.tap(find.byKey(const ValueKey('pin-remove')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('pin-remove-yes')));
      await tester.pumpAndSettle();
      expect(api.removes, 1);
      expect(box.containsKey('abos_app_pin_on'), isFalse);
    });

    testWidgets('a phone that did not pass two-step is told how to get there', (tester) async {
      final (api, box) = await open(tester);
      api.onSet = (_, __) => const PinAnswer(PinOutcome.unverified);
      await fill(tester, '2580', '2580', 'Right-pass');
      expect(find.textContaining('দুই ধাপ'), findsWidgets);
      expect(box.containsKey('abos_app_pin_on'), isFalse);
    });
  });

  testWidgets('the login screen says why the session ended (five wrong PINs), once', (tester) async {
    final auth = AuthController();
    SignOutNotice.set('৫ বার ভুল PIN — পাসওয়ার্ড দিয়ে আবার লগইন করুন।');
    await tester.pumpWidget(ProviderScope(
      overrides: [authStateProvider.overrideWith((ref) => auth)],
      child: MaterialApp(home: LoginScreen(readRemembered: () async => null, saveRemembered: (_) async {}, ssoWays: () async => const [], ssoReturns: const Stream.empty(), passkeyHere: () async => false)),
    ));
    await tester.pumpAndSettle();
    expect(find.byKey(const ValueKey('login-notice')), findsOneWidget);
    expect(find.text('৫ বার ভুল PIN — পাসওয়ার্ড দিয়ে আবার লগইন করুন।'), findsOneWidget);
    expect(SignOutNotice.take(), isNull, reason: '⛔ কারণটা পরের লগইন-পর্দাতেও থেকে গেল');
  });
}
