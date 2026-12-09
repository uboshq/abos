import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/auth/app_pin.dart';
import '../../core/widgets/live_logo.dart';

/// ⭐ অ্যাপ PIN-এর পর্দা — লগইনের বাক্সের একই গড়ন: সাদা বাক্স, চারদিকে সোনালি ঢালের পাড়, জীবন্ত লোগো (মালিক,
/// ১ নভেম্বর ২০২৬, 8fcc2ecea; লগইনের নমুনা ৭ ডিসেম্বর ২০২৬, পর্দা ২৩)।
///
/// <ul>
///   <li>[PinGateView] — সংরক্ষিত সেশনে অ্যাপ খুললে "PIN দিন"; আর এইমাত্র পাসওয়ার্ডে ঢুকলে একবার "এই ফোনে PIN বসাবেন?"</li>
///   <li>[AppPinSettingsScreen] — আমার পাতা › অ্যাপ PIN: বসানো, বদল, সরানো</li>
/// </ul>
class _Palette {
  static const page = Color(0xFFEEF5F7);
  static const ink = Color(0xFF0B2A31);
  static const muted = Color(0xFF5B7B83);
  static const border = Color(0xFFD6E4E8);
  static const link = Color(0xFF0A8FAE);
  static const danger = Color(0xFFB42318);
  static const dangerSurface = Color(0xFFFEF3F2);
  static const ok = Color(0xFF067647);
}

/// লগইনের বাক্সের সোনালি পাড় আর সাদা ভিতর
class PinCard extends StatelessWidget {
  const PinCard({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 400),
        child: Container(
          key: const ValueKey('pin-gold-rim'),
          padding: const EdgeInsets.all(3),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(26),
            gradient: const LinearGradient(
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
              colors: [Color(0xFFB88A00), Color(0xFFF5B800), Color(0xFFFFD54F)],
              stops: [0, .5, 1],
            ),
            boxShadow: const [BoxShadow(color: Color(0x290B3C48), blurRadius: 70, offset: Offset(0, 30))],
          ),
          child: Container(
            padding: const EdgeInsets.fromLTRB(22, 24, 22, 18),
            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(23)),
            child: child,
          ),
        ),
      );
}

InputDecoration _field(String label, IconData icon) {
  OutlineInputBorder edge(Color color, [double width = 1]) =>
      OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide(color: color, width: width));
  return InputDecoration(
    labelText: label,
    labelStyle: const TextStyle(color: _Palette.muted, fontSize: 15),
    prefixIcon: Icon(icon, color: _Palette.muted),
    filled: true,
    fillColor: Colors.white,
    counterText: '',
    constraints: const BoxConstraints(minHeight: 54),
    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
    enabledBorder: edge(_Palette.border),
    disabledBorder: edge(_Palette.border),
    focusedBorder: edge(_Palette.link, 1.5),
    errorBorder: edge(_Palette.danger),
    focusedErrorBorder: edge(_Palette.danger, 1.5),
  );
}

Widget _pinField({
  required Key key,
  required TextEditingController controller,
  required String label,
  bool enabled = true,
  bool autofocus = false,
  ValueChanged<String>? onChanged,
  ValueChanged<String>? onSubmitted,
}) =>
    TextField(
      key: key,
      controller: controller,
      enabled: enabled,
      autofocus: autofocus,
      obscureText: true,
      obscuringCharacter: '●',
      keyboardType: TextInputType.number,
      maxLength: AppPinRules.digits,
      textAlign: TextAlign.center,
      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
      autofillHints: const <String>[],
      enableSuggestions: false,
      autocorrect: false,
      style: const TextStyle(fontSize: 24, letterSpacing: 12, color: _Palette.ink),
      decoration: _field(label, Icons.pin_outlined),
      onChanged: onChanged,
      onSubmitted: onSubmitted,
    );

Widget _errorBox(String text, {Key? key}) => Semantics(
      liveRegion: true,
      child: Container(
        key: key,
        padding: const EdgeInsets.all(10),
        decoration: BoxDecoration(color: _Palette.dangerSurface, borderRadius: BorderRadius.circular(12)),
        child: Text(text, style: const TextStyle(color: _Palette.danger, fontSize: 13)),
      ),
    );

