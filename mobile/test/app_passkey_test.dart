import 'dart:convert';
import 'dart:typed_data';

import 'package:abos_mobile/core/api_client/api_client.dart';
import 'package:abos_mobile/core/auth/app_passkey.dart';
import 'package:abos_mobile/core/auth/auth_controller.dart';
import 'package:abos_mobile/core/auth/auth_exceptions.dart';
import 'package:abos_mobile/core/auth/token_storage.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_secure_storage.dart';

/// ⭐ The phone's half of the fingerprint sign-in (docs/Contract §১ `/auth/passkey/options`, `/auth/passkey`, and
/// setting it up here: `/auth/passkey/add/options`, `/auth/passkey/add`) against a stubbed server and a stubbed
/// Android window. ⓘ A real finger on a real phone cannot be tested here (no device) — that stays a ✗ row.
class _Server implements HttpClientAdapter {
  _Server(this.answer);

  final (int, Object) Function(RequestOptions options) answer;
  final List<RequestOptions> seen = [];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    seen.add(options);
    final (status, body) = answer(options);
    return ResponseBody.fromString(jsonEncode(body), status, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

const _challengeId = 'c2VydmVyLWNoYWxsZW5nZS1pZC1mb3ItdGhpcy10ZXN0';
const _options = {'challenge': 'AAAA', 'rpId': 'demo.adi.com.bd', 'userVerification': 'required'};
const _answer = '{"id":"k1","rawId":"k1","type":"public-key","response":{"clientDataJSON":"e30","authenticatorData":"AA","signature":"AA"}}';

void main() {
  late HttpClientAdapter real;

  setUpAll(() {
    FakeSecureStorage.install();
    real = ApiClient.dio.httpClientAdapter;
  });

  setUp(FakeSecureStorage.reset);

  tearDown(() => ApiClient.dio.httpClientAdapter = real);

  group('sign in', () {
    test('the server\'s question goes to the phone as it came; the signed answer goes back with this phone\'s id', () async {
      final server = _Server((o) => o.path.endsWith('/options')
          ? (200, {'challengeId': _challengeId, 'options': _options})
          : (401, {'reason': 'passkey', 'message': 'আঙুলের ছাপ মেলেনি।'}));
      ApiClient.dio.httpClientAdapter = server;
      final asked = <(String, String)>[];
      final device = await TokenStorage.instance.deviceId();

      await expectLater(
        AuthController().loginWithPasskey(ask: (method, json) async {
          asked.add((method, json));
          return _answer;
        }),
        throwsA(isA<AuthFailure>().having((f) => f.message, 'message', 'আঙুলের ছাপ মেলেনি।')),
      );

      expect(asked, hasLength(1));
      expect(asked.single.$1, 'get');
      expect(jsonDecode(asked.single.$2), _options, reason: 'the options exactly as the server sent them');
      expect(server.seen.map((o) => o.path.split('/auth/').last), ['passkey/options', 'passkey']);
      final body = server.seen.last.data as Map;
      expect(body['challengeId'], _challengeId);
      expect(body['credential'], jsonDecode(_answer));
      expect(body['deviceId'], device);
      expect(body.containsKey('password'), isFalse, reason: '⛔ no password travels with a fingerprint');
      expect(body.containsKey('code'), isFalse, reason: 'the key itself is the second step');
    });

    test('cancelled at the phone: nothing more goes to the server', () async {
      final server = _Server((_) => (200, {'challengeId': _challengeId, 'options': _options}));
      ApiClient.dio.httpClientAdapter = server;

      await expectLater(
        AuthController().loginWithPasskey(ask: (_, __) async => throw passkeyRefusal('cancelled')),
        throwsA(isA<PasskeyCancelled>()),
      );
      expect(server.seen, hasLength(1));
    });

    test('a broken question from the server is refused before the phone is asked', () async {
      ApiClient.dio.httpClientAdapter = _Server((_) => (200, {'options': _options}));
      var asked = false;

      await expectLater(
        AuthController().loginWithPasskey(ask: (_, __) async {
          asked = true;
          return _answer;
        }),
        throwsA(isA<AuthFailure>()),
      );
      expect(asked, isFalse);
    });

    test('the phone\'s codes: cancelled is silent, none and anything else are sentences', () {
      expect(passkeyRefusal('cancelled'), isA<PasskeyCancelled>());
      expect((passkeyRefusal('none') as AuthFailure).message, passkeyNone);
      expect((passkeyRefusal('failed') as AuthFailure).message, passkeyFailed);
      expect((passkeyRefusal('anything') as AuthFailure).message, passkeyFailed);
    });
  });

  group('set up on this phone', () {
    test('the password again, then the phone makes the key; only then is the fingerprint icon lit', () async {
      final server = _Server((o) => o.path.endsWith('/add/options')
          ? (200, {'challengeId': _challengeId, 'options': _options})
          : (200, {'ok': true, 'id': 'pk-1'}));
      ApiClient.dio.httpClientAdapter = server;
      final asked = <String>[];
      expect(await TokenStorage.instance.passkeyHere(), isFalse);

      await AuthController().addPasskeyHere(password: 'Right-pass-2026', ask: (method, _) async {
        asked.add(method);
        return _answer;
      });

      expect(asked, ['create']);
      expect((server.seen.first.data as Map)['password'], 'Right-pass-2026');
      final sent = server.seen.last.data as Map;
      expect(sent['challengeId'], _challengeId);
      expect(sent['credential'], jsonDecode(_answer));
      expect(await TokenStorage.instance.passkeyHere(), isTrue);
    });

    test('a wrong password: the phone is never asked and the icon stays dimmed', () async {
      ApiClient.dio.httpClientAdapter =
          _Server((_) => (422, {'reason': 'password', 'message': 'পাসওয়ার্ড মেলেনি।'}));
      var asked = false;

      await expectLater(
        AuthController().addPasskeyHere(password: 'wrong', ask: (_, __) async {
          asked = true;
          return _answer;
        }),
        throwsA(isA<AuthFailure>()),
      );
      expect(asked, isFalse);
      expect(await TokenStorage.instance.passkeyHere(), isFalse);
    });

    test('the server refuses the new key: the icon stays dimmed', () async {
      ApiClient.dio.httpClientAdapter = _Server((o) => o.path.endsWith('/add/options')
          ? (200, {'challengeId': _challengeId, 'options': _options})
          : (422, {'reason': 'origin', 'message': 'বসানো গেল না।'}));

      await expectLater(
        AuthController().addPasskeyHere(password: 'Right-pass-2026', ask: (_, __) async => _answer),
        throwsA(isA<AuthFailure>()),
      );
      expect(await TokenStorage.instance.passkeyHere(), isFalse);
    });
  });
}
