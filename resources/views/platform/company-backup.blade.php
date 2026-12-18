{{-- ⭐ সিস্টেম অ্যাডমিন › আমার ব্যাকআপ — কোম্পানির সুপার অ্যাডমিন (মালিক, ১৬ ডিসেম্বর ২০২৬): এখনই ব্যাকআপ, ঘণ্টায়/দিনে নিজে নিজে,
     কত দিন রাখা, পেনড্রাইভে প্রতিদিন; কেবল এই কোম্পানির সারি ([[CompanyBackups]]) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $mini = 'mt-1 h-(--spacing-field-compact) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-right text-sm tabular-nums';
    $mb = fn ($b) => number_format($b / 1048576, 2).' MB';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.cbk.title') }}</x-slot:title>
    @if (session('saved'))<div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>@endif
    @if ($errors->any())<div role="alert" class="mb-3 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">{{ $errors->first() }}</div>@endif

    <div data-boxed class="mb-4 flex min-h-(--spacing-field) items-center gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-3">
        <h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.cbk.title') }}</h1>
        <span class="truncate text-xs text-(--color-ink-muted)">{{ __('platform.cbk.note') }}</span>
        <span class="ms-auto"></span>
        <form method="POST" action="{{ route('platform.cbk.run') }}">@csrf<x-ui.button type="submit" tone="primary" icon="download">{{ __('platform.cbk.now') }}</x-ui.button></form>
    </div>

    <div class="mb-4 grid gap-4 lg:grid-cols-2">
        <section class="{{ $card }}" data-cbk-plan>
            <h2 class="mb-2 font-semibold">{{ __('platform.cbk.plan') }}</h2>
            <form method="POST" action="{{ route('platform.cbk.plan') }}" class="flex flex-wrap items-end gap-4">@csrf
                <label class="inline-flex h-(--spacing-field-compact) items-center gap-2 text-sm"><input type="hidden" name="hourly" value="0"><input type="checkbox" name="hourly" value="1" @checked($plan['hourly'])> {{ __('system_admin::settings.backup_hourly') }}</label>
                <label class="inline-flex h-(--spacing-field-compact) items-center gap-2 text-sm"><input type="hidden" name="daily" value="0"><input type="checkbox" name="daily" value="1" @checked($plan['daily'])> {{ __('system_admin::settings.backup_daily') }}</label>
                <label class="w-36 text-xs">{{ __('system_admin::settings.backup_keep_hours') }}<input name="keep_hours" type="number" min="1" max="168" value="{{ $plan['keep_hours'] }}" class="{{ $mini }}"></label>
                <label class="w-36 text-xs">{{ __('system_admin::settings.backup_keep_days') }}<input name="keep_days" type="number" min="1" max="365" value="{{ $plan['keep_days'] }}" class="{{ $mini }}"></label>
                <x-ui.button type="submit" tone="secondary">{{ __('platform.save') }}</x-ui.button>
            </form>
            <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('platform.cbk.plan_note') }}</p>
        </section>

        <section class="{{ $card }}" data-pendrive data-company="{{ \App\Core\Support\CompanyContext::id() }}" data-latest="{{ route('platform.cbk.latest') }}"
                 data-none="{{ __('platform.cbk.pd_none') }}" data-ask="{{ __('platform.cbk.pd_ask') }}" data-working="{{ __('platform.cbk.pd_working') }}"
                 data-done="{{ __('platform.cbk.pd_done') }}" data-today="{{ __('platform.cbk.pd_today') }}" data-failed="{{ __('platform.cbk.pd_failed') }}" data-unsupported="{{ __('platform.cbk.pd_unsupported') }}">
            <h2 class="mb-2 font-semibold">{{ __('platform.cbk.pd_title') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.cbk.pd_note') }}</p>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="button" tone="primary" icon="download" data-pendrive-pick>{{ __('platform.cbk.pd_pick') }}</x-ui.button>
                <x-ui.button type="button" tone="secondary" icon="refresh" data-pendrive-now>{{ __('platform.cbk.pd_now') }}</x-ui.button>
            </div>
            <p class="mt-2 text-sm font-medium" data-pendrive-status role="status" aria-live="polite"></p>
        </section>
    </div>

    @php
        $columns = [
            ['key' => 'at', 'label' => __('platform.cbk.when'), 'width' => '14rem', 'render' => fn ($f) => $f['at']->translatedFormat('j M Y, g:i A')],
            ['key' => 'name', 'label' => __('platform.cbk.file'), 'render' => fn ($f) => new \Illuminate\Support\HtmlString('<span class="font-mono text-xs">'.e($f['name']).'</span>')],
            ['key' => 'size', 'label' => __('platform.cbk.size'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($f) => $mb($f['size'])],
        ];
    @endphp
    <section data-boxed data-cbk-files class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <h2 class="border-b border-(--color-border) px-4 py-2 font-semibold">{{ __('platform.cbk.files') }} <span class="text-sm font-normal text-(--color-ink-muted)">({{ count($files) }})</span></h2>
        <x-ui.table :rows="collect($files)" :columns="$columns" :empty="__('platform.cbk.none')"
                    :row-menu="fn ($f) => view('platform._row-post', ['items' => [[__('platform.cbk.download'), route('platform.cbk.download', $f['name']), 'download', 'get']]])" />
    </section>
</x-layouts.app>
