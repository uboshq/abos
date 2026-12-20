import '../api_client/api_client.dart';

/// ⭐ ফোনের কেনার কাউন্টার — সার্ভারের `/purchase/counter` (ওয়েবের দোকান-কাউন্টারের একই সেবা; ২০ ডিসেম্বর ২০২৬)।
class PurchaseCounterSetup {
  const PurchaseCounterSetup({required this.suppliers, required this.accounts, required this.serialKinds});

  final List<({String id, String name})> suppliers;
  final List<({String id, String name, bool cash})> accounts;

  /// IMEI/সিরিয়াল লাগে এমন পণ্য → 'imei' বা 'serial'।
  final Map<String, String> serialKinds;

  factory PurchaseCounterSetup.fromJson(Map<String, dynamic> j) => PurchaseCounterSetup(
        suppliers: [
          for (final s in ((j['suppliers'] as List?) ?? const []).whereType<Map>()) (id: '${s['id']}', name: '${s['name']}'),
        ],
        accounts: [
          for (final a in ((j['moneyAccounts'] as List?) ?? const []).whereType<Map>())
            (id: '${a['id']}', name: '${a['name']}', cash: a['cash'] == true),
        ],
        serialKinds: {
          for (final p in ((j['serialProducts'] as List?) ?? const []).whereType<Map>()) '${p['id']}': '${p['kind']}',
        },
      );
}

class PurchaseCounterLine {
  PurchaseCounterLine({required this.productId, required this.name, required this.rate, required this.salesPrice, this.qty = 1})
      : serials = [];

  final String productId;
  final String name;
  double rate;
  double salesPrice;
  double qty;
  final List<String> serials;

  double get amount => rate * qty;

  Map<String, dynamic> toJson() => {
        'product': productId,
        'qty': qty,
        'rate': rate,
        'sales_price': salesPrice,
        if (serials.isNotEmpty) 'serials': serials,
      };
}

class PurchaseCounterResult {
  const PurchaseCounterResult({required this.held, required this.no, this.id, this.total, this.message});

  final bool held;
  final String no;
  final String? id;
  final String? total;
  final String? message;

  factory PurchaseCounterResult.fromJson(Map<String, dynamic> j) => PurchaseCounterResult(
        held: j['held'] == true,
        no: '${j['no'] ?? ''}',
        id: j['id']?.toString(),
        total: j['total']?.toString(),
        message: j['message']?.toString(),
      );
}

class PurchaseCounterApi {
  const PurchaseCounterApi();

  Future<PurchaseCounterSetup> setup() async {
    final r = await ApiClient.dio.get<Map<String, dynamic>>('/purchase/counter/setup');
    return PurchaseCounterSetup.fromJson(r.data ?? const {});
  }

  Future<PurchaseCounterResult> save({
    required String supplierId,
    required List<PurchaseCounterLine> lines,
    String? billNo,
    double paidNow = 0,
    String? paidFrom,
  }) async {
    final r = await ApiClient.dio.post<Map<String, dynamic>>('/purchase/counter', data: {
      'supplier': supplierId,
      if (billNo != null && billNo.trim().isNotEmpty) 'bill_no': billNo.trim(),
      'lines': [for (final l in lines) l.toJson()],
      if (paidNow > 0) 'paid_now': paidNow.toStringAsFixed(2),
      if (paidNow > 0 && paidFrom != null) 'paid_from': paidFrom,
    });
    return PurchaseCounterResult.fromJson(r.data ?? const {});
  }
}
