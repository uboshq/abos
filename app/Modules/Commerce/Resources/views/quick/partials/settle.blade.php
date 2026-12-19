{{-- ⭐ D7 — এক রাইডারের পাওনা মেটানো, রসিদের নম্বরসহ ([[QuickController::settle()]]); তালিকার ঘরে --}}
<form method="POST" action="{{ route('commerce.quick.settle', $rider) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    <div class="w-40"><x-ui.field name="ref" :id="'ref-'.$rider->id" :label="__('commerce::quick.ref')" maxlength="60" required /></div>
    <x-ui.button type="submit" tone="primary">{{ __('commerce::quick.settle') }}</x-ui.button>
</form>
