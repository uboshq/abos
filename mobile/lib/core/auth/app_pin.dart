import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../api_client/api_client.dart';
import '../api_client/network_errors.dart';

/// ⭐ অ্যাপ PIN — সার্ভারে ঢোকার PIN (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৩: "PIN বা আঙুল · ফোনে
/// পাসওয়ার্ড জমা থাকে না · ৫ বার ভুল PIN দিলে আবার পাসওয়ার্ড"; মালিকের আদেশ ৮ ডিসেম্বর ২০২৬)।
///
/// <p>⛔ এটা [AppLock] নয়। AppLock ফোনের নিজের আঙুল/PIN দিয়ে অ্যাপের পর্দা ঢাকে, সার্ভার কিছু জানে না। এই PIN সার্ভারে
/// মেলে (`POST /auth/pin/check`), ফোনে তার কোনো ছাপ থাকে না — কেবল "এই ফোনে PIN চালু" হ্যাঁ/না ([PinStore])। ভুলের গোনা
/// আর তালা সার্ভারের: ৫ বার ভুলে সার্ভার এই ফোনের দুই টোকেনই বাতিল করে (৪২৩), তখন ফোনও সেশন মুছে পাসওয়ার্ডে ফেরে।
///
/// <p>সার্ভারের নিয়ম একই ([[AppPin]] PHP): চার অঙ্ক; একই অঙ্ক চারবার বা ১২৩৪/৪৩২১-এর মতো সারি নয়; বসানো কেবল দুই ধাপ
/// পেরোনো ফোনে, আবার পাসওয়ার্ড দিয়ে; কোম্পানি বন্ধ রাখলে বসে না, খোলে না।
class AppPinRules {
  AppPinRules._();

  static const int digits = 4;
  static const int tries = 5;

  /// সার্ভারের `AppPin::strong()`-এর একই নিয়ম — আগেই বলে দেওয়া, যাতে সহজ PIN সার্ভারে না যায়।
  /// ⓘ চূড়ান্ত বিচার তবু সার্ভারের।
  static bool strong(String pin) {
    if (!RegExp('^\\d{$digits}\$').hasMatch(pin)) return false;
    final d = pin.codeUnits.map((c) => c - 48).toList();
    if (d.every((x) => x == d.first)) return false;
    bool run(int step) {
      for (var i = 1; i < d.length; i++) {
        if (d[i] - d[i - 1] != step) return false;
      }
      return true;
    }

    return !run(1) && !run(-1);
  }

  /// চার অঙ্ক কি না — না হলে সার্ভারে পাঠানো হয় না (একটা চেষ্টাও খরচ হয় না)
  static bool wellFormed(String pin) => RegExp('^\\d{$digits}\$').hasMatch(pin);
}

/// ⭐ কেন বেরোতে হলো — যেমন ৫ বার ভুল অ্যাপ PIN ([PinGate]); লগইনের পর্দা একবার দেখায়, তারপর মোছে।
/// ⓘ [AuthState]-এ নয়: লগইনের পর্দা তবে auth-এর provider দেখত, অথচ পর্দাটা কেবল লগইন চাপলে সেটা ছোঁয়।
class SignOutNotice {
  SignOutNotice._();

  static String? _pending;

  static void set(String? notice) => _pending = (notice == null || notice.isEmpty) ? null : notice;

  /// একবারই — পড়লেই মোছে
  static String? take() {
    final notice = _pending;
    _pending = null;
    return notice;
  }
}

enum PinOutcome { ok, wrong, locked, notSet, off, unverified, weak, wrongPassword, offline, failed }

class PinAnswer {
  const PinAnswer(this.outcome, {this.triesLeft, this.message});

  final PinOutcome outcome;

  /// কেবল [PinOutcome.wrong]-এ — সার্ভার বলে কয়বার বাকি
  final int? triesLeft;

  /// সার্ভারের নিজের বাংলা বাক্য, থাকলে
  final String? message;
}

abstract class PinApi {
  Future<PinAnswer> set(String pin, String password);
  Future<PinAnswer> check(String pin);
  Future<PinAnswer> remove();
}

/// সার্ভারের তিন দরজা — `PUT /auth/pin`, `POST /auth/pin/check`, `DELETE /auth/pin`। ⛔ কোন ফোন, সার্ভার নিজে টোকেন থেকে
/// বোঝে; এখান থেকে deviceId পাঠানো হয় না।
class ServerPinApi implements PinApi {
  const ServerPinApi();

