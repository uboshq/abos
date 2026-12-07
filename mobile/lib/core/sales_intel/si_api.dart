import 'dart:convert';

import 'package:hive/hive.dart';

import '../api_client/api_client.dart';
import '../api_client/network_errors.dart';
import '../storage/hive_encryption.dart';

/// ⭐ সেলস ইন্টেলিজেন্স, ফোনে — SR-এর এন্ট্রি (নমুনা v4-এর পর্দা ২২; মালিক, ৫ ডিসেম্বর ২০২৬; সার্ভার `PhoneEntryController`)।
///
/// <p>পড়া এই দরজায় (`/sales-intel/setup`, `/sales-intel/entries`); লেখা ফোনের সিঙ্ক-সারিতে (`SalesIntelEntry`, docs/Contract
/// §১১) — নেট না থাকলেও জমা থাকে, নেট এলে নিজে যায়, আর একই কাজ দুবার পৌঁছালেও একবারই বসে।
/// <p>পর্দার তালিকা (ডিস্ট্রিবিউটর, রুট, পণ্য) শেষবার যা এসেছিল তা ফোনে রাখা থাকে ([SiSetupCache]) — দোকানে নেট না থাকলেও
/// ফর্ম খোলে। ⓘ টাকা ফোনে কেবল দেখানোর জন্য; আসল হিসাব সার্ভারে, সার্ভারের দরে।

String _s(dynamic v) => v?.toString() ?? '';
String? _sn(dynamic v) => v == null || v.toString().isEmpty ? null : v.toString();
List<Map<String, dynamic>> _maps(dynamic v) => [
      if (v is List)
        for (final e in v)
          if (e is Map) Map<String, dynamic>.from(e),
    ];
Map<String, String> _labels(dynamic v) => {
      if (v is Map)
        for (final e in v.entries) e.key.toString(): e.value.toString(),
    };

class SiPick {
  const SiPick({required this.id, required this.code, required this.name, this.distributorId});

  final int id;
  final String code;
  final String name;
  final int? distributorId;

  String get label => '$code · $name';

  factory SiPick.fromJson(Map<String, dynamic> j) => SiPick(
        id: int.tryParse(_s(j['id'])) ?? 0,
        code: _s(j['code']),
        name: _s(j['name']),
        distributorId: int.tryParse(_s(j['distributor_id'])),
      );
}

class SiProduct {
  const SiProduct({required this.id, required this.code, required this.name, required this.rate, required this.carton});

  final int id;
  final String code;
  final String name;

  /// দোকানের দর (TP) — কেবল দেখানো
  final String rate;

  /// এক কার্টনে কত পিস
  final String carton;

  factory SiProduct.fromJson(Map<String, dynamic> j) => SiProduct(
        id: int.tryParse(_s(j['id'])) ?? 0,
        code: _s(j['code']),
        name: _s(j['name']),
        rate: _s(j['rate']),
        carton: _s(j['carton']).isEmpty ? '1' : _s(j['carton']),
      );
}

class SiKind {
  const SiKind({required this.key, required this.label, required this.modes});

  final String key;
  final String label;
  final List<String> modes;
}

class SiSetup {
  const SiSetup({
    required this.meCode,
    required this.meName,
    required this.kinds,
    required this.methods,
    required this.reasons,
    required this.distributors,
    required this.routes,
    required this.products,
    this.fromCache = false,
  });

  final String? meCode;
  final String? meName;
  final List<SiKind> kinds;
  final Map<String, String> methods;
  final Map<String, String> reasons;
  final List<SiPick> distributors;
  final List<SiPick> routes;
  final List<SiProduct> products;

  /// নেট ছাড়া — শেষবার আসা তালিকা
  final bool fromCache;

