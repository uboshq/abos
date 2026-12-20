import '../api_client/api_client.dart';

/// ⭐ ফোনের কাউন্টার — সার্ভারের `/sales/pos` (ওয়েবের একই PosService; মালিক, ২০ ডিসেম্বর ২০২৬)।
class ShopCounterSetup {
  const ShopCounterSetup({required this.shiftOpen, required this.methods, required this.serialProducts});

  final bool shiftOpen;
  final List<ShopPayMethod> methods;

  /// IMEI/সিরিয়াল লাগে এমন পণ্যের public_id — পরিমাণ যতটা, নম্বরও ততটা।
  final Set<String> serialProducts;

  factory ShopCounterSetup.fromJson(Map<String, dynamic> j) => ShopCounterSetup(
        shiftOpen: j['shiftOpen'] == true,
        methods: ((j['methods'] as List?) ?? const [])
            .whereType<Map>()
            .map((m) => ShopPayMethod(
                  id: '${m['id'] ?? ''}',
                  name: '${m['name'] ?? ''}',
                  kind: '${m['kind'] ?? ''}',
                  needsReference: m['needsReference'] == true,
                ))
            .where((m) => m.id.isNotEmpty)
            .toList(growable: false),
        serialProducts: ((j['serialProducts'] as List?) ?? const []).map((e) => '$e').toSet(),
      );
}

class ShopPayMethod {
  const ShopPayMethod({required this.id, required this.name, required this.kind, this.needsReference = false});

  final String id;
  final String name;
  final String kind;
  final bool needsReference;
}

class ShopCounterLine {
  ShopCounterLine({required this.productId, required this.name, required this.rate, this.qty = 1, List<String>? serials})
      : serials = serials ?? [];

  final String productId;
  final String name;
  double rate;
  double qty;
  final List<String> serials;

  double get amount => rate * qty;

  Map<String, dynamic> toJson() => {
        'product': productId,
        'qty': qty,
        'rate': rate,
        if (serials.isNotEmpty) 'serials': serials,
      };
}

class ShopCounterBill {
  const ShopCounterBill({required this.id, required this.no, required this.total, required this.change});

  final String id;
  final String no;
  final String total;
  final String change;

  factory ShopCounterBill.fromJson(Map<String, dynamic> j) => ShopCounterBill(
        id: '${j['id'] ?? ''}',
        no: '${j['no'] ?? ''}',
        total: '${j['total'] ?? '0'}',
        change: '${j['change'] ?? '0'}',
      );
}

class ShopCounterApi {
  const ShopCounterApi();

  Future<ShopCounterSetup> setup() async {
    final r = await ApiClient.dio.get<Map<String, dynamic>>('/sales/pos/setup');
    return ShopCounterSetup.fromJson(r.data ?? const {});
  }

  /// [methodId] null = নগদ। [received] = হাতে পাওয়া টাকা (নগদে মোটের বেশি হলে বাকিটা ফেরত)।
  Future<ShopCounterBill> sell({
    required List<ShopCounterLine> lines,
    String? customerId,
    String? methodId,
    required double received,
    String? reference,
  }) async {
    final r = await ApiClient.dio.post<Map<String, dynamic>>('/sales/pos', data: {
      if (customerId != null) 'customer': customerId,
      'lines': [for (final l in lines) l.toJson()],
      'payments': [
        {
          'method': methodId,
          'amount': received.toStringAsFixed(2),
          if (reference != null && reference.trim().isNotEmpty) 'reference': reference.trim(),
        }
      ],
    });
    return ShopCounterBill.fromJson(r.data ?? const {});
  }
}
