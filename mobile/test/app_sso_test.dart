import 'dart:math';

import 'package:flutter_test/flutter_test.dart';

import 'package:abos_mobile/core/auth/app_sso.dart';

/// ⭐ Google / Microsoft দিয়ে ফোনে লগইন — অ্যাপের নিজের PKCE, শুরুর ঠিকানা, ফেরার ঠিকানা আর বোতামের তালিকা
/// (RFC 8252; সার্ভারের ThePhoneSignsInWithGoogleOrMicrosoftTest-এর অন্য প্রান্ত)।
void main() {
  group('PKCE', () {
    test('the challenge is RFC 7636 S256: the standard\'s own example (Appendix B)', () {
      expect(SsoTrip.challengeOf('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'),
          'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM');
    });

    test('a fresh trip: a 43-letter base64url verifier, and its challenge is its own S256', () {
      final shape = RegExp(r'^[A-Za-z0-9_-]{43}$');
      for (var seed = 0; seed < 50; seed++) {
        final trip = SsoTrip.fresh(Random(seed));
        expect(trip.verifier, matches(shape), reason: 'seed $seed');
        expect(trip.challenge, matches(shape), reason: '⛔ the server accepts only 43 base64url letters (validChallenge)');
        expect(trip.challenge, SsoTrip.challengeOf(trip.verifier));
        expect(trip.challenge, isNot(trip.verifier), reason: '⛔ the verifier must never travel in the browser');
      }
    });

    test('two trips never share a verifier', () {
      final seen = {for (var i = 0; i < 200; i++) SsoTrip.fresh().verifier};
      expect(seen, hasLength(200));
    });
  });

  group('the start address', () {
    test('the API address minus /api/v1, plus /login/app-sso and the four values', () {
      final url = ssoStartUrl('https://erp.adi.com.bd/api/v1',
          provider: 'google', challenge: 'C' * 43, device: 'Hd8_x-2kQ9aZ3fV1mN0pLw', identifier: ' rahim@univer.com.bd ');
      expect(url.scheme, 'https');
      expect(url.host, 'erp.adi.com.bd');
      expect(url.path, '/login/app-sso');
      expect(url.queryParameters, {
        'provider': 'google',
        'challenge': 'C' * 43,
        'device': 'Hd8_x-2kQ9aZ3fV1mN0pLw',
        'identifier': 'rahim@univer.com.bd',
      });
    });

    test('an empty name box sends no identifier; a server under a folder keeps the folder', () {
      final url = ssoStartUrl('http://10.0.2.2:8090/abos/api/v1/',
          provider: 'microsoft', challenge: 'C' * 43, device: 'd1', identifier: '  ');
      expect(url.toString(), startsWith('http://10.0.2.2:8090/abos/login/app-sso?'));
      expect(url.queryParameters.containsKey('identifier'), isFalse);
    });
  });

  group('the address that comes back', () {
    test('a ticket', () {
      final back = SsoReturn.parse('com.abos.abosmobile:/sso?code=T0k-en_1&provider=google')!;
      expect(back.code, 'T0k-en_1');
      expect(back.error, isNull);
      expect(back.provider, 'google');
    });

    test('a reason', () {
      final back = SsoReturn.parse('com.abos.abosmobile:/sso?error=not_linked&provider=microsoft')!;
      expect(back.code, isNull);
      expect(back.error, 'not_linked');
      expect(back.provider, 'microsoft');
    });

    test('⛔ anything else is not read at all', () {
      for (final link in [
        'https://erp.adi.com.bd/sso?code=x',
        'com.abos.abos_mobile:/sso?code=x',
        'com.abos.abosmobile:/other?code=x',
        'com.abos.abosmobile:/sso',
        'com.abos.abosmobile:/sso?code=&error=',
        'not a uri %%',
      ]) {
        expect(SsoReturn.parse(link), isNull, reason: link);
      }
    });
  });

  group('which buttons', () {
    test('only google and microsoft, once each, in the server\'s order', () {
      expect(ssoWaysFrom({'ssoWays': ['microsoft', 'oidc', 'google', 'microsoft', 7, null]}), ['microsoft', 'google']);
    });

    test('keys empty, an old server, or a broken answer: no buttons', () {
      expect(ssoWaysFrom({'ssoWays': <String>[]}), isEmpty);
      expect(ssoWaysFrom({'versionCode': 3}), isEmpty);
      expect(ssoWaysFrom({'ssoWays': 'google'}), isEmpty);
      expect(ssoWaysFrom(null), isEmpty);
    });
  });

  group('the reasons, in both languages', () {
    test('each reason the server sends has its own sentence, the web card\'s own words', () {
      expect(ssoErrorMessage('which', 'google', bangla: true), contains('অফিসের ইমেইল'));
      expect(ssoErrorMessage('not_linked', 'microsoft', bangla: true), startsWith('এই Microsoft অ্যাকাউন্ট'));
      expect(ssoErrorMessage('cancelled', 'google', bangla: true), 'Google-এর পাতায় ঢোকা বাতিল হয়েছে।');
      expect(ssoErrorMessage('off', 'google', bangla: false), startsWith('Signing in with Google is off'));
      expect(ssoErrorMessage('expired', 'microsoft', bangla: false), 'The return from Microsoft took too long. Please try again.');
    });

    test('an unknown reason still says something useful, never the code itself', () {
      for (final reason in ['refused', 'taken', 'bad_request', 'something_new', '']) {
        final bn = ssoErrorMessage(reason, '', bangla: true);
        expect(bn, contains('যাচাই করা গেল না'), reason: reason);
        if (reason.isNotEmpty) expect(bn, isNot(contains(reason)));
      }
    });

    test('⛔ no English digits are needed, and no Bangla sentence is left English', () {
      for (final reason in ['which', 'expired', 'cancelled', 'off', 'not_linked', 'refused']) {
        expect(ssoErrorMessage(reason, 'google', bangla: true), matches(RegExp(r'[ঀ-৿]')), reason: reason);
        expect(ssoErrorMessage(reason, 'google', bangla: false), isNot(matches(RegExp(r'[ঀ-৿]'))), reason: reason);
      }
    });
  });

  // ⭐ এক কোডের দুই অ্যাপ (২০ ডিসেম্বর ২০২৬) — Managio বলে app=managio, আর ফেরে নিজের scheme-এ; ABOS আগের মতোই কিছু বলে না
  group('two apps, two schemes', () {
    test('Managio names itself at the start; ABOS sends nothing new', () {
      final managio = ssoStartUrl('https://managio.ubosbd.com/api/v1',
          provider: 'google', challenge: 'C' * 43, device: 'Hd8_x-2kQ9aZ3fV1mN0pLw', app: 'managio');
      expect(managio.queryParameters['app'], 'managio');
      final abos = ssoStartUrl('https://erp.adi.com.bd/api/v1',
          provider: 'google', challenge: 'C' * 43, device: 'Hd8_x-2kQ9aZ3fV1mN0pLw', app: 'abos');
      expect(abos.queryParameters.containsKey('app'), isFalse);
    });

    test('each app reads only its own scheme', () {
      const link = 'com.ubosbd.managio:/sso?code=T0k-en_1&provider=google';
      expect(SsoReturn.parse(link, expect: SsoReturn.managioScheme)?.code, 'T0k-en_1');
      expect(SsoReturn.parse(link, expect: SsoReturn.abosScheme), isNull);
      expect(SsoReturn.parse('com.abos.abosmobile:/sso?code=x', expect: SsoReturn.managioScheme), isNull);
    });
  });
}
