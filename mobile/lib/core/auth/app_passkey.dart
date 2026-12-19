import 'package:flutter/services.dart';

import '../config/app_channel.dart';
import '../locale/app_locale.dart';
import 'auth_exceptions.dart';

/// ⭐ আঙুলের ছাপ দিয়ে লগইন — ফোনের দিকের অর্ধেক (docs/Contract §১ `POST /auth/passkey/options`, `POST /auth/passkey`;
/// বসানো: `POST /auth/passkey/add/options`, `POST /auth/passkey/add`)।
///
/// Android নিজে আঙুল দেখে (androidx.credentials, MainActivity-র `com.abos.abos_mobile/passkey`); এখানে কেবল সার্ভারের
/// প্রশ্নের JSON যায় আর সই-করা উত্তরের JSON ফেরে। ⛔ চাবি কখনো ফোন ছাড়ে না, আঙুলের ছাপ কখনো কোথাও যায় না।
///
/// [method] `get` (লগইন) বা `create` (এই ফোনে বসানো); উত্তর WebAuthn-এর JSON, যেমন ব্রাউজার দেয়।
typedef PasskeyAsk = Future<String> Function(String method, String requestJson);

/// মানুষ নিজে বাতিল করলেন — কোনো ভুল নয়, কোনো বার্তাও নয়
class PasskeyCancelled implements Exception {
  const PasskeyCancelled();
}

const _channel = MethodChannel('com.abos.abos_mobile/passkey');

/// আসল ফোনের [PasskeyAsk]
Future<String> askThisPhone(String method, String requestJson) async {
  try {
    final answer = await _channel.invokeMethod<String>(method, {'requestJson': requestJson});
    if (answer == null || answer.isEmpty) throw AuthFailure(passkeyFailed);
    return answer;
  } on PlatformException catch (error) {
    throw passkeyRefusal(error.code);
  } on MissingPluginException {
    // ⓘ iOS-এ এখনো নেই (Swift লেখা হয়নি) — আইকন সেখানে ঝাপসাই থাকে, এখানে আসার কথা নয়
    throw AuthFailure(passkeyFailed);
  }
}

/// ফোনের উত্তরের কোড → কী দেখানো হবে
Exception passkeyRefusal(String code) => switch (code) {
      'cancelled' => const PasskeyCancelled(),
      'none' => AuthFailure(passkeyNone),
      _ => AuthFailure(passkeyFailed),
    };

String get passkeyFailed => AppLocale.l10n.passkeyFailed;
String get passkeyNone => AppLocale.l10n.passkeyNone(AppChannel.appName);
