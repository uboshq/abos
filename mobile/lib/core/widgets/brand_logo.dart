import 'package:flutter/material.dart';

import '../config/app_channel.dart';
import 'live_logo.dart';

/// ⭐ অ্যাপের নিজের লোগো, লগইনের আগে — ABOS-এ জীবন্ত লোগো ([LiveLogo]), Managio-তে Managio-র নাম-ছাপ
/// (মালিক, ২০ ডিসেম্বর ২০২৬; [[AppChannel.isManagio]])। লগইনের পরে বারে কোম্পানির নিজের নাম-লোগো, এটা নয়।
class BrandLogo extends StatelessWidget {
  const BrandLogo({super.key, required this.width});

  final double width;

  @override
  Widget build(BuildContext context) {
    if (!AppChannel.isManagio) return LiveLogo(width: width);
    return Image.asset(
      'assets/branding/managio-wordmark.png',
      key: const ValueKey('brand-managio'),
      width: width,
      semanticLabel: AppChannel.appName,
      errorBuilder: (_, __, ___) => Text(AppChannel.appName,
          style: TextStyle(fontSize: width / 6, fontWeight: FontWeight.w800, color: const Color(0xFF0B2A31))),
    );
  }
}
