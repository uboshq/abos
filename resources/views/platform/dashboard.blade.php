{{-- ⭐ প্ল্যাটফর্ম › ড্যাশবোর্ড — কোম্পানি, অনুরোধ, ট্রায়াল শেষ, এই মাসের বিল/আদায়/বকেয়া, মেয়াদ পেরোনো বিল, শেষ কাজ (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
    $label = fn (string $a) => \Illuminate\Support\Facades\Lang::has('platform.event.'.$a) ? __('platform.event.'.$a) : $a;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.title') }} — {{ __('platform.dashboard') }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-platform-dash-kpis data-figures>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.dash.billed') }}</p><p class="text-2xl font-bold"><x-ui.amount :value="$monthBilled" /></p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.dash.paid') }}</p><p class="text-2xl font-bold text-(--color-success)"><x-ui.amount :value="$monthPaid" /></p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.dash.due') }}</p><p class="text-2xl font-bold"><x-ui.amount :value="$due" /></p></div>
        <a href="{{ route('platform.index') }}" class="{{ $card }} block hover:border-(--color-link)"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.dash.pending') }}</p><p class="text-2xl font-bold text-(--color-badge-pending-ink)">{{ $pending }}</p></a>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }}" data-platform-dash-status>
            <h2 class="mb-3 font-semibold">{{ __('platform.dash.companies') }}</h2>
            @forelse ($byStatus as $s => $n)
                <div class="flex items-center justify-between border-b border-(--color-border) py-1.5 text-sm"><x-platform-status :status="(string) $s" /><span class="font-semibold tabular-nums">{{ $n }}</span></div>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>
            @endforelse
        </section>

        <section class="{{ $card }}" data-platform-dash-overdue>
            <h2 class="mb-3 font-semibold text-(--color-danger)">{{ __('platform.dash.overdue') }}</h2>
            @forelse ($overdue as $inv)
                <a href="{{ route('platform.billing.show', $inv) }}" class="flex items-center justify-between border-b border-(--color-border) py-1.5 text-sm hover:underline"><span>{{ $inv->company?->name() }} <span class="text-xs text-(--color-ink-muted)">{{ $inv->number }}</span></span><x-ui.amount :value="$inv->due()" /></a>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>
            @endforelse
        </section>

        <section class="{{ $card }}" data-platform-dash-trials>
            <h2 class="mb-3 font-semibold">{{ __('platform.dash.trials') }}</h2>
            @forelse ($trialsEnding as $c)
                <a href="{{ route('platform.company.show', $c) }}" class="flex items-center justify-between border-b border-(--color-border) py-1.5 text-sm hover:underline"><span>{{ $c->name() }}</span><span class="tabular-nums text-(--color-ink-muted)">{{ \Illuminate\Support\Carbon::parse($c->trial_ends_at)->translatedFormat('j M') }}</span></a>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>
            @endforelse
        </section>

        <section class="{{ $card }} lg:col-span-3" data-platform-dash-recent>
            <div class="mb-3 flex items-center"><h2 class="font-semibold">{{ __('platform.dash.recent') }}</h2><a class="ms-auto text-sm text-(--color-link) hover:underline" href="{{ route('platform.activity.index') }}">{{ __('platform.dash.all_activity') }} →</a></div>
            @if ($recent->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>
            @else
                <table class="ui-grid w-full">
                    <thead><tr><th class="{{ $th }}">{{ __('platform.activity.when') }}</th><th class="{{ $th }}">{{ __('platform.activity.who') }}</th><th class="{{ $th }}">{{ __('platform.activity.company') }}</th><th class="{{ $th }}">{{ __('platform.activity.what') }}</th><th class="{{ $th }}">{{ __('platform.activity.change') }}</th></tr></thead>
                    <tbody>
                    @foreach ($recent as $e)
                        <tr @class(['bg-(--color-danger)/5' => $e->major])><td class="{{ $td }} whitespace-nowrap tabular-nums">{{ $e->created_at?->translatedFormat('j M, g:i A') }}</td><td class="{{ $td }}">{{ $e->user?->name ?? __('platform.activity.system') }}</td><td class="{{ $td }}">{{ $e->company?->name() ?? '—' }}</td>
                            <td @class([$td, 'font-semibold text-(--color-danger)' => $e->major])>{{ $label((string) $e->action) }}@if ($e->field) <span class="text-xs font-normal text-(--color-ink-muted)">· {{ $e->field }}</span>@endif</td>
                            <td class="{{ $td }}">{{ \Illuminate\Support\Str::limit((string) $e->before, 40) }} → {{ \Illuminate\Support\Str::limit((string) $e->after, 40) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
