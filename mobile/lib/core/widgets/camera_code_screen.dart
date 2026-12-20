import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../locale/l10n.dart';
import '../navigation/top_bar/abos_screen_bar.dart';
import '../permissions/permission_rationale.dart';
import '../theme/app_spacing.dart';

/// ⭐ ক্যামেরায় একটা বারকোড পড়ে ফেরত দেয় — দাম-স্টক দেখা, কাউন্টারে বিক্রি আর কেনার কাউন্টার একই পর্দা ডাকে
/// (মালিক, ২০ ডিসেম্বর ২০২৬: ফোনের নিজের পর্দা)। ক্যামেরা খোলে কেবল বাংলা ব্যাখ্যার পরে ([PermissionRationale]);
/// প্রথম পড়া কোডটাই ফেরে, `Navigator.pop(code)`।
class CameraCodeScreen extends StatefulWidget {
  const CameraCodeScreen({super.key, this.isGranted});

  /// পরীক্ষার জন্য — অনুমতি আছে কি না।
  final Future<bool?> Function(AppPermission)? isGranted;

  /// খুলে একটা কোড পড়ে আনে; বাতিল হলে null।
  static Future<String?> read(BuildContext context) =>
      Navigator.of(context).push<String>(MaterialPageRoute(builder: (_) => const CameraCodeScreen()));

  @override
  State<CameraCodeScreen> createState() => _CameraCodeScreenState();
}

class _CameraCodeScreenState extends State<CameraCodeScreen> {
  final MobileScannerController _camera = MobileScannerController(detectionSpeed: DetectionSpeed.noDuplicates);
  bool _allowed = false;
  bool _declined = false;
  bool _done = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _ask());
  }

  Future<void> _ask() async {
    if (!mounted) return;
    final yes = await PermissionRationale.explainBeforeAsking(context, AppPermission.camera, isGranted: widget.isGranted);
    if (!mounted) return;
    setState(() {
      _allowed = yes;
      _declined = !yes;
    });
  }

  @override
  void dispose() {
    _camera.dispose();
    super.dispose();
  }

  void _onDetect(BarcodeCapture capture) {
    if (_done) return;
    final raw = capture.barcodes.map((b) => b.rawValue).whereType<String>().map((s) => s.trim()).where((s) => s.isNotEmpty).firstOrNull;
    if (raw == null) return;
    _done = true;
    Navigator.of(context).pop(raw);
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    return Scaffold(
      appBar: AbosScreenBar(title: l.coScanTitle),
      body: _allowed
          ? Stack(children: [
              MobileScanner(controller: _camera, onDetect: _onDetect),
              Align(
                alignment: Alignment.bottomCenter,
                child: Container(
                  width: double.infinity,
                  color: Colors.black54, // dark-ok: text over the live camera picture
                  padding: const EdgeInsets.all(AppSpacing.md),
                  child: Text(l.coScanHint,
                      textAlign: TextAlign.center,
                      style: const TextStyle(color: Colors.white, fontSize: 15)), // dark-ok
                ),
              ),
            ])
          : Center(
              child: Padding(
                padding: const EdgeInsets.all(AppSpacing.lg),
                child: _declined
                    ? Column(mainAxisSize: MainAxisSize.min, children: [
                        Text(l.coScanNoCamera, textAlign: TextAlign.center),
                        const SizedBox(height: AppSpacing.md),
                        FilledButton(key: const Key('co-scan-ask'), onPressed: _ask, child: Text(l.coScanAskCamera)),
                      ])
                    : const CircularProgressIndicator(),
              ),
            ),
    );
  }
}