ButtonStyle get _primary => FilledButton.styleFrom(
      backgroundColor: _Palette.ink,
      foregroundColor: Colors.white,
      disabledBackgroundColor: _Palette.ink.withValues(alpha: 0.6),
      minimumSize: const Size.fromHeight(56),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
      textStyle: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
    );

/// ⭐ অ্যাপের উপরে PIN-এর পর্দা — [AppLockGate]-এর মতো উপরে বসে, নিচের অ্যাপ অক্ষত থাকে আর স্ক্রিন-রিডারের কাছে বন্ধ।
class PinGateView extends StatefulWidget {
  const PinGateView({
    super.key,
    required this.gate,
    required this.offer,
    required this.child,
    required this.onForgot,
    required this.onSetNow,
    required this.onLater,
  });

  final PinGate gate;

  /// এইমাত্র পাসওয়ার্ডে ঢুকলেন, এই ফোনে PIN নেই, আগে জিজ্ঞেস হয়নি — তখন সত্যি
  final ValueNotifier<bool> offer;
  final Widget child;

  /// "PIN ভুলে গেছেন?" — লগআউট, পাসওয়ার্ডের পর্দা
  final VoidCallback onForgot;
  final VoidCallback onSetNow;
  final VoidCallback onLater;

  @override
  State<PinGateView> createState() => _PinGateViewState();
}

class _PinGateViewState extends State<PinGateView> {
  final _pin = TextEditingController();

  @override
  void initState() {
    super.initState();
    widget.gate.addListener(_changed);
    widget.offer.addListener(_changed);
  }

  @override
  void dispose() {
    widget.gate.removeListener(_changed);
    widget.offer.removeListener(_changed);
    _pin.dispose();
    super.dispose();
  }

  void _changed() {
    if (!widget.gate.asking || widget.gate.error != null) _pin.clear();
    if (mounted) setState(() {});
  }

  Future<void> _submit() => widget.gate.submit(_pin.text);

  Future<void> _forgot() async {
    final yes = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('PIN ভুলে গেছেন?'),
        content: const Text('এই ফোন থেকে লগআউট হবে। পাসওয়ার্ড দিয়ে আবার লগইন করে নতুন PIN বসাতে পারবেন।'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('থাক')),
          FilledButton(
            key: const ValueKey('pin-forgot-yes'),
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('পাসওয়ার্ড দিয়ে লগইন'),
          ),
        ],
      ),
    );
    if (yes == true) widget.onForgot();
  }

  @override
  Widget build(BuildContext context) {
    final gate = widget.gate;
    final cover = gate.asking || widget.offer.value;
    return Stack(
      children: [
        ExcludeSemantics(excluding: cover, child: widget.child),
        if (cover)
          Positioned.fill(
            child: Material(
              key: ValueKey(gate.asking ? 'pin-gate' : 'pin-offer'),
              color: _Palette.page,
              child: SafeArea(
                child: LayoutBuilder(
                  builder: (context, box) => SingleChildScrollView(
                    padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
                    child: ConstrainedBox(
                      constraints: BoxConstraints(minHeight: box.maxHeight > 32 ? box.maxHeight - 32 : 0),
                      child: Center(child: PinCard(child: gate.asking ? _entry(gate) : _offer())),
                    ),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }

  Widget _entry(PinGate gate) {
    const gap = SizedBox(height: 14);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        const Center(child: LiveLogo(width: 120)),
        gap,
        const Text('PIN দিয়ে খুলুন',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700, color: _Palette.ink)),
        const Text('এই ফোনের ${AppPinRules.digits} অঙ্কের অ্যাপ PIN — ফোনে পাসওয়ার্ড জমা থাকে না',
            textAlign: TextAlign.center, style: TextStyle(fontSize: 14, color: _Palette.muted)),
        gap,
        if (gate.error != null) ...[_errorBox(gate.error!, key: const ValueKey('pin-error')), gap],
        _pinField(
          key: const ValueKey('pin-entry'),
          controller: _pin,
          label: 'অ্যাপ PIN',
          enabled: !gate.busy,
          autofocus: true,
          // ⓘ চার অঙ্ক হলেই নিজে থেকে যাচাই — বোতাম চাপতে না হয়
          onChanged: (v) {
            if (v.length == AppPinRules.digits) _submit();
          },
          onSubmitted: (_) => _submit(),
        ),
        gap,
        FilledButton(
          key: const ValueKey('pin-open'),
          style: _primary,
          onPressed: gate.busy ? null : _submit,
          child: gate.busy
              ? const SizedBox(
                  height: 22, width: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
              : const Text('খুলুন'),
        ),
        if (gate.offline)
          OutlinedButton.icon(
            key: const ValueKey('pin-step-aside'),
            onPressed: gate.stepAside,
            icon: const Icon(Icons.fingerprint),
            label: const Text('ফোনের তালা দিয়ে খুলুন'),
          ),
        TextButton(
          key: const ValueKey('pin-forgot'),
          onPressed: gate.busy ? null : _forgot,
          child: const Text('PIN ভুলে গেছেন? পাসওয়ার্ড দিয়ে লগইন',
              style: TextStyle(color: _Palette.link, fontSize: 14)),
        ),
      ],
    );
  }

  Widget _offer() {
    const gap = SizedBox(height: 14);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        const Center(child: LiveLogo(width: 120)),
        gap,
        const Text('এই ফোনে PIN বসাবেন?',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700, color: _Palette.ink)),
        const Text(
            'পরের বার পাসওয়ার্ডের বদলে ${AppPinRules.digits} অঙ্কের PIN দিয়ে খুলবে। '
            '${AppPinRules.tries} বার ভুল PIN দিলে আবার পাসওয়ার্ড লাগবে। পরে "আমার পাতা › অ্যাপ PIN" থেকেও বসানো যায়।',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 14, color: _Palette.muted)),
        gap,
        FilledButton(
          key: const ValueKey('pin-offer-yes'),
          style: _primary,
          onPressed: widget.onSetNow,
          child: const Text('PIN বসান'),
        ),
        TextButton(
          key: const ValueKey('pin-offer-later'),
          onPressed: widget.onLater,
          child: const Text('এখন নয়', style: TextStyle(color: _Palette.link, fontSize: 14)),
        ),
      ],
    );
  }
}

