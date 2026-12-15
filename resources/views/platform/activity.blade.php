{{-- ⭐ প্ল্যাটফর্ম › কর্মীর কাজের খাতা — কে, কোন কোম্পানিতে, কী, আগে→পরে, কারণ, কোথা থেকে, কখন; বড় কাজ লাল (মালিক, ১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
    $label = fn (string $a) => \Illuminate\Support\Facades\Lang::has('platform.event.'.$a) ? __('platform.event.'.$a) : $a;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.activity.title') }}</x-slot:title>
    @include('platform._nav')


    {{-- ⭐ এক-লাইনের বার — খোঁজা · ছাঁকনি (বড় কাজ, কী, কে, কোম্পানি, তারিখ) · সাজানো · প্রিন্ট · Excel (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @php
        $eventColumns = [
            ['key' => 'when', 'label' => __('platform.activity.when'), 'width' => '10rem', 'render' => fn ($e) => $e->created_at?->translatedFormat('j M Y, g:i A')],
            ['key' => 'who', 'label' => __('platform.activity.who'), 'render' => fn ($e) => new \Illuminate\Support\HtmlString(e($e->user?->name ?? __('platform.activity.system'))
                .($e->user?->platform_role ? '<span class="block text-xs text-(--color-ink-muted)">'.e(__('platform.roles.'.$e->user->platform_role)).'</span>' : ''))],
            ['key' => 'company', 'label' => __('platform.activity.company'), 'render' => fn ($e) => $e->company
                ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('platform.company.show', $e->company)).'">'.e($e->company->name()).'</a>') : '—'],
            ['key' => 'what', 'label' => __('platform.activity.what'), 'render' => fn ($e) => new \Illuminate\Support\HtmlString(
                '<span class="'.($e->major ? 'font-semibold text-(--color-danger)' : '').'">'.e($label((string) $e->action)).'</span>'
                .($e->major ? '<span class="ms-1 rounded-full bg-(--color-danger) px-1.5 text-[10px] text-white">'.e(__('platform.activity.major')).'</span>' : '')
                .($e->field ? '<span class="block text-xs text-(--color-ink-muted)">'.e($e->field).'</span>' : ''))],
            ['key' => 'change', 'label' => __('platform.activity.change'), 'wrap' => true,
                'render' => fn ($e) => \Illuminate\Support\Str::limit((string) $e->before, 80).' → '.\Illuminate\Support\Str::limit((string) $e->after, 80)],
            ['key' => 'reason', 'label' => __('platform.activity.reason'), 'wrap' => true],
            ['key' => 'where', 'label' => __('platform.activity.where'), 'render' => fn ($e) => new \Illuminate\Support\HtmlString('<span class="text-xs text-(--color-ink-muted)">'.e($e->ip ?: '—')
                .($e->agent ? '<span class="block max-w-[14rem] truncate" title="'.e($e->agent).'">'.e($e->agent).'</span>' : '').'</span>')],
        ];
    @endphp
    <section data-platform-activity>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :facets="$filters" :columns="$eventColumns">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.activity.title') }}</h1></x-slot:start>
                </x-ui.toolbar>
            </form>
            <x-ui.table :rows="$events" :columns="$eventColumns" :empty="__('platform.activity.none')"
                        :row-menu="fn ($e) => $e->company_id ? view('platform._row-post', ['items' => [[__('platform.row.company'), route('platform.company.show', $e->company_id), 'building', 'get']]]) : ''" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$events" /></div>
        <x-ui.list-totals :rows="$events" :columns="$eventColumns" />
    </section>
</x-layouts.app>
