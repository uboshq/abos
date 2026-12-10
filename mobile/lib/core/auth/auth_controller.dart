import 'dart:async';
import 'dart:convert';
import 'dart:io' show Platform;

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../push/push_service.dart';
import '../privacy/phone_privacy.dart';
import '../api_client/api_client.dart';
import '../config/app_config.dart';
import '../api_client/network_errors.dart';
import '../sync_engine/reference_cache.dart';
import '../sync_engine/reference_sync.dart';
import '../sync_engine/sync_engine.dart';
import '../launcher_widgets/launcher_widget_refresh.dart';
import 'app_passkey.dart';
import 'app_pin.dart';
import 'auth_exceptions.dart';
import 'auth_state.dart';
import 'auth_user.dart';
import 'session_repository.dart';
import 'token_storage.dart';
import '../web_inside/web_inside.dart';

/// Owns the sign-in lifecycle: restoring a saved session at startup,
/// `/auth/login`, and `/auth/logout`. Screens read [AuthState] through
/// [authStateProvider] and never call `TokenStorage`/`ApiClient` directly for
/// auth — one place decides what "signed in" means, matching how
/// [ApiClient] is the one place a bearer header gets attached.
class AuthController extends StateNotifier<AuthState> {
  AuthController() : super(const AuthState.unknown()) {
    ApiClient.onSessionExpired = _handleSessionExpired;
  }

  /// Called once from main.dart, after the core singletons this depends on
  /// (`TokenStorage`, `SessionRepository`) are ready but before the app shows
  /// anything other than a splash — see main.dart's own ordering comment.
  ///
  /// <p>There is no `/me` endpoint yet (contract §৪), so this cannot ask the
  /// server "who is this" — it can only trust the profile [SessionRepository]
  /// saved at the last successful login. A refresh token with no saved
  /// profile (a state this file itself never produces, but an upgrade from a
  /// build that predates [SessionRepository] could) is treated as signed out
  /// rather than signed in with an empty name, so a screen never has to
  /// handle a user with a blank identity.
  Future<void> restoreSession() async {
    final refreshToken = await TokenStorage.instance.refreshToken();
    final savedUser = await SessionRepository.instance.readUser();
    if (refreshToken != null && refreshToken.isNotEmpty && savedUser != null) {
      SyncEngine.instance.actAs(savedUser.id);
      state = AuthState.signedIn(savedUser);
    } else {
      // ⛔ সেশন "সাইন আউট" ছাড়াই শেষ হলে (পটভূমির রিফ্রেশ ব্যর্থ, ৩০ দিনের মেয়াদ, বন্ধ করা মানুষ) কেবল টোকেন মুছত — আগের জনের
      // গ্রাহক, পাওনা, দাম, প্রোফাইল আর ওয়েবের কুকি থেকে যেত, আর পরের জন সেগুলো দেখতেন। সাইন আউটের একই সাফাই এখানেও
      // (ফোন লাইন-ধরে নিরীক্ষা, ১৫ অক্টোবর ২০২৬)।
      await _clearLocalSession();
    }
  }

  Future<void> login({
    required String identifier,
    required String password,
    String? code,
  }) async {
    final deviceId = await TokenStorage.instance.deviceId();
    try {
      final response = await ApiClient.dio.post<Map<String, dynamic>>(
        '/auth/login',
        data: {
          'identifier': identifier,
          'password': password,
          if (code != null && code.isNotEmpty) 'code': code,
          'deviceId': deviceId,
          'platform': Platform.isIOS ? 'ios' : 'android',
          // Optional per docs/Contract §১, and only for support — but support
          // is exactly the moment somebody needs it.
          'appVersion': AppConfig.appVersion,
        },
        // No token exists to attach yet, and a 401 here (there is none —
        // login answers 422/409 — but a stale Authorization header from a
        // previous session must never ride along on this call) is not a
        // session to refresh.
        options: Options(extra: ApiClient.skipAuthRefresh),
      );

      await _signedIn(response.data);
    } on DioException catch (error) {
      throw _refusal(error, fallback: 'ঢোকা গেল না। কিছুক্ষণ পর আবার চেষ্টা করুন।');
    }
  }

