import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:dio/dio.dart';
import 'package:flutter/services.dart';

import '../api_client/api_client.dart';

/// ⭐ Google / Microsoft দিয়ে ফোনে লগইন (RFC 8252, ৯ ডিসেম্বর ২০২৬; docs/Contract §১ `POST /auth/sso`).
///
/// <p>পথটা এরকম:
/// <ol>
///   <li>ফোন নিজের PKCE জোড়া বানায় ([SsoTrip.fresh])।</li>
///   <li>ফোনের ব্রাউজারের ট্যাবে `/login/app-sso` খোলে ([ssoStartUrl])।</li>
///   <li>সার্ভার নিজের PKCE + state + nonce নিয়ে Google বা Microsoft-এ যায়।</li>
///   <li>ফেরে `com.abos.abosmobile:/sso?code=…` ঠিকানায় ([SsoReturn.parse])।</li>
///   <li>ফোন টিকিট আর নিজের verifier দিয়ে টোকেন নেয় (AuthController.loginWithSso)।</li>
/// </ol>
///
/// <p>⛔ অ্যাপের ভেতরের WebView নয়। Google WebView-এ লগইন নেয় না, আর পাসওয়ার্ড অ্যাপের চোখের সামনে
/// লেখা হওয়া উচিত নয়।
class SsoTrip {
  const SsoTrip._(this.verifier, this.challenge);

  /// ৩২টা এলোমেলো বাইট থেকে ৪৩ অক্ষরের verifier (RFC 7636 §4.1), আর তার S256 challenge।
  factory SsoTrip.fresh([Random? random]) {
    final source = random ?? Random.secure();
    final bytes = List<int>.generate(32, (_) => source.nextInt(256));
    final verifier = _b64(bytes);
    return SsoTrip._(verifier, challengeOf(verifier));
  }

  /// কেবল ফোনে থাকে; সার্ভার পায় শেষ ধাপে, টিকিটের সাথে।
  final String verifier;

  /// ব্রাউজারের ঠিকানায় যায়।
  final String challenge;

  /// `base64url(sha256(ascii(verifier)))`, `=` ছাড়া। সার্ভারের peekForApp-এর একই হিসাব।
  static String challengeOf(String verifier) => _b64(sha256.convert(ascii.encode(verifier)).bytes);

  static String _b64(List<int> bytes) => base64Url.encode(bytes).replaceAll('=', '');
}

/// ⭐ ব্রাউজারে কোন ঠিকানা খোলে: API-র ঠিকানা থেকে `…/api/v1` বাদ দিয়ে `/login/app-sso`
/// (`forgotPasswordUrl`-এর একই নিয়ম)। ⓘ `identifier` ঐচ্ছিক, কেবল ইমেইলের ডোমেইন থেকে কোম্পানি বোঝার জন্য।
Uri ssoStartUrl(
  String apiBaseUrl, {
  required String provider,
  required String challenge,
  required String device,
  String identifier = '',
}) {
  final api = Uri.parse(apiBaseUrl);
  final root = api.path.replaceFirst(RegExp(r'/api/v\d+/?$'), '');
  return api.replace(path: '$root/login/app-sso', queryParameters: {
    'provider': provider,
    'challenge': challenge,
    'device': device,
    if (identifier.trim().isNotEmpty) 'identifier': identifier.trim(),
  });
}

/// সার্ভার ফোনকে যা ফেরত দিল। হয় [code] (টিকিট), নয়তো [error] (কারণ)।
class SsoReturn {
  const SsoReturn({this.code, this.error, this.provider = ''});

  final String? code;
  final String? error;
  final String provider;

  /// সার্ভারের SingleSignOn::APP_SCHEME-এর সাথে এক।
  static const scheme = 'com.abos.abosmobile';

  /// ⛔ অন্য scheme বা অন্য পথ হলে null। দরজাটা exported, তাই যেকোনো অ্যাপ ঠিকানা পাঠাতে পারে, আর অ্যাপ সেটা
  /// পড়েও দেখে না।
  static SsoReturn? parse(String link) {
    final uri = Uri.tryParse(link);
    if (uri == null || uri.scheme != scheme || uri.path != '/sso') return null;
    final query = uri.queryParameters;
    final code = query['code'];
    final error = query['error'];
    if ((code == null || code.isEmpty) && (error == null || error.isEmpty)) return null;
    return SsoReturn(
      code: (code != null && code.isNotEmpty) ? code : null,
      error: (code != null && code.isNotEmpty) ? null : error,
      provider: query['provider'] ?? '',
    );
  }
}

