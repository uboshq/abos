{{-- ⭐ D7 — রাস্তায় থাকা রাইডারের ধাপ: বেরোলো, পৌঁছাল, পারল না (কারণসহ) ([[QuickController::step()]]); তালিকার ঘরে --}}
<form method="POST" action="{{ route('commerce.quick.step', $run) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    <div class="w-48"><x-ui.field name="note" :id="'why-'.$run->id" :label="__('commerce::quick.why')" maxlength="255" /></div>
    @if ($run->status === 'assigned')
        <x-ui.button type="submit" name="to" value="out" tone="secondary">{{ __('commerce::quick.step.out') }}</x-ui.button>
    @else
        <x-ui.button type="submit" name="to" value="delivered" tone="primary">{{ __('commerce::quick.step.delivered') }}</x-ui.button>
    @endif
    <x-ui.button type="submit" name="to" value="failed" tone="danger">{{ __('commerce::quick.step.failed') }}</x-ui.button>
</form>