  /// ⭐ Google / Microsoft-এর শেষ ধাপ (docs/Contract §১ `POST /auth/sso`; [[app_sso.dart]]) — ব্রাউজার থেকে ফেরা
  /// এককালীন [ticket], এই ফোনের নিজের PKCE [verifier], আর এই ফোনের deviceId। দুই ধাপের কোড চালু থাকলে ৪০৯ আসে,
  /// টিকিট তখনো অক্ষত থাকে, আর একই টিকিট [code] সহ আবার পাঠানো হয়। ২০০ পেলে পাসওয়ার্ডের লগইনের মতোই।
  Future<void> loginWithSso({
    required String ticket,
    required String verifier,
    String? code,
  }) async {
    final deviceId = await TokenStorage.instance.deviceId();
    try {
      final response = await ApiClient.dio.post<Map<String, dynamic>>(
        '/auth/sso',
        data: {
          'ticket': ticket,
          'verifier': verifier,
          if (code != null && code.isNotEmpty) 'code': code,
          'deviceId': deviceId,
          'platform': Platform.isIOS ? 'ios' : 'android',
          'appVersion': AppConfig.appVersion,
        },
        options: Options(extra: ApiClient.skipAuthRefresh),
      );
      await _signedIn(response.data);
    } on DioException catch (error) {
      throw _refusal(error, fallback: 'ঢোকা গেল না। আবার চেষ্টা করুন, অথবা পাসওয়ার্ড দিয়ে লগইন করুন।');
    }
  }

  /// ⭐ আঙুলের ছাপ দিয়ে লগইন (docs/Contract §১) — সার্ভারের একবারের প্রশ্ন (১২০ সেকেন্ড), ফোনের আঙুল, তারপর উত্তর।
  /// ⓘ আলাদা ৬ অঙ্ক নয়: চাবি নিজেই দুই ধাপ (এই ফোন + আঙুল), ওয়েবের passkey-র নিয়ম।
  Future<void> loginWithPasskey({PasskeyAsk? ask}) async {
    final deviceId = await TokenStorage.instance.deviceId();
    try {
      final question = await ApiClient.dio.post<Map<String, dynamic>>(
        '/auth/passkey/options',
        options: Options(extra: ApiClient.skipAuthRefresh),
      );
      final (challengeId, options) = _question(question.data);
      final answer = await (ask ?? askThisPhone)('get', jsonEncode(options));
      final response = await ApiClient.dio.post<Map<String, dynamic>>(
        '/auth/passkey',
        data: {
          'challengeId': challengeId,
          'credential': _credential(answer),
          'deviceId': deviceId,
          'platform': Platform.isIOS ? 'ios' : 'android',
          'appVersion': AppConfig.appVersion,
        },
        options: Options(extra: ApiClient.skipAuthRefresh),
      );
      await _signedIn(response.data);
    } on DioException catch (error) {
      throw _refusal(error, fallback: passkeyFailed);
    }
  }

  /// ⭐ এই ফোনে আঙুলের ছাপ চালু করা — লগইন করা অবস্থায়, আবার পাসওয়ার্ড দিয়ে (ওয়েবের passkey বসানোর একই নিয়ম)।
  /// হলে [TokenStorage.markPasskeyHere] — তখন লগইনের সারির আঙুলের আইকন উজ্জ্বল।
  Future<void> addPasskeyHere({required String password, PasskeyAsk? ask}) async {
    try {
      final question = await ApiClient.dio.post<Map<String, dynamic>>(
        '/auth/passkey/add/options',
        data: {'password': password},
      );
      final (challengeId, options) = _question(question.data);
      final answer = await (ask ?? askThisPhone)('create', jsonEncode(options));
      await ApiClient.dio.post<Map<String, dynamic>>(
        '/auth/passkey/add',
        data: {'challengeId': challengeId, 'credential': _credential(answer), 'label': 'Android'},
      );
      await TokenStorage.instance.markPasskeyHere(true);
    } on DioException catch (error) {
      throw AuthFailure(errorMessageFor(error, fallback: 'এই ফোনে আঙুলের ছাপ চালু করা গেল না। আবার চেষ্টা করুন।'));
    }
  }

  static (String, Map<String, dynamic>) _question(Map<String, dynamic>? body) {
    final id = body?['challengeId'];
    final options = body?['options'];
    if (id is! String || options is! Map<String, dynamic>) {
      throw const AuthFailure('সার্ভার থেকে অসম্পূর্ণ উত্তর এসেছে। আবার চেষ্টা করুন।');
    }
    return (id, options);
  }

  static Map<String, dynamic> _credential(String answer) {
    final decoded = jsonDecode(answer);
    if (decoded is! Map<String, dynamic>) throw const AuthFailure(passkeyFailed);
    return decoded;
  }