  @override
  Future<PinAnswer> set(String pin, String password) =>
      _ask(() => ApiClient.dio.put<Object?>('/auth/pin', data: {'pin': pin, 'password': password}));

  @override
  Future<PinAnswer> check(String pin) =>
      _ask(() => ApiClient.dio.post<Object?>('/auth/pin/check', data: {'pin': pin}));

  @override
  Future<PinAnswer> remove() => _ask(() => ApiClient.dio.delete<Object?>('/auth/pin'));

  static Future<PinAnswer> _ask(Future<Response<Object?>> Function() call) async {
    try {
      await call();
      return const PinAnswer(PinOutcome.ok);
    } on DioException catch (error) {
      return answerFor(error);
    }
  }

  /// সার্ভারের উত্তর → [PinAnswer]। `reason` ঘরটাই সিদ্ধান্ত; অবস্থার সংখ্যা কেবল তার সাক্ষী।
  @visibleForTesting
  static PinAnswer answerFor(DioException error) {
    if (isNetworkError(error)) return const PinAnswer(PinOutcome.offline);

    final status = error.response?.statusCode;
    final body = error.response?.data;
    final map = body is Map ? body : const <String, Object?>{};
    final reason = map['reason']?.toString();
    final message = map['message']?.toString();
    final left = map['triesLeft'];

    return switch ((status, reason)) {
      (423, _) => PinAnswer(PinOutcome.locked, message: message),
      (422, 'wrong') => PinAnswer(PinOutcome.wrong, triesLeft: left is num ? left.toInt() : null, message: message),
      (422, 'weak') => PinAnswer(PinOutcome.weak, message: message),
      (422, 'password') => PinAnswer(PinOutcome.wrongPassword, message: message),
      (404, 'not_set') => PinAnswer(PinOutcome.notSet, message: message),
      (403, 'unverified') => PinAnswer(PinOutcome.unverified, message: message),
      (403, 'off') => PinAnswer(PinOutcome.off, message: message),
      _ => PinAnswer(PinOutcome.failed, message: serverSentence(error)),
    };
  }
}

/// এই ফোনে PIN চালু কি না, আর লগইনের পরে "PIN বসাবেন?" একবার জিজ্ঞেস হয়েছে কি না। ⛔ PIN নিজে কখনো নয়।
/// ⓘ লগআউটে দুটোই মোছে — পরের জন আগের জনের PIN-পর্দায় পড়েন না ([AuthController])।
class PinStore {
  PinStore({Future<String?> Function(String key)? read, Future<void> Function(String key, String? value)? write})
      : _read = read ?? _secureRead,
        _write = write ?? _secureWrite;

  static PinStore instance = PinStore();

  static const _onKey = 'abos_app_pin_on';
  static const _offeredKey = 'abos_app_pin_offered';

  final Future<String?> Function(String key) _read;
  final Future<void> Function(String key, String? value) _write;

  static const FlutterSecureStorage _storage = FlutterSecureStorage(
    aOptions: AndroidOptions(encryptedSharedPreferences: true),
    iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock),
  );

  static Future<String?> _secureRead(String key) => _storage.read(key: key);

  static Future<void> _secureWrite(String key, String? value) =>
      value == null ? _storage.delete(key: key) : _storage.write(key: key, value: value);

  Future<bool> isOn() async => await _safeRead(_onKey) == '1';

  Future<void> setOn(bool on) => _safeWrite(_onKey, on ? '1' : null);

  Future<bool> wasOffered() async => await _safeRead(_offeredKey) == '1';

  Future<void> markOffered() => _safeWrite(_offeredKey, '1');

  Future<void> clear() async {
    await _safeWrite(_onKey, null);
    await _safeWrite(_offeredKey, null);
  }

  Future<String?> _safeRead(String key) async {
    try {
      return await _read(key);
    } catch (_) {
      // ⓘ চাবির ঘর পড়া গেল না — "PIN নেই" ধরা; তখন ফোনের নিজের তালা ([AppLock]) পাহারা দেয়
      return null;
    }
  }

  Future<void> _safeWrite(String key, String? value) async {
    try {
      await _write(key, value);
    } catch (_) {
      // ⓘ লেখা গেল না — পরের বার আবার জিজ্ঞেস হবে, এর বেশি ক্ষতি নেই
    }
  }
}

