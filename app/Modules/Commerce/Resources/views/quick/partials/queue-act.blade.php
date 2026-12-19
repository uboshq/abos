{{-- ⭐ D7 — তোলার সারির কাজ: তোলা শুরু, তোলা শেষ, রাইডারকে দেওয়া ([[QuickController]]); তালিকার ঘরে --}}
@if ($o->status->value === 'placed')
    <div class="flex flex-wrap gap-2">
        @if ($o->pick_started_at === null)
            <form method="POST" action="{{ route('commerce.quick.pick_start', $o) }}">@csrf<x-ui.button type="submit" tone="secondary">{{ __('commerce::quick.start_pick') }}</x-ui.button></form>
        @endif
        <form method="POST" action="{{ route('commerce.quick.pick_done', $o) }}">@csrf<x-ui.button type="submit" tone="primary">{{ __('commerce::quick.done_pick') }}</x-ui.button></form>
    </div>
@else
    <form method="POST" action="{{ route('commerce.quick.dispatch', $o) }}" class="flex flex-wrap items-end gap-2">
        @csrf
        <x-ui.select name="rider_id" :id="'rider-'.$o->id" :label="__('commerce::quick.rider')" placeholder="—" required
                     :options="$riders->filter(fn ($r) => $r->hub_id === null || (int) $r->hub_id === (int) $o->hub_id)->mapWithKeys(fn ($r) => [$r->id => $r->name])->all()" />
        <x-ui.button type="submit" tone="primary">{{ __('commerce::quick.send') }}</x-ui.button>
    </form>
@endif
