{{-- ⭐ প্ল্যাটফর্ম › সার্ভারের স্বাস্থ্য — ব্যাকআপ, ডিস্ক, পটভূমির কাজ (১৫ ডিসেম্বর ২০২৬, ধাপ B) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
    $gb = fn ($b) => $b === null ? '—' : number_format($b / 1073741824, 1).' GB';
    $freePct = $diskFree && $diskTotal ? (int) round($diskFree * 100 / $diskTotal) : null;
    $stale = ! $lastOk || \Illuminate\Support\Carbon::parse($lastOk->finished_at ?? $lastOk->created_at)->lt(now()->subHours(26));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.health.title') }}</x-slot:title>
    @include('platform._nav')
    <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :facets="$filters" :density="false" :export="false" :share="false">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.health.title') }}</h1></x-slot:start>
                </x-ui.toolbar>
            </form>
        </div>
    </x-ui.filter-layout>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-platform-health data-figures>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.health.last_backup') }}</p>
            <p @class(['text-lg font-bold', 'text-(--color-danger)' => $stale, 'text-(--color-success)' => ! $stale])>{{ $lastOk ? \Illuminate\Support\Carbon::parse($lastOk->finished_at ?? $lastOk->created_at)->diffForHumans() : __('platform.health.never') }}</p>
            <p class="text-xs text-(--color-ink-muted)">{{ $mirror ? __('platform.health.mirror_on') : __('platform.health.mirror_off') }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.health.disk') }}</p>
            <p @class(['text-lg font-bold', 'text-(--color-danger)' => $freePct !== null && $freePct < 10])>{{ $gb($diskFree) }} / {{ $gb($diskTotal) }}</p>@if ($freePct !== null)<p class="text-xs text-(--color-ink-muted)">{{ __('platform.health.free_pct', ['n' => $freePct]) }}</p>@endif</div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.health.jobs') }}</p>
            <p class="text-lg font-bold">{{ $queued ?? '—' }} · <span @class(['text-(--color-danger)' => ($failedJobs ?? 0) > 0])>{{ __('platform.health.failed', ['n' => $failedJobs ?? 0]) }}</span></p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.health.version') }}</p><p class="text-lg font-bold">{{ $version ?: '—' }}</p><p class="text-xs text-(--color-ink-muted)">PHP {{ $php }} · Laravel {{ $laravel }}</p></div>
    </div>
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="{{ $card }}">
            <div class="mb-2 flex items-center"><h2 class="font-semibold">{{ __('platform.health.runs') }}</h2>@if (Route::has('backup.index'))<a class="ms-auto text-sm text-(--color-link) hover:underline" href="{{ route('backup.index') }}">{{ __('platform.health.open_backup') }} →</a>@endif</div>
            @if ($runs->isEmpty())<p class="text-sm text-(--color-ink-muted)">{{ __('platform.health.never') }}</p>@else
            <table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">{{ __('platform.activity.when') }}</th><th class="{{ $th }}">{{ __('platform.bill.status') }}</th><th class="{{ $th }} text-right">{{ __('platform.health.size') }}</th></tr></thead><tbody>
                @foreach ($runs as $r)<tr><td class="{{ $td }}">{{ $r->started_at ? \Illuminate\Support\Carbon::parse($r->started_at)->translatedFormat('j M, g:i A') : '—' }}</td><td @class([$td, 'text-(--color-danger)' => ! in_array($r->status, ['success', 'running'], true)])>{{ $r->status }}@if ($r->error)<span class="block text-xs">{{ \Illuminate\Support\Str::limit((string) $r->error, 80) }}</span>@endif</td><td class="{{ $td }} text-right tabular-nums">{{ $r->bytes ? number_format($r->bytes / 1048576, 1).' MB' : '—' }}</td></tr>@endforeach
            </tbody></table>
            <div class="mt-2"><x-ui.pager :rows="$runs" /></div><x-ui.list-totals :rows="$runs" />@endif
        </section>
        <section class="{{ $card }}">
            <h2 class="mb-2 font-semibold">{{ __('platform.health.recent_failed') }}</h2>
            @forelse ($recentFailed as $f)<div class="border-b border-(--color-border) py-1.5 text-xs"><span class="font-semibold">{{ $f->queue }}</span> · {{ $f->failed_at }}<span class="block truncate text-(--color-ink-muted)" title="{{ \Illuminate\Support\Str::limit((string) $f->exception, 300) }}">{{ \Illuminate\Support\Str::limit(strtok((string) $f->exception, "\n"), 140) }}</span></div>
            @empty<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@endforelse
        </section>
    </div>
</x-layouts.app>
