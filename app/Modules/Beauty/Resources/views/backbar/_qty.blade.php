{{-- ⓘ ব্যাকবারে কত পাঠাবেন — ফর্মটা পাতার নিচে ([[BackbarRestockController::store()]]) --}}
<div class="w-24 [&_label]:sr-only">
    <x-ui.field :id="'move-'.$product->id" type="number" :name="'qty['.$product->id.']'" form="backbar-restock" min="0" step="any" numeric :label="__('beauty::backbar.f.move').' — '.$product->name()" />
</div>