  factory SiSetup.fromJson(Map<String, dynamic> j, {bool fromCache = false}) {
    final me = j['me'] is Map ? Map<String, dynamic>.from(j['me'] as Map) : const <String, dynamic>{};
    final kinds = j['kinds'] is Map ? Map<String, dynamic>.from(j['kinds'] as Map) : const <String, dynamic>{};
    return SiSetup(
      meCode: _sn(me['code']),
      meName: _sn(me['name']),
      kinds: [
        for (final e in kinds.entries)
          if (e.value is Map)
            SiKind(
              key: e.key,
              label: _s((e.value as Map)['label']),
              modes: [if ((e.value as Map)['modes'] is List) for (final m in (e.value as Map)['modes'] as List) m.toString()],
            ),
      ],
      methods: _labels(j['methods']),
      reasons: _labels(j['reasons']),
      distributors: [for (final d in _maps(j['distributors'])) SiPick.fromJson(d)],
      routes: [for (final r in _maps(j['routes'])) SiPick.fromJson(r)],
      products: [for (final p in _maps(j['products'])) SiProduct.fromJson(p)],
      fromCache: fromCache,
    );
  }
}

class SiEntryRow {
  const SiEntryRow({
    required this.id,
    required this.kind,
    required this.entryDate,
    required this.status,
    required this.netAmount,
    this.distributor,
    this.reference,
    this.decisionNote,
    this.editable = false,
  });

  final String id;
  final String kind;
  final String entryDate;

  /// draft · submitted · returned · rejected · approved
  final String status;
  final String netAmount;
  final String? distributor;
  final String? reference;
  final String? decisionNote;
  final bool editable;

  factory SiEntryRow.fromJson(Map<String, dynamic> j) {
    final d = j['distributor'] is Map ? Map<String, dynamic>.from(j['distributor'] as Map) : null;
    return SiEntryRow(
      id: _s(j['id']),
      kind: _s(j['kind']),
      entryDate: _s(j['entry_date']),
      status: _s(j['status']),
      netAmount: _s(j['net_amount']),
      distributor: d == null ? null : '${_s(d['code'])} · ${_s(d['name'])}',
      reference: _sn(j['reference']),
      decisionNote: _sn(j['decision_note']),
      editable: j['editable'] == true,
    );
  }
}

abstract class SiApi {
  Future<SiSetup> setup();
  Future<List<SiEntryRow>> mine({String? status});
}

class ServerSiApi implements SiApi {
  const ServerSiApi();

  @override
  Future<SiSetup> setup() async {
    try {
      final response = await ApiClient.dio.get<Map<String, dynamic>>('/sales-intel/setup');
      final data = Map<String, dynamic>.from((response.data ?? const {})['data'] as Map? ?? const {});
      await SiSetupCache.save(data);
      return SiSetup.fromJson(data);
    } catch (error) {
      // ⓘ কেবল নেট না থাকলে শেষবারের তালিকা — ৪০৩ (মডিউল বন্ধ, চাবি নেই) পুরোনো তালিকার আড়ালে লুকায় না
      if (!isNetworkError(error)) rethrow;
      final cached = await SiSetupCache.load();
      if (cached != null) return SiSetup.fromJson(cached, fromCache: true);
      rethrow;
    }
  }

  @override
  Future<List<SiEntryRow>> mine({String? status}) async {
    final response = await ApiClient.dio.get<Map<String, dynamic>>(
      '/sales-intel/entries',
      queryParameters: {if (status != null) 'status': status},
    );
    return [for (final r in _maps((response.data ?? const {})['data'])) SiEntryRow.fromJson(r)];
  }
}

/// শেষবারের তালিকা — এনক্রিপ্ট করা বাক্সে (ফোনের বাকি জমার একই তালা)
class SiSetupCache {
  const SiSetupCache._();

  static const String _boxName = 'abos_si_setup';
  static Box<Map>? _box;

  static Future<Box<Map>> _open() async => _box ??= await HiveEncryptionKey.openBox<Map>(_boxName);

  static Future<void> save(Map<String, dynamic> data) async {
    try {
      (await _open()).put('setup', {'json': jsonEncode(data)});
    } catch (_) {
      // ⓘ রাখা না গেলে কেবল নেট-ছাড়া খোলা যায় না — পর্দা থামে না
    }
  }

  static Future<Map<String, dynamic>?> load() async {
    try {
      final row = (await _open()).get('setup');
      final json = row?['json'];
      return json is String ? Map<String, dynamic>.from(jsonDecode(json) as Map) : null;
    } catch (_) {
      return null;
    }
  }
}