/// ⭐ ফেরার ঠিকানা শোনা: MainActivity.onNewIntent → "returned" (SsoReturnActivity থেকে)।
class SsoReturns {
  SsoReturns._();

  static final SsoReturns instance = SsoReturns._();

  static const _channel = MethodChannel('com.abos.abos_mobile/sso');

  final _links = StreamController<SsoReturn>.broadcast();
  bool _listening = false;

  /// কেবল ঠিক আকারের ঠিকানা ([SsoReturn.parse]); বাকি সব চুপচাপ বাদ।
  Stream<SsoReturn> get stream {
    if (!_listening) {
      _listening = true;
      _channel.setMethodCallHandler(_onCall);
    }
    return _links.stream;
  }

  Future<void> _onCall(MethodCall call) async {
    if (call.method != 'returned') return;
    final parsed = SsoReturn.parse('${call.arguments}');
    if (parsed != null) _links.add(parsed);
  }
}

/// ⭐ কোন বোতাম দেখাবে: সার্ভারের `/app/version`-এর `ssoWays`। টোকেন লাগে না, আর রিলিজ বসানো না থাকলে
/// ৫০৩-এও উত্তরটা আসে। ⓘ জানা provider ছাড়া কিছু নয়; প্রশ্ন ব্যর্থ হলে খালি তালিকা, অর্থাৎ কোনো বোতাম নেই
/// আর পাতা আগের মতো।
Future<List<String>> fetchSsoWays() async {
  try {
    final response = await ApiClient.dio.get<Map<String, dynamic>>(
      '/app/version',
      options: Options(
        extra: ApiClient.skipAuthRefresh,
        validateStatus: (status) => status == 200 || status == 503,
      ),
    );
    return ssoWaysFrom(response.data);
  } catch (_) {
    return const [];
  }
}

/// [fetchSsoWays]-এর পড়ার অংশ: কেবল google আর microsoft, একবার করে, সার্ভারের ক্রমে।
List<String> ssoWaysFrom(Object? body) {
  final ways = body is Map ? body['ssoWays'] : null;
  if (ways is! List) return const [];
  final seen = <String>[];
  for (final way in ways) {
    if ((way == 'google' || way == 'microsoft') && !seen.contains(way)) seen.add(way as String);
  }
  return List.unmodifiable(seen);
}

/// ⭐ ব্রাউজার থেকে ফেরা কারণের বাক্য, দুই ভাষায়। ⓘ ওয়েবের লগইন কার্ডের একই বাক্য (lang/bn|en/auth.php `sso.*`),
/// যাতে দুই জায়গায় একই কথা লেখা থাকে। কারণগুলো সার্ভারের SingleSignOn::back() আর appStart()-এর।
String ssoErrorMessage(String error, String provider, {required bool bangla}) {
  final name = switch (provider) {
    'google' => 'Google',
    'microsoft' => 'Microsoft',
    _ => 'SSO',
  };
  return switch (error) {
    'which' => bangla
        ? 'কোন অফিসের $name, বোঝা গেল না। নামের ঘরে অফিসের ইমেইল লিখে আবার চাপুন।'
        : 'We could not tell which office $name to use. Type your office email in the name box and press it again.',
    'expired' => bangla
        ? '$name-এর পাতা থেকে ফেরার সময় পেরিয়ে গেছে। আবার চেষ্টা করুন।'
        : 'The return from $name took too long. Please try again.',
    'cancelled' => bangla ? '$name-এর পাতায় ঢোকা বাতিল হয়েছে।' : 'Signing in at $name was cancelled.',
    'off' => bangla
        ? 'এই কোম্পানিতে $name দিয়ে ঢোকা এখন বন্ধ। পাসওয়ার্ড দিয়ে লগইন করুন, অথবা প্রশাসককে জানান।'
        : 'Signing in with $name is off in this company. Use your password, or tell the administrator.',
    'not_linked' => bangla
        ? 'এই $name অ্যাকাউন্ট এই কোম্পানির কোনো ব্যবহারকারীর সাথে যুক্ত নয়। অফিসের অ্যাকাউন্ট দিয়ে চেষ্টা করুন, অথবা প্রশাসককে জানান।'
        : 'This $name account is not linked to any user of this company. Try your office account, or tell the administrator.',
    // refused, taken, bad_request, and anything new: the web's "could not be verified"
    _ => bangla
        ? '$name থেকে ফেরাটা যাচাই করা গেল না। আবার চেষ্টা করুন, অথবা পাসওয়ার্ড দিয়ে লগইন করুন।'
        : 'The return from $name could not be verified. Try again, or use your password.',
  };
}
