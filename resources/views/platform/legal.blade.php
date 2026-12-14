{{-- ⭐ প্ল্যাটফর্ম › আইনি কাগজ — শর্তাবলি, গোপনীয়তা, DPA, SLA; সংস্করণ আর কতজন মেনেছে (১৫ ডিসেম্বর ২০২৬, ধাপ B) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.legal.title') }}</x-slot:title>
    @include('platform._nav')
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.legal.title') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.legal.note') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }} lg:col-span-2" data-platform-legal>
            @if ($docs->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.legal.none') }}</p>
            @else
                <table class="ui-grid w-full">
                    <thead><tr><th class="{{ $th }}">{{ __('platform.legal.kind') }}</th><th class="{{ $th }}">{{ __('platform.legal.version') }}</th><th class="{{ $th }}">{{ __('platform.legal.doc_title') }}</th><th class="{{ $th }}">{{ __('platform.legal.effective_on') }}</th><th class="{{ $th }} text-right">{{ __('platform.legal.accepted') }}</th></tr></thead>
                    <tbody>
                    @foreach ($docs as $d)
                        <tr><td class="{{ $td }}">{{ __('platform.legal.kinds.'.$d->kind) }}</td><td class="{{ $td }}">{{ $d->version }}</td>
                            <td class="{{ $td }}"><details><summary class="cursor-pointer">{{ $d->title }}</summary><div class="mt-2 whitespace-pre-line text-xs">{{ $d->body }}</div></details></td>
                            <td class="{{ $td }}">{{ \Illuminate\Support\Carbon::parse($d->effective_on)->translatedFormat('j M Y') }}</td><td class="{{ $td }} text-right tabular-nums">{{ (int) ($accepted[$d->id] ?? 0) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        @can('platform.plans')
            <section class="{{ $card }}">
                <h2 class="mb-2 font-semibold">{{ __('platform.legal.add') }}</h2>
                <form method="POST" action="{{ route('platform.legal.store') }}" class="space-y-2">
                    @csrf
                    <label class="block text-sm">{{ __('platform.legal.kind') }}<select name="kind" class="{{ $field }}">@foreach ($kinds as $k)<option value="{{ $k }}">{{ __('platform.legal.kinds.'.$k) }}</option>@endforeach</select></label>
                    <label class="block text-sm">{{ __('platform.legal.version') }}<input name="version" required maxlength="24" placeholder="1.0" class="{{ $field }}"></label>
                    <label class="block text-sm">{{ __('platform.legal.doc_title') }}<input name="title" required maxlength="191" class="{{ $field }}"></label>
                    <label class="block text-sm">{{ __('platform.legal.effective_on') }}<input type="date" name="effective_on" required value="{{ today()->toDateString() }}" class="{{ $field }}"></label>
                    <label class="block text-sm">{{ __('platform.legal.body') }}<textarea name="body" required rows="8" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2"></textarea></label>
                    <x-ui.button type="submit">{{ __('platform.legal.add') }}</x-ui.button>
                </form>
            </section>
        @endcan
    </div>
    @include('platform._audit', ['actions' => ['legal']])
</x-layouts.app>
