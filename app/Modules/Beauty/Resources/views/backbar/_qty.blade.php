{{-- ⓘ ব্যাকবারে কত পাঠাবেন — ফর্মটা পাতার নিচে ([[BackbarRestockController::store()]]) --}}
<input id="move-{{ $product->id }}" type="number" name="qty[{{ $product->id }}]" form="backbar-restock" min="0" step="any" aria-label="{{ __('beauty::backbar.f.move') }} — {{ $product->name() }}"
    class="w-24 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
