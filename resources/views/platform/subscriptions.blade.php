{{-- ⭐ প্ল্যাটফর্ম › সাবস্ক্রিপশন — কে কোন প্ল্যানে, চক্র, দাম, ছাড়, শেষ বিল, বকেয়া, মেয়াদ (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $fl = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.subs.title') }}</x-slot:title>
    @include('platform._nav')
    <div class="mb-4 flex flex-wrap items-end gap-3">
        <h1 data-page-title class="text-xl font-semibold">{{ __('platform.subs.title') }}</h1>
        <div class="{{ $card }} ms-auto py-2"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.subs.mrr') }}</p><p class="text-xl font-bold"><x-ui.amount :value="$mrr" /></p></div>
    </div>
    <section class="{{ $card }}" data-platform-subscriptions>
        <form method="GET" class="mb-3 flex flex-wrap gap-2">
            <select name="plan" aria-label="{{ __('platform.col_plan') }}" class="{{ $fl }}"><option value="">{{ __('platform.bill.all') }} — {{ __('platform.col_plan') }}</option>
                @foreach (\App\Core\Platform\Models\PlatformPlan::query()->orderBy('sort')->get() as $pp)<option value="{{ $pp->id }}" @selected((string) request('plan') === (string) $pp->id)>{{ $pp->name() }}</option>@endforeach</select>
            <select name="cycle" aria-label="{{ __('platform.edit.billing_cycle') }}" class="{{ $fl }}"><option value="">{{ __('platform.bill.all') }} — {{ __('platform.edit.billing_cycle') }}</option>
                @foreach (['monthly', 'yearly'] as $cy)<option value="{{ $cy }}" @selected(request('cycle') === $cy)>{{ __('platform.edit.'.$cy) }}</option>@endforeach</select>
            <x-ui.button tone="secondary" type="submit">{{ __('platform.activity.filter') }}</x-ui.button>
        </form>
        <div class="overflow-x-auto"><table class="ui-grid w-full">
            <thead><tr><th class="{{ $th }}">{{ __('platform.col_company') }}</th><th class="{{ $th }}">{{ __('platform.col_status') }}</th><th class="{{ $th }}">{{ __('platform.col_plan') }}</th><th class="{{ $th }}">{{ __('platform.edit.billing_cycle') }}</th><th class="{{ $th }} text-right">{{ __('platform.subs.price') }}</th><th class="{{ $th }}">{{ __('platform.discount.title') }}</th><th class="{{ $th }}">{{ __('platform.subs.last_bill') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.due') }}</th><th class="{{ $th }}">{{ __('platform.subs.until') }}</th></tr></thead>
            <tbody>
            @forelse ($companies as $c)
                @php $lb = $lastBill[$c->id] ?? null; $d = $discounts[$c->id] ?? collect(); @endphp
                <tr>
                    <td class="{{ $td }}"><a class="font-medium text-(--color-link) hover:underline" href="{{ route('platform.company.show', $c) }}">{{ $c->name() }}</a></td>
                    <td class="{{ $td }}"><x-platform-status :status="(string) $c->platform_status" /></td>
                    <td class="{{ $td }}">{{ $c->platformPlan?->name() ?? '—' }}</td>
                    <td class="{{ $td }}">{{ __('platform.edit.'.($c->billing_cycle ?: 'monthly')) }}</td>
                    <td class="{{ $td }} text-right"><x-ui.amount :value="(string) ($c->monthly_price ?? $c->platformPlan?->monthly_price ?? '0')" />@if ($c->monthly_price !== null)<span class="block text-xs text-(--color-ink-muted)">{{ __('platform.subs.own') }}</span>@endif</td>
                    <td class="{{ $td }}">@foreach ($d as $dd)<span class="block text-xs">{{ $dd->kind === 'percent' ? rtrim(rtrim((string) $dd->value, '0'), '.').'%' : '৳'.$dd->value }} → {{ $dd->ends_on?->translatedFormat('j M Y') ?? '∞' }}</span>@endforeach</td>
                    <td class="{{ $td }}">@if ($lb)<a class="text-(--color-link) hover:underline" href="{{ route('platform.billing.show', $lb) }}">{{ $lb->period }}</a> <span class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.status_'.$lb->status) }}</span>@else — @endif</td>
                    <td class="{{ $td }} text-right"><x-ui.amount :value="(string) ($due[$c->id] ?? '0')" /></td>
                    <td class="{{ $td }}">@if ($c->platform_status === 'trial' && $c->trial_ends_at){{ __('platform.trial_until') }}: {{ \Illuminate\Support\Carbon::parse($c->trial_ends_at)->translatedFormat('j M Y') }}@elseif ($c->paid_until ?? null){{ __('platform.paid_until') }}: {{ \Illuminate\Support\Carbon::parse($c->paid_until)->translatedFormat('j M Y') }}@else — @endif</td>
                </tr>
            @empty
                <tr><td colspan="9" class="{{ $td }} text-(--color-ink-muted)">{{ __('platform.dash.none') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <x-ui.pager :rows="$companies" />
    </section>
    @include('platform._audit', ['actions' => ['plan', 'price', 'discount', 'discount_revoked']])
</x-layouts.app>
