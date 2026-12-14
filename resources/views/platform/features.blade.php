{{-- ⭐ প্ল্যাটফর্ম › ফিচার চালু-বন্ধ — নতুন জিনিস আগে কয়েকটা কোম্পানিতে, তারপর সবাই (১৬ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.feat.title') }}</x-slot:title>
    @include('platform._nav')
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.feat.title') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.feat.note') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }} lg:col-span-2" data-platform-features>
            @if ($features->isEmpty())<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@else
            <table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">{{ __('platform.feat.key') }}</th><th class="{{ $th }}">{{ __('platform.feat.name') }}</th><th class="{{ $th }}">{{ __('platform.feat.default') }}</th><th class="{{ $th }}">{{ __('platform.feat.own') }}</th></tr></thead><tbody>
            @foreach ($features as $f)
                <tr><td class="{{ $td }} font-mono text-xs">{{ $f->key }}</td><td class="{{ $td }}">{{ $f->name }}@if ($f->description)<span class="block text-xs text-(--color-ink-muted)">{{ $f->description }}</span>@endif</td>
                    <td class="{{ $td }}">@can('platform.plans')<form method="POST" action="{{ route('platform.features.default', $f->id) }}">@csrf<x-ui.button :tone="$f->default_on ? 'success' : 'secondary'" type="submit">{{ $f->default_on ? __('platform.feat.on_all') : __('platform.feat.off_all') }}</x-ui.button></form>@else{{ $f->default_on ? __('platform.feat.on_all') : __('platform.feat.off_all') }}@endcan</td>
                    <td class="{{ $td }} text-xs">{{ __('platform.feat.own_n', ['on' => (int) ($counts[$f->id]->on_n ?? 0), 'n' => (int) ($counts[$f->id]->n ?? 0)]) }}</td></tr>
            @endforeach
            </tbody></table>@endif
        </section>
        @can('platform.plans')
        <section class="{{ $card }}">
            <h2 class="mb-2 font-semibold">{{ __('platform.feat.new') }}</h2>
            <form method="POST" action="{{ route('platform.features.store') }}" class="space-y-2">@csrf
                <label class="block text-sm">{{ __('platform.feat.key') }}<input name="key" required maxlength="48" pattern="[A-Za-z0-9_\-]+" placeholder="new_pos_screen" class="{{ $field }} font-mono"></label>
                <label class="block text-sm">{{ __('platform.feat.name') }}<input name="name" required maxlength="191" class="{{ $field }}"></label>
                <label class="block text-sm">{{ __('platform.legal.body') }}<input name="description" maxlength="500" class="{{ $field }}"></label>
                <label class="block text-sm">{{ __('platform.feat.default') }}<select name="default_on" class="{{ $field }}"><option value="0">{{ __('platform.feat.off_all') }}</option><option value="1">{{ __('platform.feat.on_all') }}</option></select></label>
                <x-ui.button type="submit">{{ __('platform.feat.add') }}</x-ui.button>
            </form>
        </section>
        @endcan
    </div>
    @include('platform._audit', ['actions' => ['feature']])
</x-layouts.app>
