import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:abos_mobile/core/api_client/api_client.dart';
import 'package:abos_mobile/core/auth/app_sso.dart';
import 'package:abos_mobile/core/auth/auth_controller.dart';
import 'package:abos_mobile/core/auth/auth_exceptions.dart';
import 'package:abos_mobile/core/auth/token_storage.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_secure_storage.dart';

/// ⭐ The phone's half of `POST /auth/sso` and of the buttons list in `/app/version` (docs/Contract §১ and §৬),
/// against a stubbed server: what is sent, and what each answer turns into.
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

/// No network at all, as on a phone with no signal.
class _Offline implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) =>
      Future.error(DioException.connectionError(requestOptions: options, reason: 'offline'));

  @override
  void close({bool force = false}) {}
}

void main() {
  late HttpClientAdapter real;

  setUpAll(() {
    FakeSecureStorage.install();
    real = ApiClient.dio.httpClientAdapter;
  });

  setUp(FakeSecureStorage.reset);

  tearDown(() => ApiClient.dio.httpClientAdapter = real);

  group('POST /auth/sso', () {
    test('sends the ticket, the verifier, this phone\'s id and the platform; a code only when there is one', () async {
      final server = _Server((_) => (401, {'reason': 'expired', 'message': 'সময় পেরিয়ে গেছে।'}));
      ApiClient.dio.httpClientAdapter = server;
      final device = await TokenStorage.instance.deviceId();

      await expectLater(
        AuthController().loginWithSso(ticket: 'T1', verifier: 'V' * 43),
        throwsA(isA<AuthFailure>()),
      );

      final sent = server.seen.single;
      expect(sent.path, endsWith('/auth/sso'));
      expect(sent.method, 'POST');
      final body = sent.data as Map;
      expect(body['ticket'], 'T1');
      expect(body['verifier'], 'V' * 43);
      expect(body['deviceId'], device);
      expect(body['platform'], 'android');
      expect(body.containsKey('code'), isFalse);
      expect(body.containsKey('password'), isFalse, reason: '⛔ no password ever travels with a ticket');
    });

    test('409 opens the code screen, with the "code was wrong" flag read from the body, not the words', () async {
      ApiClient.dio.httpClientAdapter =
          _Server((_) => (409, {'needsCode': true, 'codeWasWrong': true, 'message': 'যেকোনো লেখা'}));

      await expectLater(
        AuthController().loginWithSso(ticket: 'T1', verifier: 'V' * 43, code: '000000'),
        throwsA(isA<MfaRequiredException>().having((e) => e.codeWasWrong, 'codeWasWrong', isTrue)),
      );
    });

    test('a refusal shows the server\'s own Bangla sentence; a 401 here never tries to refresh a session', () async {
      final server = _Server((_) => (403, {'reason': 'off', 'message': 'এই কোম্পানিতে Google দিয়ে ঢোকা এখন বন্ধ।'}));
      ApiClient.dio.httpClientAdapter = server;

      await expectLater(
        AuthController().loginWithSso(ticket: 'T1', verifier: 'V' * 43),
        throwsA(isA<AuthFailure>().having((e) => e.message, 'message', 'এই কোম্পানিতে Google দিয়ে ঢোকা এখন বন্ধ।')),
      );

      await TokenStorage.instance.saveTokens(accessToken: 'old-A', refreshToken: 'old-R');
      final expired = _Server((_) => (401, {'reason': 'expired', 'message': 'সময় পেরিয়ে গেছে।'}));
      ApiClient.dio.httpClientAdapter = expired;
      await expectLater(AuthController().loginWithSso(ticket: 'T1', verifier: 'V' * 43), throwsA(isA<AuthFailure>()));
      expect(expired.seen.where((o) => o.path.endsWith('/auth/refresh')), isEmpty,
          reason: '⛔ a spent ticket is not an expired session');
    });

    test('no signal: the network sentence, not a crash', () async {
      ApiClient.dio.httpClientAdapter = _Offline();

      await expectLater(
        AuthController().loginWithSso(ticket: 'T1', verifier: 'V' * 43),
        throwsA(isA<AuthFailure>().having((e) => e.message, 'message', contains('সংযোগ নেই'))),
      );
    });
  });

  group('which buttons: GET /app/version', () {
    test('read from a 200', () async {
      ApiClient.dio.httpClientAdapter = _Server((_) => (200, {'versionCode': 3, 'ssoWays': ['google', 'microsoft']}));
      expect(await fetchSsoWays(), ['google', 'microsoft']);
    });

    test('read from a 503 too: no release published does not hide the sign-in ways', () async {
      ApiClient.dio.httpClientAdapter = _Server((_) => (503, {'configured': false, 'ssoWays': ['microsoft']}));
      expect(await fetchSsoWays(), ['microsoft']);
    });

    test('offline, an old server or a 500: no buttons, the page as today', () async {
      ApiClient.dio.httpClientAdapter = _Offline();
      expect(await fetchSsoWays(), isEmpty);
      ApiClient.dio.httpClientAdapter = _Server((_) => (200, {'versionCode': 3}));
      expect(await fetchSsoWays(), isEmpty);
      ApiClient.dio.httpClientAdapter = _Server((_) => (500, {'message': 'boom'}));
      expect(await fetchSsoWays(), isEmpty);
    });
  });
}