/// ⭐ আমার পাতা › অ্যাপ PIN — বসানো, বদল, সরানো। ⛔ বসাতে আবার পাসওয়ার্ড; সার্ভার কেবল দুই ধাপ পেরোনো ফোনে বসায়।
class AppPinSettingsScreen extends StatefulWidget {
  const AppPinSettingsScreen({super.key, this.api, this.store});

  final PinApi? api;
  final PinStore? store;

  @override
  State<AppPinSettingsScreen> createState() => _AppPinSettingsScreenState();
}

class _AppPinSettingsScreenState extends State<AppPinSettingsScreen> {
  final _pin = TextEditingController();
  final _again = TextEditingController();
  final _password = TextEditingController();

  PinApi get _api => widget.api ?? const ServerPinApi();
  PinStore get _store => widget.store ?? PinStore.instance;

  bool? _on;
  bool _busy = false;
  String? _error;
  String? _done;

  @override
  void initState() {
    super.initState();
    _store.isOn().then((on) {
      if (mounted) setState(() => _on = on);
    });
  }

  @override
  void dispose() {
    _pin.dispose();
    _again.dispose();
    _password.dispose();
    super.dispose();
  }

  String? _localProblem() {
    if (!AppPinRules.wellFormed(_pin.text)) return '${AppPinRules.digits} অঙ্কের PIN দিন।';
    if (!AppPinRules.strong(_pin.text)) return 'এত সহজ PIN নয় — ১১১১ বা ১২৩৪-এর মতো নয়, অন্য চারটা অঙ্ক দিন।';
    if (_pin.text != _again.text) return 'দুই ঘরের PIN মেলেনি।';
    if (_password.text.isEmpty) return 'পাসওয়ার্ড দিন।';
    return null;
  }

