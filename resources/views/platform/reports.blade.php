{{-- ⭐ প্ল্যাটফর্ম › রিপোর্ট — মাসে আয়, নতুন/বন্ধ কোম্পানি, স্বাস্থ্য-স্কোর (১৫ ডিসেম্বর ২০২৬, ধাপ D) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
    $max = max(1, (float) collect($months)->max(fn ($m) => (float) $m['billed']));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.rep.title') }}</x-slot:title>
    @include('platform._nav')
    {{-- ⭐ এক লাইনের বার: নাম · ছাঁকনি (সময়কাল, প্ল্যান, অবস্থা, স্বাস্থ্য) · খোঁজা · সাজানো · নামান/প্রিন্ট (১৬ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest'])" :facets="$filters" :density="false">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.rep.title') }}</h1></x-slot:start>
                </x-ui.toolbar>
            </form>
        </div>
    </x-ui.filter-layout>
    <div class="grid gap-4 xl:grid-cols-2">
        <section class="{{ $card }}" data-platform-revenue>
            <h2 class="mb-1 font-semibold">{{ __('platform.rep.revenue', ['n' => count($months)]) }}</h2>
            <p class="mb-3 flex gap-4 text-xs text-(--color-ink-muted)"><span><span class="inline-block size-2.5 rounded-sm bg-(--color-brand-500)/35"></span> {{ __('platform.bill.title') }}</span><span><span class="inline-block size-2.5 rounded-sm bg-(--color-brand-500)"></span> {{ __('platform.bill.paid') }}</span></p>
            <div class="flex h-44 items-end gap-1.5">
                @foreach ($months as $k => $m)
                    <div class="flex h-full flex-1 flex-col items-center justify-end" title="{{ $k }} — {{ number_format((float) $m['billed']) }} / {{ number_format((float) $m['paid']) }}">
                        <div class="relative w-full rounded-t bg-(--color-brand-500)/35" style="height: {{ round((float) $m['billed'] * 100 / $max) }}%"><div class="absolute bottom-0 w-full rounded-t bg-(--color-brand-500)" style="height: {{ (float) $m['billed'] > 0 ? round((float) $m['paid'] * 100 / (float) $m['billed']) : 0 }}%"></div></div>
                        <span class="mt-1 text-[10px] text-(--color-ink-muted)">{{ substr($k, 5) }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        <section class="{{ $card }}">
            <h2 class="mb-3 font-semibold">{{ __('platform.rep.growth') }}</h2>
            <table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">{{ __('platform.bill.period') }}</th><th class="{{ $th }} text-right">{{ __('platform.rep.opened') }}</th><th class="{{ $th }} text-right">{{ __('platform.rep.closed') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.title') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.paid') }}</th></tr></thead><tbody>
            @foreach (array_reverse($months, true) as $k => $m)
                <tr><td class="{{ $td }} tabular-nums">{{ $k }}</td><td class="{{ $td }} text-right tabular-nums">{{ $m['opened'] }}</td><td @class([$td, 'text-right tabular-nums', 'text-(--color-danger)' => $m['closed'] > 0])>{{ $m['closed'] }}</td><td class="{{ $td }} text-right"><x-ui.amount :value="$m['billed']" /></td><td class="{{ $td }} text-right"><x-ui.amount :value="$m['paid']" /></td></tr>
            @endforeach
            </tbody></table>
        </section>
        <section class="{{ $card }} xl:col-span-2" data-platform-health-score>
            <h2 class="mb-1 font-semibold">{{ __('platform.rep.health') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.rep.health_note') }}</p>
            <div class="overflow-x-auto"><table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">{{ __('platform.col_company') }}</th><th class="{{ $th }}">{{ __('platform.rep.score') }}</th><th class="{{ $th }}">{{ __('platform.sa.last_login') }}</th><th class="{{ $th }} text-right">{{ __('platform.rep.active30') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.status_overdue') }}</th></tr></thead><tbody>
            @foreach ($health as $h)
                <tr><td class="{{ $td }}"><a class="text-(--color-link) hover:underline" href="{{ route('platform.company.show', $h['company']) }}">{{ $h['company']->name() }}</a> <x-platform-status :status="(string) $h['company']->platform_status" /></td>
                    <td class="{{ $td }}"><div class="flex items-center gap-2"><div class="h-2 w-24 rounded-full bg-(--color-border)"><div @class(['h-2 rounded-full', 'bg-(--color-danger)' => $h['score'] < 40, 'bg-(--color-warning)' => $h['score'] >= 40 && $h['score'] < 70, 'bg-(--color-success)' => $h['score'] >= 70]) style="width: {{ $h['score'] }}%"></div></div><span class="font-semibold tabular-nums">{{ $h['score'] }}</span></div></td>
                    <td class="{{ $td }} text-xs">{{ $h['last']?->diffForHumans() ?? __('platform.health.never') }}</td><td class="{{ $td }} text-right tabular-nums">{{ $h['active'] }} / {{ $h['members'] }}</td><td @class([$td, 'text-right tabular-nums', 'text-(--color-danger)' => $h['late'] > 0])>{{ $h['late'] }}</td></tr>
            @endforeach
            </tbody></table></div>
        </section>
    </div>
</x-layouts.app>
