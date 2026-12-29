import 'package:flutter/widgets.dart';

import '../locale/l10n.dart';
import '../records/product_record.dart';

/// ⛔ পরিমাণের একটাই নিয়ম, সব কাউন্টারে (পূর্ণ নিরীক্ষা §৯ ⚠️১০) — একক ভগ্নাংশ না নিলে পূর্ণ সংখ্যা, নিলে তিন দশমিক পর্যন্ত।
///
/// <p>বাধা থাকলে কারণ, নইলে null। ⓘ আগে নিয়মটা কেবল গুদাম-কাউন্টারে ছিল; দোকান আর কেনার কাউন্টারে শুধু +১/−১ চলত, তাই
/// আড়াই কেজি বিক্রি বা কেনাই যেত না।
String? fractionRefused(BuildContext context, ProductRecord? product, double qty) {
  if (qty <= 0 || qty == qty.roundToDouble()) return null;
  if (product == null || !product.allowsFraction) {
    return context.l10n.counterNoFraction(product?.unit ?? context.l10n.counterThisUnit);
  }
  if ((qty * 1000 - (qty * 1000).roundToDouble()).abs() > 1e-6) {
    return context.l10n.counterQtyDecimals('3');
  }
  return null;
}