  Future<void> _save() async {
    final problem = _localProblem();
    if (problem != null) {
      setState(() {
        _error = problem;
        _done = null;
      });
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _done = null;
    });
    final answer = await _api.set(_pin.text, _password.text);
    if (!mounted) return;
    if (answer.outcome == PinOutcome.ok) {
      await _store.setOn(true);
      await _store.markOffered();
    }
    if (!mounted) return;
    setState(() {
      _busy = false;
      _password.clear();
      if (answer.outcome == PinOutcome.ok) {
        _on = true;
        _pin.clear();
        _again.clear();
        _done = 'PIN বসেছে। পরের বার এই PIN দিয়ে খুলবে।';
      } else {
        _error = _sentence(answer);
      }
    });
  }

  Future<void> _remove() async {
    final yes = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('PIN সরাবেন?'),
        content: const Text('এরপর অ্যাপ খুলতে PIN লাগবে না; ফোনের নিজের তালা থাকবে।'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('থাক')),
          FilledButton(
              key: const ValueKey('pin-remove-yes'),
              onPressed: () => Navigator.of(context).pop(true),
              child: const Text('সরান')),
        ],
      ),
    );
    if (yes != true || !mounted) return;
    setState(() {
      _busy = true;
      _error = null;
      _done = null;
    });
    final answer = await _api.remove();
    if (answer.outcome == PinOutcome.ok) await _store.setOn(false);
    if (!mounted) return;
    setState(() {
      _busy = false;
      if (answer.outcome == PinOutcome.ok) {
        _on = false;
        _done = 'PIN সরানো হয়েছে।';
      } else {
        _error = _sentence(answer);
      }
    });
  }

  static String _sentence(PinAnswer answer) => switch (answer.outcome) {
        PinOutcome.unverified => answer.message ??
            'PIN বসে কেবল দুই ধাপের যাচাই করে লগইন করা ফোনে। ওয়েবে দুই ধাপ চালু করে এই ফোনে আবার লগইন করুন।',
        PinOutcome.weak => answer.message ?? 'এত সহজ PIN নয় — অন্য চারটা অঙ্ক দিন।',
        PinOutcome.wrongPassword => 'পাসওয়ার্ড মেলেনি।',
        PinOutcome.off => answer.message ?? 'আপনার কোম্পানি অ্যাপ PIN বন্ধ রেখেছে।',
        PinOutcome.offline => 'সংযোগ নেই। ইন্টারনেট চেক করে আবার চেষ্টা করুন।',
        _ => answer.message ?? 'হলো না। কিছুক্ষণ পর আবার চেষ্টা করুন।',
      };

  @override
  Widget build(BuildContext context) {
    const gap = SizedBox(height: 14);
    final on = _on ?? false;
    return Scaffold(
      appBar: AppBar(title: const Text('অ্যাপ PIN')),
      backgroundColor: _Palette.page,
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Center(
            child: PinCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(on ? 'এই ফোনে PIN চালু' : 'এই ফোনে PIN নেই',
                      key: const ValueKey('pin-state'),
                      textAlign: TextAlign.center,
                      style: TextStyle(
                          fontSize: 18, fontWeight: FontWeight.w700, color: on ? _Palette.ok : _Palette.ink)),
                  const Text(
                      '${AppPinRules.digits} অঙ্ক · ${AppPinRules.tries} বার ভুল দিলে আবার পাসওয়ার্ড · PIN কেবল সার্ভারে যাচাই হয়',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 13, color: _Palette.muted)),
                  gap,
                  if (_error != null) ...[_errorBox(_error!, key: const ValueKey('pin-settings-error')), gap],
                  if (_done != null) ...[
                    Semantics(
                      liveRegion: true,
                      child: Text(_done!,
                          key: const ValueKey('pin-settings-done'),
                          style: const TextStyle(color: _Palette.ok, fontSize: 14)),
                    ),
                    gap,
                  ],
                  _pinField(
                      key: const ValueKey('pin-new'),
                      controller: _pin,
                      label: on ? 'নতুন PIN' : 'PIN',
                      enabled: !_busy),
                  gap,
                  _pinField(key: const ValueKey('pin-again'), controller: _again, label: 'আবার একই PIN', enabled: !_busy),
                  gap,
                  TextField(
                    key: const ValueKey('pin-password'),
                    controller: _password,
                    enabled: !_busy,
                    obscureText: true,
                    autofillHints: const [AutofillHints.password],
                    style: const TextStyle(fontSize: 17, color: _Palette.ink),
                    decoration: _field('পাসওয়ার্ড (আবার)', Icons.lock_outline),
                    onSubmitted: (_) => _save(),
                  ),
                  gap,
                  FilledButton(
                    key: const ValueKey('pin-save'),
                    style: _primary,
                    onPressed: _busy ? null : _save,
                    child: Text(on ? 'PIN বদলান' : 'PIN বসান'),
                  ),
                  if (on)
                    TextButton(
                      key: const ValueKey('pin-remove'),
                      onPressed: _busy ? null : _remove,
                      child: const Text('PIN সরান', style: TextStyle(color: _Palette.danger)),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
