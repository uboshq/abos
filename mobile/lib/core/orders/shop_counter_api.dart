import '../api_client/api_client.dart';

/// ⭐ ফোনের কাউন্টার — সার্ভারের `/sales/pos` (ওয়েবের একই PosService; মালিক, ২০ ডিসেম্বর ২০২৬)।
class ShopCounterSetup {
  const ShopCounterSetup({
    required this.shiftOpen,
    required this.methods,
    required this.serialProducts,
    this.topProducts = const [],
  });

  final bool shiftOpen;
  final List<ShopPayMethod> methods;

  /// IMEI/সিরিয়াল লাগে এমন পণ্যের public_id — পরিমাণ যতটা, নম্বরও ততটা।
  final Set<String> serialProducts;

  /// এই শাখার গত ৩০ দিনে বেশি বিক্রির পণ্য (public_id, বেশি থেকে কম) — কাউন্টারের উপরের ছোট বোতাম।
  final List<String> topProducts;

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
        topProducts: ((j['topProducts'] as List?) ?? const []).map((e) => '$e').toList(growable: false),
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

  /// সারির ছাড় (টাকায়, পুরো সারিতে) — সীমা ছাড়ালে সার্ভারের একই অনুমোদন-পাহারা।
  double discount = 0;

  final String productId;
  final String name;
  double rate;
  double qty;
  final List<String> serials;

  double get gross => rate * qty;

  double get amount => gross - discount;

  Map<String, dynamic> toJson() => {
        'product': productId,
        'qty': qty,
        'rate': rate,
        if (discount > 0) 'discount': discount.toStringAsFixed(2),
        if (serials.isNotEmpty) 'serials': serials,
      };
}

/// টাকার একটা ভাগ — [method] null = নগদ টাকা (হাতে পাওয়া; মোটের বেশি হলে বাকিটা ফেরত)।
class ShopPayment {
  ShopPayment({this.method, required this.amount, this.reference = ''});

  final ShopPayMethod? method;
  double amount;
  String reference;

  bool get isCash => method == null;

  Map<String, dynamic> toJson() => {
        'method': method?.id,
        'amount': amount.toStringAsFixed(2),
        if (reference.trim().isNotEmpty) 'reference': reference.trim(),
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

  /// [payments] — ভাগ করে নেওয়া টাকা (সর্বোচ্চ ৫); খালি = সবটা বাকিতে (নামের গ্রাহক, সার্ভারের ঋণসীমা-পাহারা)।
  Future<ShopCounterBill> sell({
    required List<ShopCounterLine> lines,
    String? customerId,
    required List<ShopPayment> payments,
  }) async {
    final r = await ApiClient.dio.post<Map<String, dynamic>>('/sales/pos', data: {
      if (customerId != null) 'customer': customerId,
      'lines': [for (final l in lines) l.toJson()],
      'payments': payments.isEmpty
          ? [
              {'method': null, 'amount': '0.00'}
            ]
          : [for (final p in payments) p.toJson()],
    });
    return ShopCounterBill.fromJson(r.data ?? const {});
  }
}

/// ⭐ দিন শেষের হিসাব — নিজের খোলা কাউন্টার (`/sales/pos/day`)। ড্রয়ারে কত থাকার কথা কেবল [full] হলে।
class ShopDay {
  const ShopDay({
    required this.open,
    required this.notes,
    this.till = '',
    this.since,
    this.bills = 0,
    this.full = false,
    this.opening,
    this.cashIn,
    this.cashOut,
    this.expected,
  });

  final bool open;
  final List<int> notes;
  final String till;
  final String? since;
  final int bills;
  final bool full;
  final String? opening;
  final String? cashIn;
  final String? cashOut;
  final String? expected;

  factory ShopDay.fromJson(Map<String, dynamic> j) => ShopDay(
        open: j['open'] == true,
        notes: ((j['notes'] as List?) ?? const []).map((e) => int.tryParse('$e') ?? 0).where((n) => n > 0).toList(),
        till: '${j['till'] ?? ''}',
        since: j['since']?.toString(),
        bills: int.tryParse('${j['bills'] ?? 0}') ?? 0,
        full: j['full'] == true,
        opening: j['opening']?.toString(),
        cashIn: j['cashIn']?.toString(),
        cashOut: j['cashOut']?.toString(),
        expected: j['expected']?.toString(),
      );
}

class ShopDayClosed {
  const ShopDayClosed({required this.counted, required this.expected, required this.difference, required this.bills});

  final String counted;
  final String expected;
  final String difference;
  final int bills;

  factory ShopDayClosed.fromJson(Map<String, dynamic> j) => ShopDayClosed(
        counted: '${j['counted'] ?? '0'}',
        expected: '${j['expected'] ?? '0'}',
        difference: '${j['difference'] ?? '0'}',
        bills: int.tryParse('${j['bills'] ?? 0}') ?? 0,
      );
}

class ShopDayApi {
  const ShopDayApi();

  Future<ShopDay> load() async {
    final r = await ApiClient.dio.get<Map<String, dynamic>>('/sales/pos/day');
    return ShopDay.fromJson(r.data ?? const {});
  }

  /// [notes] = নোট → কয়টা।
  Future<ShopDayClosed> close(Map<int, int> notes, {String? narration}) async {
    final r = await ApiClient.dio.post<Map<String, dynamic>>('/sales/pos/day/close', data: {
      'notes': {for (final e in notes.entries) '${e.key}': e.value},
      if (narration != null && narration.trim().isNotEmpty) 'narration': narration.trim(),
    });
    return ShopDayClosed.fromJson(r.data ?? const {});
  }
}