  /// দুই দরজার একই শেষ: টোকেন, প্রোফাইল, এই মানুষের সারি, তারপর পর্দা।
  Future<void> _signedIn(Map<String, dynamic>? data) async {
    final body = data ?? const {};
    final accessToken = body['accessToken'] as String?;
    final refreshToken = body['refreshToken'] as String?;
    final userJson = body['user'] as Map<String, dynamic>?;
    if (accessToken == null || refreshToken == null || userJson == null) {
      throw const AuthFailure('সার্ভার থেকে অসম্পূর্ণ উত্তর এসেছে। আবার চেষ্টা করুন।');
    }

    await TokenStorage.instance
        .saveTokens(accessToken: accessToken, refreshToken: refreshToken);
    final user = AuthUser.fromJson(userJson);
    await SessionRepository.instance.saveUser(user);
    // ⛔ অফলাইন সারি এই মানুষের — আগের কারও রেখে যাওয়া সারি তাঁর নামে যায় না ([[SyncEngine.actAs]])
    SyncEngine.instance.actAs(user.id);
    state = AuthState.signedIn(user);
    unawaited(SyncEngine.instance.flushAll());
    // The home-screen widgets, now that there is a session to fill them
    // from. Not awaited: a launcher tile must not hold up a sign-in.
    unawaited(LauncherWidgetRefresh.refresh());
  }

  /// ৪০৯ মানে কোডের পর্দা (পতাকা দেখে, বাক্য পড়ে নয়); বাকি সব সার্ভারের নিজের বাংলা বাক্য, না থাকলে [fallback]।
  Exception _refusal(DioException error, {required String fallback}) {
    if (error.response?.statusCode == 409) {
      final body = error.response?.data;
      return MfaRequiredException(codeWasWrong: body is Map && body['codeWasWrong'] == true);
    }
    return AuthFailure(errorMessageFor(error, fallback: fallback));
  }

  /// Whether somebody is signed in right now. For callers outside the
  /// provider tree (main() before runApp), which may not read [state].
  bool get isSignedIn => state.status == AuthStatus.signedIn;

  /// Signs this device out. Best-effort against the server — a phone with no
  /// signal at the moment someone taps "sign out" still has to leave the
  /// session locally, or the button would do nothing on the one occasion it
  /// is most likely to be pressed in a hurry.
  Future<void> logout() async {
    final deviceId = await TokenStorage.instance.deviceId();
    try {
      await ApiClient.dio
          .post<void>('/auth/logout', data: {'deviceId': deviceId});
    } catch (_) {
      // Offline or already-expired token — the local sign-out below still
      // has to happen.
    }
    await _clearLocalSession();
  }

  /// ⭐ ৫ বার ভুল অ্যাপ PIN — সার্ভার এই ফোনের টোকেন আগেই বাতিল করেছে ([PinGate]); তাই সার্ভারে লগআউট পাঠানোর কিছু
  /// নেই, কেবল ফোনের সেশন মোছা, আর লগইনের পর্দায় কারণ।
  Future<void> endBecause(String notice) => _clearLocalSession(notice);

  void _handleSessionExpired() {
    // The refresh token itself was rejected (stolen/rotated token reuse, or
    // the 30-day life ran out) — ApiClient already cleared the tokens; this
    // clears the rest of what a session left behind and drops to the login
    // screen the same way a manual sign-out does.
    _clearLocalSession();
  }

  Future<void> _clearLocalSession([String? notice]) async {
    SyncEngine.instance.actAs(null);
    await TokenStorage.instance.clear();
    await SessionRepository.instance.clear();
    // A tenant-boundary rule, not tidiness — see ReferenceCache.clearAll's
    // own doc comment: the next person on this device may be a different
    // company.
    await ReferenceCache.instance.clearAll();
    // Same boundary: the reason the last pull failed belongs to the session
    // that failed it. Left behind, it puts the previous account's 403 on the
    // next person'''s first empty screen.
    ReferenceSync.forgetLastFailure();
    // And the same boundary on the launcher: a home screen must not go on
    // showing one person's cash in hand and approval queue after they have
    // signed out, possibly to somebody at a different company.
    unawaited(LauncherWidgetRefresh.clear());
    // ⭐ অ্যাপের ভিতরের ওয়েব-জানালার সেশনও — পরের জন আগের জনের ওয়েবে নয় ([WebInsideSession])
    unawaited(WebInsideSession.clear());
    // ⛔ পর্দা আবার আড়াল — আগের কোম্পানি আড়াল বন্ধ রাখলে পরের জন `/me` আসা পর্যন্ত স্ক্রিনশট-যোগ্য পর্দায় থাকতেন
    // (ফোন লাইন-ধরে নিরীক্ষা, ১৫ অক্টোবর ২০২৬); অ্যাপ শুরুর মতোই আড়ালের দিকে
    unawaited(PhonePrivacy.secure(true));
    unawaited(PushService.instance.forget());
    // ⛔ "এই ফোনে PIN চালু" আর "জিজ্ঞেস হয়েছে" এই মানুষের — পরের জন আগের জনের PIN-পর্দায় পড়েন না
    await PinStore.instance.clear();
    SignOutNotice.set(notice);
    state = const AuthState.signedOut();
  }
}