/// ⭐ অ্যাপ খোলার মুহূর্তের PIN-পাহারা। সংরক্ষিত সেশনে, এই ফোনে PIN চালু থাকলে, অ্যাপ PIN চায়; মিললে খোলে।
///
/// <ul>
///   <li>ভুল — সার্ভার বলে কয়বার বাকি; সেটাই দেখানো।</li>
///   <li>৫ বার ভুল (৪২৩) — সার্ভার টোকেন বাতিল করেছে; [onLocked] ফোনের সেশন মোছে, পাসওয়ার্ডের পর্দা।</li>
///   <li>সার্ভারে PIN নেই বা কোম্পানি বন্ধ করেছে — এই ফোনের "চালু" মুছে খোলা।</li>
///   <li>সংযোগ নেই — PIN যাচাই হয় না; "ফোনের তালা দিয়ে খুলুন" ([onStepAside]) — তখন ফোনের নিজের তালা ([AppLock])।</li>
/// </ul>
class PinGate extends ChangeNotifier {
  PinGate({
    required bool asking,
    PinApi? api,
    PinStore? store,
    required Future<void> Function(String? message) onLocked,
    required VoidCallback onOpened,
    required VoidCallback onStepAside,
  })  : _asking = asking,
        _api = api ?? const ServerPinApi(),
        _store = store ?? PinStore.instance,
        _onLocked = onLocked,
        _onOpened = onOpened,
        _onStepAside = onStepAside;

  final PinApi _api;
  final PinStore _store;
  final Future<void> Function(String? message) _onLocked;
  final VoidCallback _onOpened;
  final VoidCallback _onStepAside;

  bool _asking;
  bool _busy = false;
  bool _offline = false;
  int? _triesLeft;
  String? _error;

  bool get asking => _asking;
  bool get busy => _busy;
  bool get offline => _offline;
  int? get triesLeft => _triesLeft;
  String? get error => _error;

  /// বেরোলে PIN-পাহারারও কিছু নেই
  void signedOut() {
    _asking = false;
    _reset();
    notifyListeners();
  }

  Future<void> submit(String pin) async {
    if (_busy || !_asking) return;
    if (!AppPinRules.wellFormed(pin)) {
      // ⓘ চার অঙ্ক নয় — সার্ভারে যায় না, চেষ্টাও গোনা হয় না
      _error = '${AppPinRules.digits} অঙ্কের PIN দিন।';
      notifyListeners();
      return;
    }

    _busy = true;
    _error = null;
    notifyListeners();
    try {
      final answer = await _api.check(pin);
      switch (answer.outcome) {
        case PinOutcome.ok:
          _asking = false;
          _reset();
          _onOpened();
        case PinOutcome.wrong:
          _triesLeft = answer.triesLeft;
          _error = answer.message ??
              (answer.triesLeft == null ? 'PIN মেলেনি।' : 'PIN মেলেনি। আর ${answer.triesLeft} বার চেষ্টা করা যাবে।');
        case PinOutcome.locked:
          _asking = false;
          _reset();
          await _onLocked(answer.message ??
              '${AppPinRules.tries} বার ভুল PIN — এই ফোনের সেশন বন্ধ হয়েছে। পাসওয়ার্ড দিয়ে আবার লগইন করুন।');
        case PinOutcome.notSet || PinOutcome.off:
          // ⓘ সার্ভারে এই ফোনের PIN নেই বা কোম্পানি বন্ধ করেছে — ফোনের "চালু" মুছে খোলা; টোকেন যেমন ছিল
          await _store.setOn(false);
          _asking = false;
          _reset();
          _onOpened();
        case PinOutcome.offline:
          _offline = true;
          _error = 'সংযোগ নেই — PIN যাচাই করা গেল না। ইন্টারনেট এলে আবার চেষ্টা করুন, অথবা ফোনের তালা দিয়ে খুলুন।';
        default:
          _error = answer.message ?? 'PIN যাচাই করা গেল না। আবার চেষ্টা করুন।';
      }
    } finally {
      _busy = false;
      notifyListeners();
    }
  }

  /// সংযোগ নেই — PIN-এর বদলে ফোনের নিজের তালা ([AppLock])। ⓘ কেবল সংযোগ না থাকলেই দেখানো হয়।
  void stepAside() {
    if (!_offline) return;
    _asking = false;
    _reset();
    _onStepAside();
    notifyListeners();
  }

  void _reset() {
    _busy = false;
    _offline = false;
    _triesLeft = null;
    _error = null;
  }
}
