import 'dart:io' show Platform;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/auth/app_passkey.dart';
import '../../core/auth/auth_exceptions.dart';
import '../../core/auth/auth_state.dart';
import '../../core/auth/token_storage.dart';
import '../../core/theme/app_colors.dart';

/// ⭐ "আমি" পাতার "আঙুলের ছাপ" সারি — অ্যাপ PIN-এর ঠিক নিচে (মালিকের ok, ৯ ডিসেম্বর ২০২৬; নমুনা "ফোনে আঙুলের ছাপ চালু
/// করা")। চাপলে আগে পাসওয়ার্ড আবার, তারপর Android-এর নিজের আঙুলের জানালা, শেষে সারিতে "চালু ✓"। চালু থাকলে চাপলে বন্ধ
/// করা যায় — কেবল এই ফোনের চিহ্ন মোছে; পুরো চাবি সরাতে ওয়েবের প্রোফাইল, আগের মতো।
/// ⓘ আঙুলের ছাপ কখনো ABOS-এ যায় না — আঙুল দেখে ফোন নিজে।
class PasskeyTile extends ConsumerStatefulWidget {
  const PasskeyTile({super.key, this.passkeyHere, this.forget, this.add, this.isAndroid});

  /// Seams — a test must not touch the keystore, the server or the Android window.
  final Future<bool> Function()? passkeyHere;
  final Future<void> Function()? forget;
  final Future<void> Function(String password)? add;
  final bool? isAndroid;

  @override
  ConsumerState<PasskeyTile> createState() => _PasskeyTileState();
}

class _PasskeyTileState extends ConsumerState<PasskeyTile> {
  static const _subtitleOff = 'এই ফোনে আঙুল দিয়ে লগইন চালু করুন';
  static const _subtitleOn = 'এই ফোনে চালু · চাপলে বন্ধ করুন';
  static const _done = 'আঙুলের ছাপ চালু হলো — পরের বার লগইনের পাতায় আঙুলের আইকন চাপুন';
  static const _notHere = 'এটি এখনো চালু হয়নি — এখন কাজ করে না';

  bool _on = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    bool here;
    try {
      here = await (widget.passkeyHere ?? TokenStorage.instance.passkeyHere)();
    } catch (_) {
      // ⓘ ফোনের তালা-ঘর পড়া না গেলে "চালু নয়" — চালু দেখিয়ে ভুল আশা দেওয়ার চেয়ে আবার চালু করতে বলা ভালো
      here = false;
    }
    if (mounted) setState(() => _on = here);
  }

  void _say(String text) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));

  Future<void> _tap() async {
    if (_on) {
      await _turnOff();
      return;
    }
    // ⓘ iOS-এ এখনো নেই (Swift লেখা হয়নি) — সারি থাকে, চাপলে একই "চালু হয়নি" কথা (মালিক: কিছু পর্দা ছাড়ে না)
    if (!(widget.isAndroid ?? Platform.isAndroid)) {
      _say(_notHere);
      return;
    }
    final added = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _PasswordSheet(
        add: widget.add ?? (password) => ref.read(authStateProvider.notifier).addPasskeyHere(password: password),
      ),
    );
    if (added == true && mounted) {
      setState(() => _on = true);
      _say(_done);
    }
  }

  Future<void> _turnOff() async {
    final yes = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('এই ফোনে আঙুলের ছাপ বন্ধ করবেন?'),
        content: const Text('পরের বার লগইনের পাতায় আঙুলের আইকন ঝাপসা থাকবে। আবার চালু করতে এই সারিতেই চাপুন।'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('না')),
          FilledButton(
            key: const ValueKey('passkey-off-yes'),
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('বন্ধ করুন'),
          ),
        ],
      ),
    );
    if (yes != true) return;
    await (widget.forget ?? () => TokenStorage.instance.markPasskeyHere(false))();
    if (mounted) setState(() => _on = false);
  }

  @override
  Widget build(BuildContext context) => Card(
        child: ListTile(
          key: const ValueKey('me-passkey'),
          leading: const Icon(Icons.fingerprint),
          title: const Text('আঙুলের ছাপ'),
          subtitle: Text(_on ? _subtitleOn : _subtitleOff),
          trailing: _on
              ? Container(
                  key: const ValueKey('me-passkey-on'),
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(
                    color: AppColors.successSurface,
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: const Text('চালু ✓',
                      style: TextStyle(color: AppColors.success, fontSize: 12, fontWeight: FontWeight.w700)),
                )
              : const Icon(Icons.chevron_right),
          onTap: _tap,
        ),
      );
}

/// নমুনার পর্দা ২ — "নিশ্চিত করতে আপনার পাসওয়ার্ড আবার দিন। তারপর ফোন আঙুল চাইবে।"
class _PasswordSheet extends StatefulWidget {
  const _PasswordSheet({required this.add});

  final Future<void> Function(String password) add;

  @override
  State<_PasswordSheet> createState() => _PasswordSheetState();
}

class _PasswordSheetState extends State<_PasswordSheet> {
  final _password = TextEditingController();
  bool _busy = false;
  bool _visible = false;
  String? _error;

  @override
  void dispose() {
    _password.dispose();
    super.dispose();
  }

  Future<void> _go() async {
    if (_password.text.isEmpty) {
      setState(() => _error = 'পাসওয়ার্ড দিন');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.add(_password.text);
      if (mounted) Navigator.of(context).pop(true);
    } on PasskeyCancelled {
      // মানুষ নিজে ফোনের জানালা বাতিল করলেন — কিছু বলার নেই, পাতা খোলা থাকে
    } on AuthFailure catch (failure) {
      if (mounted) setState(() => _error = failure.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.fromLTRB(18, 0, 18, 22 + MediaQuery.viewInsetsOf(context).bottom),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('এই ফোনে আঙুলের ছাপ চালু করুন', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700)),
            const SizedBox(height: 6),
            const Text('নিশ্চিত করতে আপনার পাসওয়ার্ড আবার দিন। তারপর ফোন আঙুল চাইবে।',
                style: TextStyle(fontSize: 13, color: AppColors.onSurfaceMuted, height: 1.6)),
            const SizedBox(height: 14),
            TextField(
              key: const ValueKey('passkey-password'),
              controller: _password,
              obscureText: !_visible,
              autofocus: true,
              autofillHints: const [AutofillHints.password],
              textInputAction: TextInputAction.done,
              onSubmitted: (_) {
                if (!_busy) _go();
              },
              decoration: InputDecoration(
                labelText: 'পাসওয়ার্ড',
                prefixIcon: const Icon(Icons.lock_outline),
                errorText: _error,
                suffixIcon: IconButton(
                  tooltip: _visible ? 'পাসওয়ার্ড লুকান' : 'পাসওয়ার্ড দেখুন',
                  icon: Icon(_visible ? Icons.visibility_off_outlined : Icons.visibility_outlined),
                  onPressed: () => setState(() => _visible = !_visible),
                ),
              ),
            ),
            const SizedBox(height: 14),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: _busy ? null : () => Navigator.of(context).pop(false),
                    child: const Text('বাতিল'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: FilledButton(
                    key: const ValueKey('passkey-add'),
                    onPressed: _busy ? null : _go,
                    child: _busy
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                        : const Text('চালু করুন'),
                  ),
                ),
              ],
            ),
          ],
        ),
      );
}
