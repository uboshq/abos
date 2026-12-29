import 'package:flutter/widgets.dart';

/// ⛔ ডায়ালগের লেখার ঘর ডায়ালগ **সত্যিই সরে গেলে** মোছে, "সেভ" চাপলেই নয়।
///
/// <p>`showDialog` উত্তর দেয় চাপার সঙ্গে সঙ্গে, কিন্তু মিলিয়ে যাওয়ার আঁকা তখনো চলে; সেই সময়ে ঘরটা মুছলে
/// "TextEditingController was used after being disposed" — পর্দা ভাঙে (২৯ ডিসেম্বর ২০২৬, দোকান-কাউন্টার)।
class DisposeWith extends StatefulWidget {
  const DisposeWith({super.key, required this.controllers, required this.child});

  final List<ChangeNotifier> controllers;
  final Widget child;

  @override
  State<DisposeWith> createState() => _DisposeWithState();
}

class _DisposeWithState extends State<DisposeWith> {
  @override
  void dispose() {
    for (final c in widget.controllers) {
      c.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}
