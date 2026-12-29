import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:abos_mobile/core/api_client/api_client.dart';
import 'package:abos_mobile/core/sync_engine/sync_engine.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:hive/hive.dart';

import 'support/fake_secure_storage.dart';
import 'support/hive_test_harness.dart';

/// ⛔ একটা মডিউল পাঠানোর মাঝে আরেকটার ডাক হারায় না (পূর্ণ নিরীক্ষা §৯ ২১) — আগে চুপচাপ বাদ পড়ত, আর হাজিরা পরের গোল
/// পর্যন্ত ফোনে বসে থাকত।
void main() {
  late HiveTestHarness harness;
  late HttpClientAdapter realAdapter;
  late _SlowServer server;

  setUpAll(() async {
    FakeSecureStorage.install();
    harness = await HiveTestHarness.setUp();
    await SyncEngine.instance.init();
    realAdapter = ApiClient.dio.httpClientAdapter;
    server = _SlowServer();
    ApiClient.dio.httpClientAdapter = server;
    SyncEngine.instance.actAs('u-1');
  });

  tearDownAll(() async {
    ApiClient.dio.httpClientAdapter = realAdapter;
    SyncEngine.instance.actAs(null);
    await SyncEngine.instance.dispose();
    await harness.tearDown();
  });

  Future<void> row(String module, String type) => Hive.box<Map>('abos_sync_queue').add(<String, dynamic>{
        'changeId': 'chg-$module',
        'userId': 'u-1',
        'module': module,
        'entityType': type,
        'entityId': null,
        'operation': 'CREATE',
        'payloadJson': '{}',
        'clientVersion': 1,
        'attempts': 0,
        'enqueuedAt': DateTime(2026, 12, 29, 10).toIso8601String(),
      });

  test('attendance asked for while orders are on the way is sent right after them, once', () async {
    await row('sales', 'SalesOrder');
    await row('hr', 'Attendance');

    final first = SyncEngine.instance.flush('sales');
    await server.arrived.future;
    await SyncEngine.instance.flush('hr');
    expect(server.paths, ['/sync/sales/push'], reason: 'দুটো একসাথে যায় না');

    server.release.complete();
    await first;

    expect(server.paths, ['/sync/sales/push', '/sync/hr/push'], reason: '⛔ হাজিরার ডাক হারিয়ে গেল');
    expect(SyncEngine.instance.pendingCount, 0);
  });
}

/// প্রথম ডাকে আটকে থাকে, [release] না হওয়া পর্যন্ত
class _SlowServer implements HttpClientAdapter {
  final arrived = Completer<void>();
  final release = Completer<void>();
  final paths = <String>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? stream, Future<void>? cancelFuture) async {
    paths.add(options.path);
    if (!arrived.isCompleted) arrived.complete();
    await release.future;
    final sent = options.data is String ? jsonDecode(options.data as String) : options.data;
    return ResponseBody.fromString(
      jsonEncode({
        'outcomes': [
          for (final r in (sent as List)) {'changeId': (r as Map)['changeId'], 'status': 'APPLIED', 'entityId': 'x'},
        ],
      }),
      200,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}
